<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
class RedisSubscribe extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */

    
    protected $signature = 'redis:subscribe {channel=appt-updates}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Subscribe to a Redis channel and print messages';

    /**
     * Execute the console command.
     */
   public function handle(): int
    {
        $channel = $this->argument('channel');

        $this->info("Subscribing to {$channel} ... (Ctrl+C to stop)");

        // Works with both phpredis & predis
        Redis::subscribe([$channel], function ($message, $chan = null) {
            $ch = $chan ?? 'unknown';
            $this->line("[$ch] $message");
        });

        return self::SUCCESS;
    }
}
