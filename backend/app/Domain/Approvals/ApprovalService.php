<?php

namespace App\Domain\Approvals;

use App\Domain\Audit\AuditLogger;
use App\Enums\ApprovalStepStatus;
use App\Enums\ApproverType;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Filament\Resources\Users\UserResource;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\ApprovalStep;
use App\Models\Employee;
use App\Models\Journal;
use App\Models\User;
use App\Notifications\ApprovalRequested;
use App\Notifications\RequestDecided;
use App\Notifications\RequestProgressed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Mesin approval berlapis yang dipakai semua jenis pengajuan.
 *
 * Langkah approval disalin dari alur saat pengajuan dibuat. Langkah tanpa approver yang memenuhi syarat
 * dilewati; bila semua langkah terlewati, pengajuan jatuh ke Admin HR sehingga tidak pernah disetujui otomatis.
 */
class ApprovalService
{
    /**
     * Role cadangan bawaan bila alur tidak menghasilkan approver sama sekali (lihat RequestType::fallbackRole()).
     */
    public const FALLBACK_ROLE = User::ROLE_ADMIN_HR;

    /**
     * Buat langkah approval untuk pengajuan baru dan beri tahu approver pertama.
     */
    public function submit(Model&Approvable $request): void
    {
        $active = DB::transaction(function () use ($request): ApprovalStep {
            // Pengajuan payroll bisa tanpa pegawai (akun admin); langkah atasan langsung lalu dilewati.
            $employee = $request->employee()->with('supervisor.user')->first();
            $flow = ApprovalFlow::resolveFor($request->requestType(), $employee?->department_id);

            $sequence = 0;
            foreach ($flow?->steps ?? [] as $flowStep) {
                // Langkah bersyarat (nominal/jenis pengeluaran) hanya disalin bila syaratnya terpenuhi.
                if (! $flowStep->appliesTo($request)) {
                    continue;
                }
                $this->snapshotStep($request, $employee, $flowStep, ++$sequence);
            }

            return $this->activateNext($request) ?? $this->activateFallback($request);
        });

        $this->audit('request.submitted', $request);
        $this->notifyApprovers($request, $active);
    }

    /**
     * Setujui langkah yang sedang aktif.
     *
     * @throws ApprovalException
     */
    public function approve(Model&Approvable $request, User $actor, ?string $note = null): void
    {
        $outcome = DB::transaction(function () use ($request, $actor, $note): array {
            $locked = $this->lock($request);
            $step = $this->actionableStep($locked, $actor);

            $step->update([
                'status' => ApprovalStepStatus::Approved,
                'acted_by' => $actor->id,
                'is_override' => ! $this->isEligible($step, $actor),
                'note' => filled($note) ? $note : null,
                'acted_at' => now(),
            ]);

            $skipped = false;
            $next = $this->activateNext($locked, $skipped);
            if ($next === null && $skipped) {
                // Tahap sisanya tidak punya approver: jangan langsung disetujui, minta konfirmasi HR.
                $next = $this->activateFallback($locked);
            }

            if ($next !== null) {
                return ['next' => $next, 'step' => $step];
            }

            $locked->forceFill([
                'status' => RequestStatus::Approved,
                'current_step' => null,
                'decided_at' => now(),
            ])->save();

            app($locked->requestType()->handlerClass())->handle($locked, $actor);

            return ['next' => null, 'step' => $step];
        });

        $request->refresh();
        $this->audit('request.approved', $request, $outcome['step'], ['final' => $outcome['next'] === null]);

        if ($outcome['next'] !== null) {
            $this->notifyApprovers($request, $outcome['next']);
            $this->notifyRequester($request, new RequestProgressed($request, $outcome['step'], $outcome['next']));

            return;
        }

        $this->notifyRequester($request, new RequestDecided($request, $actor));
    }

    /**
     * Tolak pengajuan; satu penolakan menghentikan seluruh alur.
     *
     * @throws ApprovalException
     */
    public function reject(Model&Approvable $request, User $actor, ?string $note): void
    {
        if (blank($note)) {
            throw new ApprovalException('note_required', 'Alasan penolakan wajib diisi.');
        }

        $rejectedStep = DB::transaction(function () use ($request, $actor, $note): ApprovalStep {
            $locked = $this->lock($request);
            $step = $this->actionableStep($locked, $actor);

            $step->update([
                'status' => ApprovalStepStatus::Rejected,
                'acted_by' => $actor->id,
                'is_override' => ! $this->isEligible($step, $actor),
                'note' => $note,
                'acted_at' => now(),
            ]);

            $this->closeRemainingSteps($locked);
            $locked->forceFill([
                'status' => RequestStatus::Rejected,
                'current_step' => null,
                'decided_at' => now(),
            ])->save();
            $this->handleRejection($locked);

            return $step;
        });

        $request->refresh();
        $this->audit('request.rejected', $request, $rejectedStep);
        $this->notifyRequester($request, new RequestDecided($request, $actor));
    }

    /**
     * Batalkan pengajuan oleh pemohon (atau admin) selama belum ada yang menyetujui.
     *
     * @throws ApprovalException
     */
    public function cancel(Model&Approvable $request): void
    {
        DB::transaction(function () use ($request): void {
            $locked = $this->lock($request);

            if (! $locked->isEditable()) {
                throw new ApprovalException('not_editable', 'Pengajuan sudah diproses dan tidak bisa dibatalkan.');
            }

            $this->closeRemainingSteps($locked);
            $locked->forceFill([
                'status' => RequestStatus::Cancelled,
                'current_step' => null,
                'decided_at' => now(),
            ])->save();
            $this->handleRejection($locked);
        });

        $request->refresh();
        $this->audit('request.cancelled', $request);
    }

    private function handleRejection(Model&Approvable $request): void
    {
        $handler = app($request->requestType()->handlerClass());
        if ($handler instanceof HandlesRejection) {
            $handler->rejected($request);
        }
    }

    /**
     * Catat keputusan approval ke log audit (tanpa catatan/alasan yang bisa berisi data pribadi).
     *
     * @param  array<string, mixed>  $context
     */
    private function audit(string $event, Model&Approvable $request, ?ApprovalStep $step = null, array $context = []): void
    {
        app(AuditLogger::class)->record($event, $request, [
            'type' => $request->requestType()->value,
            'status' => $request->status,
            ...($step === null ? [] : ['step' => $step->sequence, 'override' => (bool) $step->is_override]),
            ...$context,
        ]);
    }

    /**
     * Pesan untuk penyetuju setelah menyetujui: pengajuan sudah final, atau masih menunggu langkah berikutnya.
     */
    public function approvalMessage(Model&Approvable $request): string
    {
        $request->refresh();

        if ($request->status === RequestStatus::Approved) {
            return 'Pengajuan disetujui.';
        }

        $next = $request->approvalSteps()->where('status', ApprovalStepStatus::Pending)->value('label');

        return $next ? "Persetujuan Anda tercatat. Menunggu {$next}." : 'Persetujuan Anda tercatat.';
    }

    /**
     * Langkah approval yang sedang menunggu keputusan user ini (untuk inbox web & aplikasi).
     *
     * @param  bool  $employeeRequestsOnly  hanya pengajuan pegawai (aplikasi), tanpa persetujuan penggajian
     * @return Builder<ApprovalStep>
     */
    public function pendingFor(User $user, bool $employeeRequestsOnly = false): Builder
    {
        $query = ApprovalStep::query()->where('status', ApprovalStepStatus::Pending->value)
            ->whereIn('approvable_type', RequestType::enabledValues());

        if ($employeeRequestsOnly) {
            $query->whereIn('approvable_type', RequestType::employeeRequestValues());
        }

        if ($user->employee_id !== null) {
            $query->where(fn (Builder $query) => $query
                ->whereNull('employee_id')
                ->orWhere('employee_id', '!=', $user->employee_id));
        }

        // Jurnal manual buatan sendiri tidak masuk inbox pembuatnya.
        $query->whereNot(fn (Builder $query) => $query
            ->where('approvable_type', RequestType::Journal->value)
            ->whereIn('approvable_id', Journal::query()->where('submitted_by', $user->id)->select('id')));

        if ($user->hasRole(User::ROLE_SUPERADMIN)) {
            return $query;
        }

        $employee = $user->employee;

        return $query->where(function (Builder $query) use ($user, $employee): void {
            $query->where(fn (Builder $query) => $query
                ->whereIn('approver_type', [ApproverType::Supervisor->value, ApproverType::User->value])
                ->where('approver_user_id', $user->id));

            $query->orWhere(fn (Builder $query) => $query
                ->where('approver_type', ApproverType::Role->value)
                ->whereIn('role_name', $user->getRoleNames()->all()));

            if ($employee !== null && $employee->is_active && $employee->position_id !== null) {
                $query->orWhere(fn (Builder $query) => $query
                    ->where('approver_type', ApproverType::Position->value)
                    ->where('position_id', $employee->position_id)
                    ->where(fn (Builder $query) => $query
                        ->whereNull('department_id')
                        ->orWhere('department_id', $employee->department_id)));
            }
        });
    }

    /**
     * Apakah user boleh memproses langkah aktif pengajuan ini (termasuk override superadmin).
     */
    public function canAct(Model&Approvable $request, User $user): bool
    {
        $step = $request->approvalSteps()->where('status', ApprovalStepStatus::Pending->value)->first();

        return $step !== null && ! $this->isOwnSubmission($request, $user) && $this->mayAct($step, $user);
    }

    /**
     * Jurnal manual tidak boleh disetujui oleh pembuatnya sendiri (pemisahan tugas), termasuk superadmin.
     */
    private function isOwnSubmission(Model&Approvable $request, User $user): bool
    {
        return $request->requestType() === RequestType::Journal
            && $request->getAttribute('submitted_by') === $user->id;
    }

    /**
     * Akun aktif yang berhak memutuskan sebuah langkah, tanpa pemohon sendiri.
     *
     * @return Collection<int, User>
     */
    public function approversFor(ApprovalStep $step): Collection
    {
        return $this->eligibleUsersQuery($step)->get();
    }

    private function isEligible(ApprovalStep $step, User $user): bool
    {
        return $this->eligibleUsersQuery($step)->whereKey($user->id)->exists();
    }

    private function mayAct(ApprovalStep $step, User $user): bool
    {
        if (! $user->is_active || ($step->employee_id !== null && $user->employee_id === $step->employee_id)) {
            return false;
        }

        return $user->hasRole(User::ROLE_SUPERADMIN) || $this->isEligible($step, $user);
    }

    /**
     * @return Builder<User>
     */
    private function eligibleUsersQuery(ApprovalStep $step): Builder
    {
        $query = User::query()
            ->where('is_active', true)
            ->when($step->employee_id !== null, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereNull('employee_id')
                ->orWhere('employee_id', '!=', $step->employee_id)));

        return match ($step->approver_type) {
            ApproverType::Supervisor, ApproverType::User => $query->whereKey($step->approver_user_id ?? 0),
            ApproverType::Role => $query->whereHas('roles', fn (Builder $role) => $role->where('name', $step->role_name)),
            ApproverType::Position => $query->whereHas('employee', fn (Builder $employee) => $employee
                ->where('is_active', true)
                ->where('position_id', $step->position_id ?? 0)
                ->when($step->department_id !== null, fn (Builder $employee) => $employee->where('department_id', $step->department_id))),
        };
    }

    private function snapshotStep(Model&Approvable $request, ?Employee $employee, ApprovalFlowStep $flowStep, int $sequence): void
    {
        $approverUserId = match ($flowStep->approver_type) {
            ApproverType::Supervisor => $employee?->supervisor?->is_active ? $employee->supervisor->user?->id : null,
            ApproverType::User => $flowStep->user_id,
            default => null,
        };

        $request->approvalSteps()->create([
            'employee_id' => $employee?->id,
            'sequence' => $sequence,
            'approver_type' => $flowStep->approver_type,
            'approver_user_id' => $approverUserId,
            'position_id' => $flowStep->approver_type === ApproverType::Position ? $flowStep->position_id : null,
            'department_id' => $flowStep->approver_type === ApproverType::Position && $flowStep->same_department
                ? $employee?->department_id
                : null,
            'role_name' => $flowStep->approver_type === ApproverType::Role ? $flowStep->role_name : null,
            'label' => $flowStep->approver_type === ApproverType::Supervisor && $employee?->supervisor
                ? 'Atasan langsung ('.$employee->supervisor->name.')'
                : $flowStep->label(),
            'status' => ApprovalStepStatus::Waiting,
        ]);
    }

    /**
     * Aktifkan langkah berikutnya yang punya approver; langkah tanpa approver ditandai dilewati.
     *
     * @param  bool  $skipped  diisi true bila ada langkah yang dilewati
     */
    private function activateNext(Model&Approvable $request, bool &$skipped = false): ?ApprovalStep
    {
        $waiting = $request->approvalSteps()->where('status', ApprovalStepStatus::Waiting->value)->get();

        foreach ($waiting as $step) {
            if (! $this->eligibleUsersQuery($step)->exists()) {
                $step->update(['status' => ApprovalStepStatus::Skipped]);
                $skipped = true;

                continue;
            }

            $step->update(['status' => ApprovalStepStatus::Pending]);
            $request->forceFill(['current_step' => $step->sequence])->save();

            return $step;
        }

        return null;
    }

    /**
     * Langkah cadangan (Admin HR, atau Keuangan untuk pengeluaran/jurnal) agar pengajuan tidak pernah disetujui otomatis.
     * Bila belum ada akun dengan role itu, superadmin tetap bisa memutuskannya dari inbox.
     */
    private function activateFallback(Model&Approvable $request): ApprovalStep
    {
        $role = $request->requestType()->fallbackRole();
        $step = $request->approvalSteps()->create([
            'employee_id' => $request->employee_id,
            'sequence' => (int) $request->approvalSteps()->max('sequence') + 1,
            'approver_type' => ApproverType::Role,
            'role_name' => $role,
            'label' => 'Konfirmasi '.(UserResource::ROLE_LABELS[$role] ?? $role),
            'status' => ApprovalStepStatus::Pending,
        ]);
        $request->forceFill(['current_step' => $step->sequence])->save();

        return $step;
    }

    private function closeRemainingSteps(Model&Approvable $request): void
    {
        $request->approvalSteps()
            ->whereIn('status', [ApprovalStepStatus::Waiting->value, ApprovalStepStatus::Pending->value])
            ->update(['status' => ApprovalStepStatus::Cancelled->value]);
    }

    /**
     * @return Model&Approvable
     */
    private function lock(Model&Approvable $request): Model
    {
        /** @var Model&Approvable $locked */
        $locked = $request->newQuery()->lockForUpdate()->findOrFail($request->getKey());

        return $locked;
    }

    /**
     * @throws ApprovalException
     */
    private function actionableStep(Model&Approvable $request, User $actor): ApprovalStep
    {
        if ($request->status !== RequestStatus::Pending) {
            throw new ApprovalException('already_decided', 'Pengajuan ini sudah '.mb_strtolower($request->status->label()).'.');
        }

        $step = $request->approvalSteps()->where('status', ApprovalStepStatus::Pending->value)->first();
        if ($step === null || $this->isOwnSubmission($request, $actor) || ! $this->mayAct($step, $actor)) {
            throw ApprovalException::forbidden();
        }

        return $step;
    }

    private function notifyApprovers(Model&Approvable $request, ApprovalStep $step): void
    {
        $approvers = $this->approversFor($step);
        if ($approvers->isNotEmpty()) {
            Notification::send($approvers, new ApprovalRequested($request));
        }
    }

    private function notifyRequester(Model&Approvable $request, \Illuminate\Notifications\Notification $notification): void
    {
        $requester = $request->employee?->user ?? $request->submitter;
        if ($requester !== null && $requester->is_active) {
            $requester->notify($notification);
        }
    }
}
