<?php

namespace App\Domain\Assets;

use App\Domain\Approvals\ApprovalException;
use App\Domain\Approvals\ApprovalService;
use App\Domain\Audit\AuditLogger;
use App\Domain\Ledger\JournalEntry;
use App\Domain\Ledger\LedgerException;
use App\Domain\Ledger\LedgerService;
use App\Domain\Requests\RequestAttachmentService;
use App\Enums\AssetStatus;
use App\Enums\ExpenditureKind;
use App\Enums\PaymentMethod;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\Account;
use App\Models\Asset;
use App\Models\Budget;
use App\Models\CostCenter;
use App\Models\Employee;
use App\Models\Expenditure;
use App\Models\ExpenditureCategory;
use App\Models\Journal;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan pengeluaran CAPEX/OPEX: pengajuan (aplikasi/web), sisa anggaran, dan realisasi ke jurnal oleh Keuangan.
 */
class ExpenditureService
{
    /** Batas jumlah unit per baris yang dicatat sebagai aset terpisah. */
    private const MAX_UNITS_PER_ITEM = 50;

    public function __construct(
        private ApprovalService $approvals,
        private RequestAttachmentService $attachments,
        private LedgerService $ledger,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array{expenditure_category_id: int|string, items: list<array{name: string, qty: int|string, price: int|string}>, reason: string, vendor?: ?string, cost_center_id?: int|string|null}  $data
     *
     * @throws ValidationException
     */
    public function create(Employee $employee, array $data, UploadedFile|string|null $attachment, User $submittedBy): Expenditure
    {
        $attributes = $this->validate($employee, $data);

        $expenditure = DB::transaction(fn (): Expenditure => Expenditure::query()->create([
            ...$attributes,
            'employee_id' => $employee->id,
            'attachment_path' => $this->attachments->persist($attachment, null, RequestType::Expenditure),
            'submitted_by' => $submittedBy->id,
        ]));

        $this->approvals->submit($expenditure);

        return $expenditure->refresh();
    }

    /**
     * @param  array{expenditure_category_id: int|string, items: list<array{name: string, qty: int|string, price: int|string}>, reason: string, vendor?: ?string, cost_center_id?: int|string|null}  $data
     *
     * @throws ValidationException|ApprovalException
     */
    public function update(Expenditure $expenditure, array $data, UploadedFile|string|null $attachment): Expenditure
    {
        if (! $expenditure->isEditable()) {
            throw new ApprovalException('not_editable', 'Pengajuan sudah diproses dan tidak bisa diubah.');
        }

        // Nominal/jenis menentukan langkah approval; perubahan besar diajukan ulang sebagai pengajuan baru.
        $attributes = $this->validate($expenditure->employee, $data);
        if ($attributes['kind'] !== $expenditure->kind || $attributes['amount'] !== (int) $expenditure->amount) {
            throw ValidationException::withMessages(['items' => 'Nominal atau jenis pengeluaran berubah. Batalkan pengajuan ini lalu ajukan ulang.']);
        }

        $expenditure->update([
            ...$attributes,
            'attachment_path' => $this->attachments->persist($attachment, $expenditure->attachment_path, RequestType::Expenditure),
        ]);

        return $expenditure->refresh();
    }

    /**
     * Sisa anggaran divisi pegawai untuk tahun & jenis pengeluaran; null bila tidak ada anggaran.
     *
     * @return ?array{budget: int, used: int, remaining: int}
     */
    public function budgetStatus(?int $departmentId, int $year, ExpenditureKind $kind, ?int $exceptId = null): ?array
    {
        $budget = Budget::query()->where('department_id', $departmentId)->where('year', $year)->where('kind', $kind->value)->first();
        if ($budget === null) {
            return null;
        }

        $used = (int) Expenditure::query()
            ->where('kind', $kind->value)
            ->whereIn('status', [RequestStatus::Pending->value, RequestStatus::Approved->value])
            ->whereYear('created_at', $year)
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->whereHas('employee', fn (Builder $employee) => $employee->withTrashed()->where('department_id', $departmentId))
            ->get(['amount', 'actual_amount'])
            ->sum(fn (Expenditure $expenditure): int => (int) ($expenditure->actual_amount ?? $expenditure->amount));

        return ['budget' => (int) $budget->amount, 'used' => $used, 'remaining' => (int) $budget->amount - $used];
    }

    /**
     * Peringatan anggaran untuk pengajuan (tidak memblokir).
     */
    public function budgetWarning(Expenditure $expenditure): ?string
    {
        $status = $this->budgetStatus($expenditure->employee?->department_id, (int) $expenditure->created_at?->year ?: (int) now()->year, $expenditure->kind, $expenditure->id);
        if ($status === null) {
            return null;
        }

        $after = $status['remaining'] - (int) $expenditure->amount;

        return $after < 0
            ? sprintf('Melebihi anggaran divisi sebesar %s (sisa anggaran %s).', Money::format(-$after), Money::format(max(0, $status['remaining'])))
            : sprintf('Sisa anggaran divisi setelah pengajuan ini: %s.', Money::format($after));
    }

    /**
     * Catat realisasi pengeluaran yang sudah disetujui.
     *   OPEX : Dr akun beban kategori / Cr kas-bank atau utang usaha
     *   CAPEX: Dr akun aset kategori / Cr kas-bank atau utang usaha, lalu nilai aset (menunggu diterima) diisi.
     *
     * @throws LedgerException
     */
    public function realize(
        Expenditure $expenditure,
        int $actualAmount,
        PaymentMethod $method,
        ?Account $paidFrom,
        CarbonInterface $date,
        User $actor,
        ?string $receiptPath = null,
    ): Journal {
        if ($expenditure->status !== RequestStatus::Approved) {
            throw new LedgerException('Pengeluaran hanya bisa direalisasikan setelah disetujui.');
        }
        if ($expenditure->isRealized()) {
            throw new LedgerException('Pengeluaran ini sudah direalisasikan.');
        }
        if ($actualAmount <= 0) {
            throw new LedgerException('Nominal realisasi harus lebih dari nol.');
        }
        if ($method === PaymentMethod::Paid && $paidFrom === null) {
            throw new LedgerException('Pilih akun kas/bank sumber pembayaran.');
        }

        $expenditure->loadMissing(['category.assetCategory.assetAccount', 'category.account', 'employee']);
        $costCenter = $expenditure->cost_center_id ?? CostCenter::forEmployee($expenditure->employee)->id;
        $credit = $method === PaymentMethod::Paid ? $paidFrom : Account::system(Account::TRADE_PAYABLE);

        return DB::transaction(function () use ($expenditure, $actualAmount, $method, $paidFrom, $date, $actor, $receiptPath, $costCenter, $credit): Journal {
            $journal = $this->ledger->post(
                JournalEntry::make($date, sprintf('Realisasi %s: %s', $expenditure->kind === ExpenditureKind::Capex ? 'CAPEX' : 'OPEX', $expenditure->category?->name ?? '-').($expenditure->vendor ? ' ('.$expenditure->vendor.')' : ''))
                    ->source(Journal::SOURCE_EXPENDITURE, $expenditure->id)
                    ->debit($expenditure->category->debitAccount(), $actualAmount, $costCenter)
                    ->credit($credit, $actualAmount),
                $actor,
            );

            $expenditure->update([
                'realized_on' => $date,
                'actual_amount' => $actualAmount,
                'payment_method' => $method,
                'paid_from_account_id' => $method === PaymentMethod::Paid ? $paidFrom?->id : null,
                'receipt_path' => $receiptPath,
                'journal_id' => $journal->id,
                'realized_by' => $actor->id,
            ]);

            if ($expenditure->kind === ExpenditureKind::Capex) {
                $this->allocateAssetCost($expenditure, $actualAmount, $journal);
            }

            $this->audit->record('expenditure.realized', $expenditure, ['journal' => $journal->number, 'kind' => $expenditure->kind->value], $actor);

            return $journal;
        });
    }

    /**
     * Pengajuan CAPEX disetujui: buat aset "menunggu diterima" untuk setiap unit barang.
     */
    public function createPendingAssets(Expenditure $expenditure): void
    {
        if ($expenditure->kind !== ExpenditureKind::Capex || $expenditure->assets()->exists()) {
            return;
        }

        $category = $expenditure->category?->asset_category_id;
        if ($category === null) {
            return;
        }

        $year = (int) now()->year;
        foreach ($expenditure->items ?? [] as $item) {
            $qty = max(1, (int) ($item['qty'] ?? 1));
            $units = $qty <= self::MAX_UNITS_PER_ITEM ? $qty : 1;
            for ($unit = 1; $unit <= $units; $unit++) {
                Asset::query()->create([
                    'code' => Asset::nextCode($year),
                    'name' => $units === 1 && $qty > 1 ? sprintf('%s (%d unit)', $item['name'], $qty) : $item['name'],
                    'asset_category_id' => $category,
                    'cost_center_id' => $expenditure->cost_center_id,
                    'cost' => $units === 1 ? $qty * (int) $item['price'] : (int) $item['price'],
                    'residual' => 0,
                    'status' => AssetStatus::PendingReceipt,
                    'expenditure_id' => $expenditure->id,
                ]);
            }
        }
    }

    /**
     * Bagi nilai realisasi ke aset sesuai proporsi nilai pengajuan (selisih pembulatan ke aset terakhir).
     */
    private function allocateAssetCost(Expenditure $expenditure, int $actualAmount, Journal $journal): void
    {
        $assets = $expenditure->assets()->orderBy('id')->get();
        if ($assets->isEmpty()) {
            return;
        }

        $planned = max(1, (int) $assets->sum('cost'));
        $allocated = 0;
        foreach ($assets->values() as $index => $asset) {
            $cost = $index === $assets->count() - 1
                ? $actualAmount - $allocated
                : (int) round($actualAmount * (int) $asset->cost / $planned);
            $allocated += $cost;
            $asset->update(['cost' => $cost, 'journal_id' => $journal->id]);
        }
    }

    /**
     * @param  array{expenditure_category_id: int|string, items: list<array{name: string, qty: int|string, price: int|string}>, reason: string, vendor?: ?string, cost_center_id?: int|string|null}  $data
     * @return array{kind: ExpenditureKind, expenditure_category_id: int, items: list<array{name: string, qty: int, price: int}>, amount: int, reason: string, vendor: ?string, cost_center_id: ?int}
     *
     * @throws ValidationException
     */
    private function validate(?Employee $employee, array $data): array
    {
        $category = ExpenditureCategory::query()->where('is_active', true)->find($data['expenditure_category_id'] ?? null);
        if ($category === null) {
            throw ValidationException::withMessages(['expenditure_category_id' => 'Pilih kategori pengeluaran.']);
        }

        $items = [];
        foreach ($data['items'] ?? [] as $item) {
            $name = trim((string) ($item['name'] ?? ''));
            $qty = (int) ($item['qty'] ?? 0);
            $price = (int) ($item['price'] ?? 0);
            if ($name === '' && $qty === 0 && $price === 0) {
                continue;
            }
            if ($name === '' || $qty < 1 || $price < 1) {
                throw ValidationException::withMessages(['items' => 'Setiap barang wajib punya nama, jumlah, dan harga satuan.']);
            }
            $items[] = ['name' => mb_substr($name, 0, 150), 'qty' => $qty, 'price' => $price];
        }

        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Isi minimal satu barang/jasa.']);
        }

        $costCenter = filled($data['cost_center_id'] ?? null) ? (int) $data['cost_center_id'] : null;

        return [
            'kind' => $category->kind,
            'expenditure_category_id' => $category->id,
            'items' => $items,
            'amount' => Expenditure::totalOf($items),
            'reason' => (string) $data['reason'],
            'vendor' => filled($data['vendor'] ?? null) ? mb_substr((string) $data['vendor'], 0, 150) : null,
            'cost_center_id' => $costCenter ?? CostCenter::forEmployee($employee)->id,
        ];
    }
}
