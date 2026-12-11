<?php

namespace App\Http\Controllers;

use App\Domain\Identity\Models\User;
use Illuminate\Http\Request;

abstract class Controller
{
    /** The signed-in user; routes using this sit behind auth. */
    protected function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    protected function perPage(Request $request): int
    {
        return min(max($request->integer('per_page', 20), 1), 100);
    }
}
