<?php

namespace App\Filament\Support;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\ApprovalException;
use App\Domain\Approvals\ApprovalService;
use App\Domain\Ledger\LedgerException;
use App\Models\ApprovalStep;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Aksi pengajuan yang dipakai di tabel, halaman detail, dan inbox approval.
 * Record bisa berupa pengajuan itu sendiri atau langkah approval (inbox).
 */
class RequestActions
{
    public static function approve(): Action
    {
        return Action::make('approve')
            ->label('Setujui')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (Model $record): bool => self::canAct($record))
            ->modalHeading(fn (Model $record): string => 'Setujui '.mb_strtolower(self::request($record)->requestType()->label()))
            ->modalDescription(fn (Model $record): string => (self::request($record)->employee?->name ?? self::request($record)->submitter?->name ?? 'Admin').': '.self::request($record)->summary())
            ->modalSubmitActionLabel('Setujui')
            ->schema([
                Textarea::make('note')
                    ->label('Catatan (opsional)')
                    ->rows(2)
                    ->maxLength(1000),
            ])
            ->action(function (Model $record, array $data, Action $action): void {
                $approvals = app(ApprovalService::class);
                self::run($action, fn () => $approvals->approve(self::request($record), self::user(), $data['note'] ?? null));

                Notification::make()->title(rtrim($approvals->approvalMessage(self::request($record)), '.'))->success()->send();
            });
    }

    public static function reject(): Action
    {
        return Action::make('reject')
            ->label('Tolak')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Model $record): bool => self::canAct($record))
            ->modalHeading(fn (Model $record): string => 'Tolak '.mb_strtolower(self::request($record)->requestType()->label()))
            ->modalDescription(fn (Model $record): string => (self::request($record)->employee?->name ?? self::request($record)->submitter?->name ?? 'Admin').': '.self::request($record)->summary())
            ->modalSubmitActionLabel('Tolak')
            ->schema([
                Textarea::make('note')
                    ->label('Alasan penolakan')
                    ->required()
                    ->rows(3)
                    ->maxLength(1000),
            ])
            ->action(function (Model $record, array $data, Action $action): void {
                self::run($action, fn () => app(ApprovalService::class)->reject(self::request($record), self::user(), $data['note']));

                Notification::make()->title('Pengajuan ditolak')->success()->send();
            });
    }

    /**
     * Batalkan atas nama pegawai (hanya selama belum ada yang menyetujui).
     */
    public static function cancel(): Action
    {
        return Action::make('cancel')
            ->label('Batalkan')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription('Pengajuan dibatalkan dan tidak diproses lagi.')
            ->visible(fn (Model $record): bool => self::user()->can('update', $record))
            ->action(function (Model $record, Action $action): void {
                self::run($action, fn () => app(ApprovalService::class)->cancel($record));

                Notification::make()->title('Pengajuan dibatalkan')->success()->send();
            });
    }

    public static function print(): Action
    {
        return Action::make('print')
            ->label('Cetak')
            ->icon(Heroicon::OutlinedPrinter)
            ->color('gray')
            ->url(fn (Model $record): string => route('requests.print', [self::request($record)->requestType()->value, self::request($record)->getKey()]), shouldOpenInNewTab: true);
    }

    public static function attachment(): Action
    {
        return Action::make('attachment')
            ->label('Lampiran')
            ->icon(Heroicon::OutlinedPaperClip)
            ->color('gray')
            ->visible(fn (Model $record): bool => filled(self::request($record)->attachment_path))
            ->url(fn (Model $record): string => route('requests.attachment', [self::request($record)->requestType()->value, self::request($record)->getKey()]), shouldOpenInNewTab: true);
    }

    /**
     * Setujui banyak pengajuan sekaligus dari inbox; yang gagal dilaporkan tanpa menghentikan yang lain.
     */
    public static function bulkApprove(): BulkAction
    {
        return BulkAction::make('bulkApprove')
            ->label('Setujui terpilih')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription('Semua pengajuan terpilih disetujui pada tahap Anda dan diteruskan ke tahap berikutnya.')
            ->action(function (Collection $records): void {
                $approved = 0;
                $failed = 0;

                foreach ($records as $record) {
                    try {
                        app(ApprovalService::class)->approve(self::request($record), self::user());
                        $approved++;
                    } catch (ApprovalException) {
                        $failed++;
                    }
                }

                Notification::make()
                    ->title("{$approved} pengajuan disetujui")
                    ->body($failed > 0 ? "{$failed} pengajuan dilewati karena sudah diproses atau bukan giliran Anda." : null)
                    ->success()
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    /**
     * @return Model&Approvable
     */
    public static function request(Model $record): Model
    {
        /** @var Model&Approvable */
        return $record instanceof ApprovalStep ? $record->approvable : $record;
    }

    private static function canAct(Model $record): bool
    {
        return app(ApprovalService::class)->canAct(self::request($record), self::user());
    }

    private static function user(): User
    {
        /** @var User */
        return auth()->user();
    }

    private static function run(Action $action, Closure $callback): void
    {
        try {
            $callback();
        } catch (ApprovalException|LedgerException $exception) {
            Notification::make()->title('Tidak bisa diproses')->body($exception->getMessage())->danger()->send();
            $action->halt();
        }
    }
}
