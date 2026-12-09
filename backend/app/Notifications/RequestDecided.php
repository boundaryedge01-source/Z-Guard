<?php

namespace App\Notifications;

use App\Domain\Approvals\Approvable;
use App\Enums\RequestStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Ke pemohon: pengajuan disetujui penuh atau ditolak.
 */
class RequestDecided extends RequestNotification
{
    public function __construct(Model&Approvable $request, public readonly User $actor)
    {
        parent::__construct($request);
    }

    public function title(): string
    {
        return sprintf('%s %s', $this->typeLabel(), mb_strtolower($this->request->status->label()));
    }

    public function body(): string
    {
        $body = $this->request->summary();

        if ($this->request->status === RequestStatus::Rejected) {
            $note = $this->request->approvalSteps()->whereNotNull('note')->latest('acted_at')->value('note');
            $body .= sprintf('. Ditolak oleh %s%s', $this->actor->name, $note ? ": {$note}" : '');
        }

        return $body;
    }

    public function kind(): string
    {
        return 'request_decided';
    }

    public function status(): string
    {
        return $this->request->status === RequestStatus::Approved ? 'success' : 'danger';
    }
}
