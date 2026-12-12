<?php

namespace Database\Seeders\Demo;

/** Seeded chance, so the demo data comes out the same every time it is built. */
final class Dice
{
    public function __construct(int $seed)
    {
        mt_srand($seed);
    }

    public function between(int $low, int $high): int
    {
        return mt_rand($low, $high);
    }

    public function chance(float $probability): bool
    {
        return mt_rand() / mt_getrandmax() < $probability;
    }

    /**
     * @template T
     *
     * @param  array<int|string, T>  $items
     * @return T
     */
    public function pick(array $items): mixed
    {
        $items = array_values($items);

        if ($items === []) {
            throw new \LogicException('Nothing to pick from.');
        }

        return $items[mt_rand(0, count($items) - 1)];
    }

    /**
     * One key, chosen with odds in proportion to its weight.
     *
     * @param  array<int|string, int>  $weights
     */
    public function weighted(array $weights): int|string
    {
        $roll = mt_rand(1, array_sum($weights));

        foreach ($weights as $key => $weight) {
            $roll -= $weight;

            if ($roll <= 0) {
                return $key;
            }
        }

        return array_key_first($weights) ?? throw new \LogicException('No weights to choose from.');
    }

    /** A number that is usually near the middle (a rough bell curve). */
    public function around(float $middle, float $spread): float
    {
        $sum = 0.0;

        for ($i = 0; $i < 4; $i++) {
            $sum += mt_rand() / mt_getrandmax();
        }

        return $middle + ($sum - 2.0) * $spread;
    }
}
