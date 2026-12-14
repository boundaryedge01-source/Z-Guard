<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

/**
 * Validasi unik untuk kolom terenkripsi, lewat blind index-nya (nilai tidak pernah dibandingkan terbuka).
 */
class UniqueBlindIndex implements ValidationRule
{
    /**
     * @param  class-string<Model>  $model  model yang memakai HasBlindIndex
     */
    public function __construct(
        private readonly string $model,
        private readonly string $column,
        private readonly ?int $ignoreId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        $instance = new $this->model;
        $exists = $instance->newQuery()
            ->when(method_exists($instance, 'bootSoftDeletes'), fn ($query) => $query->withTrashed())
            ->whereBlind($this->column, $value)
            ->when($this->ignoreId !== null, fn ($query) => $query->whereKeyNot($this->ignoreId))
            ->exists();

        if ($exists) {
            $fail(':attribute sudah dipakai pegawai lain.');
        }
    }
}
