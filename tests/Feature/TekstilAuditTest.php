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
use App\Services\ProductCard\CardText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TZ «Tekstil, pərdələr, günəşdən qorunma və interyer dekoru» (02.12.2026): services per
 * card, a service not offered stays off the page, «100 ədəd», «Daxili en», «…, minimum»,
 * «kg», the range message without a suffix, the closed lamp class pointing at Elektrik.
 */
class TekstilAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $section = Category::create(['name' => ['az' => 'Tekstil'], 'slug' => 'tekstil-perdeler-gunesden-qorunma-ve-interyer-dekoru', 'is_active' => true]);
        $old = Category::create(['parent_id' => $section->id, 'name' => ['az' => 'İnteryer dekoru'], 'slug' => 'interyer-dekoru-x', 'is_active' => true]);
        SubCategory::create(['category_id' => $old->id, 'slug' => 'dekorativ-isiqlandirma-cihazi-masa-lampasidoseme-lampasidivar-lampasi', 'name' => ['az' => 'Lampa'], 'is_active' => true]);
        $light = Category::create(['parent_id' => Category::create(['name' => ['az' => 'Elektrik'], 'slug' => 'elektrik-x', 'is_active' => true])->id,
            'name' => ['az' => 'İşıqlandırma'], 'slug' => 'isiqlandirma-x', 'is_active' => true]);
        SubCategory::create(['category_id' => $light->id, 'slug' => 'divar-isiqlandiricilari-ve-bralar', 'name' => ['az' => 'Divar işıqlandırıcıları və bralar'], 'is_active' => true]);

        app(CardImporter::class)->importFile('tekstil');
    }

    /** @return list<string> */
    private function services(string $class): array
    {
        return collect(CardSchema::for(SubCategory::where('slug', $class)->firstOrFail()->id)['fields'])
            ->pluck('slug')->filter(fn ($s) => str_starts_with($s, 'kart-tx-xidmet-'))->map(fn ($s) => substr($s, 15))->values()->all();
    }

    private function field(string $class, string $slug): array
    {
        return collect(CardSchema::for(SubCategory::where('slug', $class)->firstOrFail()->id)['fields'])->firstWhere('slug', $slug)
            ?? $this->fail("no {$slug} on {$class}");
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
        $this->assertSame(['olcme', 'tikis', 'catdirilma', 'montaj'], $this->services('perdeler-ve-tuller'));
        $this->assertSame(['olcme', 'catdirilma', 'montaj'], $this->services('rulon-perde'));
        $this->assertSame(['catdirilma', 'montaj'], $this->services('perde-asilma-ve-montaj-hisseleri'));
        $this->assertSame(['catdirilma', 'montaj'], $this->services('divar-saatlari'));
        $this->assertSame(['olcme', 'catdirilma'], $this->services('xalcalar-ve-xalca-yollari'));
        $this->assertSame(['catdirilma'], $this->services('vazalar'));
        $this->assertSame(['catdirilma'], $this->services('desmallar'));
        // A rug's measuring is for a made-to-size rug only.
        $this->assertSame(['ferdi'], $this->field('xalcalar-ve-xalca-yollari', 'kart-tx-xidmet-olcme')['visible_when']['in']);
    }

    public function test_the_page_hides_a_service_not_offered_and_puts_units_next_to_figures(): void
    {
        $product = $this->product('perde-asilma-ve-montaj-hisseleri', [
            'kart-tx-xidmet-catdirilma' => 'daxildir', 'kart-tx-xidmet-montaj' => 'teklif-edilmir',
            'kart-tx06-1-paket-miqdar' => 100, 'kart-tx06-1-paket-vahid' => 'eded',
        ]);

        $this->get(route('product.show', $product->slug))->assertOk()
            ->assertSee('Qiymətə daxildir')->assertDontSee('Təklif edilmir')->assertDontSee('Montaj xidməti')
            ->assertSee('100 ədəd')->assertDontSee('Miqdarın vahidi');
    }

    public function test_names_units_and_the_range_message(): void
    {
        $this->assertSame('Daxili en', $this->field('foto-ve-resm-cerciveleri', 'kart-tx14-2-daxili-en')['name']);
        $this->assertSame('Uyğun döşək hündürlüyü, minimum', $this->field('dosek-qoruyuculari-ve-topperler', 'kart-tx11-4-dosek-min')['name']);
        $this->assertSame('kg', $this->field('dekorativ-guzguler', 'kart-tx13-1-ceki')['unit']);
        $this->assertSame('kg', $this->field('mexaniki-perde-karnizleri', 'kart-tx05-1-yuk')['unit']);

        $message = CardText::get('out_of_range_max', ':name 0-dan böyük olmalıdır, ən çoxu :max ola bilər', ['name' => 'Yuma temperaturu', 'max' => '95']);
        $this->assertSame('Yuma temperaturu 0-dan böyük olmalıdır, ən çoxu 95 ola bilər', $message);
    }

    public function test_the_closed_lamp_class_points_at_elektrik(): void
    {
        $this->assertSame('divar-isiqlandiricilari-ve-bralar', SubCategory::where('slug', 'dekorativ-isiqlandirma-cihazi-masa-lampasidoseme-lampasidivar-lampasi')->first()->card_settings['merged_into']);
        $this->get('/catalog?class=dekorativ-isiqlandirma-cihazi-masa-lampasidoseme-lampasidivar-lampasi')
            ->assertStatus(301)->assertRedirect(route('catalog', ['class' => 'divar-isiqlandiricilari-ve-bralar']));
    }
}
