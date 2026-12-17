<?php

namespace App\Domain\Assets;

use App\Domain\Audit\AuditLogger;
use App\Domain\Ledger\JournalEntry;
use App\Domain\Ledger\LedgerException;
use App\Domain\Ledger\LedgerService;
use App\Enums\AssetStatus;
use App\Enums\DisposalType;
use App\Models\Account;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetCategory;
use App\Models\CostCenter;
use App\Models\Employee;
use App\Models\Journal;
use App\Models\User;
use App\Notifications\AssetAssigned;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Daftar aset: pencatatan, penerimaan, serah terima ke pegawai (dikonfirmasi dari aplikasi), pengembalian, dan pelepasan.
 */
class AssetService
{
    public function __construct(
        private LedgerService $ledger,
        private AuditLogger $audit,
    ) {}

    /**
     * Catat aset yang sudah dimiliki. Bila akun sumber dana dipilih, perolehannya dijurnal (Dr aset / Cr sumber dana);
     * aset lama yang sudah masuk saldo awal cukup dicatat tanpa jurnal.
     *
     * @param  array{name: string, asset_category_id: int, acquired_on: CarbonInterface|string, cost: int, residual?: ?int, serial_no?: ?string, cost_center_id?: ?int, branch_id?: ?int, area_id?: ?int, notes?: ?string}  $data
     *
     * @throws LedgerException
     */
    public function register(array $data, ?Account $fundedFrom, User $actor): Asset
    {
        return DB::transaction(function () use ($data, $fundedFrom, $actor): Asset {
            $acquired = CarbonImmutable::parse($data['acquired_on']);
            $asset = Asset::query()->create([
                ...$data,
                'code' => Asset::nextCode($acquired->year),
                'residual' => (int) ($data['residual'] ?? 0),
                'status' => AssetStatus::Active,
            ]);

            if ($fundedFrom !== null) {
                $category = AssetCategory::query()->findOrFail($asset->asset_category_id);
                $journal = $this->ledger->post(
                    JournalEntry::make($acquired, 'Perolehan aset '.$asset->code.' '.$asset->name)
                        ->source(Journal::SOURCE_ASSET, $asset->id)
                        ->debit($category->asset_account_id, (int) $asset->cost, $asset->cost_center_id)
                        ->credit($fundedFrom, (int) $asset->cost),
                    $actor,
                );
                $asset->update(['journal_id' => $journal->id]);
            }

            return $asset;
        });
    }

    /**
     * Barang hasil CAPEX sudah diterima: aset aktif dan mulai disusutkan bulan ini.
     *
     * @throws LedgerException
     */
    public function receive(Asset $asset, CarbonInterface $date, User $actor): void
    {
        if ($asset->status !== AssetStatus::PendingReceipt) {
            throw new LedgerException('Aset ini sudah diterima.');
        }
        if ($asset->expenditure_id !== null && $asset->expenditure?->journal_id === null) {
            throw new LedgerException('Catat realisasi pengajuan pengeluarannya terlebih dulu agar nilai aset sesuai bukti bayar.');
        }

        $asset->update(['status' => AssetStatus::Active, 'acquired_on' => $date]);
        $this->audit->record('asset.received', $asset, ['code' => $asset->code], $actor);
    }

    /**
     * Serahkan aset ke pegawai; pegawai mengonfirmasi dari aplikasi.
     *
     * @throws LedgerException
     */
    public function assign(Asset $asset, Employee $employee, ?string $note, User $actor): AssetAssignment
    {
        if ($asset->status !== AssetStatus::Active) {
            throw new LedgerException('Hanya aset berstatus Tersedia yang bisa diserahkan. Status sekarang: '.$asset->status->label().'.');
        }
        if (! $employee->is_active) {
            throw new LedgerException('Pegawai tidak aktif.');
        }

        $assignment = DB::transaction(function () use ($asset, $employee, $note, $actor): AssetAssignment {
            $assignment = $asset->assignments()->create([
                'employee_id' => $employee->id,
                'assigned_at' => now(),
                'assigned_by' => $actor->id,
                'note' => $note,
            ]);
            $asset->update(['status' => AssetStatus::Assigned, 'holder_employee_id' => $employee->id]);

            return $assignment;
        });

        $this->audit->record('asset.assigned', $asset, ['code' => $asset->code, 'employee_id' => $employee->id], $actor);

        $user = $employee->user;
        if ($user !== null && $user->is_active) {
            $user->notify(new AssetAssigned($assignment->setRelation('asset', $asset)));
        }

        return $assignment;
    }

    /**
     * Pegawai mengonfirmasi sudah menerima aset (dari aplikasi).
     *
     * @throws LedgerException
     */
    public function confirm(AssetAssignment $assignment, User $user, ?string $device): void
    {
        if ($user->employee_id === null || $assignment->employee_id !== $user->employee_id) {
            throw new LedgerException('Serah terima ini bukan untuk Anda.');
        }
        if ($assignment->returned_at !== null) {
            throw new LedgerException('Aset ini sudah dikembalikan.');
        }
        if ($assignment->confirmed_at !== null) {
            return;
        }

        $assignment->update(['confirmed_at' => now(), 'confirm_device' => $device !== null ? mb_substr($device, 0, 250) : null]);
        $this->audit->record('asset.confirmed', $assignment->asset, ['code' => $assignment->asset->code], $user);
    }

    /**
     * Aset dikembalikan pegawai, tersedia lagi atau ditandai rusak.
     *
     * @throws LedgerException
     */
    public function returnAsset(Asset $asset, bool $broken, ?string $note, User $actor): void
    {
        $assignment = $asset->activeAssignment;
        if ($asset->status !== AssetStatus::Assigned || $assignment === null) {
            throw new LedgerException('Aset ini tidak sedang dipegang pegawai.');
        }

        DB::transaction(function () use ($asset, $assignment, $broken, $note): void {
            $assignment->update(['returned_at' => now(), 'note' => trim(($assignment->note ?? '')."\n".($note ?? '')) ?: null]);
            $asset->update(['status' => $broken ? AssetStatus::Broken : AssetStatus::Active, 'holder_employee_id' => null]);
        });

        $this->audit->record('asset.returned', $asset, ['code' => $asset->code, 'broken' => $broken], $actor);
    }

    /**
     * Lepas aset (dijual, dihapus, hilang). Jurnal: Dr akumulasi + Dr kas (hasil jual) / Cr aset; selisih ke laba/rugi pelepasan.
     *
     * @throws LedgerException
     */
    public function dispose(Asset $asset, CarbonInterface $date, DisposalType $type, int $proceeds, ?Account $receivedIn, ?string $note, User $actor): Journal
    {
        if (in_array($asset->status, [AssetStatus::Disposed, AssetStatus::PendingReceipt], true)) {
            throw new LedgerException('Aset ini tidak bisa dilepas (status: '.$asset->status->label().').');
        }
        if ($proceeds > 0 && $receivedIn === null) {
            throw new LedgerException('Pilih akun kas/bank penerima hasil penjualan.');
        }

        $asset->load(['category', 'depreciations', 'activeAssignment']);
        $accumulated = $asset->accumulatedDepreciation();
        $bookValue = (int) $asset->cost - $accumulated;
        $costCenter = $asset->cost_center_id ?? CostCenter::general()->id;

        return DB::transaction(function () use ($asset, $date, $type, $proceeds, $receivedIn, $note, $actor, $accumulated, $bookValue, $costCenter): Journal {
            $entry = JournalEntry::make($date, sprintf('Pelepasan aset %s %s (%s)', $asset->code, $asset->name, mb_strtolower($type->label())))
                ->source(Journal::SOURCE_DISPOSAL, $asset->id)
                ->debit($asset->category->accumulated_account_id, $accumulated)
                ->credit($asset->category->asset_account_id, (int) $asset->cost, $asset->cost_center_id);
            if ($proceeds > 0) {
                $entry->debit($receivedIn, $proceeds);
            }
            // Rugi (nilai buku > hasil) didebit; laba dikredit (JournalEntry memindah nilai negatif ke sisi lawan).
            $entry->debit(Account::system(Account::DISPOSAL_GAIN_LOSS), $bookValue - $proceeds, $costCenter);

            $journal = $this->ledger->post($entry, $actor);

            $asset->disposal()->create([
                'date' => $date,
                'type' => $type,
                'proceeds' => $proceeds,
                'book_value' => $bookValue,
                'note' => $note,
                'journal_id' => $journal->id,
                'created_by' => $actor->id,
            ]);
            $asset->activeAssignment?->update(['returned_at' => now()]);
            $asset->update(['status' => AssetStatus::Disposed, 'holder_employee_id' => null]);
            $this->audit->record('asset.disposed', $asset, ['code' => $asset->code, 'type' => $type->value, 'journal' => $journal->number], $actor);

            return $journal;
        });
    }
}
