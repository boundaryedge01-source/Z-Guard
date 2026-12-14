<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('zguard:data-key {--write : Tulis ke .env bila DATA_ENCRYPTION_KEY masih kosong}')]
#[Description('Buat kunci enkripsi data (DATA_ENCRYPTION_KEY) baru')]
class DataKeyCommand extends Command
{
    public function handle(): int
    {
        $key = 'base64:'.base64_encode(random_bytes(32));

        if (! $this->option('write')) {
            $this->line($key);

            return self::SUCCESS;
        }

        $envPath = $this->laravel->environmentFilePath();
        $contents = is_file($envPath) ? (string) file_get_contents($envPath) : '';

        if (preg_match('/^DATA_ENCRYPTION_KEY=(.+)$/m', $contents, $matches) && trim($matches[1]) !== '') {
            $this->components->warn('DATA_ENCRYPTION_KEY sudah terisi; tidak diubah (mengganti kunci membuat data lama tidak terbaca). Untuk rotasi pakai zguard:crypto-rotate.');

            return self::SUCCESS;
        }

        $contents = preg_match('/^DATA_ENCRYPTION_KEY=.*$/m', $contents)
            ? (string) preg_replace('/^DATA_ENCRYPTION_KEY=.*$/m', 'DATA_ENCRYPTION_KEY='.$key, $contents)
            : rtrim($contents)."\nDATA_ENCRYPTION_KEY={$key}\n";
        file_put_contents($envPath, $contents);

        $this->components->info('DATA_ENCRYPTION_KEY dibuat di .env. Simpan salinannya di tempat aman (password manager).');

        return self::SUCCESS;
    }
}
