<?php

namespace App\Domain\Approvals;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\ApprovalStep;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Pengajuan yang melewati alur approval berlapis.
 *
 * @property int $id
 * @property ?int $employee_id
 * @property RequestStatus $status
 * @property ?int $current_step
 * @property ?string $attachment_path
 * @property-read ?Employee $employee
 * @property-read ?User $submitter
 */
interface Approvable
{
    public function requestType(): RequestType;

    /**
     * Ringkasan singkat untuk notifikasi dan daftar, misalnya "Cuti tahunan, 3 hari (10-12 Des 2026)".
     */
    public function summary(): string;

    /**
     * @return BelongsTo<Employee, covariant \Illuminate\Database\Eloquent\Model>
     */
    public function employee(): BelongsTo;

    /**
     * @return MorphMany<ApprovalStep, covariant \Illuminate\Database\Eloquent\Model>
     */
    public function approvalSteps(): MorphMany;
}
