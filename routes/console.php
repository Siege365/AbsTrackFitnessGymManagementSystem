<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Generate notifications for expiring memberships and low stock daily at 8 AM
Schedule::command('notifications:generate')->dailyAt('08:00');

// Run CyberShield hardening scan, threat sweep & 30-day traffic pruning daily at 2 AM
Schedule::command('security:maintenance')->dailyAt('02:00');
