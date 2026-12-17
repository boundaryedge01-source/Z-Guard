<?php

namespace App\Filament\Resources\Journals\Pages;

use App\Domain\Approvals\ApprovalException;
use App\Domain\Ledger\LedgerException;
use App\Domain\Ledger\LedgerService;
use App\Filament\Resources\Journals\JournalResource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateJournal extends CreateRecord
{
    protected static string $resource = JournalResource::class;

    protected static bool $canCreateAnother = false;

    protected static ?string $title = 'Buat jurnal manual';

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        try {
            return app(LedgerService::class)->submitManual(
                CarbonImmutable::parse($data['date']),
                $data['description'],
                array_values($data['lines'] ?? []),
                $user,
                $data['attachment_path'] ?? null,
            );
        } catch (LedgerException|ApprovalException $exception) {
            Notification::make()->title('Jurnal belum bisa diajukan')->body($exception->getMessage())->danger()->persistent()->send();

            throw new Halt;
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Jurnal diajukan untuk persetujuan';
    }

    protected function getRedirectUrl(): string
    {
        return JournalResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
