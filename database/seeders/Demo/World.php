<?php

namespace Database\Seeders\Demo;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Organization;
use App\Domain\Identity\Models\User;

/** The demo business once it is set up: who works where, and what it sells and buys. */
final class World
{
    public Organization $organization;

    public User $owner;

    public User $admin;

    /** @var array<string, BranchCrew> keyed by branch key */
    public array $crews = [];

    /** @var array<string, int> ingredient key => id */
    public array $ingredients = [];

    /** @var array<string, int> supplier key => id */
    public array $suppliers = [];

    /** @var list<array{variant_id: int, product: string, category: string, price: int, prepared: bool, mods: bool, weight: int, first: bool}> */
    public array $menu = [];

    /** @var array<string, int> modifier key => id */
    public array $modifiers = [];

    /** @var array<string, int> expense category name => id */
    public array $expenseCategories = [];

    /** @var list<int> */
    public array $customers = [];
}
