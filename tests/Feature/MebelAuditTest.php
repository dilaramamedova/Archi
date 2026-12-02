<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Resources\ProductResource\CardForm;
use App\Models\Attribute;
use App\Models\CatalogSlugRedirect;
use App\Models\Category;
use App\Models\Product;
use App\Models\SubCategory;
use App\Models\User;
use App\Services\ProductCard\CardImporter;
use App\Services\ProductCard\CardSchema;
use App\Services\ProductCard\CardUnits;
use App\Services\ProductCard\CardValues;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TZ «Mebel, komplektləşdiricilər, furnitura və mexanizmlər» (02.12.2026): option labels
 * and units in ru / en, one «Montaj» row, per-card load parts, «…, minimum» names with the
 * age unit beside the figures, corner fields only for a corner model, whole-number counts,
 * width filters, delivery / return copy from the product, twin filter blocks named by
 * their class, renamed slugs that keep merged classes pointing right.
 */
class MebelAuditTest extends TestCase
{
    use RefreshDatabase;

    private const SECTION = 'mebel-komplektlesdiriciler-furnitura-ve-mexanizmler';

    protected function setUp(): void
    {
        parent::setUp();

        Category::create(['name' => ['az' => 'Mebel'], 'slug' => self::SECTION, 'is_active' => true]);
        app(CardImporter::class)->importFile('mebel_furnitura');
        app(CardImporter::class)->importFile('mebel');
    }

    private function field(string $class, string $slug): array
    {
        $schema = CardSchema::for(SubCategory::where('slug', $class)->firstOrFail()->id);

        return collect($schema['fields'])->firstWhere('slug', $slug) ?? $this->fail("no field {$slug} on {$class}");
    }

    private function product(string $class, array $answers, array $extra = []): Product
    {
        $sub = SubCategory::where('slug', $class)->firstOrFail();
        $product = Product::create(array_merge([
            'user_id' => User::factory()->seller()->create()->id, 'category_id' => $sub->category_id, 'sub_category_id' => $sub->id,
            'name' => ['az' => 'Məhsul '.uniqid()], 'description' => ['az' => ''], 'slug' => 'p-'.uniqid(),
            'price' => 100, 'stock' => 5, 'unit' => 'piece', 'is_visible' => true, 'is_approved' => true,
        ], $extra));
        foreach ($answers as $slug => $answer) {
            $attribute = Attribute::where('slug', $slug)->with('options')->firstOrFail();
            $product->attributeValues()->create(is_numeric($answer)
                ? ['attribute_id' => $attribute->id, 'value_numeric' => $answer]
                : ['attribute_id' => $attribute->id, 'attribute_option_id' => $attribute->options->firstWhere('slug', $answer)->id]);
        }

        return $product;
    }

    public function test_option_labels_and_word_units_read_in_the_page_language(): void
    {
        $product = $this->product('divanlar', ['kart-m01-1-forma' => 'duz', 'kart-m01-1-oturacaq-sayi' => 3]);

        $this->withSession(['locale' => 'ru'])->get(route('product.show', $product->slug))->assertOk()
            ->assertSee('Прямой')->assertDontSee('Düz')->assertSee('3 чел.');
        $this->withSession(['locale' => 'az'])->get(route('product.show', $product->slug))->assertOk()
            ->assertSee('Düz')->assertSee('3 nəfər');

        $this->assertSame('persons', CardUnits::label('nəfər', 'en'));
        $this->assertSame('mm', CardUnits::label('mm', 'ru'));
        // A label the card file gives in az only is completed; a given translation wins.
        $this->assertSame(['az' => 'Düz', 'ru' => 'Прямой', 'en' => 'Straight'], CardValues::complete(['az' => 'Düz']));
        $this->assertSame('Свой', CardValues::complete(['az' => 'Düz', 'ru' => 'Свой'])['ru']);
    }

    public function test_cards_fixes_from_the_audit(): void
    {
        // §3 the fitting service is not a second «Montaj».
        $this->assertSame('Quraşdırma xidməti', $this->field('mebel-tutacaqlari', 'kart-mf-montaj-xidmeti')['name']);

        // §4 each card offers only its own load parts.
        $shelf = $this->field('divar-refleri', 'kart-mb-yuk-aid');
        $this->assertSame('İcazə verilən yük nəyə aiddir', $shelf['name']);
        $this->assertSame(['ref', 'tam-mehsul', 'gosterilmeyib'], array_column($shelf['options'], 'slug'));
        $this->assertSame(['oturacaq', 'tam-mehsul', 'gosterilmeyib'], array_column($this->field('stullar-ve-taburetler', 'kart-mb-yuk-aid')['options'], 'slug'));
        $this->assertSame(['yataq-yeri', 'tam-mehsul'], $this->field('carpayilar', 'kart-mb-yuk')['visible_when']['in']);

        // Names: «…, minimum»; corner fields only for a corner model; counts are whole numbers.
        $this->assertSame('Uyğun çarpayı eni, minimum', $this->field('carpayi-basliqlari', 'kart-m05-3-carpayi-eni')['name']);
        $this->assertSame('Masa üstünün hündürlüyü, minimum', $this->field('usaq-masalari-ve-stullari', 'kart-m12-2-masa-min')['name']);
        $this->assertEquals(['attr' => 'kart-m01-1-forma', 'in' => ['kunc']], $this->field('divanlar', 'kart-m01-1-kunc-istiqameti')['visible_when']);
        $this->assertSame(['kunc', 'u-formali'], $this->field('qarderob-sistemleri', 'kart-m06-2-kunc-terefler')['visible_when']['in']);
        $this->assertSame('numeric', $this->field('divanlar', 'kart-m01-1-oturacaq-sayi')['type']);
        $this->assertSame('numeric', $this->field('skaflar', 'kart-mb-qapi-sayi')['type']);

        // Width filters open on sofas, tables, beds and wardrobes.
        foreach (['divanlar', 'yemek-masalari', 'carpayilar', 'skaflar'] as $class) {
            $pivot = SubCategory::where('slug', $class)->firstOrFail()->attributes()->where('slug', 'kart-mb-en')->firstOrFail()->pivot;
            $this->assertTrue((bool) $pivot->is_filterable, $class);
            $this->assertSame('top', $pivot->filter_priority?->value ?? $pivot->filter_priority, $class);
        }

        // Size parts are named by the attribute.
        $this->assertSame(['en', 'hündürlük'], CardForm::sizePartNames('Kəsik ölçüsü (en × hündürlük)'));
        $this->assertSame(['uzunluq', 'en'], CardForm::sizePartNames('Ölçü'));
        // …and the seller form gets them with the schema.
        $this->assertSame(['en', 'hündürlük'], $this->field('profil-tutacaqlari', 'kart-f01-2-kesik')['parts']);    }

    public function test_the_age_unit_sits_next_to_the_range(): void
    {
        $product = $this->product('usaq-carpayisi', ['kart-m12-1-yas-vahidi' => 'il', 'kart-m12-1-yas-min' => 3, 'kart-m12-1-yas-maks' => 6]);

        $this->get(route('product.show', $product->slug))->assertOk()
            ->assertSee('3–6 il')->assertSee('İstehsalçının yaş aralığı')->assertDontSee('Yaş vahidi');
        $this->withSession(['locale' => 'ru'])->get(route('product.show', $product->slug))->assertOk()->assertSee('3–6 лет');
    }

    public function test_delivery_and_return_blocks_follow_the_product(): void
    {
        $flags = ['free_delivery' => true, 'return_14_days' => true];

        $custom = $this->product('divanlar', ['kart-mb-istehsal-varianti' => 'ferdi', 'kart-mb-catdirilma' => 'teklif-edilmir'], $flags);
        $this->get(route('product.show', $custom->slug))->assertOk()->assertDontSee('data-assure', false);

        $ready = $this->product('divanlar', ['kart-mb-istehsal-varianti' => 'hazir', 'kart-mb-catdirilma' => 'daxildir'], $flags);
        $this->get(route('product.show', $ready->slug))->assertOk()
            ->assertSee('data-assure-delivery="included"', false)->assertSee('Çatdırılma qiymətə daxildir')
            ->assertSee('data-assure-return', false);

        // No card answer: the product's own flags; both off — no promise at all.
        $plain = $this->product('divanlar', [], ['free_delivery' => false, 'return_14_days' => false]);
        $this->get(route('product.show', $plain->slug))->assertOk()->assertDontSee('data-assure', false);
        $free = $this->product('divanlar', [], ['free_delivery' => true, 'return_14_days' => false]);
        $this->get(route('product.show', $free->slug))->assertOk()
            ->assertSee('data-assure-delivery="free"', false)->assertDontSee('data-assure-return', false);
    }

    public function test_two_classes_own_type_filters_are_named_by_their_class(): void
    {
        $this->product('yazi-ve-kosmetik-masalar', ['kart-m04-3-tip' => 'yazi']);
        $this->product('jurnal-qehve-masasi', ['kart-m04-2-tip' => 'jurnal']);

        $page = $this->get('/catalog?group=masalar')->assertOk();
        $page->assertSee('Tip — Yazı və kosmetik masalar')->assertSee('Tip — Jurnal, yan və konsol masaları');
        // A name no other block has stays plain.
        $this->get('/catalog?class=jurnal-qehve-masasi')->assertOk()->assertDontSee('Tip — ');
    }

    public function test_a_renamed_class_keeps_the_merged_class_pointing_at_it(): void
    {
        CatalogSlugRedirect::rename(CatalogSlugRedirect::CLASS_, 'divanlar', 'divanlar-x');
        $merged = SubCategory::create(['category_id' => Category::where('slug', 'divanlar')->value('id'), 'slug' => 'kohne-divan',
            'name' => ['az' => 'Köhnə divan'], 'is_active' => false, 'card_settings' => ['merged_into' => 'divanlar-x']]);
        CatalogSlugRedirect::rename(CatalogSlugRedirect::CLASS_, 'divanlar-x', 'divanlar-y');

        $this->assertSame('divanlar-y', $merged->fresh()->card_settings['merged_into']);
        $this->get('/catalog?class=kohne-divan')->assertStatus(301)->assertRedirect(route('catalog', ['class' => 'divanlar-y']));
        $this->get('/catalog?class=divanlar')->assertStatus(301)->assertRedirect(route('catalog', ['class' => 'divanlar-y']));
    }
}
