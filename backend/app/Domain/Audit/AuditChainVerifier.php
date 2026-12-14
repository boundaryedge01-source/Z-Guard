<?php

namespace App\Domain\Audit;

use App\Models\AuditLog;
use App\Models\OwnerAuditLog;
use App\Support\Crypto\KeyRing;
use Illuminate\Support\Facades\DB;

/**
 * Menghitung ulang rantai HMAC log audit dan membandingkannya dengan jangkar di database pusat.
 *
 * Mendeteksi: baris diubah (hash tidak cocok), disisipkan/dihapus di tengah (prev_hash putus),
 * dan baris terbaru dihapus setelah verifikasi terakhir (jangkar tidak ditemukan).
 */
class AuditChainVerifier
{
    public function __construct(private readonly KeyRing $keys) {}

    /**
     * Periksa log audit konteks saat ini (perusahaan aktif, atau pusat). Jangkar diperbarui bila utuh.
     */
    public function verify(bool $updateAnchor = true): AuditVerification
    {
        $template = tenancy()->initialized ? new AuditLog : new OwnerAuditLog;
        $scope = $this->keys->currentScope();
        $keys = [$this->keys->key(KeyRing::PURPOSE_AUDIT), ...$this->keys->previousKeys(KeyRing::PURPOSE_AUDIT)];

        $expectedPrev = AuditLogger::GENESIS;
        $checked = 0;
        $last = null;
        $failure = null;

        DB::connection($template->getConnectionName())->table($template->getTable())
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($keys, &$expectedPrev, &$checked, &$last, &$failure): bool {
                foreach ($rows as $row) {
                    $row = (array) $row;

                    if ($row['prev_hash'] !== $expectedPrev) {
                        $failure = new AuditVerification(false, $checked, $row['id'], 'ada catatan yang hilang atau disisipkan sebelum catatan ini');

                        return false;
                    }

                    if (! $this->matchesAnyKey($row, $keys)) {
                        $failure = new AuditVerification(false, $checked, $row['id'], 'isi catatan diubah');

                        return false;
                    }

                    $expectedPrev = $row['hash'];
                    $last = $row;
                    $checked++;
                }

                return true;
            });

        if ($failure !== null) {
            return $failure;
        }

        $anchors = DB::connection(config('tenancy.database.central_connection'))->table('audit_anchors');
        $anchor = $anchors->clone()->where('scope', $scope)->first();
        if ($anchor !== null) {
            $anchored = DB::connection($template->getConnectionName())->table($template->getTable())->where('id', $anchor->last_id)->value('hash');
            if ($anchored !== $anchor->last_hash || $checked < (int) $anchor->row_count) {
                return new AuditVerification(false, $checked, (int) $anchor->last_id, 'catatan yang sudah pernah diverifikasi hilang');
            }
        }

        if ($updateAnchor && $last !== null) {
            $anchors->clone()->updateOrInsert(['scope' => $scope], [
                'last_id' => $last['id'],
                'last_hash' => $last['hash'],
                'row_count' => $checked,
                'verified_at' => now(),
            ]);
        }

        return new AuditVerification(true, $checked);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $keys
     */
    private function matchesAnyKey(array $row, array $keys): bool
    {
        foreach ($keys as $key) {
            if (hash_equals($row['hash'], AuditLogger::computeHash($row, $key))) {
                return true;
            }
        }

        return false;
    }
}
