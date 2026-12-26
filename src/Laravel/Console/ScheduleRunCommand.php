<?php

declare(strict_types=1);

namespace Ske\Bridge\Laravel\Console;

use DateTimeImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Console\Scheduling\ScheduleRunCommand as LaravelScheduleRunCommand;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Ske\Bridge\Runtime\Environment;

/**
 * Laravel's `schedule:run`, for the minute the platform scheduled the run for.
 *
 * The platform passes that minute as SKE_SCHEDULED_AT (an RFC 3339 time), so a
 * run that starts late or is retried runs that minute's tasks. Without it the
 * clock decides, as in Laravel.
 */
final class ScheduleRunCommand extends LaravelScheduleRunCommand
{
    public function handle(Schedule $schedule, Dispatcher $dispatcher, Cache $cache, ExceptionHandler $handler): void
    {
        $minute = $this->scheduledMinute();

        if ($minute !== null) {
            // Laravel claims one-server tasks for this minute, and repeats
            // sub-minute tasks until it ends: a late run leaves the repeats of
            // the minute it starts in to that minute's own run.
            $this->startedAt = $minute;

            $schedule = new ScheduleAtMinute($schedule, $minute->copy());
        }

        parent::handle($schedule, $dispatcher, $cache, $handler);
    }

    /**
     * In the application's timezone, like the time Laravel would use: the
     * minute is part of a one-server task's lock.
     */
    private function scheduledMinute(): ?Carbon
    {
        $value = Environment::get('SKE_SCHEDULED_AT');

        if ($value === null) {
            return null;
        }

        // PHP reads at most microseconds, and the minute needs no fraction.
        $time = DateTimeImmutable::createFromFormat(
            DATE_RFC3339,
            (string) preg_replace('/(:\d{2})\.\d+/', '$1', trim($value)),
        );

        // A date that does not exist, such as 31 February, is only a warning.
        if ($time === false || DateTimeImmutable::getLastErrors() !== false) {
            Log::warning('SKE_SCHEDULED_AT is not an RFC 3339 time with an offset; using the clock', ['value' => $value]);

            return null;
        }

        return Carbon::instance($time)->setTimezone(date_default_timezone_get())->startOfMinute();
    }
}
