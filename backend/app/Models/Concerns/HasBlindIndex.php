<?php

namespace App\Models\Concerns;

use App\Support\Crypto\BlindIndex;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Kolom terenkripsi yang tetap bisa dicari/dicek unik lewat kolom "<kolom>_hash" (HMAC-SHA256).
 * Model mendefinisikan blindIndexes(): ['nik' => BlindIndex::DIGITS, 'phone' => BlindIndex::PHONE].
 */
trait HasBlindIndex
{
    /**
     * @return array<string, string> kolom => normalizer
     */
    abstract public function blindIndexes(): array;

    public static function bootHasBlindIndex(): void
    {
        static::saving(function (Model $model): void {
            /** @var Model&self $model */
            foreach ($model->blindIndexes() as $column => $normalizer) {
                if ($model->isDirty($column) || ! $model->exists) {
                    $model->setAttribute("{$column}_hash", $model->blindIndexFor($column, $model->getAttribute($column)));
                }
            }
        });
    }

    public function blindIndexFor(string $column, mixed $value): ?string
    {
        return app(BlindIndex::class)->compute($column, $value, $this->blindIndexes()[$column] ?? BlindIndex::DIGITS);
    }

    /**
     * Hitung ulang semua blind index (dipakai saat rotasi kunci).
     */
    public function refreshBlindIndexes(): void
    {
        foreach (array_keys($this->blindIndexes()) as $column) {
            $this->setAttribute("{$column}_hash", $this->blindIndexFor($column, $this->getAttribute($column)));
        }
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeWhereBlind(Builder $query, string $column, mixed $value): void
    {
        $hash = $this->blindIndexFor($column, $value);

        $hash === null ? $query->whereRaw('1 = 0') : $query->where("{$column}_hash", $hash);
    }
}
