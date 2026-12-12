<?php

namespace Database\Seeders\Demo;

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Employee;
use App\Domain\Identity\Models\Organization;
use App\Domain\Identity\Models\User;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * The business itself: branches and the people in them, then the menu with its
 * recipes, the ingredients, suppliers and the kinds of spending. Master data is
 * saved through the API as the owner, the way the screens would.
 */
final class Setup
{
    /** Branches: key => [code, name, address, phone, share of the busiest branch, orders a day, tables] */
    private const BRANCHES = [
        'menteng' => ['JKT01', 'Cabang Menteng', 'Jl. HOS Cokroaminoto No. 21, Menteng, Jakarta Pusat', '021-3900011', 1.0, 34, 8],
        'kemang' => ['JKT02', 'Cabang Kemang', 'Jl. Kemang Raya No. 45, Jakarta Selatan', '021-7190022', 0.8, 28, 6],
        'dago' => ['BDG01', 'Cabang Dago', 'Jl. Ir. H. Juanda No. 118, Bandung', '022-2500033', 0.65, 22, 6],
    ];

    private const MANAGERS = ['menteng' => 'Rina Kusuma', 'kemang' => 'Agus Prasetyo', 'dago' => 'Siti Nurhaliza'];

    private const CASHIERS = [
        'menteng' => ['Dimas Pratama', 'Putri Ayu'],
        'kemang' => ['Fajar Nugroho', 'Maya Lestari'],
        'dago' => ['Rizky Hakim', 'Nabila Zahra'],
    ];

    private const BARISTAS = [
        'menteng' => ['Bayu Saputra', 'Citra Wulandari'],
        'kemang' => ['Eko Wijaya', 'Laras Ningrum'],
        'dago' => ['Hendra Gunawan', 'Intan Permata'],
    ];

    /** Ingredient: key => [name, base unit, purchase unit, price per purchase unit, stock to keep at the busiest branch, supplier] */
    public const INGREDIENTS = [
        'beans' => ['Biji kopi house blend', 'g', 'kg', 180000, 9000, 'kopi'],
        'milk' => ['Susu segar', 'ml', 'l', 19000, 40000, 'susu'],
        'oat' => ['Susu oat', 'ml', 'l', 48000, 6000, 'susu'],
        'palm' => ['Sirup gula aren', 'ml', 'l', 42000, 5000, 'bahan'],
        'vanilla' => ['Sirup vanila', 'ml', 'l', 65000, 2000, 'bahan'],
        'matcha' => ['Matcha bubuk', 'g', 'kg', 420000, 1500, 'bahan'],
        'cocoa' => ['Cokelat bubuk', 'g', 'kg', 125000, 2500, 'bahan'],
        'tea' => ['Teh hitam', 'g', 'kg', 95000, 1500, 'bahan'],
        'lemon' => ['Lemon', 'pcs', 'pcs', 3500, 60, 'bahan'],
        'sugar' => ['Gula pasir', 'g', 'kg', 17000, 4000, 'bahan'],
        'flour' => ['Tepung terigu', 'g', 'kg', 13000, 4000, 'bahan'],
        'butter' => ['Mentega', 'g', 'kg', 95000, 2500, 'bahan'],
        'eggs' => ['Telur', 'pcs', 'pcs', 2600, 120, 'bahan'],
        'banana' => ['Pisang', 'pcs', 'pcs', 2000, 30, 'bahan'],
        'cups' => ['Gelas plastik 16oz', 'pcs', 'pcs', 900, 500, 'kemasan'],
        'ice' => ['Es batu', 'g', 'kg', 3000, 20000, 'kemasan'],
        'croissant' => ['Croissant beku', 'pcs', 'pcs', 9500, 60, 'bahan'],
        'water' => ['Air mineral botol', 'pcs', 'pcs', 3500, 80, 'kemasan'],
    ];

    private const SUPPLIERS = [
        'kopi' => ['PT Kopi Nusantara', 'Budi Santoso', '0812-3456-7001'],
        'susu' => ['CV Susu Segar Lembang', 'Ani Rahmawati', '0813-4567-7002'],
        'bahan' => ['Toko Bahan Sentosa', 'Hendri Tan', '0821-5678-7003'],
        'kemasan' => ['UD Kemasan Mandiri', 'Joko Widodo', '0856-6789-7004'],
    ];

    private const EXPENSE_CATEGORIES = ['Sewa tempat', 'Listrik dan air', 'Perlengkapan', 'Perawatan alat', 'Pemasaran', 'Transportasi', 'Lain-lain'];

    /**
     * Products: category => [[name, prepared, takes modifiers, popularity, [[variant, price, recipe, typed cost]]]].
     * A recipe is [[ingredient, quantity]] in the ingredient's own unit.
     */
    private const MENU = [
        'Kopi' => [
            ['Espresso', true, false, 3, [['Single', 18000, [['beans', 9]]], ['Double', 24000, [['beans', 18]]]]],
            ['Americano', true, true, 12, [['Hot', 22000, [['beans', 18]]], ['Iced', 24000, [['beans', 18], ['ice', 150], ['cups', 1]]]]],
            ['Cappuccino', true, true, 8, [['Hot', 28000, [['beans', 18], ['milk', 120]]]]],
            ['Cafe Latte', true, true, 14, [['Hot', 28000, [['beans', 18], ['milk', 180]]], ['Iced', 30000, [['beans', 18], ['milk', 150], ['ice', 120], ['cups', 1]]]]],
            ['Es Kopi Susu Gula Aren', true, true, 22, [
                ['Reguler', 24000, [['beans', 18], ['milk', 120], ['palm', 20], ['ice', 120], ['cups', 1]]],
                ['Besar', 29000, [['beans', 27], ['milk', 170], ['palm', 30], ['ice', 150], ['cups', 1]]],
            ]],
        ],
        'Non kopi' => [
            ['Matcha Latte', true, true, 7, [['Hot', 30000, [['matcha', 8], ['milk', 180], ['sugar', 8]]], ['Iced', 32000, [['matcha', 8], ['milk', 150], ['sugar', 8], ['ice', 120], ['cups', 1]]]]],
            ['Cokelat', true, true, 5, [['Hot', 26000, [['cocoa', 20], ['milk', 180], ['sugar', 8]]], ['Iced', 28000, [['cocoa', 20], ['milk', 150], ['sugar', 8], ['ice', 120], ['cups', 1]]]]],
            ['Teh Tarik', true, false, 4, [['Reguler', 18000, [['tea', 4], ['milk', 80], ['sugar', 15]]]]],
            ['Lemon Tea', true, false, 5, [['Iced', 20000, [['tea', 4], ['lemon', 1], ['sugar', 15], ['ice', 120], ['cups', 1]]]]],
            ['Air Mineral', false, false, 4, [['Botol', 8000, [['water', 1]]]]],
        ],
        'Makanan' => [
            ['Croissant', false, false, 5, [['Plain', 28000, [['croissant', 1]]], ['Cokelat', 32000, [['croissant', 1], ['cocoa', 10]]]]],
            ['Banana Bread', false, false, 4, [['Potong', 25000, [['flour', 60], ['butter', 30], ['eggs', 1], ['sugar', 30], ['banana', 1]]]]],
            ['Nasi Goreng Kampung', true, false, 5, [['Porsi', 38000, [], 14000]]],
            ['Mie Goreng Telur', true, false, 4, [['Porsi', 34000, [], 12000]]],
        ],
    ];

    public function __construct(private readonly ApiClient $api) {}

    public function build(CarbonInterface $firstDay): World
    {
        $world = new World;
        $world->organization = Organization::query()->firstOrFail();
        $world->owner = User::query()->where('email', 'owner@lokalpos.test')->firstOrFail();

        $this->people($world, $firstDay);
        $this->catalog($world);
        $this->suppliers($world);

        return $world;
    }

    private function people(World $world, CarbonInterface $firstDay): void
    {
        $organization = $world->organization;
        $hired = $firstDay->copy()->subMonths(8)->toDateString();

        $branches = [];

        foreach (self::BRANCHES as $key => [$code, $name, $address, $phone]) {
            $branches[$key] = Branch::factory()->for($organization)->create([
                'code' => $code, 'name' => $name, 'address' => $address, 'phone' => $phone,
                'tax_rate' => '11', 'tax_inclusive' => false, 'tax_on_service' => true, 'service_charge_rate' => '5',
                'cash_rounding' => 100, 'cashier_discount_limit' => '10', 'allow_open_bill' => true, 'allow_negative_stock' => false,
            ]);
        }

        $world->admin = $this->person($organization, RoleName::Admin, 'Dewi Anggraini', 'admin@lokalpos.test', array_values($branches), $hired);

        foreach (self::BRANCHES as $key => [, , , , $scale, $orders]) {
            $branch = $branches[$key] ?? throw new RuntimeException('A branch was not created.');
            $manager = $this->person($organization, RoleName::Manager, self::MANAGERS[$key], "manager.{$key}@lokalpos.test", [$branch], $hired);
            $branch->update(['manager_employee_id' => $manager->employee?->id]);

            $cashiers = [];
            foreach (self::CASHIERS[$key] as $i => $name) {
                $cashiers[] = $this->person($organization, RoleName::Cashier, $name, 'kasir'.($i + 1).".{$key}@lokalpos.test", [$branch], $hired);
            }

            $baristas = [];
            foreach (self::BARISTAS[$key] as $i => $name) {
                $baristas[] = $this->person($organization, RoleName::Barista, $name, 'barista'.($i + 1).".{$key}@lokalpos.test", [$branch], $hired);
            }

            $world->crews[$key] = new BranchCrew($branch, $key, $manager, $cashiers, $baristas, $scale, $orders);
        }

        foreach ($world->crews as $key => $crew) {
            foreach (['Kasir 1', 'Kasir 2'] as $name) {
                $world->crews[$key]->registers[] = $this->api->post($world->owner, "/branches/{$crew->branch->id}/cash-registers", ['name' => $name, 'is_active' => true])->id();
            }

            for ($table = 1; $table <= self::BRANCHES[$key][6]; $table++) {
                $world->crews[$key]->tables[] = $this->api->post($world->owner, "/branches/{$crew->branch->id}/tables", ['name' => "Meja {$table}", 'is_active' => true])->id();
            }
        }
    }

    /** @param  list<Branch>  $branches */
    private function person(Organization $organization, RoleName $role, string $name, string $email, array $branches, string $hired): User
    {
        $user = User::factory()->for($organization)->create(['name' => $name, 'email' => $email]);
        $user->assignRole($role->value);

        $employee = Employee::factory()->make(['organization_id' => $organization->id, 'name' => $name, 'hired_at' => $hired]);
        $employee->user_id = $user->id;
        $employee->save();
        $employee->branches()->sync(array_map(fn (Branch $branch): int => $branch->id, $branches));

        return $user->load('employee');
    }

    private function catalog(World $world): void
    {
        $owner = $world->owner;

        foreach (self::INGREDIENTS as $key => [$name, $unit]) {
            $world->ingredients[$key] = $this->must($this->api->post($owner, '/ingredients', ['name' => $name, 'unit' => $unit, 'is_active' => true]), "ingredient {$name}")->id();
        }

        $group = $this->must($this->api->post($owner, '/modifier-groups', [
            'name' => 'Tambahan', 'min_select' => 0, 'max_select' => 2,
            'modifiers' => [
                ['name' => 'Extra shot', 'price' => '5000', 'is_active' => true],
                ['name' => 'Susu oat', 'price' => '7000', 'is_active' => true],
                ['name' => 'Sirup vanila', 'price' => '4000', 'is_active' => true],
            ],
        ]), 'modifier group');
        $ids = array_map(fn (array $modifier): int => (int) $modifier['id'], (array) $group->get('data.modifiers'));
        $world->modifiers = ['shot' => $ids[0], 'oat' => $ids[1], 'vanilla' => $ids[2]];

        $ing = $world->ingredients;
        $this->must($this->api->put($owner, "/modifiers/{$ids[0]}/recipe", ['items' => [['ingredient_id' => $ing['beans'], 'quantity' => '9', 'unit' => 'g']]]), 'extra shot recipe');
        $this->must($this->api->put($owner, "/modifiers/{$ids[1]}/recipe", ['items' => [['ingredient_id' => $ing['oat'], 'replaces_ingredient_id' => $ing['milk']]]]), 'oat recipe');
        $this->must($this->api->put($owner, "/modifiers/{$ids[2]}/recipe", ['items' => [['ingredient_id' => $ing['vanilla'], 'quantity' => '15', 'unit' => 'ml']]]), 'vanilla recipe');

        foreach (self::MENU as $category => $products) {
            $categoryId = $this->must($this->api->post($owner, '/categories', ['name' => $category]), "category {$category}")->id();

            foreach ($products as [$name, $prepared, $mods, $weight, $variants]) {
                $made = $this->must($this->api->post($owner, '/products', [
                    'category_id' => $categoryId,
                    'name' => $name,
                    'needs_preparation' => $prepared,
                    'is_active' => true,
                    'modifier_group_ids' => $mods ? [(int) $group->id()] : [],
                    'variants' => array_map(fn (array $variant, int $index): array => [
                        'name' => $variant[0], 'price' => (string) $variant[1], 'manual_cost' => $this->typedCost($variant),
                        'is_default' => $index === 0, 'is_active' => true,
                    ], $variants, array_keys($variants)),
                ]), "product {$name}");

                foreach ((array) $made->get('data.variants') as $index => $variant) {
                    [, $price, $recipe] = $variants[$index];

                    if ($recipe !== []) {
                        $this->must($this->api->put($owner, "/variants/{$variant['id']}/recipe", ['items' => array_map(
                            fn (array $line): array => ['ingredient_id' => $ing[$line[0]], 'quantity' => (string) $line[1], 'unit' => self::INGREDIENTS[$line[0]][1]],
                            $recipe,
                        )]), "recipe {$name}");
                    }

                    $world->menu[] = [
                        'variant_id' => (int) $variant['id'], 'product' => $name, 'category' => $category, 'price' => $price,
                        'prepared' => $prepared, 'mods' => $mods, 'weight' => $weight, 'first' => $index === 0,
                    ];
                }
            }
        }

        $this->branchMenus($world);

        foreach (self::EXPENSE_CATEGORIES as $name) {
            $world->expenseCategories[$name] = $this->must($this->api->post($owner, '/expense-categories', ['name' => $name, 'is_active' => true]), "expense category {$name}")->id();
        }
    }

    /** Kemang charges a little more for its signature drink; Dago has no kitchen for rice and noodles. */
    private function branchMenus(World $world): void
    {
        foreach ($world->menu as $item) {
            if ($item['product'] === 'Es Kopi Susu Gula Aren') {
                $this->must($this->api->put($world->owner, "/branches/{$world->crews['kemang']->branch->id}/catalog/{$item['variant_id']}", ['price' => (string) ($item['price'] + 2000), 'is_available' => true]), 'kemang price');
            }

            if (in_array($item['product'], ['Nasi Goreng Kampung', 'Mie Goreng Telur'], true)) {
                $this->must($this->api->put($world->owner, "/branches/{$world->crews['dago']->branch->id}/catalog/{$item['variant_id']}", ['price' => null, 'is_available' => false]), 'dago availability');
            }
        }
    }

    private function suppliers(World $world): void
    {
        foreach (self::SUPPLIERS as $key => [$name, $contact, $phone]) {
            $world->suppliers[$key] = $this->must($this->api->post($world->owner, '/suppliers', [
                'name' => $name, 'contact_name' => $contact, 'phone' => $phone, 'is_active' => true,
            ]), "supplier {$name}")->id();
        }
    }

    /**
     * The cost typed for a variant that has no recipe, if any.
     *
     * @param  array<int, mixed>  $variant
     */
    private function typedCost(array $variant): ?string
    {
        return isset($variant[3]) && is_int($variant[3]) ? (string) $variant[3] : null;
    }

    private function must(Reply $reply, string $what): Reply
    {
        if (! $reply->ok()) {
            throw new RuntimeException("Demo data: {$what} was refused ({$reply->status}): ".json_encode($reply->json));
        }

        return $reply;
    }
}
