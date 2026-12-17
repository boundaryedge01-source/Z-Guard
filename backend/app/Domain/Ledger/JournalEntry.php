<?php

namespace App\Domain\Ledger;

use App\Models\Account;
use App\Models\CostCenter;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Rancangan jurnal sebelum diposting. Baris dengan akun, pusat biaya, sisi, dan memo yang sama digabung;
 * baris bernilai nol dibuang, nilai negatif dipindah ke sisi lawannya.
 */
final class JournalEntry
{
    /** @var array<string, array{account_id: int, cost_center_id: ?int, debit: int, credit: int, memo: ?string}> */
    private array $lines = [];

    private ?string $sourceType = null;

    private ?int $sourceId = null;

    private ?string $sourceKey = null;

    public readonly CarbonImmutable $date;

    public function __construct(CarbonInterface $date, public readonly string $description)
    {
        $this->date = CarbonImmutable::parse($date)->startOfDay();
    }

    public static function make(CarbonInterface $date, string $description): self
    {
        return new self($date, $description);
    }

    /**
     * Sumber jurnal. Kunci sumber mencegah satu transaksi dijurnal dua kali.
     */
    public function source(string $type, ?int $id = null, ?string $key = null): self
    {
        $this->sourceType = $type;
        $this->sourceId = $id;
        $this->sourceKey = $key ?? ($id !== null ? $type.':'.$id : null);

        return $this;
    }

    public function debit(Account|int $account, int $amount, CostCenter|int|null $costCenter = null, ?string $memo = null): self
    {
        return $this->add($account, $amount, $costCenter, $memo, 'debit');
    }

    public function credit(Account|int $account, int $amount, CostCenter|int|null $costCenter = null, ?string $memo = null): self
    {
        return $this->add($account, $amount, $costCenter, $memo, 'credit');
    }

    private function add(Account|int $account, int $amount, CostCenter|int|null $costCenter, ?string $memo, string $side): self
    {
        if ($amount === 0) {
            return $this;
        }
        if ($amount < 0) {
            $side = $side === 'debit' ? 'credit' : 'debit';
            $amount = -$amount;
        }

        $accountId = $account instanceof Account ? $account->id : $account;
        $costCenterId = $costCenter instanceof CostCenter ? $costCenter->id : $costCenter;
        $key = implode('|', [$side, $accountId, $costCenterId ?? '-', $memo ?? '']);

        $this->lines[$key] ??= ['account_id' => $accountId, 'cost_center_id' => $costCenterId, 'debit' => 0, 'credit' => 0, 'memo' => $memo];
        $this->lines[$key][$side] += $amount;

        return $this;
    }

    /**
     * @return list<array{account_id: int, cost_center_id: ?int, debit: int, credit: int, memo: ?string}>
     */
    public function lines(): array
    {
        $lines = array_values($this->lines);
        // Debit lebih dulu, lalu kredit, agar mudah dibaca.
        usort($lines, fn (array $a, array $b): int => ($b['debit'] > 0) <=> ($a['debit'] > 0));

        return $lines;
    }

    public function totalDebit(): int
    {
        return array_sum(array_column($this->lines, 'debit'));
    }

    public function totalCredit(): int
    {
        return array_sum(array_column($this->lines, 'credit'));
    }

    public function sourceType(): ?string
    {
        return $this->sourceType;
    }

    public function sourceId(): ?int
    {
        return $this->sourceId;
    }

    public function sourceKey(): ?string
    {
        return $this->sourceKey;
    }
}
