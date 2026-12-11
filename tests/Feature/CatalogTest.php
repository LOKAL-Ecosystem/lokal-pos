<?php

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Organization;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function category(Organization $organization, string $name = 'Kopi'): Category
{
    $category = new Category(['name' => $name]);
    $category->organization_id = $organization->id;
    $category->save();

    return $category;
}

/** @param array<string, mixed> $overrides */
function productPayload(Category $category, array $overrides = []): array
{
    return [
        'category_id' => $category->id,
        'name' => 'Es Kopi Susu',
        'needs_preparation' => true,
        'is_active' => true,
        'modifier_group_ids' => [],
        'variants' => [
            ['name' => 'Reguler', 'sku' => 'EKS-R', 'price' => '22000', 'manual_cost' => '8000', 'is_default' => true, 'is_active' => true],
            ['name' => 'Besar', 'sku' => 'EKS-L', 'price' => '27000', 'manual_cost' => null, 'is_default' => false, 'is_active' => true],
        ],
        ...$overrides,
    ];
}

test('the owner builds a product with variants and modifiers', function () {
    ['organization' => $org, 'owner' => $owner] = business();

    $group = $this->actingAs($owner)->postJson('/api/v1/modifier-groups', [
        'name' => 'Tambahan', 'min_select' => 0, 'max_select' => 2,
        'modifiers' => [['name' => 'Extra shot', 'price' => '5000', 'is_active' => true]],
    ])->assertCreated()->json('data.id');

    $this->actingAs($owner)->postJson('/api/v1/products', productPayload(category($org), ['modifier_group_ids' => [$group]]))
        ->assertCreated()
        ->assertJsonPath('data.variants.0.price', '22000.00')
        ->assertJsonPath('data.modifier_group_ids', [$group]);

    $this->assertDatabaseHas('activity_logs', ['action' => 'variant.created']);
});

test('exactly one active variant is the default', function (array $flags) {
    ['organization' => $org, 'owner' => $owner] = business();
    $payload = productPayload(category($org));

    foreach ($flags as $i => [$default, $active]) {
        $payload['variants'][$i]['is_default'] = $default;
        $payload['variants'][$i]['is_active'] = $active;
    }

    $this->actingAs($owner)->postJson('/api/v1/products', $payload)->assertJsonValidationErrors('variants');
})->with([
    'none' => [[[false, true], [false, true]]],
    'two' => [[[true, true], [true, true]]],
    'inactive' => [[[true, false], [false, true]]],
]);

test('removed variants are kept for history and their SKU stays taken', function () {
    ['organization' => $org, 'owner' => $owner] = business();
    $category = category($org);
    $product = $this->actingAs($owner)->postJson('/api/v1/products', productPayload($category))->json('data');

    $payload = productPayload($category, ['variants' => [
        [...productPayload($category)['variants'][0], 'id' => $product['variants'][0]['id'], 'price' => '23000'],
    ]]);

    $this->actingAs($owner)->putJson("/api/v1/products/{$product['id']}", $payload)
        ->assertOk()
        ->assertJsonCount(1, 'data.variants')
        ->assertJsonPath('data.variants.0.price', '23000.00');

    $this->assertSoftDeleted('product_variants', ['sku' => 'EKS-L']);

    $payload = productPayload($category, ['name' => 'Lain', 'variants' => [
        [...productPayload($category)['variants'][1], 'is_default' => true],
    ]]);

    $this->actingAs($owner)->postJson('/api/v1/products', $payload)->assertJsonValidationErrors('variants.0.sku');
});

test('a variant of another product cannot be taken over', function () {
    ['organization' => $org, 'owner' => $owner] = business();
    $category = category($org);
    $first = $this->actingAs($owner)->postJson('/api/v1/products', productPayload($category))->json('data');
    $payload = productPayload($category, ['name' => 'Lain']);
    $payload['variants'] = [['id' => $first['variants'][0]['id'], 'name' => 'X', 'price' => '1', 'is_default' => true, 'is_active' => true]];

    $this->actingAs($owner)->postJson('/api/v1/products', $payload)->assertJsonValidationErrors('variants.0.id');
});

test('only catalog managers touch the central catalog', function (RoleName $role) {
    ['organization' => $org, 'a' => $a] = business();
    $user = staff($role, $org, $a);

    $this->actingAs($user)->getJson('/api/v1/products')->assertForbidden();
    $this->actingAs($user)->postJson('/api/v1/products', productPayload(category($org)))->assertForbidden();
    $this->actingAs($user)->postJson('/api/v1/categories', ['name' => 'Teh'])->assertForbidden();
})->with([RoleName::Manager, RoleName::Cashier, RoleName::Barista]);

test('another business cannot see or use this catalog', function () {
    ['organization' => $org, 'owner' => $owner] = business();
    $category = category($org);
    $product = $this->actingAs($owner)->postJson('/api/v1/products', productPayload($category))->json('data');
    ['owner' => $stranger] = business();

    $this->actingAs($stranger)->getJson("/api/v1/products/{$product['id']}")->assertNotFound();
    $this->actingAs($stranger)->postJson('/api/v1/products', productPayload($category))
        ->assertJsonValidationErrors('category_id');
});

test('a category in use cannot be deleted', function () {
    ['organization' => $org, 'owner' => $owner] = business();
    $category = category($org);
    $product = $this->actingAs($owner)->postJson('/api/v1/products', productPayload($category))->json('data.id');

    $this->actingAs($owner)->deleteJson("/api/v1/categories/{$category->id}")
        ->assertConflict()
        ->assertJsonPath('code', 'conflict');

    $this->actingAs($owner)->deleteJson("/api/v1/products/{$product}")->assertNoContent();
    $this->actingAs($owner)->deleteJson("/api/v1/categories/{$category->id}")->assertNoContent();
    // The name becomes available again.
    $this->actingAs($owner)->postJson('/api/v1/categories', ['name' => 'Kopi'])->assertCreated();
});

test('a branch can override price and availability for itself only', function () {
    ['organization' => $org, 'a' => $a, 'b' => $b, 'owner' => $owner] = business();
    $variant = $this->actingAs($owner)->postJson('/api/v1/products', productPayload(category($org)))->json('data.variants.0.id');
    $manager = staff(RoleName::Manager, $org, $a);

    $this->actingAs($manager)->putJson("/api/v1/branches/{$a->id}/catalog/{$variant}", ['price' => '25000', 'is_available' => false])
        ->assertNoContent();

    $this->actingAs($manager)->getJson("/api/v1/branches/{$a->id}/catalog")
        ->assertJsonPath('data.products.0.variants.0.price', '25000.00')
        ->assertJsonPath('data.products.0.variants.0.central_price', '22000.00')
        ->assertJsonPath('data.products.0.variants.0.is_available', false);

    $this->actingAs($owner)->getJson("/api/v1/branches/{$b->id}/catalog")
        ->assertJsonPath('data.products.0.variants.0.price', '22000.00')
        ->assertJsonPath('data.products.0.variants.0.is_available', true);

    $this->actingAs($manager)->putJson("/api/v1/branches/{$b->id}/catalog/{$variant}", ['price' => '1', 'is_available' => true])
        ->assertNotFound();

    // Back to the central price leaves no override behind.
    $this->actingAs($manager)->putJson("/api/v1/branches/{$a->id}/catalog/{$variant}", ['price' => null, 'is_available' => true]);
    $this->assertDatabaseCount('product_branch_settings', 0);
    $this->assertDatabaseHas('activity_logs', ['action' => 'catalog.branch_setting_updated', 'branch_id' => $a->id]);
});

test('a cashier reads the branch menu without cost figures and cannot change it', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    $variant = $this->actingAs($owner)->postJson('/api/v1/products', productPayload(category($org)))->json('data.variants.0.id');
    $cashier = staff(RoleName::Cashier, $org, $a);

    $menu = $this->actingAs($cashier)->getJson("/api/v1/branches/{$a->id}/catalog")->assertOk();
    expect($menu->getContent())->not->toContain('manual_cost');

    $this->actingAs($cashier)->putJson("/api/v1/branches/{$a->id}/catalog/{$variant}", ['price' => '1', 'is_available' => true])
        ->assertForbidden();
});

test('inactive products stay off the branch menu', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    $this->actingAs($owner)->postJson('/api/v1/products', productPayload(category($org), ['is_active' => false]));

    $this->actingAs($owner)->getJson("/api/v1/branches/{$a->id}/catalog")->assertJsonCount(0, 'data.products');
});

test('a product image is validated, stored and replaced', function () {
    Storage::fake('public');
    ['organization' => $org, 'owner' => $owner] = business();
    $id = $this->actingAs($owner)->postJson('/api/v1/products', productPayload(category($org)))->json('data.id');

    $this->actingAs($owner)->postJson("/api/v1/products/{$id}/image", ['image' => UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml')])
        ->assertJsonValidationErrors('image');

    $this->actingAs($owner)->postJson("/api/v1/products/{$id}/image", ['image' => UploadedFile::fake()->image('a.png', 200, 200)])->assertOk();
    $first = Product::query()->findOrFail($id)->image_path;
    Storage::disk('public')->assertExists($first);

    $this->actingAs($owner)->postJson("/api/v1/products/{$id}/image", ['image' => UploadedFile::fake()->image('b.jpg', 200, 200)])->assertOk();
    Storage::disk('public')->assertMissing($first);
});

test('a required choice needs enough active options', function () {
    ['owner' => $owner] = business();

    $this->actingAs($owner)->postJson('/api/v1/modifier-groups', [
        'name' => 'Gula', 'min_select' => 1, 'max_select' => 1,
        'modifiers' => [['name' => 'Normal', 'price' => '0', 'is_active' => false]],
    ])->assertJsonValidationErrors('min_select');
});
