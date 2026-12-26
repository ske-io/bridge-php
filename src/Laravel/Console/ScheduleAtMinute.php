<?php

declare(strict_types=1);

namespace Ske\Bridge\Laravel\Console;

use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The application's schedule, with the tasks due decided at a given minute.
 *
 * Laravel reads the clock to decide, so the clock is set to that minute for the
 * decision alone. It is back before a filter, a hook or a task runs, and before
 * a lock is taken. Everything else `schedule:run` asks for is the
 * application's schedule's own answer.
 */
final class ScheduleAtMinute extends Schedule
{
    public function __construct(
        private readonly Schedule $schedule,
        private readonly CarbonInterface $minute,
    ) {}

    /**
     * @return Collection<int, Event>
     */
    public function dueEvents($app)
    {
        return Carbon::withTestNow($this->minute, fn () => $this->schedule->dueEvents($app));
    }

    public function serverShouldRun(Event $event, DateTimeInterface $time)
    {
        return $this->schedule->serverShouldRun($event, $time);
    }

    public function hasBeenInterruptedSince(DateTimeInterface $time)
    {
        return $this->schedule->hasBeenInterruptedSince($time);
    }
}
