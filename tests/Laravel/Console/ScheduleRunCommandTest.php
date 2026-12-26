<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Console\Scheduling\ScheduleRunCommand as LaravelScheduleRunCommand;
use Illuminate\Console\Scheduling\SchedulingMutex;
use Illuminate\Container\Container;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\BootProviders;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\RegisterFacades;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Facade;
use Ske\Bridge\Laravel\Console\ScheduleRunCommand;
use Ske\Bridge\Laravel\SkeServiceProvider;

/*
 * `php artisan schedule:run` in a booted application. The scheduled minutes are
 * far from the real time and the clock is never faked, so a test sees which of
 * the two decided.
 */

/**
 * Runs the schedule a callback defines, restoring the environment and the
 * container afterwards.
 *
 * @param  Closure(Schedule, Application): void  $define
 * @param  array<string, string>  $env
 * @return array{command: LaravelScheduleRunCommand, output: string, log: string}
 */
function runSchedule(Closure $define, array $env): array
{
    $server = $_SERVER;
    $container = Container::getInstance();
    $basePath = sys_get_temp_dir().'/ske-bridge-'.bin2hex(random_bytes(6));

    // Where the framework writes its provider and package manifests.
    mkdir($basePath.'/bootstrap/cache', 0777, true);

    foreach (['SKE_PROJECT_TYPE', 'SKE_ENVIRONMENT', 'SKE_SCHEDULED_AT'] as $key) {
        unset($_SERVER[$key]);
    }

    $_SERVER = [...$_SERVER, ...$env];

    try {
        $app = Application::configure($basePath)
            ->withProviders([SkeServiceProvider::class], withBootstrapProviders: false)
            ->withExceptions()
            ->create();
        Facade::clearResolvedInstances();
        $app->bootstrapWith([LoadConfiguration::class, RegisterFacades::class, RegisterProviders::class, BootProviders::class]);

        $log = $basePath.'/stderr.log';
        config(['cache.default' => 'array', 'logging.default' => 'stderr', 'logging.channels.stderr.with.stream' => $log]);

        $define($app->make(Schedule::class), $app);

        $kernel = $app->make(Kernel::class);
        $kernel->call('schedule:run');

        return [
            'command' => $app->make(LaravelScheduleRunCommand::class),
            'output' => $kernel->output(),
            'log' => is_file($log) ? (string) file_get_contents($log) : '',
        ];
    } finally {
        $_SERVER = $server;
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance($container);
        (new Filesystem)->deleteDirectory($basePath);
    }
}

/** @return array<string, string> */
function tickAt(string $time): array
{
    return ['SKE_ENVIRONMENT' => 'production', 'SKE_SCHEDULED_AT' => $time];
}

it('runs the tasks due at the scheduled minute, not at the current one', function (string $time) {
    $ran = [];

    runSchedule(function (Schedule $schedule) use (&$ran) {
        $schedule->call(function () use (&$ran) {
            $ran[] = 'scheduled';
        })->cron('0 8 29 2 *');

        // Due every day of the year but the scheduled one.
        $schedule->call(function () use (&$ran) {
            $ran[] = 'now';
        })->cron('* * * 1,3-12 *');
        $schedule->call(function () use (&$ran) {
            $ran[] = 'now';
        })->cron('* * 1-28 2 *');
    }, tickAt($time));

    expect($ran)->toBe(['scheduled']);
})->with([
    'UTC' => '2024-02-29T08:00:00Z',
    'within the minute' => '2024-02-29T08:00:42.123456789Z',
    'an offset' => '2024-02-29T10:00:00+02:00',
]);

it('reads the scheduled minute in the task\'s timezone', function () {
    $ran = false;

    runSchedule(function (Schedule $schedule) use (&$ran) {
        $schedule->call(function () use (&$ran) {
            $ran = true;
        })->cron('0 3 29 2 *')->timezone('America/New_York');
    }, tickAt('2024-02-29T08:00:00Z'));

    expect($ran)->toBeTrue();
});

it('gives filters, hooks and tasks the real time', function () {
    $years = [];
    $record = function () use (&$years) {
        $years[] = Carbon::now()->year;

        return true;
    };

    runSchedule(function (Schedule $schedule) use ($record) {
        $schedule->call($record)->cron('0 8 29 2 *')->when($record)->before($record)->after($record);
    }, tickAt('2024-02-29T08:00:00Z'));

    expect($years)->toBe(array_fill(0, 4, (int) date('Y')))
        ->and(Carbon::hasTestNow())->toBeFalse();
});

it('claims a one-server task for the scheduled minute', function () {
    $mutex = new class implements SchedulingMutex
    {
        /** @var list<string> */
        public array $claimed = [];

        public function create(Event $event, DateTimeInterface $time): bool
        {
            $this->claimed[] = $time->format('Y-m-d H:i');

            return false;
        }

        public function exists(Event $event, DateTimeInterface $time): bool
        {
            return false;
        }
    };

    $ran = false;
    $define = function (Schedule $schedule, Application $app) use ($mutex, &$ran) {
        $app->instance(SchedulingMutex::class, $mutex);
        $app->forgetInstance(Schedule::class);
        $app->make(Schedule::class)->call(function () use (&$ran) {
            $ran = true;
        })->cron('0 8 29 2 *')->name('report')->onOneServer();
    };

    runSchedule($define, tickAt('2024-02-29T10:00:00+02:00'));

    expect($mutex->claimed)->toBe(['2024-02-29 08:00'])
        ->and($ran)->toBeFalse();
});

it('locks a task that must not overlap from the real time', function () {
    $lockedDuringRun = null;

    runSchedule(function (Schedule $schedule) use (&$lockedDuringRun) {
        $event = $schedule->call(function () use (&$event, &$lockedDuringRun) {
            $lockedDuringRun = $event->mutex->exists($event);
        })->cron('0 8 29 2 *')->name('import')->withoutOverlapping(5);
    }, tickAt('2024-02-29T08:00:00Z'));

    expect($lockedDuringRun)->toBeTrue();
});

it('runs a sub-minute task once when its minute has passed', function () {
    $ran = 0;
    $started = microtime(true);

    runSchedule(function (Schedule $schedule) use (&$ran) {
        $schedule->call(function () use (&$ran) {
            $ran++;
        })->everySecond();
    }, tickAt('2024-02-29T08:00:00Z'));

    expect($ran)->toBe(1)
        ->and(microtime(true) - $started)->toBeLessThan(5.0);
});

it('uses the clock and warns when the time cannot be read', function (string $time) {
    $ran = false;

    $run = runSchedule(function (Schedule $schedule) use (&$ran) {
        $schedule->call(function () use (&$ran) {
            $ran = true;
        })->everyMinute();
        $schedule->call(fn () => throw new RuntimeException('not due'))->cron('0 8 29 2 *');
    }, tickAt($time));

    expect($ran)->toBeTrue()
        ->and($run['log'])->toContain('SKE_SCHEDULED_AT')
        ->and($run['log'])->not->toContain('not due');
})->with([
    'words' => 'yesterday',
    'no offset' => '2024-02-29T08:00:00',
    'no such day' => '2024-02-31T08:00:00Z',
    'no such hour' => '2024-02-29T25:00:00Z',
]);

it('uses the clock without a scheduled time', function () {
    $run = runSchedule(function (Schedule $schedule) {
        $schedule->call(fn () => throw new RuntimeException('not due'))->cron('0 8 29 2 *');
    }, ['SKE_ENVIRONMENT' => 'production']);

    expect($run['output'])->toContain('No scheduled commands are ready to run')
        ->and($run['log'])->toBe('');
});

it('leaves Laravel\'s command in place off the platform', function () {
    $run = runSchedule(function (Schedule $schedule) {
        $schedule->call(fn () => throw new RuntimeException('not due'))->cron('0 8 29 2 *');
    }, ['SKE_SCHEDULED_AT' => '2024-02-29T08:00:00Z']);

    expect($run['command'])->not->toBeInstanceOf(ScheduleRunCommand::class)
        ->and($run['output'])->toContain('No scheduled commands are ready to run');
});

it('leaves a schedule:run command the application replaced', function () {
    $own = new class extends LaravelScheduleRunCommand {};

    $run = runSchedule(function (Schedule $schedule, Application $app) use ($own) {
        $app->extend(LaravelScheduleRunCommand::class, fn () => $own);
    }, tickAt('2024-02-29T08:00:00Z'));

    expect($run['command'])->toBe($own);
});
