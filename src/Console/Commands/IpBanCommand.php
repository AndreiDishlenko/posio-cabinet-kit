<?php

namespace Posio\CabinetKit\Console\Commands;

use Illuminate\Console\Command;
use Posio\CabinetKit\Support\TemporaryIpBans;

// Ручная временная блокировка адреса - на время атаки, до правки BLOCKED_IPS.
class IpBanCommand extends Command
{
    protected $signature = 'ip:ban {ip : IPv4 or IPv6 address} {--minutes=60 : How long the block lasts} {--reason= : Note shown in ip:bans}';

    protected $description = 'Temporarily block an IP address on every route of the application';

    public function handle(): int
    {
        $ip = (string) $this->argument('ip');
        $minutes = (int) $this->option('minutes');

        if (! TemporaryIpBans::ban($ip, $minutes, (string) ($this->option('reason') ?: 'manual'))) {
            $this->error("Not blocked: check the address and --minutes, and that storage/framework is writable.");

            return self::FAILURE;
        }

        $this->info("{$ip} blocked for {$minutes} min.");

        return self::SUCCESS;
    }
}
