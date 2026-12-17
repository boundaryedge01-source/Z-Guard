<?php

namespace App\Filament\Resources\PayrollPeriods\Pages;

use App\Domain\Approvals\ApprovalException;
use App\Domain\Approvals\ApprovalService;
use App\Domain\Audit\AuditedExport;
use App\Domain\Audit\AuditLogger;
use App\Domain\Ledger\LedgerException;
use App\Domain\Ledger\Postings\PayrollPosting;
use App\Domain\Payroll\PayrollException;
use App\Domain\Payroll\PayrollRunner;
use App\Domain\Payroll\PayrollService;
use App\Domain\Payroll\PayslipPdf;
use App\Enums\PayrollPeriodStatus;
use App\Exports\PayrollPeriodExport;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\PayrollPeriods\PayrollPeriodResource;
use App\Jobs\CalculatePayrollPeriod;
use App\Models\ApprovalStep;
use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\User;
use App\Support\Money;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman kerja satu periode gaji: hitung, ajukan, setujui, rilis, kunci, dan laporan.
 *
 * @property PayrollPeriod $record
 */
class ViewPayrollPeriod extends ViewRecord
{
    protected static string $resource = PayrollPeriodResource::class;

    /**
     * Di atas jumlah ini perhitungan dijalankan di antrean agar halaman tidak menunggu lama.
     */
    private const SYNC_LIMIT = 300;

    /**
     * @var array<string, int>|null
     */
    private ?array $totalsCache = null;

    public function getTitle(): string
    {
        return 'Gaji '.$this->record->label();
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(4)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('status')->label('Status')->badge(),
                    TextEntry::make('employee_count')->label('Jumlah slip'),
                    TextEntry::make('calculated_at')
                        ->label('Terakhir dihitung')
                        ->dateTime('d M Y H:i')
                        ->placeholder('Belum dihitung')
                        ->suffix(fn (PayrollPeriod $record): string => $record->calculator ? ' oleh '.$record->calculator->name : ''),
                    TextEntry::make('released_at')->label('Dirilis ke pegawai')->dateTime('d M Y H:i')->placeholder('-'),
                    TextEntry::make('journal')
                        ->label('Jurnal gaji')
                        ->visible(fn (): bool => in_array($this->record->status, [PayrollPeriodStatus::Released, PayrollPeriodStatus::Locked], true))
                        ->state(fn (): string => PayrollPosting::journalFor(PayrollPosting::key($this->record))?->number ?? 'Belum diposting')
                        ->url(fn (): ?string => ($journal = PayrollPosting::journalFor(PayrollPosting::key($this->record))) && JournalResource::canView($journal)
                            ? JournalResource::getUrl('view', ['record' => $journal])
                            : null),
                ]),
            Section::make('Total periode')
                ->columns(5)
                ->columnSpanFull()
                ->visible(fn (PayrollPeriod $record): bool => $record->employee_count > 0)
                ->schema([
                    TextEntry::make('total_gross')->label('Total pendapatan')->state(fn (): string => Money::format($this->totals()['gross'])),
                    TextEntry::make('total_deductions')->label('Total potongan')->state(fn (): string => Money::format($this->totals()['deductions'])),
                    TextEntry::make('total_net')->label('Total dibayar')->weight('bold')->state(fn (): string => Money::format($this->totals()['net'])),
                    TextEntry::make('total_pph21')->label('PPh 21')->state(fn (): string => Money::format($this->totals()['pph21'])),
                    TextEntry::make('total_bpjs_company')->label('BPJS ditanggung perusahaan')->state(fn (): string => Money::format($this->totals()['bpjs_company'])),
                ]),
            Section::make('Persetujuan')
                ->columnSpanFull()
                ->visible(fn (PayrollPeriod $record): bool => $record->latestRun !== null)
                ->schema([
                    TextEntry::make('latestRun.status')->label('Pengajuan terakhir')->badge()
                        ->suffix(fn (PayrollPeriod $record): string => $record->latestRun?->submitter ? ' — diajukan '.$record->latestRun->submitter->name : ''),
                    TextEntry::make('latestRun.reason')->label('Catatan pengaju')->placeholder('-'),
                    RepeatableEntry::make('latestRun.approvalSteps')
                        ->hiddenLabel()
                        ->columns(5)
                        ->schema([
                            TextEntry::make('label')->label('Tahap')
                                ->formatStateUsing(fn (string $state, ApprovalStep $record): string => "{$record->sequence}. {$state}"),
                            TextEntry::make('status')->label('Status')->badge(),
                            TextEntry::make('actor.name')->label('Oleh')->placeholder('-'),
                            TextEntry::make('acted_at')->label('Waktu')->dateTime('d M Y H:i')->placeholder('-'),
                            TextEntry::make('note')->label('Catatan')->placeholder('-'),
                        ]),
                ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->calculateAction(),
            $this->submitAction(),
            $this->approveAction(),
            $this->rejectAction(),
            Action::make('release')
                ->label('Rilis slip')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('success')
                ->visible(fn (): bool => $this->canManage() && $this->record->status === PayrollPeriodStatus::Approved)
                ->requiresConfirmation()
                ->modalDescription('Slip gaji tampil di aplikasi pegawai dan pegawai menerima notifikasi. Cicilan kasbon ditandai terpotong.')
                ->action(function (Action $action): void {
                    $warning = null;
                    $this->attempt($action, function () use (&$warning): void {
                        $warning = app(PayrollService::class)->release($this->record, $this->user());
                    }, 'Slip gaji dirilis');
                    if ($warning !== null) {
                        Notification::make()->title('Jurnal gaji belum diposting')->body($warning)->warning()->persistent()->send();
                    }
                }),
            Action::make('post_journal')
                ->label('Posting jurnal gaji')
                ->icon(Heroicon::OutlinedBookOpen)
                ->color('gray')
                ->visible(fn (): bool => ($this->canManage() || $this->user()->can('finance.manage'))
                    && in_array($this->record->status, [PayrollPeriodStatus::Released, PayrollPeriodStatus::Locked], true)
                    && PayrollPosting::journalFor(PayrollPosting::key($this->record)) === null)
                ->requiresConfirmation()
                ->modalDescription('Jurnal beban gaji dibuat dari slip yang sudah dirilis (per pusat biaya), bertanggal akhir periode.')
                ->action(function (Action $action): void {
                    try {
                        app(PayrollPosting::class)->postPayroll($this->record, $this->user());
                    } catch (LedgerException|\RuntimeException $exception) {
                        Notification::make()->title('Jurnal gaji belum bisa diposting')->body($exception->getMessage())->danger()->persistent()->send();
                        $action->halt();

                        return;
                    }
                    Notification::make()->title('Jurnal gaji diposting')->success()->send();
                }),
            Action::make('lock')
                ->label('Kunci periode')
                ->icon(Heroicon::OutlinedLockClosed)
                ->color('gray')
                ->visible(fn (): bool => $this->canManage() && $this->record->status === PayrollPeriodStatus::Released)
                ->requiresConfirmation()
                ->modalDescription('Tutup buku penggajian bulan ini. Periode tidak bisa diubah lagi.')
                ->action(fn (Action $action) => $this->attempt($action, fn () => app(PayrollService::class)->lock($this->record, $this->user()), 'Periode dikunci')),
            ActionGroup::make([
                ...array_map(fn (string $report): Action => Action::make('export_'.$report)
                    ->label(PayrollPeriodExport::REPORTS[$report].' (Excel)')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(fn (): Response => AuditedExport::download(
                        new PayrollPeriodExport($this->record, $report),
                        sprintf('%s-%s.xlsx', str_replace('_', '-', $report === 'recap' ? 'rekap-gaji' : $report), $this->record->code()),
                        'payroll_'.$report,
                        $this->record->payslips()->getQuery(),
                    )), array_keys(PayrollPeriodExport::REPORTS)),
                Action::make('pdf')
                    ->label('Semua slip (PDF)')
                    ->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->action(function (): Response {
                        app(AuditLogger::class)->record('payslip.pdf_bulk', $this->record, ['period' => $this->record->code(), 'employees' => $this->record->employee_count]);

                        return app(PayslipPdf::class)->download($this->record->payslips()->get(), 'slip-gaji-'.$this->record->code().'.pdf');
                    }),
            ])
                ->label('Laporan')
                ->icon(Heroicon::OutlinedDocumentChartBar)
                ->button()
                ->color('gray')
                ->visible(fn (): bool => $this->user()->can('payroll.view') && $this->record->employee_count > 0),
            DeleteAction::make()->label('Hapus periode'),
        ];
    }

    private function calculateAction(): Action
    {
        return Action::make('calculate')
            ->label(fn (): string => $this->record->status === PayrollPeriodStatus::Draft ? 'Hitung gaji' : 'Hitung ulang')
            ->icon(Heroicon::OutlinedCalculator)
            ->visible(fn (): bool => $this->canManage() && $this->record->status->isEditable())
            ->requiresConfirmation()
            ->modalDescription('Gaji dihitung dari komponen gaji, absensi, lembur & izin yang disetujui, kasbon, dan penyesuaian. Hasil hitung sebelumnya diganti.')
            ->action(function (Action $action): void {
                if (Employee::query()->where('is_active', true)->count() > self::SYNC_LIMIT) {
                    CalculatePayrollPeriod::dispatch($this->record->id, $this->user()->id);
                    Notification::make()->title('Perhitungan berjalan di latar belakang')->body('Anda akan menerima notifikasi setelah selesai.')->info()->send();

                    return;
                }

                $this->attempt($action, function (): void {
                    $count = app(PayrollRunner::class)->run($this->record, $this->user());
                    Notification::make()->title("{$count} slip gaji dihitung")->success()->send();
                    // Muat ulang agar tabel slip (relation manager) ikut menampilkan hasil hitung terbaru.
                    $this->redirect(PayrollPeriodResource::getUrl('view', ['record' => $this->record]));
                });
            });
    }

    private function submitAction(): Action
    {
        return Action::make('submit')
            ->label('Ajukan persetujuan')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('warning')
            ->visible(fn (): bool => $this->canManage() && $this->record->status === PayrollPeriodStatus::Calculated)
            ->modalDescription(fn (): string => sprintf(
                '%d slip, total dibayar %s, akan diajukan ke alur persetujuan Penggajian.',
                $this->record->employee_count,
                Money::format($this->totals()['net']),
            ))
            ->schema([
                Textarea::make('note')->label('Catatan untuk approver')->rows(3)->maxLength(1000),
            ])
            ->action(fn (Action $action, array $data) => $this->attempt(
                $action,
                fn () => app(PayrollService::class)->submit($this->record, $this->user(), $data['note'] ?? null),
                'Diajukan untuk persetujuan',
            ));
    }

    private function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Setujui')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (): bool => $this->canActOnRun())
            ->schema([Textarea::make('note')->label('Catatan (opsional)')->rows(2)->maxLength(1000)])
            ->action(fn (Action $action, array $data) => $this->attempt(
                $action,
                fn () => app(ApprovalService::class)->approve($this->pendingRun(), $this->user(), $data['note'] ?? null),
                'Persetujuan tercatat',
            ));
    }

    private function rejectAction(): Action
    {
        return Action::make('reject')
            ->label('Tolak')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (): bool => $this->canActOnRun())
            ->schema([Textarea::make('note')->label('Alasan penolakan')->required()->rows(3)->maxLength(1000)])
            ->action(fn (Action $action, array $data) => $this->attempt(
                $action,
                fn () => app(ApprovalService::class)->reject($this->pendingRun(), $this->user(), $data['note']),
                'Pengajuan gaji ditolak, periode bisa diperbaiki dan diajukan ulang',
            ));
    }

    /**
     * @return array<string, int>
     */
    private function totals(): array
    {
        return $this->totalsCache ??= app(PayrollRunner::class)->totals($this->record);
    }

    private function pendingRun(): PayrollRun
    {
        return $this->record->pendingRun() ?? throw new ApprovalException('already_decided', 'Tidak ada pengajuan gaji yang menunggu.');
    }

    private function canActOnRun(): bool
    {
        $run = $this->record->pendingRun();

        return $run !== null && app(ApprovalService::class)->canAct($run, $this->user());
    }

    private function canManage(): bool
    {
        return $this->user()->is_active && $this->user()->can('payroll.manage');
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }

    private function attempt(Action $action, Closure $callback, ?string $success = null): void
    {
        try {
            $callback();
        } catch (PayrollException|ApprovalException $exception) {
            Notification::make()->title('Tidak bisa diproses')->body($exception->getMessage())->danger()->send();
            $action->halt();

            return;
        }

        $this->record->refresh();
        $this->totalsCache = null;
        if ($success !== null) {
            Notification::make()->title($success)->success()->send();
        }
    }
}
