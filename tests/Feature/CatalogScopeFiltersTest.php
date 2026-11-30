<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Brand;
use App\Models\CatalogSlugRedirect;
use App\Models\Category;
use App\Models\Product;
use App\Models\SubCategory;
use App\Models\User;
use App\Services\ProductCard\CardImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TZ Elektrik / İqlim (30.11.2026): section and group pages filter by the card
 * attributes their products carry (no tile chips), the brand list keeps only brands
 * with products in view; the product page has the full breadcrumb, a min/max pair
 * reads as one range and every unit reads «/ ədəd».
 */
class CatalogScopeFiltersTest extends TestCase
{
    use RefreshDatabase;

    private Category $section;

    private Category $group;

    protected function setUp(): void
    {
        parent::setUp();

        $this->section = Category::create(['name' => ['az' => 'Elektrik'], 'slug' => 'elektrik-x', 'is_active' => true]);
        $n = fn (string $az) => ['az' => $az, 'ru' => $az, 'en' => $az];
        app(CardImporter::class)->import([
            'section' => 'elektrik-x',
            'groups' => [[
                'slug' => 'guc-x', 'name' => $n('Güc sistemləri'),
                'classes' => [
                    'acar-x' => ['name' => $n('Avtomatik açar'), 'sale' => 'unit', 'units' => ['piece'], 'fields' => [
                        ['slug' => 'kart-x-qutb', 'name' => $n('Qütb sayı'), 'type' => 'dropdown', 'filter' => true, 'options' => [
                            ['value' => $n('1P'), 'slug' => '1p'], ['value' => $n('3P'), 'slug' => '3p'], ['value' => $n('4P'), 'slug' => '4p'],
                        ]],
                        ['slug' => 'kart-x-qeyd', 'name' => $n('Qeyd'), 'type' => 'text'],
                        ['slug' => 'kart-x-v-min', 'name' => $n('Nominal gərginlik'), 'type' => 'decimal', 'unit' => 'V', 'rules' => ['lte' => 'kart-x-v-maks']],
                        ['slug' => 'kart-x-v-maks', 'name' => $n('Nominal gərginlik, maks'), 'type' => 'decimal', 'unit' => 'V'],
                    ]],
                    'kabel-x' => ['name' => $n('Kabel'), 'sale' => 'unit', 'units' => ['lm'], 'fields' => [
                        ['slug' => 'kart-x-damar', 'name' => $n('Damar materialı'), 'type' => 'dropdown', 'filter' => true, 'options' => [
                            ['value' => $n('Mis'), 'slug' => 'mis'], ['value' => $n('Alüminium'), 'slug' => 'aluminium'],
                        ]],
                    ]],
                ],
            ]],
        ]);
        $this->group = Category::where('slug', 'guc-x')->firstOrFail();
    }

    private function product(string $class, array $answers, ?Brand $brand = null, array $extra = []): Product
    {
        $sub = SubCategory::where('slug', $class)->firstOrFail();
        $product = Product::create(array_merge([
            'user_id' => User::factory()->seller()->create()->id, 'category_id' => $sub->category_id, 'sub_category_id' => $sub->id,
            'brand_id' => $brand?->id, 'name' => ['az' => 'Məhsul '.uniqid()], 'description' => ['az' => ''], 'slug' => 'p-'.uniqid(),
            'price' => 10, 'stock' => 5, 'unit' => 'piece', 'is_visible' => true, 'is_approved' => true,
        ], $extra));
        foreach ($answers as $slug => $answer) {
            $attribute = Attribute::where('slug', $slug)->with('options')->firstOrFail();
            $product->attributeValues()->create(is_numeric($answer)
                ? ['attribute_id' => $attribute->id, 'value_numeric' => $answer]
                : ['attribute_id' => $attribute->id, 'attribute_option_id' => $attribute->options->firstWhere('slug', $answer)->id]);
        }

        return $product;
    }

    public function test_a_section_and_group_page_filter_by_the_card_attributes_their_products_carry(): void
    {
        $abb = Brand::create(['name' => ['az' => 'ABB'], 'slug' => 'abb-x', 'is_active' => true, 'show_in_filters' => true]);
        Brand::create(['name' => ['az' => 'Kerama Marazzi'], 'slug' => 'kerama-x', 'is_active' => true, 'show_in_filters' => true]);
        $one = $this->product('acar-x', ['kart-x-qutb' => '1p'], $abb);
        $three = $this->product('acar-x', ['kart-x-qutb' => '3p']);
        $this->product('kabel-x', ['kart-x-damar' => 'mis']);

        foreach (['section' => 'elektrik-x', 'group' => 'guc-x'] as $param => $slug) {
            $page = $this->get('/catalog?'.$param.'='.$slug)->assertOk();
            $page->assertSee('data-attr-block="kart-x-qutb"', false)->assertSee('data-attr-block="kart-x-damar"', false);
            // Only the options some product has; no tile chips; only brands present here.
            $page->assertSee('data-opt="1p"', false)->assertSee('data-opt="3p"', false)->assertDontSee('data-opt="4p"', false)
                ->assertDontSee('data-opt="aluminium"', false);
            $page->assertDontSee('id="surfBlock"', false);
            $page->assertSee('data-brand="abb-x"', false)->assertDontSee('data-brand="kerama-x"', false);
        }

        $filtered = $this->get('/catalog?section=elektrik-x&attr[kart-x-qutb]=3p')->assertOk();
        $this->assertSame([$three->id], $filtered->viewData('products')->pluck('id')->all());
        $this->assertNotContains($one->id, $filtered->viewData('products')->pluck('id')->all());
    }

    public function test_a_page_without_branded_products_has_no_brand_block(): void
    {
        Brand::create(['name' => ['az' => 'Kerama Marazzi'], 'slug' => 'kerama-x', 'is_active' => true, 'show_in_filters' => true]);
        $this->product('acar-x', ['kart-x-qutb' => '1p']);

        $this->get('/catalog?section=elektrik-x')->assertOk()
            ->assertDontSee('id="brandBlock"', false)->assertDontSee('data-brand=', false);
    }

    public function test_a_renamed_slug_answers_301_and_the_importer_finds_the_old_one(): void
    {
        CatalogSlugRedirect::rename(CatalogSlugRedirect::CLASS_, 'acar-x', 'avtomatik-acar-x');
        CatalogSlugRedirect::rename(CatalogSlugRedirect::GROUP, 'guc-x', 'guc-sistemleri-x');

        $this->get('/catalog?class=acar-x&sort=new')->assertStatus(301)
            ->assertRedirect(route('catalog', ['sort' => 'new', 'class' => 'avtomatik-acar-x']));
        $this->get('/catalog?group=guc-x')->assertStatus(301)->assertRedirect(route('catalog', ['group' => 'guc-sistemleri-x']));
        $this->get('/catalog?class=avtomatik-acar-x')->assertOk();

        // A tree that still has the old slug: the import renames it instead of adding a twin.
        $class = SubCategory::where('slug', 'avtomatik-acar-x')->first();
        $class->forceFill(['slug' => 'acar-x'])->save();
        app(CardImporter::class)->import([
            'section' => 'elektrik-x',
            'groups' => [['slug' => 'guc-sistemleri-x', 'name' => ['az' => 'Güc sistemləri'], 'classes' => [
                'avtomatik-acar-x' => ['name' => ['az' => 'Avtomatik açar'], 'sale' => 'unit', 'units' => ['piece'], 'fields' => []],
            ]]],
        ]);
        $this->assertSame('avtomatik-acar-x', $class->fresh()->slug);
        $this->assertSame(1, SubCategory::where('name->az', 'Avtomatik açar')->count());
    }

    public function test_the_product_page_has_the_full_breadcrumb_one_range_row_and_a_slash_unit(): void
    {
        $product = $this->product('acar-x', ['kart-x-qutb' => '1p', 'kart-x-v-min' => '220', 'kart-x-v-maks' => '240']);

        $page = $this->get(route('product.show', $product->slug))->assertOk();

        foreach ([route('catalog'), route('catalog', ['section' => 'elektrik-x']), route('catalog', ['group' => 'guc-x']), route('catalog', ['class' => 'acar-x'])] as $href) {
            $page->assertSee('href="'.e($href).'"', false);
        }
        $page->assertSee('220–240 V')->assertDontSee('Nominal gərginlik, maks');
        $page->assertSee('/ ədəd');
    }
}
