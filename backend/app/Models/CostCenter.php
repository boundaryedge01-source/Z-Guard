<?php

namespace App\Models;

use App\Enums\CostCenterType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Pusat biaya untuk laba rugi per klien/area/divisi. Disinkronkan dari master data.
 */
#[Fillable(['code', 'name', 'type', 'ref_id', 'is_active'])]
class CostCenter extends Model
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
            'type' => CostCenterType::class,
            'ref_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Pusat biaya untuk satu data master; dibuat bila belum ada, nama diperbarui bila berubah.
     */
    public static function for(CostCenterType $type, ?int $refId, string $name): self
    {
        $center = static::query()->firstOrCreate(
            ['type' => $type->value, 'ref_id' => $refId],
            ['code' => $type->codePrefix().($refId !== null ? '-'.str_pad((string) $refId, 3, '0', STR_PAD_LEFT) : ''), 'name' => $name],
        );

        if ($center->name !== $name) {
            $center->update(['name' => $name]);
        }

        return $center;
    }

    public static function general(): self
    {
        return static::for(CostCenterType::General, null, 'Umum / Kantor');
    }

    /**
     * Biaya pegawai dibebankan ke klien tempat area penugasannya, selain itu ke divisinya.
     */
    public static function forEmployee(?Employee $employee): self
    {
        $client = $employee?->area?->client;
        if ($client !== null) {
            return static::for(CostCenterType::Client, $client->id, $client->name);
        }

        $department = $employee?->department;
        if ($department !== null) {
            return static::for(CostCenterType::Department, $department->id, $department->name);
        }

        return static::general();
    }

    /**
     * Sinkronkan pusat biaya dengan klien, area, dan divisi.
     */
    public static function syncFromMasterData(): int
    {
        $count = 0;
        static::general();
        foreach (Client::query()->get() as $client) {
            static::for(CostCenterType::Client, $client->id, $client->name);
            $count++;
        }
        foreach (Area::query()->get() as $area) {
            static::for(CostCenterType::Area, $area->id, $area->name);
            $count++;
        }
        foreach (Department::query()->get() as $department) {
            static::for(CostCenterType::Department, $department->id, $department->name);
            $count++;
        }

        return $count;
    }

    public function label(): string
    {
        return $this->code.' '.$this->name;
    }

    /**
     * @return array<int, string>
     */
    public static function options(): array
    {
        return static::query()->where('is_active', true)->orderBy('code')->get()
            ->mapWithKeys(fn (CostCenter $center): array => [$center->id => $center->label()])
            ->all();
    }
}
