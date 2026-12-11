<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Recipes\Actions\Consumption;
use App\Domain\Recipes\Models\RecipeItem;

/** Beans, two milks and a coffee with an extra-shot and an oat-milk modifier. */
function menu(): array
{
    $business = business();
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = $business;
    [$beans, $milk, $oat] = [ingredient($org), ingredient($org, 'Susu segar', 'ml'), ingredient($org, 'Susu oat', 'ml')];
    // 150/g, 20/ml, 40/ml.
    enter($owner, $a, 'manual_in', [
        line($beans, '1000', 'g', '150000'),
        line($milk, '1000', 'ml', '20000'),
        line($oat, '1000', 'ml', '40000'),
    ]);

    $group = test()->actingAs($owner)->postJson('/api/v1/modifier-groups', [
        'name' => 'Tambahan', 'min_select' => 0, 'max_select' => 2,
        'modifiers' => [
            ['name' => 'Extra shot', 'price' => '5000', 'is_active' => true],
            ['name' => 'Oat milk', 'price' => '8000', 'is_active' => true],
        ],
    ])->json('data');
    $product = test()->actingAs($owner)->postJson('/api/v1/products', productPayload(category($org), ['modifier_group_ids' => [$group['id']]]))->json('data');

    return [...$business, ...[
        'beans' => $beans, 'milk' => $milk, 'oat' => $oat,
        'product' => $product, 'group' => $group,
        'variant' => $product['variants'][0]['id'],
        'shot' => $group['modifiers'][0]['id'],
        'oatMilk' => $group['modifiers'][1]['id'],
    ]];
}

/** @return array<string, mixed> */
function used(int $ingredient, string $quantity, string $unit): array
{
    return ['ingredient_id' => $ingredient, 'quantity' => $quantity, 'unit' => $unit];
}

function recipeItem(int $ingredient, ?string $quantity, ?int $replaces = null): RecipeItem
{
    return new RecipeItem(['ingredient_id' => $ingredient, 'quantity' => $quantity, 'replaces_ingredient_id' => $replaces]);
}

test('replacements follow the variant quantity and cover additions', function () {
    $quantities = fn (array $used) => array_map(strval(...), $used);

    // 1 = beans, 2 = milk, 3 = oat milk.
    $variant = [recipeItem(1, '18'), recipeItem(2, '150')];
    $extraMilk = [recipeItem(2, '50')];
    $oat = [recipeItem(3, null, 2)];

    expect($quantities(Consumption::of($variant, [$oat])))->toBe([1 => '18.000', 3 => '150.000'])
        ->and($quantities(Consumption::of($variant, [$oat, $extraMilk])))->toBe([1 => '18.000', 3 => '200.000'])
        // Nothing to replace changes nothing.
        ->and($quantities(Consumption::of([recipeItem(1, '18')], [$oat])))->toBe([1 => '18.000']);
});

test('swaps do not chain into each other', function () {
    $used = Consumption::of([recipeItem(1, '10'), recipeItem(2, '20')], [[recipeItem(2, null, 1)], [recipeItem(3, null, 2)]]);

    expect(array_map(strval(...), $used))->toBe([2 => '10.000', 3 => '20.000']);
});

test('cost and margin come from the recipe and the ingredient prices', function () {
    ['owner' => $owner, 'a' => $a, 'beans' => $beans, 'milk' => $milk, 'oat' => $oat,
        'product' => $product, 'variant' => $variant, 'shot' => $shot, 'oatMilk' => $oatMilk] = menu();

    $this->actingAs($owner)->putJson("/api/v1/variants/{$variant}/recipe", ['items' => [
        used($beans->id, '0.018', 'kg'), used($milk->id, '150', 'ml'),
    ]])->assertNoContent();
    $this->actingAs($owner)->putJson("/api/v1/modifiers/{$shot}/recipe", ['items' => [used($beans->id, '9', 'g')]])->assertNoContent();
    $this->actingAs($owner)->putJson("/api/v1/modifiers/{$oatMilk}/recipe", ['items' => [
        ['ingredient_id' => $oat->id, 'replaces_ingredient_id' => $milk->id],
    ]])->assertNoContent();

    // 18 g × 150 + 150 ml × 20 = 5700 of a 22000 price.
    $this->actingAs($owner)->getJson("/api/v1/products/{$product['id']}/recipes?branch_id={$a->id}")
        ->assertOk()
        ->assertJsonPath('data.variants.0.cost', '5700.00')
        ->assertJsonPath('data.variants.0.cost_source', 'recipe')
        ->assertJsonPath('data.variants.0.margin', '16300.00')
        ->assertJsonPath('data.variants.0.margin_percent', '74.1')
        ->assertJsonPath('data.variants.0.modifiers.0.added_cost', '1350.00')
        // 150 ml of oat milk instead of fresh: 6000 - 3000.
        ->assertJsonPath('data.variants.0.modifiers.1.added_cost', '3000.00')
        // The second variant has no recipe and no manual cost.
        ->assertJsonPath('data.variants.1.cost', null)
        ->assertJsonPath('data.variants.1.modifiers.1.added_cost', null);

    $this->assertDatabaseHas('activity_logs', ['action' => 'recipe.updated']);
});

test('the manual cost stands in until there is a recipe, and again once it is removed', function () {
    ['owner' => $owner, 'beans' => $beans, 'product' => $product, 'variant' => $variant] = menu();
    $url = "/api/v1/products/{$product['id']}/recipes";

    $this->actingAs($owner)->getJson($url)->assertJsonPath('data.variants.0.cost', '8000.00')->assertJsonPath('data.variants.0.cost_source', 'manual');

    $this->actingAs($owner)->putJson("/api/v1/variants/{$variant}/recipe", ['items' => [used($beans->id, '10', 'g')]]);
    $this->actingAs($owner)->getJson($url)->assertJsonPath('data.variants.0.cost', '1500.00');

    $this->actingAs($owner)->putJson("/api/v1/variants/{$variant}/recipe", ['items' => []])->assertNoContent();
    $this->actingAs($owner)->getJson($url)->assertJsonPath('data.variants.0.cost_source', 'manual');
    $this->assertDatabaseCount('recipes', 0);
});

test('a branch is costed at its own price, and unbought ingredients are named', function () {
    ['organization' => $org, 'owner' => $owner, 'b' => $b, 'beans' => $beans, 'product' => $product, 'variant' => $variant] = menu();
    $cup = ingredient($org, 'Gelas', 'pcs');
    enter($owner, $b, 'manual_in', [line($beans, '1000', 'g', '210000')]);
    $this->actingAs($owner)->putJson("/api/v1/variants/{$variant}/recipe", ['items' => [used($beans->id, '10', 'g'), used($cup->id, '1', 'pcs')]]);
    $url = "/api/v1/products/{$product['id']}/recipes";

    $this->actingAs($owner)->getJson("{$url}?branch_id={$b->id}")
        ->assertJsonPath('data.variants.0.cost', '2100.00')
        ->assertJsonPath('data.variants.0.missing_cost', ['Gelas']);
    // Without a branch: weighted by stock on hand, (150000 + 210000) / 2000 g.
    $this->actingAs($owner)->getJson($url)->assertJsonPath('data.variants.0.cost', '1800.00');
});

test('recipes are validated', function () {
    ['owner' => $owner, 'beans' => $beans, 'milk' => $milk, 'variant' => $variant, 'oatMilk' => $oatMilk] = menu();
    $put = fn (string $url, array $items) => $this->actingAs($owner)->putJson($url, ['items' => $items]);
    $onVariant = "/api/v1/variants/{$variant}/recipe";
    $onModifier = "/api/v1/modifiers/{$oatMilk}/recipe";

    $put($onVariant, [used($beans->id, '1', 'ml')])->assertJsonValidationErrors('items.0.unit');
    $put($onVariant, [used($beans->id, '0', 'g')])->assertJsonValidationErrors('items.0.quantity');
    $put($onVariant, [used($beans->id, '1', 'g'), used($beans->id, '2', 'g')])->assertJsonValidationErrors('items.1.ingredient_id');
    $put($onVariant, [['ingredient_id' => $milk->id, 'replaces_ingredient_id' => $beans->id]])->assertJsonValidationErrors('items.0.replaces_ingredient_id');
    $put($onModifier, [['ingredient_id' => $milk->id, 'replaces_ingredient_id' => $beans->id]])->assertJsonValidationErrors('items.0.ingredient_id');
    $put($onModifier, [['ingredient_id' => $milk->id, 'replaces_ingredient_id' => $milk->id]])->assertUnprocessable();
    $put($onModifier, [['ingredient_id' => $milk->id]])->assertJsonValidationErrors('items.0.quantity');
});

test('recipes belong to those who manage the catalog', function () {
    ['organization' => $org, 'a' => $a, 'beans' => $beans, 'product' => $product, 'variant' => $variant, 'shot' => $shot] = menu();
    $manager = staff(RoleName::Manager, $org, $a);
    ['owner' => $stranger] = business();

    $this->actingAs($manager)->getJson("/api/v1/products/{$product['id']}/recipes")->assertForbidden();
    $this->actingAs($manager)->putJson("/api/v1/variants/{$variant}/recipe", ['items' => []])->assertForbidden();
    $this->actingAs($stranger)->putJson("/api/v1/variants/{$variant}/recipe", ['items' => []])->assertNotFound();
    $this->actingAs($stranger)->putJson("/api/v1/modifiers/{$shot}/recipe", ['items' => []])->assertNotFound();
});

test('an ingredient in a live recipe cannot be removed', function () {
    ['organization' => $org, 'owner' => $owner, 'product' => $product, 'variant' => $variant] = menu();
    $syrup = ingredient($org, 'Sirup', 'ml');
    $this->actingAs($owner)->putJson("/api/v1/variants/{$variant}/recipe", ['items' => [used($syrup->id, '10', 'ml')]]);

    $this->actingAs($owner)->deleteJson("/api/v1/ingredients/{$syrup->id}")->assertConflict();
    $this->actingAs($owner)->putJson("/api/v1/ingredients/{$syrup->id}", ['name' => 'Sirup', 'unit' => 'g', 'is_active' => true])
        ->assertJsonValidationErrors('unit');

    $this->actingAs($owner)->deleteJson("/api/v1/products/{$product['id']}")->assertNoContent();
    $this->actingAs($owner)->deleteJson("/api/v1/ingredients/{$syrup->id}")->assertNoContent();
});
