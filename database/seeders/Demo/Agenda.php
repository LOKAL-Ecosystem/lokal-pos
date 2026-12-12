<?php

namespace Database\Seeders\Demo;

use SplHeap;

/**
 * What still has to happen in one branch's day, in the order of the clock.
 * Things can be added while the day runs (a bill paid an hour after it was opened).
 *
 * @extends SplHeap<array{0: int, 1: int, 2: \Closure}>
 */
final class Agenda extends SplHeap
{
    private int $sequence = 0;

    public function add(int $minute, \Closure $do): void
    {
        $this->insert([$minute, $this->sequence++, $do]);
    }

    /**
     * Earliest first, and in the order added when two share a minute.
     *
     * @param  array{0: int, 1: int, 2: \Closure}  $value1
     * @param  array{0: int, 1: int, 2: \Closure}  $value2
     */
    protected function compare(mixed $value1, mixed $value2): int
    {
        return [$value2[0], $value2[1]] <=> [$value1[0], $value1[1]];
    }
}
