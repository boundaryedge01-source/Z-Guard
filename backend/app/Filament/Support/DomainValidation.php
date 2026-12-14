<?php

namespace App\Filament\Support;

use App\Domain\Approvals\ApprovalException;
use Closure;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Validation\ValidationException;

/**
 * Menjalankan aksi domain dari form Filament: error validasi diarahkan ke field form (prefix data.)
 * dan penolakan approval ditampilkan sebagai notifikasi.
 */
class DomainValidation
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     *
     * @throws ValidationException|Halt
     */
    public static function run(Closure $callback, string $statePath = 'data'): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            $messages = [];
            foreach ($exception->errors() as $field => $fieldMessages) {
                $messages["{$statePath}.{$field}"] = $fieldMessages;
            }

            Notification::make()->title('Pengajuan tidak valid')->body(collect($messages)->flatten()->first())->danger()->send();

            throw ValidationException::withMessages($messages);
        } catch (ApprovalException $exception) {
            Notification::make()->title('Tidak bisa diproses')->body($exception->getMessage())->danger()->send();

            throw new Halt;
        }
    }
}
