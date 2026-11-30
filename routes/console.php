<?php

use App\Services\SalesOrders\SalesOrderEmails;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Artisan;

// Schedule::command('plants:monitor')->everyMinute();
// Schedule::command('users:expire-presence')->everyMinute()->withoutOverlapping();
// Schedule::command('website:monitor modormc.com')->everyFiveMinutes();
// Schedule::command('fleet:check-maintenance')->daily();
Schedule::command('fleet:notify-document-expiry --scheduled')->everyFifteenMinutes()->withoutOverlapping(120);
Schedule::command('gps:sync-gpstrack')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('qc:calibration-reminders')->dailyAt('07:30')->timezone('Asia/Kolkata')->withoutOverlapping();
Schedule::command('qc:overdue-ncr')->dailyAt('07:45')->timezone('Asia/Kolkata')->withoutOverlapping();
Schedule::command('qc:hardened-digest')->dailyAt('08:00')->timezone('Asia/Kolkata')->withoutOverlapping();
// Schedule::command('reports:send-scheduled')->everyMinute();

Artisan::command('sales-orders:send-emails', function () {
    app(SalesOrderEmails::class)->sendPending();
})->purpose('Send pending sales order emails to configured recipients');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
