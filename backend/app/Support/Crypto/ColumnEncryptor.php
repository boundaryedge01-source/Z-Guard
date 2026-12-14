<?php

namespace App\Support\Crypto;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;

/**
 * Mengenkripsi (atau mengenkripsi ulang setelah rotasi kunci) kolom yang sudah berisi data.
 * Aman dijalankan berulang: nilai yang sudah memakai kunci saat ini dilewati.
 */
class ColumnEncryptor
{
    public function __construct(
        private readonly DataEncrypter $encrypter,
        private readonly KeyRing $keys,
        private readonly BlindIndex $blindIndex,
    ) {}

    /**
     * @param  list<string>  $columns  kolom terenkripsi
     * @param  array<string, string>  $blindIndexes  kolom => normalizer; mengisi "<kolom>_hash"
     * @return int jumlah baris yang diubah
     */
    public function process(string $table, array $columns, array $blindIndexes = [], ?string $connection = null): int
    {
        $current = new Encrypter($this->keys->key(KeyRing::PURPOSE_COLUMNS), DataEncrypter::CIPHER);
        $changed = 0;

        DB::connection($connection)->table($table)->orderBy('id')->chunkById(200, function ($rows) use ($table, $columns, $blindIndexes, $current, $connection, &$changed): void {
            foreach ($rows as $row) {
                $updates = [];
                $plainValues = [];

                foreach ($columns as $column) {
                    $value = $row->{$column};
                    if ($value === null || $value === '') {
                        $plainValues[$column] = null;

                        continue;
                    }

                    $value = (string) $value;
                    if ($this->decrypts($current, $value)) {
                        $plainValues[$column] = $current->decryptString($value);

                        continue;
                    }

                    // Kunci lama (rotasi) atau masih teks biasa (data sebelum enkripsi).
                    $plain = $this->encrypter->isEncrypted($value) ? $this->encrypter->decryptString($value) : $value;
                    $plainValues[$column] = $plain;
                    $updates[$column] = $current->encryptString($plain);
                }

                foreach ($blindIndexes as $column => $normalizer) {
                    $hash = $this->blindIndex->compute($column, $plainValues[$column] ?? null, $normalizer);
                    if ($hash !== ($row->{"{$column}_hash"} ?? null)) {
                        $updates["{$column}_hash"] = $hash;
                    }
                }

                if ($updates !== []) {
                    DB::connection($connection)->table($table)->where('id', $row->id)->update($updates);
                    $changed++;
                }
            }
        });

        return $changed;
    }

    private function decrypts(Encrypter $encrypter, string $value): bool
    {
        try {
            $encrypter->decryptString($value);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
