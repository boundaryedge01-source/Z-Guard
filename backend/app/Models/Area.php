<?php

namespace App\Models;

use Database\Factories\AreaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['client_id', 'branch_id', 'name', 'address', 'latitude', 'longitude', 'radius_m'])]
class Area extends Model
{
    /** @use HasFactory<AreaFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'radius_m' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsToMany<Shift, $this>
     */
    public function shifts(): BelongsToMany
    {
        return $this->belongsToMany(Shift::class)->withPivot('patrol_rounds');
    }

    /**
     * @return HasMany<PatrolCheckpoint, $this>
     */
    public function checkpoints(): HasMany
    {
        return $this->hasMany(PatrolCheckpoint::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<Employee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /**
     * Label "Klien - Area" seperti di tabel ALTERA.
     */
    public function getFullNameAttribute(): string
    {
        return $this->client ? "{$this->client->name} - {$this->name}" : $this->name;
    }
}
