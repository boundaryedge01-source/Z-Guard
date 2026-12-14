<?php

namespace App\Domain\Audit;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Catat buat/ubah/hapus data penting. Hanya NAMA kolom yang berubah, tanpa nilai lama/baru.
 */
class AuditableObserver
{
    /** Kolom teknis yang tidak perlu dicatat sebagai perubahan. */
    private const IGNORED = [
        'updated_at', 'created_at', 'remember_token', 'last_login_at', 'fcm_token',
        'app_authentication_secret', 'app_authentication_recovery_codes',
        'nik_hash', 'npwp_hash', 'phone_hash', 'bank_account_no_hash',
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    public function created(Model $model): void
    {
        $this->audit->record($this->event($model, 'created'), $model);
    }

    public function updated(Model $model): void
    {
        $fields = array_values(array_diff(array_keys($model->getChanges()), self::IGNORED));
        if ($fields === []) {
            return;
        }

        sort($fields);
        $this->audit->record($this->event($model, 'updated'), $model, ['fields' => $fields]);
    }

    public function deleted(Model $model): void
    {
        $this->audit->record($this->event($model, 'deleted'), $model);
    }

    public function restored(Model $model): void
    {
        $this->audit->record($this->event($model, 'restored'), $model);
    }

    private function event(Model $model, string $action): string
    {
        return Str::snake(class_basename($model)).'.'.$action;
    }
}
