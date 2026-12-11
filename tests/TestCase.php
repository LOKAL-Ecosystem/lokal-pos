<?php

namespace Tests;

use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // Roles and permissions are reference data every test relies on.
    protected bool $seed = true;

    /** @var class-string */
    protected string $seeder = AccessSeeder::class;
}
