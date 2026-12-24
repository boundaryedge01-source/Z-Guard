<?php

namespace App\Filament\Support;

use App\Domain\Requests\RequestAttachmentService;
use App\Enums\RequestType;
use App\Models\User;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Illuminate\Database\Eloquent\Builder;

/**
 * Field form yang sama untuk semua jenis pengajuan yang dibuat HR atas nama pegawai.
 */
class RequestForm
{
    /**
     * Pegawai aktif; supervisor hanya bisa memilih anggota timnya. Tidak bisa diganti setelah dibuat.
     */
    public static function employee(): Select
    {
        return Select::make('employee_id')
            ->label('Pegawai')
            ->relationship('employee', 'name', function (Builder $query): Builder {
                /** @var User|null $user */
                $user = auth()->user();

                return $query
                    ->where('is_active', true)
                    ->when($user?->isScopedToTeam(), fn (Builder $query) => $query->where('supervisor_id', $user->employee_id ?? 0));
            })
            ->getOptionLabelFromRecordUsing(fn ($record): string => "{$record->nip} - {$record->name}")
            ->searchable(['name', 'nip'])
            ->preload()
            ->required()
            ->live()
            ->disabledOn('edit');
    }

    public static function reason(string $label = 'Alasan'): Textarea
    {
        return Textarea::make('reason')
            ->label($label)
            ->required()
            ->rows(3)
            ->maxLength(1000)
            ->columnSpanFull();
    }

    /**
     * Lampiran di disk privat tenant, foto atau PDF maksimal zguard.max_upload_kb (sama dengan aturan API).
     * Teks "maksimal 5 MB" di helperText disesuaikan dengan batas yang berlaku.
     */
    public static function attachment(RequestType $type, string $helperText = 'Foto atau PDF, maksimal 5 MB.'): FileUpload
    {
        return EncryptedFileUpload::apply(FileUpload::make('attachment_path'))
            ->label('Lampiran')
            ->disk(RequestAttachmentService::DISK)
            ->directory(fn (): string => "requests/{$type->value}/".now()->format('Y/m'))
            ->visibility('private')
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'application/pdf'])
            ->maxSize(config('zguard.max_upload_kb'))
            ->previewable(false)
            ->helperText(str_replace('maksimal 5 MB', 'maksimal '.self::maxUploadLabel(), $helperText))
            ->columnSpanFull();
    }

    public static function maxUploadLabel(): string
    {
        $kb = (int) config('zguard.max_upload_kb');

        return $kb % 1024 === 0 ? intdiv($kb, 1024).' MB' : $kb.' KB';
    }
}
