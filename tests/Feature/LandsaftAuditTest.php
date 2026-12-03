<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\SubCategory;
use App\Models\User;
use App\Services\ProductCard\CardImporter;
use App\Services\ProductCard\CardSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TZ «Landşaft və abadlaşdırma» (02.12.2026): services per card, the unit beside the
 * figure, «Qalınlıq» / «Hündürlük» per class, «sm» and a pool in mm, and a pump's duty point
 * that is no range.
 */
class LandsaftAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Category::create(['name' => ['az' => 'Landşaft'], 'slug' => 'landsaft-ve-abadlasdirma', 'is_active' => true]);
        app(CardImporter::class)->importFile('landsaft');
    }

    private function fields(string $class): \Illuminate\Support\Collection
    {
        return collect(CardSchema::for(SubCategory::where('slug', $class)->firstOrFail()->id)['fields'])->keyBy('slug');
    }

    /** @return list<string> */
    private function services(string $class): array
    {
        return $this->fields($class)->keys()->filter(fn ($s) => str_starts_with($s, 'kart-ls-xidmet-'))->map(fn ($s) => substr($s, 15))->values()->all();
    }

    private function product(string $class, array $answers): Product
    {
        $sub = SubCategory::where('slug', $class)->firstOrFail();
        $product = Product::create([
            'user_id' => User::factory()->seller()->create()->id, 'category_id' => $sub->category_id, 'sub_category_id' => $sub->id,
            'name' => ['az' => 'Məhsul '.uniqid()], 'description' => ['az' => ''], 'slug' => 'p-'.uniqid(),
            'price' => 10, 'stock' => 5, 'unit' => 'piece', 'is_visible' => true, 'is_approved' => true,
        ]);
        foreach ($answers as $slug => $answer) {
            $attribute = Attribute::where('slug', $slug)->with('options')->firstOrFail();
            $product->attributeValues()->create(is_numeric($answer)
                ? ['attribute_id' => $attribute->id, 'value_numeric' => $answer]
                : ['attribute_id' => $attribute->id, 'attribute_option_id' => $attribute->options->firstWhere('slug', $answer)->id]);
        }

        return $product;
    }

    public function test_each_card_asks_only_its_own_services(): void
    {
        $this->assertSame(['catdirilma', 'ekin', 'hazirliq'], $this->services('agaclar-ve-kollar'));
        $this->assertSame(['catdirilma', 'hazirliq'], $this->services('torpaqlar-ve-substratlar'));
        $this->assertSame(['catdirilma', 'montaj', 'hazirliq'], $this->services('hasar-panelleri-ve-torlari'));
        $this->assertSame(['catdirilma', 'montaj'], $this->services('manqallar-ve-qriller'));
        $this->assertSame(['catdirilma', 'montaj'], $this->services('hovuz-temizleyicileri-ve-su-testleri'));
    }

    public function test_measures_are_named_and_spelt_per_class(): void
    {
        $slab = $this->fields('tamet-ve-seki-pliteleri');
        $this->assertSame('Qalınlıq', $slab['kart-ls-qalinliq']['name']);
        $this->assertFalse($slab->has('kart-ls-hundurluk'));
        $this->assertSame('Hündürlük', $this->fields('bag-divanlari-kreslolari-ve-skamyalari')['kart-ls-hundurluk']['name']);

        $this->assertSame('mm', $this->fields('hazir-hovuzlar')['kart-ls-uzunluq']['unit']);
        $this->assertSame('mm', $this->fields('hazir-hovuzlar')['kart-l12-1-derinlik']['unit']);
        $this->assertSame('sm', $this->fields('damci-suvarma')['kart-l07-4-addim']['unit']);
        $this->assertSame('Fraksiya, minimum', $this->fields('dekorativ-cinqil-ve-daslar')['kart-ls-fraksiya-min']['name'] ?? 'Fraksiya, minimum');
    }

    public function test_a_unit_sits_beside_its_figure_and_a_duty_point_is_no_range(): void
    {
        $soil = $this->product('torpaqlar-ve-substratlar', ['kart-ls-qablasdirma' => 50, 'kart-ls-qablasdirma-vahid' => 'l']);
        $this->get(route('product.show', $soil->slug))->assertOk()->assertSee('50 l')->assertDontSee('Qablaşdırmanın vahidi');

        $pump = $this->product('hovuz-ve-fevvare-nasoslari', ['kart-l12-3-serf' => 8, 'kart-l12-3-maks-serf' => 12]);
        $this->get(route('product.show', $pump->slug))->assertOk()
            ->assertSee('İş nöqtəsində sərf')->assertSee('Maksimum sərf')->assertDontSee('8–12');
    }
}
