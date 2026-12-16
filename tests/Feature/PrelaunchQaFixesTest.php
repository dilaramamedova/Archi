<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pre-launch QA (16.12.2026): the fixes made in the main session — blocked sellers and
 * buyers, multi-seller order status, stock on cancel, orders after a product is deleted,
 * login throttling and phones, wishlist / cart only for orderable products, the product
 * description sanitised, array query params.
 */
class PrelaunchQaFixesTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::create(['name' => ['az' => 'Kafel'], 'slug' => 'kafel-qa', 'is_active' => true]);
    }

    private function product(User $seller, array $extra = []): Product
    {
        return Product::create(array_merge([
            'user_id' => $seller->id, 'category_id' => $this->category->id,
            'name' => ['az' => 'Məhsul '.uniqid()], 'description' => ['az' => 'Təsvir'], 'slug' => 'p-'.uniqid(),
            'price' => 20, 'stock' => 10, 'unit' => 'piece', 'is_visible' => true, 'is_approved' => true,
        ], $extra));
    }

    private function order(User $buyer, array $items): Order
    {
        $this->actingAs($buyer)->postJson('/api/orders', [
            'items' => $items, 'delivery_name' => 'Alıcı', 'delivery_phone' => '+994501112233',
            'delivery_city' => 'baku', 'delivery_address' => 'Küçə 1',
        ])->assertOk();

        return Order::query()->latest('id')->firstOrFail();
    }

    public function test_a_blocked_sellers_products_leave_the_site_and_cannot_be_ordered(): void
    {
        $seller = User::factory()->seller()->create();
        $product = $this->product($seller);
        $seller->update(['status' => 'blocked']);

        $this->get(route('product.show', $product->slug))->assertNotFound();
        $this->assertFalse($product->fresh()->isOrderable());
        $this->actingAs(User::factory()->buyer()->create())->postJson('/api/orders', [
            'items' => [['product_id' => $product->id, 'qty' => 1]], 'delivery_name' => 'A', 'delivery_phone' => '+994501112233',
            'delivery_city' => 'baku', 'delivery_address' => 'K 1',
        ])->assertStatus(422);
    }

    public function test_a_blocked_users_live_session_ends(): void
    {
        $buyer = User::factory()->buyer()->create();
        $this->actingAs($buyer)->get('/account')->assertOk();

        $buyer->update(['status' => 'blocked']);
        $this->actingAs($buyer)->get('/account')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_each_seller_moves_only_their_part_and_a_cancel_returns_stock(): void
    {
        [$sellerA, $sellerB] = [User::factory()->seller()->create(), User::factory()->seller()->create()];
        $a = $this->product($sellerA);
        $b = $this->product($sellerB);
        $order = $this->order(User::factory()->buyer()->create(), [['product_id' => $a->id, 'qty' => 2], ['product_id' => $b->id, 'qty' => 3]]);
        $this->assertSame([8, 7], [$a->fresh()->stock, $b->fresh()->stock]);

        $this->actingAs($sellerB)->postJson("/business/orders/{$order->id}/status", ['status' => 'processing'])->assertOk();
        $this->actingAs($sellerB)->postJson("/business/orders/{$order->id}/status", ['status' => 'shipped'])->assertOk();
        // A's cancel touches only A's line and gives its stock back.
        $this->actingAs($sellerA)->postJson("/business/orders/{$order->id}/status", ['status' => 'cancelled'])->assertOk();

        $this->assertSame(['cancelled', 'shipped'], $order->items()->orderBy('id')->pluck('status')->all());
        $this->assertSame([10, 7], [$a->fresh()->stock, $b->fresh()->stock]);
        $this->assertSame(0, (int) $a->fresh()->sold_count);
        // B can still finish its part; the buyer's order follows the live line.
        $this->actingAs($sellerB)->postJson("/business/orders/{$order->id}/status", ['status' => 'delivered'])->assertOk();
        $this->assertSame('delivered', $order->fresh()->status);
    }

    public function test_a_seller_keeps_their_order_after_deleting_the_product(): void
    {
        $seller = User::factory()->seller()->create();
        $product = $this->product($seller);
        $order = $this->order(User::factory()->buyer()->create(), [['product_id' => $product->id, 'qty' => 1]]);

        $product->delete();

        $this->actingAs($seller)->get("/business/orders/{$order->id}")->assertOk();
        $this->actingAs(User::factory()->seller()->create())->get("/business/orders/{$order->id}")->assertForbidden();
    }

    public function test_login_is_throttled_and_finds_a_phone_however_it_is_typed(): void
    {
        $user = User::factory()->buyer()->create(['phone' => '+994501234567', 'password' => 'secret123']);

        $this->postJson('/login', ['identifier' => '050 123 45 67', 'password' => 'secret123'])->assertOk();
        auth()->logout();

        foreach (range(1, 5) as $i) {
            $this->postJson('/login', ['identifier' => $user->email, 'password' => 'wrong'])->assertStatus(422);
        }
        $this->postJson('/login', ['identifier' => $user->email, 'password' => 'secret123'])
            ->assertStatus(422)->assertJsonValidationErrors(['identifier']);

        $this->assertSame('+994501234567', Phone::normalize('0501234567'));
        $this->assertSame('+994501234567', Phone::normalize('+994 (50) 123-45-67'));
    }

    public function test_wishlist_and_account_cart_take_only_orderable_products(): void
    {
        $seller = User::factory()->seller()->create();
        $hidden = $this->product($seller, ['is_visible' => false]);
        $quote = $this->product($seller, ['quote_only' => true]);
        $ok = $this->product($seller, ['min_order' => 5]);
        $buyer = User::factory()->buyer()->create();

        $this->actingAs($buyer)->postJson('/api/wishlist/toggle', ['product_id' => $hidden->id])->assertStatus(422);
        $this->actingAs($buyer)->postJson('/api/cart', ['product_id' => $quote->id])->assertStatus(422);
        $this->actingAs($buyer)->postJson('/api/cart', ['product_id' => $ok->id, 'quantity' => 1])->assertOk();
        $this->assertSame(5, (int) $buyer->cartItems()->first()->quantity);
    }

    public function test_the_description_is_sanitised_and_plain_text_keeps_its_lines(): void
    {
        $product = $this->product(User::factory()->seller()->create(), [
            'description' => ['az' => '<p>Yaxşı</p><img src=x onerror="alert(1)"><script>alert(2)</script>'],
        ]);
        $html = $this->get(route('product.show', $product->slug))->assertOk()->getContent();
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringNotContainsString('<script>alert(2)', $html);
        $this->assertStringContainsString('<p>Yaxşı</p>', $html);

        $this->assertSame("bir<br />\niki", \App\Support\SafeHtml::render("bir\niki"));
    }

    public function test_array_query_params_do_not_crash_public_pages(): void
    {
        foreach (['/catalog?q[]=x', '/specialists?city[]=x', '/blog?q[]=x', '/tenders?q[]=x', '/cart/complements?ids[]=1', '/search?q[]=x'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/lang/en', ['Referer' => 'https://evil.example/x'])->assertRedirect(route('home'));
    }
}
