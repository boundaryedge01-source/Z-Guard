<?php

namespace App\Domain\Reports;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\ApprovalHandler;
use App\Models\SupplyRequest;
use App\Models\User;
use App\Notifications\SupplyToShip;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;

/**
 * Permintaan barang disetujui: admin yang mengurus pos diberi tahu bahwa barang perlu dikirim.
 */
class ApplyApprovedSupplyRequest implements ApprovalHandler
{
    public function handle(Model&Approvable $request, User $actor): void
    {
        /** @var SupplyRequest $request */
        $admins = User::query()
            ->where('is_active', true)
            ->whereKeyNot($actor->id)
            ->role([User::ROLE_SUPERADMIN, User::ROLE_ADMIN_HR])
            ->get();

        Notification::send($admins, new SupplyToShip($request));
    }
}
