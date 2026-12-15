<?php

namespace App\Domain\Approvals;

use Illuminate\Database\Eloquent\Model;

/**
 * Handler yang perlu bereaksi saat pengajuan ditolak atau dibatalkan (mis. periode gaji kembali bisa diubah).
 */
interface HandlesRejection
{
    public function rejected(Model&Approvable $request): void;
}
