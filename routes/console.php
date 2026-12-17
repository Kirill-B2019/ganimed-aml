<?php

// | KB @CerberRus00 - Nexus Invest Team
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('aml:watch-run')->daily()->timezone('Europe/Moscow');
Schedule::command('queue:work database --stop-when-empty --max-time=900 --tries=3 --timeout=900')
    ->everyMinute()
    ->withoutOverlapping(40);
