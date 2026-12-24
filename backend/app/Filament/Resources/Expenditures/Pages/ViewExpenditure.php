<?php

namespace App\Filament\Resources\Expenditures\Pages;

use App\Domain\Assets\ExpenditureService;
use App\Domain\Requests\RequestAttachmentService;
use App\Enums\AccountType;
use App\Enums\PaymentMethod;
use App\Enums\RequestStatus;
use App\Filament\Resources\Expenditures\ExpenditureResource;
use App\Filament\Resources\FiscalPeriods\FiscalPeriodResource;
use App\Filament\Support\EncryptedFileUpload;
use App\Filament\Support\Pages\ViewRequest;
use App\Models\Account;
use App\Models\Expenditure;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * @property Expenditure $record
 */
class ViewExpenditure extends ViewRequest
{
    protected static string $resource = ExpenditureResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('realize')
                ->label('Catat realisasi')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('success')
                ->visible(fn (): bool => $this->record->status === RequestStatus::Approved
                    && ! $this->record->isRealized()
                    && FiscalPeriodResource::user()->can('finance.manage'))
                ->modalDescription('Nominal sesuai bukti bayar. Jurnal dibuat otomatis: beban (OPEX) atau aset (CAPEX) melawan kas/bank atau utang usaha.')
                ->fillForm(fn (): array => [
                    'actual_amount' => (int) $this->record->amount,
                    'date' => now()->toDateString(),
                    'payment_method' => PaymentMethod::Paid->value,
                    'paid_from_account_id' => Account::query()->where('system_key', Account::BANK)->value('id'),
                ])
                ->schema([
                    TextInput::make('actual_amount')->label('Nominal realisasi')->integer()->minValue(1)->prefix('Rp')->required(),
                    DatePicker::make('date')->label('Tanggal bayar/terima')->required()->native(false),
                    Radio::make('payment_method')->label('Pembayaran')->options(PaymentMethod::options())->required()->live(),
                    Select::make('paid_from_account_id')
                        ->label('Dibayar dari')
                        ->options(fn (): array => Account::postableOptions(AccountType::Asset))
                        ->searchable()
                        ->visible(fn (Get $get): bool => $get('payment_method') === PaymentMethod::Paid->value)
                        ->required(fn (Get $get): bool => $get('payment_method') === PaymentMethod::Paid->value),
                    EncryptedFileUpload::apply(FileUpload::make('receipt_path'))
                        ->label('Bukti bayar / nota')
                        ->disk(RequestAttachmentService::DISK)
                        ->directory('expenditures/receipts/'.now()->format('Y/m'))
                        ->visibility('private')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'application/pdf'])
                        ->maxSize(config('zguard.max_upload_kb'))
                        ->previewable(false),
                ])
                ->action(function (array $data, Action $action): void {
                    $method = PaymentMethod::from($data['payment_method']);
                    FiscalPeriodResource::attempt($action, fn () => app(ExpenditureService::class)->realize(
                        $this->record,
                        (int) $data['actual_amount'],
                        $method,
                        $method === PaymentMethod::Paid ? Account::query()->find($data['paid_from_account_id']) : null,
                        CarbonImmutable::parse($data['date']),
                        FiscalPeriodResource::user(),
                        $data['receipt_path'] ?? null,
                    ), 'Realisasi dicatat dan dijurnal');
                    $this->record->refresh();
                }),
            ...parent::getHeaderActions(),
        ];
    }
}
