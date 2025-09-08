<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redis;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


Artisan::command('redis:subscribe {channel=appt-updates}', function ($channel) {
    $this->info("Subscribing to {$channel} ... (Ctrl+C to stop)");
    Redis::subscribe([$channel], function ($message, $chan = null) {
        $ch = $chan ?? 'unknown';
        $this->line("[$ch] $message");
    });
});