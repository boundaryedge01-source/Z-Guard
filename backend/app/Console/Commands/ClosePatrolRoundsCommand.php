<?php

namespace App\Console\Commands;

use App\Domain\Patrol\PatrolPlanner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('zguard:close-patrols')]
#[Description('Tandai ronde patroli yang jamnya sudah lewat sebagai sebagian atau terlewat (jalankan per tenant).')]
class ClosePatrolRoundsCommand extends Command
{
    public function handle(PatrolPlanner $planner): int
    {
        $count = $planner->closeExpired();
        $this->info("{$count} ronde patroli diperbarui.");

        return self::SUCCESS;
    }
}
