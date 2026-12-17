<?php

namespace App\Domain\Ledger;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\ApprovalHandler;
use App\Domain\Approvals\HandlesRejection;
use App\Enums\JournalState;
use App\Models\Journal;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Jurnal manual disetujui penuh: langsung diposting. Ditolak/dibatalkan: tetap tersimpan sebagai jurnal ditolak tanpa nomor.
 */
class ApplyApprovedJournal implements ApprovalHandler, HandlesRejection
{
    public function __construct(private LedgerService $ledger) {}

    public function handle(Model&Approvable $request, User $actor): void
    {
        /** @var Journal $request */
        $this->ledger->postDraft($request, $actor);
    }

    public function rejected(Model&Approvable $request): void
    {
        /** @var Journal $request */
        if ($request->state === JournalState::Draft) {
            $request->forceFill(['state' => JournalState::Rejected])->save();
        }
    }
}
