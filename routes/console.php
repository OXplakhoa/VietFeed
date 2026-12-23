<?php

use App\Console\Commands\StreamsWork;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('feeds:fetch')->everyThirtyMinutes()->withoutOverlapping(25)->runInBackground();
Schedule::command('stories:group')->cron('10,40 * * * *')
    ->when(static fn (): bool => (bool) config('storylens.auto_group'))
    ->withoutOverlapping(25)->runInBackground();
Schedule::command('home:warm')->everyMinute()->withoutOverlapping(2)->runInBackground();
Schedule::command('unlocks:cleanup')->dailyAt('02:15');
// Stream consumers: one long-lived process per group each minute (it runs the consume commands every
// 5/10 s in-process) instead of a fresh framework boot per tick. Groups stay apart so a slow CQL call
// cannot delay the others; a hung call is ended by the consumers' SIGALRM budget and restarted next minute.
foreach (array_keys(StreamsWork::GROUPS) as $group) {
    Schedule::command("streams:work {$group} --max-time=57")->everyMinute()->withoutOverlapping(2)->runInBackground();
}
Schedule::command('moderation:repair')->everyFiveMinutes()->withoutOverlapping(30)->runInBackground();

Schedule::command('rbac:audit retry')->everyMinute()->withoutOverlapping(5)->runInBackground();

// Gate 9.7b: retries Stripe cancellations and purges accounts after the recovery window; touches four stores.
Schedule::command('accounts:purge')->hourly()->withoutOverlapping(120)->runInBackground();

Schedule::command('search:ensure')
    ->everyFiveMinutes()
    ->when(static fn (): bool => config('search.driver') === 'redis')
    ->withoutOverlapping(5)
    ->runInBackground();
