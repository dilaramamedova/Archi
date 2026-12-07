<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SpecialistCategory;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\SpecialistProfile;
use App\Models\SpecialistSpecialty;
use App\Models\SubCategory;
use App\Models\SubCategoryComplement;
use App\Models\User;
use App\Services\Complements;
use App\Support\SpecialistDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TZ «Tamamlayıcı məhsullar» (04.12.2026): «Unutma, bunu da al» on the product page and the
 * cart, the class's own trade in the specialists block, «Mebel şirkətləri».
 */
class ComplementsTest extends TestCase
{
    use RefreshDatabase;

    private Category $group;

    protected function setUp(): void
    {
        parent::setUp();

        $section = Category::create(['name' => ['az' => 'Bölmə'], 'slug' => 'bolme-x', 'is_active' => true]);
        $this->group = Category::create(['parent_id' => $section->id, 'name' => ['az' => 'Qrup'], 'slug' => 'qrup-x', 'is_active' => true]);
    }

    private function cls(string $slug, string $name): SubCategory
    {
        return SubCategory::create(['category_id' => $this->group->id, 'slug' => $slug, 'name' => ['az' => $name], 'is_active' => true]);
    }

    private function product(SubCategory $class, array $extra = []): Product
    {
        return Product::create(array_merge([
            'user_id' => User::factory()->seller()->create()->id, 'category_id' => $class->category_id, 'sub_category_id' => $class->id,
            'name' => ['az' => 'Məhsul '.uniqid()], 'description' => ['az' => ''], 'slug' => 'p-'.uniqid(),
            'price' => 10, 'stock' => 5, 'unit' => 'piece', 'is_visible' => true, 'is_approved' => true,
        ], $extra));
    }

    private function link(SubCategory $from, SubCategory $to, string $kind = SubCategoryComplement::RECOMMENDED, int $sort = 0): void
    {
        SubCategoryComplement::create(['sub_category_id' => $from->id, 'complement_sub_category_id' => $to->id, 'kind' => $kind, 'sort_order' => $sort]);
    }

    public function test_the_product_block_puts_accessories_first_then_required_classes_and_prefers_brand_stock_and_sales(): void
    {
        [$tile, $glue, $grout, $primer, $empty] = [
            $this->cls('kafel-x', 'Kafel'), $this->cls('yapisqan-x', 'Kafel yapışqanı'), $this->cls('derz-x', 'Dərz doldurucu'),
            $this->cls('astar-x', 'Astar'), $this->cls('bos-x', 'Boş sinif'),
        ];
        $brand = Brand::create(['name' => ['az' => 'Ceresit'], 'slug' => 'ceresit-x', 'is_active' => true]);
        $tileProduct = $this->product($tile, ['brand_id' => $brand->id]);

        $this->link($tile, $grout, SubCategoryComplement::RECOMMENDED, 1);
        $this->link($tile, $glue, SubCategoryComplement::REQUIRED, 5);
        $this->link($tile, $primer, SubCategoryComplement::RECOMMENDED, 2);
        $this->link($tile, $empty, SubCategoryComplement::REQUIRED, 0);

        // Glue: the same brand wins over a best-seller; grout: in stock wins over sales.
        $this->product($glue, ['sold_count' => 500]);
        $sameBrand = $this->product($glue, ['brand_id' => $brand->id, 'sold_count' => 1]);
        $this->product($grout, ['stock' => 0, 'sold_count' => 900]);
        $inStock = $this->product($grout, ['sold_count' => 3]);
        $primerProduct = $this->product($primer);
        $accessory = $this->product($primer);
        $tileProduct->accessoryProducts()->attach($accessory->id);

        $items = Complements::forProduct($tileProduct);

        $this->assertSame([$accessory->id, $sameBrand->id, $inStock->id], $items->pluck('product.id')->all());
        $this->assertSame([false, true, false], $items->pluck('required')->all());
        // The accessory already covers «Astar»; the empty class is left out.
        $this->assertNotContains($primerProduct->id, $items->pluck('product.id')->all());

        $page = $this->get(route('product.show', $tileProduct->slug))->assertOk();
        $page->assertSee('data-complements', false)->assertSee('Unutma, bunu da al')->assertSee('Mütləq')
            ->assertSee('href="'.e(route('catalog', ['class' => 'yapisqan-x'])).'"', false);
    }

    public function test_the_cart_block_skips_classes_already_in_the_cart(): void
    {
        [$laminate, $underlay, $skirting] = [$this->cls('laminat-x', 'Laminat'), $this->cls('altliq-x', 'Altlıq'), $this->cls('plintus-x', 'Plintus')];
        $this->link($laminate, $underlay, SubCategoryComplement::REQUIRED);
        $this->link($laminate, $skirting);
        $board = $this->product($laminate);
        $underlayProduct = $this->product($underlay);
        $skirtingProduct = $this->product($skirting);

        $items = Complements::forCart(collect([$board, $underlayProduct]));
        $this->assertSame([$skirtingProduct->id], $items->pluck('product.id')->all());

        $this->get('/cart/complements?ids='.$board->id)->assertOk()->assertSee('data-complements', false)->assertSee($underlayProduct->name);
        $this->get('/cart/complements?ids=')->assertOk()->assertDontSee('data-complements', false);
    }

    public function test_the_specialists_block_shows_the_class_trade_only_and_hides_without_one(): void
    {
        $fitter = SpecialistSpecialty::create(['slug' => 'laminat-ustasi-x', 'name' => ['az' => 'Laminat ustası'], 'category' => SpecialistCategory::Master, 'is_active' => true]);
        $tiler = SpecialistSpecialty::create(['slug' => 'kafelci-x', 'name' => ['az' => 'Kafelçi'], 'category' => SpecialistCategory::Master, 'is_active' => true]);
        $furniture = SpecialistSpecialty::create(['slug' => 'mebel-sirketi-x', 'name' => ['az' => 'Mebel şirkəti'], 'category' => SpecialistCategory::FurnitureCompany, 'is_active' => true]);
        $person = function (SpecialistSpecialty $s, string $name): SpecialistProfile {
            $user = User::factory()->create(['role' => UserRole::Master, 'status' => UserStatus::Active, 'name' => $name]);

            return SpecialistProfile::query()->updateOrCreate(['user_id' => $user->id], [
                'specialist_specialty_id' => $s->id, 'craft' => (string) $s->name, 'city' => 'Bakı', 'phone' => '+994501112233', 'about' => 'x',
            ]);
        };
        $person($fitter, 'Laminatçı Əli');
        $person($tiler, 'Kafelçi Vəli');
        $person($furniture, 'Mebel MMC');

        $laminate = $this->cls('laminat-y', 'Laminat');
        $laminate->update(['specialist_specialty_id' => $fitter->id]);
        $sofa = $this->cls('divan-y', 'Divan');
        $kitchen = $this->cls('metbex-y', 'Mətbəx dəsti');
        $kitchen->update(['specialist_specialty_id' => $furniture->id]);

        $this->get(route('product.show', $this->product($laminate)->slug))->assertOk()
            ->assertSee('Laminatçı Əli')->assertDontSee('Kafelçi Vəli');
        $this->get(route('product.show', $this->product($sofa)->slug))->assertOk()
            ->assertDontSee('id="specGrid"', false);
        $this->get(route('product.show', $this->product($kitchen)->slug))->assertOk()
            ->assertSee('Sifarişlə hazırlayan mebel şirkətləri')->assertSee('Mebel MMC');
    }

    public function test_a_furniture_company_has_its_own_details_and_directory_section(): void
    {
        $details = SpecialistDetails::normalize(SpecialistCategory::FurnitureCompany, [
            'furniture_types' => ['wardrobe', 'kitchen', 'boat'], 'own_production' => '1', 'made_to_order' => 'true', 'lead_time_days' => '21', 'agency_name' => 'x',
        ]);
        $this->assertSame(['furniture_types' => ['kitchen', 'wardrobe'], 'own_production' => true, 'made_to_order' => true, 'lead_time_days' => 21], $details);
        $this->assertTrue(SpecialistCategory::FurnitureCompany->hasDetails());
        $this->assertFalse(SpecialistCategory::FurnitureCompany->hasOwnKind());
        $this->assertSame('Mebel şirkətləri', SpecialistCategory::FurnitureCompany->label());
        $this->get(route('specialists', ['type' => 'furniture_company']))->assertOk()->assertSee('<title>Mebel şirkətləri — ARCHİ</title>', false);
    }
}
