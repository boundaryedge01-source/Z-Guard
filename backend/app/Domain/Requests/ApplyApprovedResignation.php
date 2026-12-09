<?php

namespace App\Domain\Requests;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\ApprovalHandler;
use App\Models\Resignation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Resign disetujui: langsung nonaktif bila hari kerja terakhir sudah lewat; selain itu oleh perintah harian
 * zguard:apply-resignations setelah tanggalnya lewat.
 */
class ApplyApprovedResignation implements ApprovalHandler
{
    public function __construct(private ResignationService $resignations) {}

    public function handle(Model&Approvable $request, User $actor): void
    {
        /** @var Resignation $request */
        if ($request->last_working_date->lessThan(CarbonImmutable::today())) {
            $this->resignations->apply($request);
        }
    }
}
