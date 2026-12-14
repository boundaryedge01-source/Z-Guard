<?php

namespace App\Console\Commands;

use App\Domain\Audit\AuditLogger;
use App\Models\Tenant;
use App\Support\Crypto\ColumnEncryptor;
use App\Support\Crypto\EncryptedColumns;
use App\Support\Crypto\FileEncryptor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('zguard:crypto-rotate {--tenant=* : Hanya perusahaan ini (boleh diulang); kosong = semua}')]
#[Description('Enkripsi ulang kolom, file, dan blind index dengan DATA_ENCRYPTION_KEY yang baru')]
class CryptoRotateCommand extends Command
{
    public function handle(ColumnEncryptor $columns, FileEncryptor $files): int
    {
        if (blank(config('zguard.crypto.previous_keys'))) {
            $this->components->warn('DATA_ENCRYPTION_PREVIOUS_KEYS kosong. Isi dengan kunci lama agar data lama bisa dibaca, lalu jalankan lagi.');
        }

        $centralRows = $this->processColumns($columns, EncryptedColumns::central());
        app(AuditLogger::class)->record('security.key_rotated', context: ['rows' => $centralRows]);
        $this->components->twoColumnDetail('Pusat (akun pemilik)', "{$centralRows} baris");

        $tenants = Tenant::query()
            ->when($this->option('tenant'), fn ($query, array $ids) => $query->whereIn('id', $ids))
            ->get();

        foreach ($tenants as $tenant) {
            [$rows, $fileCount] = $tenant->run(function () use ($columns, $files): array {
                $result = [$this->processColumns($columns, EncryptedColumns::tenant()), $files->process()];
                app(AuditLogger::class)->record('security.key_rotated', context: ['rows' => $result[0], 'files' => $result[1]]);

                return $result;
            });

            $this->components->twoColumnDetail($tenant->id, "{$rows} baris, {$fileCount} file");
        }

        $this->components->info('Selesai. Setelah semua perusahaan diproses, kunci lama boleh dihapus dari DATA_ENCRYPTION_PREVIOUS_KEYS '
            .'(simpan tetap di tempat aman bila log audit lama masih perlu diverifikasi).');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, array{columns: list<string>, blind: array<string, string>}>  $tables
     */
    private function processColumns(ColumnEncryptor $columns, array $tables): int
    {
        $total = 0;
        foreach ($tables as $table => $definition) {
            $total += $columns->process($table, $definition['columns'], $definition['blind']);
        }

        return $total;
    }
}
