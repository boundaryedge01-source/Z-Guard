<?php

namespace App\Filament\Resources\SupplyRequests\Pages;

use App\Domain\Reports\SupplyRequestService;
use App\Filament\Resources\SupplyRequests\SupplyRequestResource;
use App\Filament\Support\Pages\ViewRequest;
use App\Models\SupplyRequest;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

class ViewSupplyRequest extends ViewRequest
{
    protected static string $resource = SupplyRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ship')
                ->label('Tandai dikirim')
                ->icon(Heroicon::OutlinedTruck)
                ->color('success')
                ->visible(function (): bool {
                    /** @var SupplyRequest $record */
                    $record = $this->getRecord();
                    /** @var User $user */
                    $user = auth()->user();

                    return $record->deliveryStatus() === 'to_ship' && app(SupplyRequestService::class)->canShip($user, $record);
                })
                ->modalHeading('Tandai barang sudah dikirim')
                ->modalDescription(fn (): string => $this->getRecord()->summary().'. Petugas diberi tahu lewat aplikasi.')
                ->modalSubmitActionLabel('Tandai dikirim')
                ->schema([
                    TextInput::make('note')->label('Catatan pengiriman (opsional)')->placeholder('Contoh: dibawa kurir kantor sore ini')->maxLength(255),
                ])
                ->action(function (array $data): void {
                    /** @var SupplyRequest $record */
                    $record = $this->getRecord();
                    /** @var User $user */
                    $user = auth()->user();
                    app(SupplyRequestService::class)->markShipped($record, $user, $data['note'] ?? null);
                    Notification::make()->title('Barang ditandai dikirim')->success()->send();
                }),
            ...parent::getHeaderActions(),
        ];
    }
}
