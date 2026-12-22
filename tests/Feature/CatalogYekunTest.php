<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Resources\SubCategoryResource\Pages\CreateSubCategory;
use App\Filament\Resources\SubCategoryResource\Pages\EditSubCategory;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\SubCategory;
use App\Models\User;
use App\Services\ProductCard\CardImporter;
use App\Services\SearchService;
use App\Support\MaterialCatalog;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** TZ «Kataloq — yekun» (16.12.2026). */
class CatalogYekunTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_new_class_slug_comes_from_the_azerbaijani_name_not_the_group_id(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']), 'admin');
        $section = Category::create(['name' => ['az' => 'Bölmə'], 'slug' => 'bolme-x', 'is_active' => true]);
        $group = Category::create(['name' => ['az' => 'Qaz təchizatı'], 'slug' => 'qaz-x', 'parent_id' => $section->id, 'is_active' => true]);

        Livewire::test(CreateSubCategory::class)
            ->set('data.category_id', $group->id)
            ->set('data.name.az', 'Qaz sayğacları')
            ->set('data.name.ru', 'Газовые счётчики')
            ->set('data.name.en', 'Gas meters')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('qaz-saygaclari', SubCategory::query()->latest('id')->value('slug'));
    }
    // ── §2: protected import ────────────────────────────────────────────────

    /** A one-class card file: «Növ» (filter), «Rəng»; `$extra` adds fields. */
    private function cardFile(array $extra = [], string $name = 'Qaz sayğacları'): array
    {
        $opt = fn (string $slug, string $az) => ['value' => ['az' => $az, 'ru' => $az, 'en' => $az], 'slug' => $slug];

        return [
            'section' => 'bolme-x',
            'group' => ['slug' => 'qaz-x', 'name' => ['az' => 'Qaz', 'ru' => 'Газ', 'en' => 'Gas']],
            'classes' => [
                'qaz-saygaclari-x' => ['code' => 'Y1', 'name' => ['az' => $name, 'ru' => $name, 'en' => $name], 'sale' => 'unit', 'units' => ['piece'], 'fields' => [
                    ['slug' => 'kart-x-nov', 'name' => ['az' => 'Növ', 'ru' => 'Тип', 'en' => 'Type'], 'type' => 'dropdown', 'filter' => true, 'options' => [$opt('a', 'A'), $opt('b', 'B')]],
                    ['slug' => 'kart-x-reng', 'name' => ['az' => 'Rəng', 'ru' => 'Цвет', 'en' => 'Colour'], 'type' => 'dropdown', 'options' => [$opt('ag', 'Ağ')]],
                    ...$extra,
                ]],
            ],
        ];
    }

    private function pivot(string $field): ?object
    {
        return DB::table('attribute_sub_category')
            ->where('sub_category_id', SubCategory::where('slug', 'qaz-saygaclari-x')->value('id'))
            ->where('attribute_id', Attribute::where('slug', $field)->value('id'))
            ->first();
    }

    public function test_a_protected_import_keeps_what_the_admin_changed_and_adds_only_what_is_new(): void
    {
        Category::create(['name' => ['az' => 'Bölmə'], 'slug' => 'bolme-x', 'is_active' => true]);
        app(CardImporter::class)->import($this->cardFile());
        $class = SubCategory::where('slug', 'qaz-saygaclari-x')->firstOrFail();

        // The admin renames the class, switches it off, makes «Növ» required and removes «Rəng».
        $class->forceFill(['name' => ['az' => 'Qaz sayğacları (admin)'], 'is_active' => false])->save();
        DB::table('attribute_sub_category')->where('id', $this->pivot('kart-x-nov')->id)->update(['is_required' => true]);
        DB::table('attribute_sub_category')->where('id', $this->pivot('kart-x-reng')->id)->delete();

        $new = ['slug' => 'kart-x-olcu', 'name' => ['az' => 'Ölçü', 'ru' => 'Размер', 'en' => 'Size'], 'type' => 'decimal', 'unit' => 'mm'];
        $log = app(CardImporter::class)->protect()->import($this->cardFile([$new], 'Qaz sayğacları (fayl)'));

        $class->refresh();
        $this->assertSame('Qaz sayğacları (admin)', $class->getTranslation('name', 'az'));
        $this->assertFalse($class->is_active);
        $this->assertTrue((bool) $this->pivot('kart-x-nov')->is_required);
        $this->assertNull($this->pivot('kart-x-reng'), 'a field the admin removed is not added back');
        $this->assertNotNull($this->pivot('kart-x-olcu'), 'a field new in the file is added');
        $this->assertContains('  ! qaz-saygaclari-x: «kart-x-nov» changed in admin — kept', $log);
        $this->assertContains('  ! qaz-saygaclari-x: «kart-x-reng» removed in admin — not added back', $log);
    }

    public function test_a_card_imported_before_protected_mode_takes_the_file_as_its_baseline(): void
    {
        Category::create(['name' => ['az' => 'Bölmə'], 'slug' => 'bolme-x', 'is_active' => true]);
        app(CardImporter::class)->import($this->cardFile());
        $class = SubCategory::where('slug', 'qaz-saygaclari-x')->firstOrFail();
        // Imported by the old importer: no record of what was imported.
        $settings = $class->card_settings;
        unset($settings['imported']);
        $class->forceFill(['card_settings' => $settings])->save();
        DB::table('attribute_sub_category')->where('id', $this->pivot('kart-x-reng')->id)->delete();

        $new = ['slug' => 'kart-x-olcu', 'name' => ['az' => 'Ölçü', 'ru' => 'Размер', 'en' => 'Size'], 'type' => 'decimal'];
        app(CardImporter::class)->protect()->fresh(['kart-x-olcu'])->import($this->cardFile([$new]));

        $this->assertNull($this->pivot('kart-x-reng'));
        $this->assertNotNull($this->pivot('kart-x-olcu'));
    }

    // ── §6.1 / §5 / §8 / §10 ───────────────────────────────────────────────

    public function test_an_empty_section_still_shows_its_groups(): void
    {
        $section = Category::create(['name' => ['az' => 'Alətlər və avadanlıq'], 'slug' => 'aletler-x', 'is_active' => true]);
        Category::create(['name' => ['az' => 'Elektrik alətləri'], 'slug' => 'elektrik-aletleri-x', 'parent_id' => $section->id, 'is_active' => true]);

        $this->get('/catalog?section=aletler-x')
            ->assertOk()
            ->assertSee('cat-tiles', false)
            ->assertSee('Elektrik alətləri')
            ->assertSee(t('catalog.empty_section'));
    }

    public function test_a_switched_off_class_redirects_to_its_target_and_hands_over_its_products(): void
    {
        $section = Category::create(['name' => ['az' => 'Bölmə'], 'slug' => 'bolme-x', 'is_active' => true]);
        $group = Category::create(['name' => ['az' => 'Hovuzlar'], 'slug' => 'hovuzlar-x', 'parent_id' => $section->id, 'is_active' => true]);
        $old = SubCategory::create(['category_id' => $group->id, 'slug' => 'kohne-x', 'name' => ['az' => 'Köhnə'], 'is_active' => false]);
        $target = SubCategory::create(['category_id' => $group->id, 'slug' => 'yeni-x', 'name' => ['az' => 'Yeni'], 'is_active' => true]);
        $product = Product::create([
            'user_id' => User::factory()->seller()->create()->id, 'category_id' => $group->id, 'sub_category_id' => $old->id,
            'name' => ['az' => 'Nasos'], 'description' => ['az' => ''], 'slug' => 'nasos-x',
            'price' => 10, 'stock' => 5, 'unit' => 'piece', 'is_visible' => true, 'is_approved' => true,
        ]);

        $old->setRedirectTarget('group', 'hovuzlar-x');
        $old->save();
        $this->get('/catalog?class=kohne-x')->assertStatus(301)->assertRedirect(route('catalog', ['group' => 'hovuzlar-x']));
        $this->assertSame(0, $old->moveProductsToRedirectTarget(), 'a group target moves no products');

        $old->setRedirectTarget('class', 'yeni-x');
        $old->save();
        $this->get('/catalog?class=kohne-x')->assertStatus(301)->assertRedirect(route('catalog', ['class' => 'yeni-x']));
        $this->assertSame(1, $old->moveProductsToRedirectTarget());
        $this->assertSame($target->id, $product->fresh()->sub_category_id);
    }

    public function test_the_material_page_groups_one_material_across_classes(): void
    {
        $section = Category::create(['name' => ['az' => 'Mebel'], 'slug' => 'mebel-x', 'is_active' => true]);
        $group = Category::create(['name' => ['az' => 'Hissələr'], 'slug' => 'hisseler-x', 'parent_id' => $section->id, 'is_active' => true]);
        $class = SubCategory::create(['category_id' => $group->id, 'slug' => 'mebel-tezgahlari', 'name' => ['az' => 'Mebel tezgahları'], 'is_active' => true]);
        $attribute = app(CardImporter::class)->ensureAttribute(MaterialCatalog::field('tezgah-materiali'));
        $class->attributes()->attach($attribute->id, ['is_filterable' => true, 'sort_order' => 1]);
        $product = Product::create([
            'user_id' => User::factory()->seller()->create()->id, 'category_id' => $group->id, 'sub_category_id' => $class->id,
            'name' => ['az' => 'Corian tezgah'], 'description' => ['az' => ''], 'slug' => 'corian-x',
            'price' => 300, 'stock' => 2, 'unit' => 'piece', 'is_visible' => true, 'is_approved' => true,
        ]);
        $product->attributeValues()->create(['attribute_id' => $attribute->id, 'attribute_option_id' => $attribute->options()->where('slug', 'akril-das')->value('id')]);

        $this->get('/catalog?material=akril-das')
            ->assertOk()
            ->assertSee('Corian tezgah')
            ->assertSee('Mebel tezgahları');
        $this->get('/catalog?material=kvars-aqlomerat')->assertOk()->assertDontSee('Corian tezgah');
        $this->get('/catalog?material=yoxdur')->assertNotFound();
    }

    public function test_material_words_in_any_alphabet_resolve_to_the_dictionary(): void
    {
        $this->assertSame('akril-das', SearchService::materialSuggestions('akril daş tezgah')[0]);
        $this->assertSame('akril-das', SearchService::materialSuggestions('Corian')[0]);
        $this->assertSame('kvars-aqlomerat', SearchService::materialSuggestions('кварц')[0]);
        $this->assertSame([], SearchService::materialSuggestions('laminat'));
    }

    // ── §9 ─────────────────────────────────────────────────────────────────

    public function test_the_seller_form_offers_only_live_classes_with_their_search_text(): void
    {
        $live = Category::create(['name' => ['az' => 'Santexnika'], 'slug' => 'santex-x', 'is_active' => true]);
        $off = Category::create(['name' => ['az' => 'Köhnə bölmə'], 'slug' => 'kohne-bolme-x', 'is_active' => false]);
        $group = Category::create(['name' => ['az' => 'Çanaqlar'], 'slug' => 'canaqlar-x', 'parent_id' => $live->id, 'is_active' => true]);
        $orphan = Category::create(['name' => ['az' => 'Yetim qrup'], 'slug' => 'yetim-x', 'parent_id' => $off->id, 'is_active' => true]);
        $class = SubCategory::create(['category_id' => $group->id, 'slug' => 'metbex-canaqlari', 'name' => ['az' => 'Mətbəx çanaqları'], 'is_active' => true]);
        SubCategory::create(['category_id' => $orphan->id, 'slug' => 'gizli-x', 'name' => ['az' => 'Gizli sinif'], 'is_active' => true]);
        DB::table('search_synonyms')->insert(['sub_category_id' => $class->id, 'phrase' => 'moyka', 'locale' => 'az', 'created_at' => now(), 'updated_at' => now()]);

        $html = $this->actingAs(User::factory()->seller()->create())
            ->get('/business/products/create')
            ->assertOk()
            ->assertSee('pClassSearch', false)
            ->getContent();
        preg_match('#<script[^>]*id="comboData"[^>]*>(.*?)</script>#s', $html, $m);
        $data = json_decode($m[1] ?? '{}', true);

        $classes = collect($data['classes'] ?? [])->keyBy('name');
        $this->assertTrue($classes->has('Mətbəx çanaqları'));
        $this->assertStringContainsString('moyka', $classes['Mətbəx çanaqları']['q']);
        $this->assertStringContainsString('santexnika', $classes['Mətbəx çanaqları']['q']);
        $this->assertFalse($classes->has('Gizli sinif'), 'a class under a switched-off section is hidden');
        $this->assertNotContains('Yetim qrup', collect($data['groups'])->pluck('name')->all());
    }
    public function test_switching_a_class_off_in_the_admin_with_a_target_moves_its_products(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']), 'admin');
        $section = Category::create(['name' => ['az' => 'Bölmə'], 'slug' => 'bolme-x', 'is_active' => true]);
        $group = Category::create(['name' => ['az' => 'Mebel'], 'slug' => 'mebel-x', 'parent_id' => $section->id, 'is_active' => true]);
        $old = SubCategory::create(['category_id' => $group->id, 'slug' => 'bar-stulu-x', 'name' => ['az' => 'Bar stulu', 'ru' => 'Барный стул', 'en' => 'Bar stool'], 'is_active' => true]);
        $target = SubCategory::create(['category_id' => $group->id, 'slug' => 'stullar-x', 'name' => ['az' => 'Stullar'], 'is_active' => true]);
        $product = Product::create([
            'user_id' => User::factory()->seller()->create()->id, 'category_id' => $group->id, 'sub_category_id' => $old->id,
            'name' => ['az' => 'Bar stulu A'], 'description' => ['az' => ''], 'slug' => 'bar-a-x',
            'price' => 50, 'stock' => 3, 'unit' => 'piece', 'is_visible' => true, 'is_approved' => true,
        ]);

        Livewire::test(EditSubCategory::class, ['record' => $old->getRouteKey()])
            ->set('data.is_active', false)
            ->set('data.redirect_to', 'class:stullar-x')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('stullar-x', $old->fresh()->card_settings['merged_into']);
        $this->assertSame($target->id, $product->fresh()->sub_category_id);
        $this->get('/catalog?class=bar-stulu-x')->assertStatus(301)->assertRedirect(route('catalog', ['class' => 'stullar-x']));
    }

    public function test_the_new_specialties_are_offered_at_registration(): void
    {
        // Another test class may have truncated the migration-seeded rows: run the step again
        // (it is idempotent — that is part of what is checked).
        $migration = require database_path('migrations/2026_12_22_120000_apply_katalog_yekun.php');
        (fn () => $this->specialties())->call($migration);
        (fn () => $this->specialties())->call($migration);
        $this->assertSame(1, DB::table('specialist_specialties')->where('slug', 'kamin-ustasi')->count());

        foreach (['kamin-ustasi', 'qaz-ustasi', 'sauna-ustasi', 'gunes-paneli-qurasdiricisi', 'pilleken-ve-meheccer-ustasi'] as $slug) {
            $this->assertDatabaseHas('specialist_specialties', ['slug' => $slug, 'is_active' => true]);
        }
        $this->get('/register?role=master')->assertOk()->assertSee('Kamin ustası')->assertSee('Pilləkən və məhəccər ustası');
    }
}
