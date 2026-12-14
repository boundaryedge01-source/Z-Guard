<?php

namespace App\Console\Commands;

use App\Domain\Audit\AuditChainVerifier;
use App\Domain\Audit\AuditVerification;
use App\Models\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('zguard:audit-verify {--tenant=* : Hanya perusahaan ini (boleh diulang); kosong = semua}')]
#[Description('Periksa keutuhan rantai log audit (pusat dan setiap perusahaan) lalu perbarui jangkarnya')]
class AuditVerifyCommand extends Command
{
    public function handle(AuditChainVerifier $verifier): int
    {
        $broken = 0;

        if ($this->option('tenant') === []) {
            $broken += $this->report('Pusat (panel pemilik)', $verifier->verify());
        }

        $tenants = Tenant::query()
            ->when($this->option('tenant'), fn ($query, array $ids) => $query->whereIn('id', $ids))
            ->get();

        foreach ($tenants as $tenant) {
            $broken += $this->report($tenant->id, $tenant->run(fn (): AuditVerification => $verifier->verify()));
        }

        if ($broken > 0) {
            $this->components->error("{$broken} rantai log audit rusak. Selidiki: ada pihak yang mengubah database langsung.");

            return self::FAILURE;
        }

        $this->components->info('Semua rantai log audit utuh.');

        return self::SUCCESS;
    }

    private function report(string $label, AuditVerification $result): int
    {
        $this->components->twoColumnDetail($label, $result->valid ? "<fg=green>{$result->message()}</>" : "<fg=red>{$result->message()}</>");

        if (! $result->valid) {
            Log::critical("Log audit rusak [{$label}]: {$result->message()}");
        }

        return $result->valid ? 0 : 1;
    }
}
