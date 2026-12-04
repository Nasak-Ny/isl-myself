<?php

use App\Models\Food;
use App\Models\User;
use Database\Seeders\FoodCatalogImageSeeder;
use Database\Seeders\FoodCatalogSeeder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('all bundled PNGs install at their shared catalog keys without changing the food records', function () {
    $disk = Storage::fake('public');
    $this->seed(FoodCatalogSeeder::class);
    $original = Food::query()->get()->keyBy('catalog_key');
    expect($original)->toHaveCount(28);

    $this->seed(FoodCatalogImageSeeder::class);

    $this->assertDatabaseCount('foods', 28);
    expect($disk->files('foods'))->toHaveCount(28);
    foreach (Food::query()->get() as $food) {
        $path = 'foods/'.$food->catalog_key.'.png';
        $seedAsset = database_path('seeders/assets/'.$path);
        expect($food->image_path)->toBe($path)
            ->and($disk->get($path))->toBe(File::get($seedAsset))
            ->and(array_slice(getimagesize($seedAsset), 0, 3))->toBe([320, 320, IMAGETYPE_PNG])
            ->and($food->getAttributes())->toMatchArray(array_diff_key($original[$food->catalog_key]->getAttributes(), ['image_path' => true]));
    }

    $banana = Food::query()->where('catalog_key', 'usda-sr-173944')->sole();
    $banana->forceFill(['image_path' => null])->save();
    $this->seed(FoodCatalogSeeder::class);
    expect($banana->fresh()->image_path)->toBeNull();
});

test('repeating image installation preserves runtime replacements custom associations and personal foods', function () {
    $disk = Storage::fake('public');
    $banana = Food::factory()->shared()->create(['catalog_key' => 'usda-sr-173944']);
    $rice = Food::factory()->shared()->create(['catalog_key' => 'usda-sr-169757', 'image_path' => 'foods/manual-rice.png']);
    $personal = Food::factory()->create(['name' => $banana->name, 'protein_g' => '2.345']);
    $replacement = File::get(database_path('seeders/assets/foods/usda-sr-169910.png'));
    $disk->put('foods/usda-sr-173944.png', $replacement);
    $disk->put('foods/manual-rice.png', $replacement);

    $this->seed(FoodCatalogImageSeeder::class);
    $this->seed(FoodCatalogImageSeeder::class);

    expect($disk->get('foods/usda-sr-173944.png'))->toBe($replacement)
        ->and($disk->get('foods/manual-rice.png'))->toBe($replacement)
        ->and($banana->fresh()->image_path)->toBe('foods/usda-sr-173944.png')
        ->and($rice->fresh()->image_path)->toBe('foods/manual-rice.png')
        ->and($personal->fresh()->image_path)->toBeNull()
        ->and($personal->fresh()->protein_g)->toBe('2.345');
    $this->assertDatabaseCount('foods', 3);
});

test('cards and details use the public disk URL and private copies display the fallback', function () {
    $disk = Storage::fake('public');
    $owner = User::factory()->onboarded()->create();
    $path = 'foods/usda-sr-173944.png';
    $disk->put($path, File::get(database_path('seeders/assets/'.$path)));
    $food = Food::factory()->shared()->create(['name' => 'Banana', 'image_path' => $path]);

    $page = Livewire::actingAs($owner)->test('pages::fitness.foods')
        ->assertSeeHtml('data-food-image="thumbnail"')
        ->assertSeeHtml('src="'.$disk->url($path).'"')
        ->call('showDetails', $food->id)
        ->assertSeeHtml('data-food-image="detail"')
        ->assertSeeHtml('alt="Illustration of Banana"');

    $page->call('closeDetails')->call('duplicateFood', $food->id)->assertHasNoErrors();
    $copy = $owner->foods()->sole();
    expect($copy->image_path)->toBeNull()
        ->and(Blade::render('<x-food-image :$food />', ['food' => $copy]))->toContain('<svg')->not->toContain('<img');
});

test('missing and untrusted image paths render the category fallback', function (string $path) {
    Storage::fake('public');
    $food = Food::factory()->shared()->make(['category' => 'eggs', 'image_path' => $path]);

    expect(Blade::render('<x-food-image :$food size="compact" />', ['food' => $food]))
        ->toContain('data-food-image="compact"', '<svg')->not->toContain('<img');
})->with([
    'missing PNG' => 'foods/missing.png',
    'absolute URL' => 'https://example.com/foods/egg.png',
    'absolute file path' => '/foods/egg.png',
    'traversal' => 'foods/../egg.png',
    'encoded traversal' => 'foods/%2e%2e%2fegg.png',
    'backslashes' => 'foods\\egg.png',
    'different directory' => 'uploads/egg.png',
    'wrong extension' => 'foods/egg.svg',
]);

test('a personal food draft cannot set an image path', function () {
    Storage::fake('public');
    $owner = User::factory()->onboarded()->create();

    Livewire::actingAs($owner)->test('pages::fitness.foods')->call('newFood')
        ->set('draft.name', 'Private egg')->set('draft.calories_kcal', '77')
        ->set('draft.image_path', 'foods/usda-sr-173424.png')->call('saveFood')->assertHasErrors('draft');

    expect((new Food)->isFillable('image_path'))->toBeFalse();
    $this->assertDatabaseCount('foods', 0);
});
