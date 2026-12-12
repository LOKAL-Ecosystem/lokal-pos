<?php

namespace Database\Seeders\Demo;

use App\Domain\Identity\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Drives the application's own API in-process, as a given user. Everything the
 * demo data does goes through the same routes, validation, permissions and
 * workflows the screens use, so stock, drawers, points and costs stay as
 * consistent as real use would leave them.
 */
final class ApiClient
{
    public int $calls = 0;

    /** @var array<string, int> how often each kind of call was refused */
    public array $refused = [];

    /** @var array<string, string> the first message seen for each */
    public array $examples = [];

    public function __construct(private readonly Kernel $kernel) {}

    /** @param  array<string, mixed>  $body */
    public function send(User $as, string $method, string $uri, array $body = []): Reply
    {
        $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];

        if ($method === 'POST') {
            $server['HTTP_IDEMPOTENCY_KEY'] = (string) Str::uuid();
        }

        $request = Request::create('/api/v1'.$uri, $method, [], [], [], $server, $body === [] || $method === 'GET' ? null : json_encode($body, JSON_THROW_ON_ERROR));

        Auth::forgetGuards();
        Auth::guard('web')->setUser($as);

        $response = $this->kernel->handle($request);
        $decoded = json_decode((string) $response->getContent(), true);
        $reply = new Reply($response->getStatusCode(), is_array($decoded) ? $decoded : []);
        $this->calls++;

        if (! $reply->ok()) {
            $key = $method.' '.preg_replace('#/\d+#', '/{id}', $uri).' '.$reply->status;
            $this->refused[$key] = ($this->refused[$key] ?? 0) + 1;
            $this->examples[$key] ??= (string) Arr::get($reply->json, 'message', '').' '.json_encode(Arr::get($reply->json, 'errors', []));
        }

        return $reply;
    }

    /** @param  array<string, mixed>  $body */
    public function post(User $as, string $uri, array $body = []): Reply
    {
        return $this->send($as, 'POST', $uri, $body);
    }

    /** @param  array<string, mixed>  $body */
    public function put(User $as, string $uri, array $body = []): Reply
    {
        return $this->send($as, 'PUT', $uri, $body);
    }

    public function get(User $as, string $uri): Reply
    {
        return $this->send($as, 'GET', $uri);
    }
}
