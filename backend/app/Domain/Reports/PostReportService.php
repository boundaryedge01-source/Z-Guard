<?php

namespace App\Domain\Reports;

use App\Enums\PostReplyKind;
use App\Enums\PostReportAudience;
use App\Enums\PostReportKind;
use App\Enums\PostReportStatus;
use App\Models\Employee;
use App\Models\PatrolScan;
use App\Models\PostReport;
use App\Models\PostReportReply;
use App\Models\User;
use App\Notifications\PostReportNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Laporan pos. Penerima:
 * - "Semua petugas pos": pegawai aktif di area yang sama + atasan pelapor.
 * - "Atasan saja" dan semua temuan: atasan langsung pelapor; bila tidak ada, Admin HR.
 */
class PostReportService
{
    public function __construct(private readonly ReportPhotoStore $photos) {}

    /**
     * @param  array{kind: string, audience?: string|null, title: string, body: string}  $data
     */
    public function create(User $reporter, array $data, ?UploadedFile $photo): PostReport
    {
        $employee = $reporter->employee;
        $kind = PostReportKind::from($data['kind']);
        $audience = $kind === PostReportKind::Finding
            ? PostReportAudience::Supervisor
            : PostReportAudience::from($data['audience'] ?? PostReportAudience::Supervisor->value);

        $report = PostReport::query()->create([
            'kind' => $kind,
            'employee_id' => $employee?->id,
            'user_id' => $reporter->id,
            'area_id' => $employee?->area_id,
            'audience' => $audience,
            'title' => trim($data['title']),
            'body' => trim($data['body']),
            'photo_path' => $this->photos->store($photo),
            'status' => PostReportStatus::Open,
        ]);

        $this->announce($report);

        return $report;
    }

    /**
     * Kejanggalan saat patroli menjadi temuan untuk atasan. Foto pindaian dipakai sebagai foto temuan.
     */
    public function createFromScan(PatrolScan $scan): PostReport
    {
        $scan->loadMissing(['checkpoint.area', 'employee', 'round']);
        $checkpoint = $scan->checkpoint;
        $user = User::query()->where('employee_id', $scan->employee_id)->first();

        $report = PostReport::query()->create([
            'kind' => PostReportKind::Finding,
            'employee_id' => $scan->employee_id,
            'user_id' => $user?->id,
            'area_id' => $checkpoint->area_id,
            'audience' => PostReportAudience::Supervisor,
            'title' => Str::limit("Kejanggalan di {$checkpoint->name}", 150, ''),
            'body' => (string) $scan->note,
            'photo_path' => $scan->photo_path,
            'patrol_scan_id' => $scan->id,
            'status' => PostReportStatus::Open,
        ]);

        $this->announce($report);

        return $report;
    }

    /**
     * Balas laporan. Atasan/admin memberi perintah pada temuan; pelapor mengirim tindak lanjut.
     *
     * @throws ValidationException
     */
    public function reply(PostReport $report, User $author, string $body, ?UploadedFile $photo): PostReportReply
    {
        if ($report->status === PostReportStatus::Closed) {
            throw ValidationException::withMessages(['body' => 'Laporan ini sudah ditutup.']);
        }

        $isManager = $this->canManage($author, $report);
        $kind = match (true) {
            $report->isFinding() && $isManager && $author->id !== $report->user_id => PostReplyKind::Command,
            $report->isFinding() => PostReplyKind::FollowUp,
            default => PostReplyKind::Comment,
        };

        return DB::transaction(function () use ($report, $author, $body, $photo, $kind): PostReportReply {
            $reply = $report->replies()->create([
                'user_id' => $author->id,
                'kind' => $kind,
                'body' => trim($body),
                'photo_path' => $this->photos->store($photo),
            ]);

            if ($report->isFinding() && $report->status === PostReportStatus::Open) {
                $report->update(['status' => PostReportStatus::InProgress]);
            }

            $recipients = $kind === PostReplyKind::Command
                ? $this->reporterOf($report)
                : $this->recipients($report)->push(...$this->reporterOf($report)->all());

            $title = match ($kind) {
                PostReplyKind::Command => 'Perintah atasan: '.$report->title,
                PostReplyKind::FollowUp => 'Tindak lanjut: '.$report->title,
                PostReplyKind::Comment => 'Tanggapan: '.$report->title,
            };

            $this->notify($recipients, $author, new PostReportNotification(
                $report, 'report_reply', $title, "{$author->name}: {$reply->body}",
            ));

            return $reply;
        });
    }

    /**
     * Tutup laporan (temuan selesai ditangani / informasi sudah diterima).
     *
     * @throws ValidationException
     */
    public function close(PostReport $report, User $actor, ?string $note = null): void
    {
        if (! $this->canManage($actor, $report)) {
            throw ValidationException::withMessages(['report' => 'Hanya atasan atau admin yang bisa menutup laporan.']);
        }

        if (filled($note)) {
            $report->replies()->create(['user_id' => $actor->id, 'kind' => PostReplyKind::Comment, 'body' => trim((string) $note)]);
        }

        $report->update(['status' => PostReportStatus::Closed, 'closed_by' => $actor->id, 'closed_at' => now()]);

        $this->notify($this->reporterOf($report), $actor, new PostReportNotification(
            $report, 'report_closed', 'Laporan ditutup: '.$report->title, "{$actor->name} menandai laporan ini selesai.",
        ));
    }

    /**
     * Penerima laporan (tanpa pelapor).
     *
     * @return Collection<int, User>
     */
    public function recipients(PostReport $report): Collection
    {
        $employee = $report->employee;
        $employeeIds = collect();

        if ($employee?->supervisor_id) {
            $employeeIds->push($employee->supervisor_id);
        }

        if ($report->audience === PostReportAudience::AllPost && $report->area_id) {
            $employeeIds = $employeeIds->merge(
                Employee::query()->where('area_id', $report->area_id)->where('is_active', true)->pluck('id'),
            );
        }

        $users = User::query()
            ->where('is_active', true)
            ->whereIn('employee_id', $employeeIds->unique()->all())
            ->when($report->user_id, fn (Builder $query) => $query->whereKeyNot($report->user_id))
            ->get();

        // Tanpa atasan: laporan untuk atasan dialihkan ke Admin HR supaya tidak hilang.
        if (! $employee?->supervisor_id) {
            $users = $users->merge(User::query()->where('is_active', true)->role(User::ROLE_ADMIN_HR)->get());
        }

        return $users->unique('id')->values();
    }

    /**
     * Boleh melihat: pelapor, penerima, atasan, dan admin dengan izin laporan (supervisor web hanya timnya).
     */
    public function canView(User $user, PostReport $report): bool
    {
        if ($user->id === $report->user_id || $this->canManage($user, $report)) {
            return true;
        }

        return $report->audience === PostReportAudience::AllPost
            && $user->employee !== null
            && $report->area_id !== null
            && $user->employee->area_id === $report->area_id;
    }

    /**
     * Boleh memberi perintah dan menutup: atasan langsung pelapor, atau admin dengan izin kelola laporan.
     */
    public function canManage(User $user, PostReport $report): bool
    {
        if ($user->employee_id !== null && $report->employee?->supervisor_id === $user->employee_id) {
            return true;
        }

        if ($user->can('reports.manage') && ! $user->isScopedToTeam()) {
            return true;
        }

        // Laporan tanpa atasan dialihkan ke Admin HR.
        return $report->employee?->supervisor_id === null && $user->hasRole(User::ROLE_ADMIN_HR);
    }

    /**
     * Laporan yang terlihat oleh pengguna, terbaru dulu.
     *
     * @return Builder<PostReport>
     */
    public function visibleQuery(User $user): Builder
    {
        if ($user->can('reports.manage') && ! $user->isScopedToTeam()) {
            return PostReport::query();
        }

        $employee = $user->employee;

        return PostReport::query()->where(function (Builder $query) use ($user, $employee): void {
            $query->where('user_id', $user->id);

            if ($employee !== null) {
                $query->orWhereHas('employee', fn (Builder $reporter) => $reporter->where('supervisor_id', $employee->id));
                if ($employee->area_id !== null) {
                    $query->orWhere(fn (Builder $post) => $post
                        ->where('audience', PostReportAudience::AllPost->value)
                        ->where('area_id', $employee->area_id));
                }
            }

            if ($user->hasRole(User::ROLE_ADMIN_HR)) {
                $query->orWhereHas('employee', fn (Builder $reporter) => $reporter->whereNull('supervisor_id'));
            }
        });
    }

    private function announce(PostReport $report): void
    {
        $report->loadMissing('employee');
        $reporter = $report->employee?->name ?? 'Petugas';
        $title = $report->isFinding()
            ? 'Temuan dari '.$reporter.': '.$report->title
            : 'Laporan pos dari '.$reporter.': '.$report->title;

        $this->notify($this->recipients($report), null, new PostReportNotification($report, 'report_created', $title, $report->body));
    }

    /**
     * @return Collection<int, User>
     */
    private function reporterOf(PostReport $report): Collection
    {
        return User::query()->whereKey($report->user_id)->where('is_active', true)->get();
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function notify(Collection $users, ?User $except, PostReportNotification $notification): void
    {
        $users = $users->unique('id')->reject(fn (User $user): bool => $except !== null && $user->id === $except->id);
        if ($users->isNotEmpty()) {
            Notification::send($users, $notification);
        }
    }
}
