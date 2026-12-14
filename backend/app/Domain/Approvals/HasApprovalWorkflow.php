<?php

namespace App\Domain\Approvals;

use App\Enums\ApprovalStepStatus;
use App\Enums\RequestStatus;
use App\Models\ApprovalStep;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Relasi dan helper bersama untuk model pengajuan.
 */
trait HasApprovalWorkflow
{
    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return MorphMany<ApprovalStep, $this>
     */
    public function approvalSteps(): MorphMany
    {
        return $this->morphMany(ApprovalStep::class, 'approvable')->orderBy('sequence');
    }

    public function currentApprovalStep(): ?ApprovalStep
    {
        return $this->approvalSteps->first(fn (ApprovalStep $step): bool => $step->status === ApprovalStepStatus::Pending);
    }

    /**
     * Pengajuan masih bisa diubah/dibatalkan pemohon bila belum ada approver yang menyetujui.
     */
    public function isEditable(): bool
    {
        return $this->status === RequestStatus::Pending
            && ! $this->approvalSteps()->where('status', ApprovalStepStatus::Approved->value)->exists();
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isScopedToTeam()) {
            $query->whereHas('employee', fn (Builder $employee) => $employee->where('supervisor_id', $user->employee_id ?? 0));
        }
    }

    /**
     * Status bawaan dan cast bersama; dipanggil dari casts() model.
     *
     * @return array<string, string>
     */
    protected function approvalCasts(): array
    {
        return [
            'status' => RequestStatus::class,
            'current_step' => 'integer',
            'decided_at' => 'datetime',
            // Alasan bisa memuat data kesehatan (izin sakit): dienkripsi AES-256-GCM.
            'reason' => 'encrypted',
        ];
    }
}
