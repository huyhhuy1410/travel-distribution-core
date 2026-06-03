<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Lập lịch chạy tự động cho command đồng bộ vé từ đối tác vào lúc 1h sáng hàng ngày
Schedule::command('tickets:sync')->dailyAt('01:00');

