<?php

namespace App\Exports;

use App\Models\PatrolRound;
use App\Models\PatrolScan;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * Rekap ronde patroli sesuai filter tabel admin.
 *
 * @implements WithMapping<PatrolRound>
 */
class PatrolRoundsExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    /**
     * @param  Builder<PatrolRound>  $query
     */
    public function __construct(private readonly Builder $query) {}

    /**
     * @return Builder<PatrolRound>
     */
    public function query(): Builder
    {
        return $this->query->with(['employee', 'area.client', 'shift', 'scans.checkpoint']);
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return ['Tanggal', 'NIP', 'Nama', 'Area', 'Shift', 'Ronde', 'Jadwal', 'Titik dipindai', 'Jumlah titik', 'Status', 'Kejanggalan'];
    }

    /**
     * @param  PatrolRound  $round
     * @return list<mixed>
     */
    public function map($round): array
    {
        $anomalies = $round->scans->where('is_anomaly', true)
            ->map(fn (PatrolScan $scan): string => $scan->checkpoint?->name.': '.$scan->note)
            ->implode('; ');

        return [
            $round->work_date->toDateString(),
            $round->employee?->nip,
            $round->employee?->name,
            $round->area?->full_name,
            $round->shift?->name,
            $round->round_no.'/'.$round->rounds_total,
            $round->window_start->format('H:i').' - '.$round->window_end->format('H:i'),
            $round->scans_count,
            $round->checkpoints_total,
            $round->statusAt()->label(),
            $anomalies,
        ];
    }
}
