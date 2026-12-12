<?php

use App\Support\Docs\OpenApi;
use Illuminate\Support\Facades\Artisan;

it('describes every API route, once, in OpenAPI 3.1', function () {
    $openApi = app(OpenApi::class);
    $spec = $openApi->build();

    expect($spec['openapi'])->toBe('3.1.0')
        ->and($spec['info']['title'])->toBe('Lokal POS API');

    $expected = [];

    foreach ($openApi->routes() as $route) {
        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $expected[] = $method.' /'.str_replace('api/v1/', '', $route->uri());
        }
    }

    $documented = [];
    $ids = [];

    foreach ($spec['paths'] as $path => $operations) {
        foreach ($operations as $verb => $operation) {
            $documented[] = strtoupper($verb).' '.$path;
            $ids[] = $operation['operationId'];

            // Every {parameter} in the path is declared, and nothing else is.
            preg_match_all('/\{(\w+)\}/', $path, $found);
            $declared = array_column($operation['parameters'] ?? [], 'name');
            expect($declared)->toEqualCanonicalizing($found[1], "$verb $path");
            expect($operation['summary'])->not->toBeEmpty();
        }
    }

    expect($documented)->toEqualCanonicalizing($expected)
        ->and($ids)->toHaveCount(count(array_unique($ids)));
});

it('documents the fields of request bodies from the Form Requests', function () {
    $spec = app(OpenApi::class)->build();

    $order = $spec['paths']['/branches/{branch}/orders']['post']['requestBody']['content']['application/json']['schema'];

    expect($order['properties'])->toHaveKeys(['type', 'items'])
        ->and($order['properties']['items']['type'])->toBe('array')
        ->and($order['properties']['items']['items']['properties'])->toHaveKey('variant_id')
        ->and($order['required'])->toContain('type');

    $withFields = 0;
    $bodies = 0;

    foreach ($spec['paths'] as $operations) {
        foreach ($operations as $operation) {
            if (isset($operation['requestBody'])) {
                $bodies++;
                $withFields += isset($operation['requestBody']['content']['application/json']['schema']['properties']) ? 1 : 0;
            }
        }
    }

    // A rule set that cannot be read without a request falls back to a bare object; that must stay rare.
    expect($withFields / $bodies)->toBeGreaterThan(0.85);
});

it('keeps docs/openapi.json in step with the routes', function () {
    expect(Artisan::call('api:docs', ['--check' => true]))->toBe(0);
});

it('serves the reference outside production only', function () {
    $this->get('/docs/api')->assertOk()->assertSee('Create order')->assertSee('/branches/{branch}/orders', false);
    $this->get('/docs/api/openapi.json')->assertOk()->assertJsonPath('openapi', '3.1.0');

    app()->detectEnvironment(fn () => 'production');

    $this->get('/docs/api')->assertNotFound();
});
