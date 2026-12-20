<?php

namespace Posio\CabinetKit\Console\Commands;

use Illuminate\Console\Command;
use Posio\CabinetKit\Support\TemporaryIpBans;

class IpUnbanCommand extends Command
{
    protected $signature = 'ip:unban {ip : IPv4 or IPv6 address}';

    protected $description = 'Lift a temporary IP block (addresses from BLOCKED_IPS stay blocked)';

    public function handle(): int
    {
        $ip = (string) $this->argument('ip');

        if (! TemporaryIpBans::unban($ip)) {
            $this->warn("{$ip} has no temporary block.");

            return self::SUCCESS;
        }

        $this->info("{$ip} unblocked.");

        return self::SUCCESS;
    }
}
