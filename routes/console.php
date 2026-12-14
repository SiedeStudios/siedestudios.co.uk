<?php

use App\Models\Donation;
use App\Models\MonitorCheck;
use App\Models\MonitorDay;
use App\Models\Share;
use App\Support\ChunkedUpload;
use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune', ['--model' => [Share::class, MonitorCheck::class, MonitorDay::class, Donation::class]])->daily()->withoutOverlapping();
Schedule::call(fn () => app(ChunkedUpload::class)->pruneStale())->name('share-uploads:prune')->hourly();
Schedule::command('monitors:check')->everyMinute()->withoutOverlapping(5)->runInBackground();
Schedule::command('privacy:prune')->dailyAt('03:17')->withoutOverlapping();
Schedule::command('gmodstore:sync')->hourly()->withoutOverlapping();
