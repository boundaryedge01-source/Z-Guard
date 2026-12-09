<?php

namespace App\Notifications;

use App\Domain\Approvals\Approvable;
use App\Models\ApprovalStep;
use Illuminate\Database\Eloquent\Model;

/**
 * Ke pemohon: satu langkah sudah disetujui, pengajuan lanjut ke approver berikutnya.
 */
class RequestProgressed extends RequestNotification
{
    public function __construct(Model&Approvable $request, public readonly ApprovalStep $approvedStep, public readonly ApprovalStep $nextStep)
    {
        parent::__construct($request);
    }

    public function title(): string
    {
        return $this->typeLabel().' disetujui '.$this->approvedStep->label;
    }

    public function body(): string
    {
        return sprintf('%s. Menunggu persetujuan %s.', $this->request->summary(), $this->nextStep->label);
    }

    public function kind(): string
    {
        return 'request_progressed';
    }
}
