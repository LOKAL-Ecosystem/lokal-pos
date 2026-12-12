<?php

namespace Database\Seeders\Demo;

use Illuminate\Support\Arr;

/** What an in-process API call answered. */
final readonly class Reply
{
    /** @param  array<string, mixed>  $json */
    public function __construct(public int $status, public array $json) {}

    public function ok(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function get(string $path, mixed $default = null): mixed
    {
        return Arr::get($this->json, $path, $default);
    }

    public function id(): int
    {
        return (int) $this->get('data.id');
    }

    public function text(string $path): string
    {
        $value = $this->get($path, '');

        return is_scalar($value) ? (string) $value : '';
    }
}
