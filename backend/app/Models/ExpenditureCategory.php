<?php

namespace App\Models;

use App\Enums\ExpenditureKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'kind', 'account_id', 'asset_category_id', 'is_active'])]
class ExpenditureCategory extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ExpenditureKind::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return BelongsTo<AssetCategory, $this>
     */
    public function assetCategory(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class);
    }

    /**
     * Akun yang didebit saat realisasi: akun beban (OPEX) atau akun aset kategori aset (CAPEX).
     */
    public function debitAccount(): Account
    {
        if ($this->kind === ExpenditureKind::Capex) {
            return $this->assetCategory?->assetAccount ?? Account::system(Account::FIXED_ASSET);
        }

        return $this->account ?? Account::system(Account::OPERATING_EXPENSE);
    }
}
