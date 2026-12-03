<?php

declare(strict_types=1);

namespace Arab\Progress;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Календарный день прогресса — в Europe/Berlin, время в базе — unix UTC.
 * Часовой пояс передаётся параметром: правила и подбор не смотрят на
 * системные часы и настройки PHP, иначе их не протестировать.
 */
final class Day
{
    public const ZONE = 'Europe/Berlin';

    public static function zone(): DateTimeZone
    {
        return new DateTimeZone(self::ZONE);
    }

    /** Unix-время начала дня, в который попадает $at, по часам $zone. */
    public static function start(int $at, DateTimeZone $zone): int
    {
        return (new DateTimeImmutable('@' . $at))->setTimezone($zone)->setTime(0, 0)->getTimestamp();
    }

    public static function same(int $a, int $b, DateTimeZone $zone): bool
    {
        return self::start($a, $zone) === self::start($b, $zone);
    }
}
