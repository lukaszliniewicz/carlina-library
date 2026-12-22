<?php

declare(strict_types=1);

/**
 * A stand-in for WordPress's cron functions that keeps a real list, keyed as
 * WordPress keys it: an event is found only by its hook and its exact arguments.
 */

defined('MINUTE_IN_SECONDS') || define('MINUTE_IN_SECONDS', 60);
defined('DAY_IN_SECONDS') || define('DAY_IN_SECONDS', 86400);
defined('WEEK_IN_SECONDS') || define('WEEK_IN_SECONDS', 604800);

final class Cron_Fake {
    /** @var list<array{timestamp:int,schedule:string,hook:string,args:array}> */
    public static array $events = array();
    /** Whether WordPress cannot add an event, or cannot remove one. */
    public static bool $refuse_add = false;
    /** The one recurrence that WordPress cannot add. */
    public static string $refuse_schedule = '';
    public static bool $refuse_remove = false;

    public static function find(string $hook, array $args): ?array {
        foreach (self::$events as $event) {
            if ($hook === $event['hook'] && $args === $event['args']) {
                return $event;
            }
        }
        return null;
    }

    public static function remove(callable $which): int {
        $kept = array_values(array_filter(self::$events, static fn(array $event): bool => !$which($event)));
        $removed = count(self::$events) - count($kept);
        self::$events = $kept;
        return $removed;
    }
}

function wp_schedule_event(int $timestamp, string $schedule, string $hook, array $args = array()): bool {
    if (Cron_Fake::$refuse_add || $schedule === Cron_Fake::$refuse_schedule) {
        return false;
    }
    Cron_Fake::$events[] = compact('timestamp', 'schedule', 'hook', 'args');
    return true;
}

function wp_get_schedule(string $hook, array $args = array()): string|false {
    return Cron_Fake::find($hook, $args)['schedule'] ?? false;
}

function wp_get_scheduled_event(string $hook, array $args = array()): object|false {
    $event = Cron_Fake::find($hook, $args);
    return null === $event ? false : (object) $event;
}

function wp_next_scheduled(string $hook, array $args = array()): int|false {
    return Cron_Fake::find($hook, $args)['timestamp'] ?? false;
}

function wp_clear_scheduled_hook(string $hook, array $args = array()): int|false {
    return Cron_Fake::$refuse_remove ? false : Cron_Fake::remove(static fn(array $event): bool => $hook === $event['hook'] && $args === $event['args']);
}
