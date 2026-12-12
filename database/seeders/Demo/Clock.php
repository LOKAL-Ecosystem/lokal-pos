<?php

namespace Database\Seeders\Demo;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Moves the application's clock back to the moment something "happened", so the
 * records the API writes carry that day and time. Nothing is ever dated after
 * the real present: moments still to come are refused.
 */
final class Clock
{
    public const ZONE = 'Asia/Jakarta';

    public readonly CarbonImmutable $now;

    private mixed $before;

    public function __construct()
    {
        $this->before = Carbon::getTestNow();
        $this->now = CarbonImmutable::now(self::ZONE);
    }

    public function today(): CarbonImmutable
    {
        return $this->now->startOfDay();
    }

    /** Sets the clock to a minute of the day (0-1439) unless that is still in the future. */
    public function at(CarbonImmutable $day, int $minute): bool
    {
        $moment = $day->setTime(intdiv($minute, 60), $minute % 60, mt_rand(0, 59));

        if ($moment->greaterThan($this->now)) {
            return false;
        }

        $this->travel($moment);

        return true;
    }

    public function travel(CarbonInterface $moment): void
    {
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }

    public function restore(): void
    {
        Carbon::setTestNow($this->before);
        CarbonImmutable::setTestNow($this->before);
    }
}
