<?php

namespace App\Support\Docs;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;

/**
 * Builds an OpenAPI 3.1 description of the API from the route table and the
 * Form Requests, so the document cannot drift from what the app serves.
 */
class OpenApi
{
    private const PREFIX = 'api/v1/';

    /** @return array<string, mixed> */
    public function build(): array
    {
        $paths = [];
        $tags = [];

        foreach ($this->routes() as $route) {
            $path = '/'.Str::after($route->uri(), self::PREFIX);
            $tag = $this->tag($route);
            $tags[$tag] = true;

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $paths[$path][strtolower($method)] = $this->operation($route, $method, $tag);
            }
        }

        ksort($paths);
        ksort($tags);

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Lokal POS API',
                'version' => 'v1',
                'description' => 'Multi-branch café POS. Sign in with POST /auth/login (a session cookie, after GET /sanctum/csrf-cookie), then send the cookie and the X-XSRF-TOKEN header on every call. Money is a decimal string with two places. Errors use the shape of the Error schema; 422 carries per-field messages. Generated from the routes and Form Requests: run `php artisan api:docs`.',
            ],
            'servers' => [['url' => '/api/v1']],
            'tags' => array_map(fn (string $name): array => ['name' => $name], array_keys($tags)),
            'paths' => $paths,
            'components' => [
                'securitySchemes' => [
                    'cookieAuth' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => 'laravel_session'],
                ],
                'schemas' => [
                    'Error' => [
                        'type' => 'object',
                        'properties' => [
                            'message' => ['type' => 'string'],
                            'code' => ['type' => 'string', 'enum' => ['unauthenticated', 'forbidden', 'not_found', 'conflict', 'csrf_token_mismatch', 'validation_failed', 'too_many_requests', 'server_error'], 'description' => 'Stable machine-readable reason; some actions add their own.'],
                            'errors' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** @return list<Route> */
    public function routes(): array
    {
        $routes = [];

        foreach (Router::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), self::PREFIX)) {
                $routes[] = $route;
            }
        }

        usort($routes, fn (Route $a, Route $b): int => [$a->uri(), $a->methods()[0]] <=> [$b->uri(), $b->methods()[0]]);

        return $routes;
    }

    /** @return array<string, mixed> */
    private function operation(Route $route, string $method, string $tag): array
    {
        $secured = $this->secured($route);
        $parameters = $this->pathParameters($route);
        $body = $method === 'GET' || $method === 'DELETE' ? null : $this->body($route);

        $operation = [
            'tags' => [$tag],
            'summary' => $this->summary($route, $method, $tag),
            'operationId' => $this->operationId($route, $method),
        ];

        if ($parameters !== []) {
            $operation['parameters'] = $parameters;
        }

        if ($body !== null) {
            $operation['requestBody'] = ['required' => $body['required'], 'content' => ['application/json' => ['schema' => $body['schema']]]];
        }

        if ($secured) {
            $operation['security'] = [['cookieAuth' => []]];
        }

        $responses = [(string) $this->successCode($route, $method) => ['description' => $this->successCode($route, $method) === 204 ? 'Done, no content' : 'Success']];

        if ($secured) {
            $responses['401'] = $this->error('Not signed in, or the account is switched off');
            $responses['403'] = $this->error('Not allowed for this role');
        }

        if ($parameters !== []) {
            $responses['404'] = $this->error('No such record, or one outside the branches the caller may see');
        }

        if ($body !== null || $method === 'POST' || $method === 'PUT' || $method === 'PATCH') {
            $responses['422'] = $this->error('Validation failed, or the action is not allowed in the current state');
        }

        ksort($responses);
        $operation['responses'] = $responses;

        return $operation;
    }

    /** @return array<string, mixed> */
    private function error(string $description): array
    {
        return ['description' => $description, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]];
    }

    private function secured(Route $route): bool
    {
        return in_array('auth:sanctum', $route->gatherMiddleware(), true);
    }

    private function successCode(Route $route, string $method): int
    {
        $action = $this->action($route);

        return match (true) {
            $method === 'DELETE' => 204,
            $method === 'POST' && $action === 'store' => 201,
            default => 200,
        };
    }

    private function action(Route $route): string
    {
        return ltrim(strrchr((string) $route->getActionName(), '@') ?: '', '@');
    }

    private function tag(Route $route): string
    {
        $class = $route->getControllerClass();

        if ($class === null || ! str_contains($class, 'Controllers\\Api\\V1\\')) {
            return 'Auth';
        }

        return Str::of(class_basename($class))->beforeLast('Controller')->headline()->toString();
    }

    private function operationId(Route $route, string $method): string
    {
        return $route->getName() !== null && $route->getName() !== ''
            ? Str::camel(str_replace('.', '_', $route->getName())).($method === 'PATCH' ? 'Patch' : '')
            : Str::camel(strtolower($method).'_'.str_replace(['/', '{', '}'], ['_', '', ''], Str::after($route->uri(), self::PREFIX)));
    }

    private function summary(Route $route, string $method, string $tag): string
    {
        $controller = $route->getControllerClass();
        $action = $this->action($route);

        if ($controller !== null && $action !== '' && method_exists($controller, $action)) {
            $doc = (new ReflectionMethod($controller, $action))->getDocComment();

            if ($doc !== false && preg_match('/^\s*\*\s+([A-Z][^\n@]+)$/m', $doc, $m) === 1) {
                return trim($m[1]);
            }
        }

        $segments = explode('/', Str::after($route->uri(), self::PREFIX));
        $last = (string) end($segments);
        $before = count($segments) > 1 ? $segments[count($segments) - 2] : '';
        $label = fn (string $segment, bool $single): string => (string) Str::of($segment)->replace('-', ' ')
            ->when($single, fn ($text) => $text->singular());
        $isParam = fn (string $segment): bool => str_starts_with($segment, '{');

        $verb = match ($method) {
            'DELETE' => 'Delete',
            'PUT', 'PATCH' => 'Update',
            'GET' => $action === 'show' || $isParam($last) ? 'Show' : 'Get',
            default => 'Create',
        };
        $suffix = $method === 'PUT' ? ' (full replace)' : '';

        if ($isParam($last)) {
            return $verb.' '.$label($before, true).$suffix;
        }

        if ($action === 'index' || $action === 'store') {
            return ($action === 'store' ? 'Create ' : 'List ').$label($last, $action === 'store');
        }

        $parent = $isParam($before) ? ' of '.$label($segments[count($segments) - 3] ?? $tag, true) : '';

        if ($method === 'POST') {
            $noun = $isParam($before) ? $label($segments[count($segments) - 3] ?? $tag, true) : $label($before, false);

            return ucfirst(trim($label($last, false).' '.$noun));
        }

        return $verb.' '.$label($last, false).$parent.$suffix;
    }

    /** @return list<array<string, mixed>> */
    private function pathParameters(Route $route): array
    {
        $parameters = [];

        foreach ($route->parameterNames() as $name) {
            $schema = ['type' => 'string'];
            $where = $route->wheres[$name] ?? null;

            if ($where !== null && str_contains($where, '[0-9a-f]')) {
                $schema['format'] = 'uuid';
            } elseif (! in_array($name, ['type', 'provider'], true)) {
                $schema = ['type' => 'integer'];
            }

            $parameters[] = ['name' => $name, 'in' => 'path', 'required' => true, 'schema' => $schema];
        }

        return $parameters;
    }

    /** @return array{required: bool, schema: array<string, mixed>}|null */
    private function body(Route $route): ?array
    {
        $class = $this->requestClass($route);
        $rules = $class === null ? null : $this->rules($class);

        if ($rules === null) {
            return $class === null ? null : ['required' => false, 'schema' => ['type' => 'object']];
        }

        return ['required' => $this->anyRequired($rules), 'schema' => $this->schema($rules)];
    }

    /** @return class-string<FormRequest>|null */
    private function requestClass(Route $route): ?string
    {
        $controller = $route->getControllerClass();
        $action = $this->action($route);

        if ($controller === null || $action === '' || ! method_exists($controller, $action)) {
            return null;
        }

        foreach ((new ReflectionMethod($controller, $action))->getParameters() as $parameter) {
            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && ! $type->isBuiltin() && is_subclass_of($type->getName(), FormRequest::class)) {
                return $type->getName();
            }
        }

        return null;
    }

    /**
     * @param  class-string<FormRequest>  $class
     * @return array<string, list<string>>|null
     */
    private function rules(string $class): ?array
    {
        try {
            $request = $class::create('/', 'POST');
            $request->setContainer(app());

            $reflection = new ReflectionClass($request);

            if (! $reflection->hasMethod('rules')) {
                return null;
            }

            $found = [];
            $rules = $reflection->getMethod('rules')->invoke($request);

            foreach (is_array($rules) ? $rules : [] as $field => $rule) {
                $found[(string) $field] = $this->flatten($rule);
            }

            return $found;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return list<string> */
    private function flatten(mixed $rule): array
    {
        $parts = is_string($rule) ? explode('|', $rule) : (is_array($rule) ? $rule : [$rule]);
        $flat = [];

        foreach ($parts as $part) {
            if (is_string($part)) {
                $flat[] = $part;
            } elseif ($part instanceof \Stringable) {
                $flat[] = (string) $part;
            }
        }

        return $flat;
    }

    /** @param  array<string, list<string>>  $rules */
    private function anyRequired(array $rules): bool
    {
        foreach ($rules as $field => $parts) {
            if (! str_contains($field, '.') && in_array('required', $parts, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, list<string>>  $rules
     * @return array<string, mixed>
     */
    private function schema(array $rules): array
    {
        // Dotted rule names (lines.*.quantity) become a tree first, then a schema.
        $tree = ['parts' => [], 'children' => []];
        $required = [];

        foreach ($rules as $field => $parts) {
            $tree = $this->insert($tree, explode('.', $field), $parts);

            if (! str_contains($field, '.') && in_array('required', $parts, true)) {
                $required[] = $field;
            }
        }

        $schema = $this->node($tree);

        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * @param  array{parts: list<string>, children: array<string, mixed>}  $node
     * @param  list<string>  $path
     * @param  list<string>  $parts
     * @return array{parts: list<string>, children: array<string, mixed>}
     */
    private function insert(array $node, array $path, array $parts): array
    {
        if ($path === []) {
            $node['parts'] = $parts;

            return $node;
        }

        $head = array_shift($path);
        $child = $node['children'][$head] ?? ['parts' => [], 'children' => []];
        $node['children'][$head] = $this->insert($child, $path, $parts);

        return $node;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function node(array $node): array
    {
        $schema = $this->leaf($node['parts'] ?? []);
        $children = $node['children'] ?? [];

        if ($children === []) {
            return $schema;
        }

        if (isset($children['*'])) {
            return ['type' => $this->nullable($schema) ? ['array', 'null'] : 'array', 'items' => $this->node($children['*'])]
                + array_diff_key($schema, ['type' => 1]);
        }

        $properties = [];

        foreach ($children as $name => $child) {
            $properties[(string) $name] = $this->node($child);
        }

        return ['type' => $this->nullable($schema) ? ['object', 'null'] : 'object', 'properties' => $properties]
            + array_diff_key($schema, ['type' => 1]);
    }

    /** @param  array<string, mixed>  $schema */
    private function nullable(array $schema): bool
    {
        return is_array($schema['type'] ?? null);
    }

    /**
     * @param  list<string>  $parts
     * @return array<string, mixed>
     */
    private function leaf(array $parts): array
    {
        $schema = ['type' => 'string'];
        $nullable = in_array('nullable', $parts, true);

        foreach ($parts as $part) {
            [$name, $arg] = array_pad(explode(':', $part, 2), 2, null);

            switch ($name) {
                case 'integer':
                    $schema['type'] = 'integer';
                    break;
                case 'numeric':
                case 'decimal':
                    $schema['type'] = 'string';
                    $schema['description'] = 'Decimal string';
                    break;
                case 'boolean':
                case 'accepted':
                    $schema['type'] = 'boolean';
                    break;
                case 'array':
                    $schema['type'] = 'array';
                    break;
                case 'email':
                    $schema['format'] = 'email';
                    break;
                case 'uuid':
                    $schema['format'] = 'uuid';
                    break;
                case 'date':
                case 'date_format':
                    $schema['format'] = $arg !== null && str_contains($arg, 'H') ? 'date-time' : 'date';
                    break;
                case 'max':
                    $schema[match ($schema['type']) {
                        'string' => 'maxLength', 'array' => 'maxItems', default => 'maximum'
                    }] = (int) $arg;
                    break;
                case 'min':
                    $schema[match ($schema['type']) {
                        'string' => 'minLength', 'array' => 'minItems', default => 'minimum'
                    }] = (int) $arg;
                    break;
                case 'in':
                    $schema['enum'] = array_map(fn (string $value): string => trim($value, '"'), array_map('strval', str_getcsv((string) $arg, ',', '"', '')));
                    break;
            }
        }

        if ($nullable) {
            $schema['type'] = [$schema['type'], 'null'];
        }

        return $schema;
    }
}
