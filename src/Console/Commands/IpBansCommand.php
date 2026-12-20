<?php

namespace Posio\CabinetKit\Console\Commands;

use Illuminate\Console\Command;
use Posio\CabinetKit\Support\TemporaryIpBans;

class IpBansCommand extends Command
{
    protected $signature = 'ip:bans';

    protected $description = 'List active temporary IP blocks';

    public function handle(): int
    {
        $bans = TemporaryIpBans::all();

        if ($bans === []) {
            $this->info('No temporary blocks.');

            return self::SUCCESS;
        }

        $this->table(['IP', 'Until', 'Since', 'Reason'], collect($bans)->map(fn ($ban, $ip) => [
            $ip,
            date('Y-m-d H:i', $ban['until']),
            date('Y-m-d H:i', $ban['at'] ?? $ban['until']),
            $ban['reason'] ?? '',
        ])->values()->all());

        return self::SUCCESS;
    }
}
