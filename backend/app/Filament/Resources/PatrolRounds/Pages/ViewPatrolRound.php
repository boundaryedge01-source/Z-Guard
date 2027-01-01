<?php

namespace App\Filament\Resources\PatrolRounds\Pages;

use App\Filament\Resources\PatrolRounds\PatrolRoundResource;
use App\Models\PatrolRound;
use Filament\Resources\Pages\ViewRecord;

class ViewPatrolRound extends ViewRecord
{
    protected static string $resource = PatrolRoundResource::class;

    public function getTitle(): string
    {
        /** @var PatrolRound $round */
        $round = $this->getRecord();

        return "Ronde {$round->round_no} dari {$round->rounds_total}, ".($round->employee?->name ?? 'petugas');
    }
}
