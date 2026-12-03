<?php

namespace App\Console\Commands;

use App\Services\RewardRelease;
use Illuminate\Console\Command;

class ReleaseHeldRewards extends Command
{
    protected $signature = 'rewards:release';

    protected $description = 'Libera as moedas e os pontos APROV das avaliações que passaram da carência';

    public function handle(RewardRelease $release): int
    {
        $this->info($release->releaseDue().' recompensa(s) liberada(s).');

        return self::SUCCESS;
    }
}
