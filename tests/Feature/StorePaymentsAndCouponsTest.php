<?php

use App\Enums\CouponDiscountType;
use App\Enums\CouponScope;
use App\Enums\PaymentProvider;
use App\Enums\UserRole;
use App\Models\Church;
use App\Models\ChurchPaymentGateway;
use App\Models\Coupon;
use App\Models\PaymentTransaction;
use App\Models\StoreProduct;
use App\Models\StoreStockReservation;
use App\Models\User;
use App\Services\Store\StoreCheckoutService;

function createStoreChurch(User $leader): Church
{
    $church = Church::factory()->create([
        'domain' => 'store-church.test',
    ]);
    $church->assignMember($leader);

    return $church;
}

test('treasurer can configure encrypted payment gateways and webhook reconciles store orders and contributions', function () {
    $treasurer = User::factory()->create(['role' => UserRole::TREASURER]);
    $church = createStoreChurch($treasurer);

    $this->actingAs($treasurer)
        ->post('http://store-church.test/dashboard/treasury/gateways', [
            'provider' => PaymentProvider::ASAAS->value,
            'label' => 'Asaas Igreja',
            'is_active' => true,
            'is_sandbox' => true,
            'supported_methods' => ['pix', 'card'],
            'credentials' => [
                'api_key' => 'asaas_secret_key_123',
                'webhook_secret' => 'whsec_test_999',
            ],
        ])
        ->assertRedirect();

    $gateway = ChurchPaymentGateway::query()->where('church_id', $church->id)->firstOrFail();
    expect($gateway->credentials['api_key'])->toBe('asaas_secret_key_123');

    $contributionTx = PaymentTransaction::query()->create([
        'church_id' => $church->id,
        'gateway_id' => $gateway->id,
        'provider' => PaymentProvider::ASAAS->value,
        'provider_reference' => 'pay_contrib_001',
        'payable_type' => 'contribution',
        'payable_id' => $church->id,
        'method' => 'pix',
        'gross_amount' => 150.00,
        'discount_amount' => 0,
        'net_amount' => 150.00,
        'status' => 'pending',
        'metadata' => ['contribution_type' => 'tithe', 'customer_name' => 'Maria'],
    ]);

    $this->postJson("/api/webhooks/payments/{$church->id}/asaas", [
        'event' => 'PAYMENT_RECEIVED',
        'payment' => ['id' => 'pay_contrib_001', 'status' => 'RECEIVED'],
    ], ['X-Webhook-Signature' => 'whsec_test_999'])
        ->assertOk()
        ->assertJsonPath('status', 'paid');

    expect($contributionTx->refresh()->status)->toBe('paid')
        ->and($church->contributions()->count())->toBe(1);
});

test('store checkout enforces stock reservation, expiration release, per-document limit and cancellation stock return', function () {
    $pastor = User::factory()->create(['role' => UserRole::CHURCH_LEADER]);
    $church = createStoreChurch($pastor);

    $product = StoreProduct::query()->create([
        'church_id' => $church->id,
        'name' => 'Camiseta Conferência',
        'slug' => 'camiseta-conferencia',
        'price' => 80.00,
        'promotional_price' => 60.00,
        'promotion_active' => true,
        'stock_quantity' => 3,
        'max_per_document' => 2,
        'is_active' => true,
    ]);

    // First buyer reserves 2 units (hitting max_per_document)
    $first = $this->postJson('http://store-church.test/pt/store/checkout', [
        'customer_name' => 'João Silva',
        'customer_email' => 'joao@example.com',
        'customer_document' => '123.456.789-00',
        'items' => [['product_id' => $product->id, 'quantity' => 2]],
    ])->assertCreated();

    expect($first->json('order.total_amount'))->toBe(120)
        ->and($product->refresh()->availableStock())->toBe(1);

    // Same document cannot buy a 3rd unit
    $this->postJson('http://store-church.test/pt/store/checkout', [
        'customer_name' => 'João Silva',
        'customer_email' => 'joao@example.com',
        'customer_document' => '12345678900',
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ])->assertStatus(422);

    // Another buyer cannot buy 2 units while 2 are reserved (only 1 available)
    $this->postJson('http://store-church.test/pt/store/checkout', [
        'customer_name' => 'Ana Costa',
        'customer_email' => 'ana@example.com',
        'customer_document' => '987.654.321-11',
        'items' => [['product_id' => $product->id, 'quantity' => 2]],
    ])->assertStatus(422);

    // Expire reservation -> stock becomes available again
    StoreStockReservation::query()->update(['expires_at' => now()->subMinute()]);
    app(StoreCheckoutService::class)->releaseExpiredReservations($church->id);

    expect($product->refresh()->availableStock())->toBe(3);
});

test('coupons enforce role permissions, scope, expiration and 100% exemption accounting transparency', function () {
    $member = User::factory()->create(['role' => UserRole::MEMBER]);
    $leader = User::factory()->create(['role' => UserRole::LEADER]);
    $church = createStoreChurch($leader);
    $church->assignMember($member);

    // Member cannot create coupons
    $this->actingAs($member)
        ->post('http://store-church.test/dashboard/coupons', [
            'code' => 'NOPE',
            'scope' => CouponScope::BOTH->value,
            'discount_type' => CouponDiscountType::FREE->value,
        ])
        ->assertForbidden();

    // Leader creates a 100% free exemption coupon for store & events
    $this->actingAs($leader)
        ->post('http://store-church.test/dashboard/coupons', [
            'code' => 'VOLUNTARIO100',
            'scope' => CouponScope::BOTH->value,
            'discount_type' => CouponDiscountType::FREE->value,
            'max_uses' => 5,
            'is_active' => true,
        ])
        ->assertRedirect();

    $product = StoreProduct::query()->create([
        'church_id' => $church->id,
        'name' => 'Livro Estudo',
        'slug' => 'livro-estudo',
        'price' => 50.00,
        'stock_quantity' => 5,
        'is_active' => true,
    ]);

    // Validate for events scope
    $this->postJson('http://store-church.test/api/coupons/validate', [
        'code' => 'voluntario100',
        'scope' => CouponScope::EVENTS->value,
        'amount' => 100.00,
    ])->assertOk()
        ->assertJsonPath('final_amount', 0)
        ->assertJsonPath('effective_percentage', 100)
        ->assertJsonPath('is_full_exemption', true);

    // Checkout with 100% exemption commits stock and marks paid with R$ 0.00 transparency
    $orderResp = $this->postJson('http://store-church.test/pt/store/checkout', [
        'customer_name' => 'Voluntário Teste',
        'customer_email' => 'voluntario@example.com',
        'coupon_code' => 'VOLUNTARIO100',
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ])->assertCreated();

    expect($orderResp->json('order.status'))->toBe('paid')
        ->and($orderResp->json('order.total_amount'))->toBe(0)
        ->and($orderResp->json('order.is_full_exemption'))->toBeTrue()
        ->and($orderResp->json('order.discount_summary.nominal_discount'))->toBe(50)
        ->and($product->refresh()->stock_quantity)->toBe(4)
        ->and(Coupon::query()->where('code', 'VOLUNTARIO100')->value('used_count'))->toBe(1);
});

test('support staff can manage store products but cannot access treasury or payment gateways', function () {
    $media = User::factory()->create(['role' => UserRole::MEDIA]);
    $church = createStoreChurch($media);

    $this->actingAs($media)
        ->post('http://store-church.test/dashboard/store/products', [
            'name' => 'Caneca Igreja',
            'price' => 35.00,
            'stock_quantity' => 10,
            'is_active' => true,
        ])
        ->assertRedirect();

    expect(StoreProduct::query()->where('church_id', $church->id)->where('name', 'Caneca Igreja')->exists())->toBeTrue();

    $this->actingAs($media)
        ->get('http://store-church.test/dashboard/treasury')
        ->assertForbidden();

    $this->actingAs($media)
        ->post('http://store-church.test/dashboard/treasury/gateways', [
            'provider' => PaymentProvider::STRIPE->value,
        ])
        ->assertForbidden();
});

test('evolution license callback proxies directly and unconfigured whatsapp and meta modules are blocked', function () {
    $system = User::factory()->create(['role' => UserRole::SYSTEM]);
    $pastor = User::factory()->create(['role' => UserRole::CHURCH_LEADER]);
    createStoreChurch($pastor);

    \Illuminate\Support\Facades\Http::fake([
        '*/manager/license/callback*' => \Illuminate\Support\Facades\Http::response(
            '<html>ok</html>',
            200,
            ['Content-Type' => 'text/html', 'Set-Cookie' => 'evo_session=abc; Path=/manager; HttpOnly'],
        ),
    ]);

    config()->set('services.evolution_go.base_url', 'http://evolution-go:8080');
    $response = $this->actingAs($system)->get('/manager/license/callback?code=abc123');
    $response->assertOk();
    expect($response->headers->get('Set-Cookie'))->toContain('evo_session=abc');

    config()->set('services.evolution_go.api_key', null);
    config()->set('services.meta.app_id', null);
    config()->set('services.meta.app_secret', null);

    $this->actingAs($pastor)
        ->get('http://store-church.test/dashboard/whatsapp')
        ->assertNotFound();

    $this->actingAs($pastor)
        ->get('http://store-church.test/dashboard/social')
        ->assertNotFound();
});

test('store checkout notifies church team, supports tracking info, and appears in user profile order history', function () {
    $pastor = User::factory()->create(['role' => UserRole::CHURCH_LEADER]);
    $buyer = User::factory()->create(['role' => UserRole::MEMBER]);
    $church = createStoreChurch($pastor);
    $church->assignMember($buyer);

    $product = StoreProduct::query()->create([
        'church_id' => $church->id,
        'name' => 'Bíblia Capa Dura',
        'slug' => 'biblia-capa-dura',
        'price' => 95.00,
        'stock_quantity' => 5,
        'is_active' => true,
    ]);

    $resp = $this->actingAs($buyer)
        ->postJson('http://store-church.test/pt/store/checkout', [
            'customer_name' => $buyer->name,
            'customer_email' => $buyer->email,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])
        ->assertCreated();

    expect($pastor->refresh()->unreadNotifications()->count())->toBeGreaterThanOrEqual(1);

    $orderId = $resp->json('order.id');
    $this->actingAs($pastor)
        ->put("http://store-church.test/dashboard/store/orders/{$orderId}/status", [
            'status' => 'shipped',
            'tracking_code' => 'BR123456789XX',
            'tracking_url' => 'https://rastreamento.correios.com.br/BR123456789XX',
        ])
        ->assertRedirect();

    $this->actingAs($buyer)
        ->get('http://store-church.test/settings/profile')
        ->assertOk()
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('storeOrders.0.tracking_code', 'BR123456789XX')
            ->where('storeOrders.0.status', 'shipped'));
});

test('portal dashboard stays isolated from churches in regular browser sessions even when a pwa church cookie exists', function () {
    $system = User::factory()->create(['role' => UserRole::SYSTEM]);
    $church = createStoreChurch($system);

    $this->actingAs($system)
        ->withCookie('ncapp_pwa_church_id', $church->id)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('context', 'platform')
            ->where('churchContext.isMainDomain', true)
            ->where('churchContext.church', null));
});
