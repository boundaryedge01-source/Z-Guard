<?php

namespace App\Console\Commands;

use App\Domain\Requests\ResignationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('zguard:apply-resignations')]
#[Description('Nonaktifkan pegawai yang resign-nya disetujui dan hari kerja terakhirnya sudah lewat (jalankan per tenant).')]
class ApplyResignationsCommand extends Command
{
    public function handle(ResignationService $resignations): int
    {
        $count = $resignations->applyDue();
        $this->info("{$count} pegawai dinonaktifkan karena resign.");

        return self::SUCCESS;
    }
}
