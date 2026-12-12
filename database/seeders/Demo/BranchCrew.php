<?php

namespace Database\Seeders\Demo;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;

/** One branch with the people and things the day-to-day needs. */
final class BranchCrew
{
    /** @var array<int, int> table ids */
    public array $tables = [];

    /** @var list<int> */
    public array $registers = [];

    /**
     * @param  list<User>  $cashiers
     * @param  list<User>  $baristas
     */
    public function __construct(
        public Branch $branch,
        public string $key,
        public User $manager,
        public array $cashiers,
        public array $baristas,
        public float $scale,
        public int $ordersPerDay,
    ) {}
}
