<?php

namespace App\Filament\Resources\Assets\Pages;

use App\Domain\Assets\AssetService;
use App\Enums\AccountType;
use App\Enums\AssetStatus;
use App\Enums\DisposalType;
use App\Filament\Resources\Assets\AssetResource;
use App\Filament\Resources\FiscalPeriods\FiscalPeriodResource;
use App\Models\Account;
use App\Models\Asset;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * @property Asset $record
 */
class ViewAsset extends ViewRecord
{
    protected static string $resource = AssetResource::class;

    protected function getHeaderActions(): array
    {
        $can = fn (string $ability): bool => FiscalPeriodResource::user()->can($ability, $this->record);
        $user = fn (): User => FiscalPeriodResource::user();

        return [
            Action::make('receive')
                ->label('Tandai diterima')
                ->icon(Heroicon::OutlinedInboxArrowDown)
                ->color('success')
                ->visible(fn (): bool => $this->record->status === AssetStatus::PendingReceipt && $can('update'))
                ->modalDescription('Aset aktif dan mulai disusutkan pada bulan diterima.')
                ->schema([DatePicker::make('date')->label('Tanggal diterima')->default(now())->required()->native(false)])
                ->action(fn (array $data, Action $action) => $this->run($action, fn () => app(AssetService::class)->receive($this->record, CarbonImmutable::parse($data['date']), $user()), 'Aset diterima')),
            Action::make('assign')
                ->label('Serahkan ke pegawai')
                ->icon(Heroicon::OutlinedUserPlus)
                ->visible(fn (): bool => $this->record->status === AssetStatus::Active && $can('update'))
                ->modalDescription('Pegawai mendapat notifikasi dan mengonfirmasi penerimaan dari aplikasi (menu Aset Saya).')
                ->schema([
                    Select::make('employee_id')
                        ->label('Pegawai')
                        ->options(fn (): array => Employee::query()->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn (Employee $employee): array => [$employee->id => $employee->nip.' - '.$employee->name])->all())
                        ->searchable()
                        ->required(),
                    Textarea::make('note')->label('Catatan')->rows(2)->maxLength(500),
                ])
                ->action(fn (array $data, Action $action) => $this->run($action, fn () => app(AssetService::class)->assign($this->record, Employee::query()->findOrFail($data['employee_id']), $data['note'] ?? null, $user()), 'Aset diserahkan')),
            Action::make('return')
                ->label('Terima kembali')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->visible(fn (): bool => $this->record->status === AssetStatus::Assigned && $can('update'))
                ->schema([
                    Toggle::make('broken')->label('Kondisi rusak'),
                    Textarea::make('note')->label('Catatan')->rows(2)->maxLength(500),
                ])
                ->action(fn (array $data, Action $action) => $this->run($action, fn () => app(AssetService::class)->returnAsset($this->record, (bool) ($data['broken'] ?? false), $data['note'] ?? null, $user()), 'Aset dikembalikan')),
            Action::make('label')
                ->label('Label QR')
                ->icon(Heroicon::OutlinedQrCode)
                ->color('gray')
                ->url(fn (): string => route('assets.labels', ['ids' => $this->record->id]), shouldOpenInNewTab: true),
            ActionGroup::make([
                EditAction::make(),
                Action::make('dispose')
                    ->label('Lepas aset (jual/hapus)')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn (): bool => ! in_array($this->record->status, [AssetStatus::Disposed, AssetStatus::PendingReceipt], true)
                        && $user()->can('finance.manage'))
                    ->modalDescription('Dijurnal otomatis: akumulasi penyusutan dan harga perolehan dihapus dari buku, selisih dengan hasil penjualan menjadi laba/rugi pelepasan.')
                    ->schema([
                        DatePicker::make('date')->label('Tanggal')->default(now())->required()->native(false),
                        Select::make('type')->label('Jenis')->options(DisposalType::options())->required()->live(),
                        TextInput::make('proceeds')->label('Hasil penjualan')->integer()->minValue(0)->default(0)->prefix('Rp')
                            ->visible(fn (Get $get): bool => $get('type') === DisposalType::Sold->value),
                        Select::make('received_in')->label('Diterima di')->options(fn (): array => Account::postableOptions(AccountType::Asset))
                            ->visible(fn (Get $get): bool => $get('type') === DisposalType::Sold->value),
                        Textarea::make('note')->label('Catatan')->rows(2)->maxLength(500),
                    ])
                    ->action(fn (array $data, Action $action) => $this->run($action, fn () => app(AssetService::class)->dispose(
                        $this->record,
                        CarbonImmutable::parse($data['date']),
                        DisposalType::from($data['type']),
                        (int) ($data['proceeds'] ?? 0),
                        filled($data['received_in'] ?? null) ? Account::query()->find($data['received_in']) : null,
                        $data['note'] ?? null,
                        $user(),
                    ), 'Aset dilepas dan dijurnal')),
            ]),
        ];
    }

    private function run(Action $action, \Closure $callback, string $success): void
    {
        FiscalPeriodResource::attempt($action, $callback, $success);
        $this->record->refresh();
    }
}
