<?php

namespace App\Filament\Resources\Assets\Pages;

use App\Domain\Assets\AssetService;
use App\Domain\Ledger\LedgerException;
use App\Filament\Resources\Assets\AssetResource;
use App\Models\Account;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateAsset extends CreateRecord
{
    protected static string $resource = AssetResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();
        $fundedFrom = filled($data['funded_from'] ?? null) ? Account::query()->find($data['funded_from']) : null;
        unset($data['funded_from']);

        try {
            return app(AssetService::class)->register($data, $fundedFrom, $user);
        } catch (LedgerException $exception) {
            Notification::make()->title('Aset belum bisa dicatat')->body($exception->getMessage())->danger()->send();

            throw new Halt;
        }
    }

    protected function getRedirectUrl(): string
    {
        return AssetResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
