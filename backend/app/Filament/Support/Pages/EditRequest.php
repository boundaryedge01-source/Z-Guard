<?php

namespace App\Filament\Support\Pages;

use App\Filament\Support\DomainValidation;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Ubah pengajuan selama belum ada approver yang menyetujui (dicek oleh RequestPolicy::update).
 */
abstract class EditRequest extends EditRecord
{
    /**
     * @param  array<string, mixed>  $data
     */
    abstract protected function change(Model $record, array $data, ?string $attachment): Model;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DomainValidation::run(fn (): Model => $this->change($record, $data, $data['attachment_path'] ?? null));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
