<?php

namespace App\Models;

use App\Casts\Encrypted;
use App\Enums\DisposalType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['asset_id', 'date', 'type', 'proceeds', 'book_value', 'note', 'journal_id', 'created_by'])]
class AssetDisposal extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'type' => DisposalType::class,
            'proceeds' => Encrypted::class.':integer',
            'book_value' => Encrypted::class.':integer',
            'note' => Encrypted::class,
        ];
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }
}
