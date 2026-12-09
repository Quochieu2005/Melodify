<?php

namespace Tests\Feature\Api;

use App\Models\Payment;
use App\Models\PaymentDetail;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserApiToken;
use App\Services\Payments\VipPaymentGatewayService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class VipPaymentGatewayTest extends TestCase
{
    private string $prefix;

    private User $user;

    private SubscriptionPlan $plan;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prefix = 'test_vip_payment_'.bin2hex(random_bytes(6)).'_';
        config(['database.connections.mongodb.prefix' => $this->prefix]);
        DB::purge('mongodb');
        Http::preventStrayRequests();
        config([
            'services.payments.return_url' => 'https://frontend.example.test/mua-vip/ket-qua',
            'services.momo.partner_code' => 'MOMO_TEST_PARTNER',
            'services.momo.access_key' => 'momo-test-access',
            'services.momo.secret_key' => 'momo-test-secret',
            'services.momo.api_url' => 'https://momo.example.test/v2/gateway/api/create',
            'services.momo.redirect_url' => 'https://api.example.test/api/v1/vip/payments/momo/return',
            'services.momo.ipn_url' => 'https://api.example.test/api/v1/vip/payments/momo/ipn',
            'services.momo.pay_url_hosts' => 'test-payment.momo.vn,payment.momo.vn',
            'services.momo.request_type' => 'captureWallet',
            'services.vnpay.tmn_code' => 'VNPAYTEST',
            'services.vnpay.hash_secret' => 'vnpay-test-secret',
            'services.vnpay.payment_url' => 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html',
            'services.vnpay.return_url' => 'https://api.example.test/api/v1/vip/payments/vnpay/return',
            'services.vnpay.ipn_url' => 'https://api.example.test/api/v1/vip/payments/vnpay/ipn',
            'services.zalopay.app_id' => '12345',
            'services.zalopay.key1' => 'zalopay-test-key1',
            'services.zalopay.key2' => 'zalopay-test-key2',
            'services.zalopay.create_url' => 'https://sb-openapi.zalopay.vn/v2/create',
            'services.zalopay.callback_url' => 'https://api.example.test/api/v1/vip/payments/zalopay/callback',
            'services.sepay.merchant_id' => 'MERCHANT_TEST',
            'services.sepay.secret_key' => 'sepay-test-secret',
            'services.sepay.checkout_url' => 'https://pay.sepay.vn/v1/checkout/init',
            'services.sepay.ipn_url' => 'https://api.example.test/api/v1/vip/payments/sepay/ipn',
        ]);

        $this->user = User::query()->create([
            'name' => 'VIP Buyer',
            'username' => 'vip-buyer',
            'email' => 'vip-buyer@example.test',
            'password' => 'not-a-real-password',
            'status' => 'active',
            'is_premium' => 0,
        ]);
        $plainToken = Str::random(64);
        UserApiToken::query()->create([
            'user_id' => (string) $this->user->getKey(),
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => now()->addHour(),
        ]);
        $this->headers = ['Authorization' => 'Bearer '.$plainToken];

        $this->plan = SubscriptionPlan::query()->create([
            'name' => 'VIP 1 tháng',
            'slug' => 'vip-one-month',
            'price' => 12000,
            'billing_months' => 1,
            'status' => 'active',
        ]);
    }

    protected function tearDown(): void
    {
        try {
            $connection = DB::connection('mongodb');
            if ($connection->getTablePrefix() === $this->prefix && preg_match('/^test_vip_payment_[a-f0-9]{12}_$/', $this->prefix)) {
                foreach (['payments', 'payment_details', 'transactions', 'subscriptions', 'subscription_plans', 'users', 'user_api_tokens'] as $collection) {
                    $connection->getCollection($collection)->drop();
                }
            }
            DB::purge('mongodb');
        } finally {
            parent::tearDown();
        }
    }

    public function test_gateway_list_reports_real_configuration_and_checkout_rejects_unconfigured_provider(): void
    {
        $this->getJson('/api/v1/vip/payment-methods')
            ->assertOk()
            ->assertJsonPath('data.0.id', 'momo')
            ->assertJsonPath('data.0.enabled', true)
            ->assertJsonPath('data.1.id', 'vnpay')
            ->assertJsonPath('data.1.label', 'VNPAY')
            ->assertJsonPath('data.1.enabled', true)
            ->assertJsonPath('data.2.id', 'zalopay')
            ->assertJsonPath('data.2.enabled', true)
            ->assertJsonPath('data.3.id', 'sepay')
            ->assertJsonPath('data.3.enabled', true);

        config(['services.vnpay.return_url' => '']);
        $this->getJson('/api/v1/vip/payment-methods')
            ->assertOk()
            ->assertJsonPath('data.1.enabled', false);

        config(['services.zalopay.key2' => '']);
        $this->getJson('/api/v1/vip/payment-methods')
            ->assertOk()
            ->assertJsonPath('data.2.enabled', false);

        config([
            'services.zalopay.key2' => 'zalopay-test-key2',
            'services.zalopay.callback_url' => 'http://localhost/api/v1/vip/payments/zalopay/callback',
        ]);
        $this->getJson('/api/v1/vip/payment-methods')
            ->assertOk()
            ->assertJsonPath('data.2.enabled', false);

        config(['services.zalopay.callback_url' => 'https://api.example.test/api/v1/vip/payments/zalopay/callback']);
        $originalEnvironment = $this->app->environment();
        $this->app['env'] = 'production';
        $this->getJson('/api/v1/vip/payment-methods')
            ->assertOk()
            ->assertJsonPath('data.2.enabled', true);
        config(['services.zalopay.callback_url' => 'http://api.example.test/api/v1/vip/payments/zalopay/callback']);
        $this->getJson('/api/v1/vip/payment-methods')
            ->assertOk()
            ->assertJsonPath('data.2.enabled', false);
        $this->app['env'] = $originalEnvironment;

        config(['services.vnpay.hash_secret' => '']);
        $this->withHeaders($this->headers)->postJson('/api/v1/vip/checkout', [
            'plan_id' => (string) $this->plan->getKey(),
            'method' => 'vnpay',
        ])->assertStatus(503)->assertJsonPath('code', 'payment_gateway_unavailable');

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_sepay_checkout_and_authenticated_ipn_activate_vip(): void
    {
        $response = $this->withHeaders($this->headers)->postJson('/api/v1/vip/checkout', [
            'plan_id' => (string) $this->plan->getKey(), 'method' => 'sepay',
        ]);
        $response->assertCreated()->assertJsonPath('data.method', 'sepay');
        $paymentCode = $response->json('data.payment_code');
        Http::fake([
            'https://pgapi.sepay.vn/v1/order*' => Http::response(['data' => []]),
            'https://pay.sepay.vn/v1/checkout/init' => Http::response('', 302, [
                'Location' => 'https://pay.sepay.vn/v1/checkout?order_id=SEPAY-ORDER-1',
            ]),
        ]);
        $this->get($response->json('data.checkout_url'))
            ->assertRedirect('https://pay.sepay.vn/v1/checkout?order_id=SEPAY-ORDER-1');
        $this->assertNotNull(Payment::query()->where('payment_code', $paymentCode)->firstOrFail()->gateway_checkout_at);
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://pay.sepay.vn/v1/checkout/init'
            && $request->method() === 'POST'
            && ($request->data()['payment_method'] ?? null) === 'BANK_TRANSFER'
            && filled($request->data()['signature'] ?? null));

        $payload = [
            'notification_type' => 'ORDER_PAID',
            'order' => ['order_invoice_number' => $paymentCode, 'order_status' => 'CAPTURED', 'order_currency' => 'VND', 'order_amount' => '12000.00'],
            'transaction' => ['transaction_status' => 'APPROVED', 'transaction_amount' => '12000', 'transaction_currency' => 'VND', 'transaction_id' => 'SEPAY-TRANS-1'],
        ];
        $this->postJson('/api/v1/vip/payments/sepay/ipn', $payload)->assertForbidden();
        $this->withHeaders(['X-Secret-Key' => 'sepay-test-secret'])
            ->postJson('/api/v1/vip/payments/sepay/ipn', array_replace_recursive($payload, ['transaction' => ['transaction_currency' => 'USD']]))
            ->assertStatus(409);
        $this->assertSame('pending', Payment::query()->where('payment_code', $paymentCode)->firstOrFail()->status);
        $this->withHeaders(['X-Secret-Key' => 'sepay-test-secret'])->postJson('/api/v1/vip/payments/sepay/ipn', $payload)->assertOk();
        $this->assertSame('success', Payment::query()->where('payment_code', $paymentCode)->firstOrFail()->status);
        $this->assertTrue($this->user->fresh()->hasPremiumAccess());
    }

    public function test_a_double_click_creates_one_order_not_two(): void
    {
        $body = ['plan_id' => (string) $this->plan->getKey(), 'method' => 'sepay'];

        $this->withHeaders($this->headers)->postJson('/api/v1/vip/checkout', $body)->assertCreated();
        $this->withHeaders($this->headers)->postJson('/api/v1/vip/checkout', $body)
            ->assertStatus(429)
            ->assertJsonPath('code', 'payment_checkout_in_progress');

        $this->assertSame(1, Payment::query()->where('user_id', (string) $this->user->getKey())->count());
    }

    public function test_a_checkout_the_gateway_could_not_create_is_marked_failed_and_can_be_retried(): void
    {
        $this->partialMock(VipPaymentGatewayService::class, function ($mock): void {
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldReceive('createCheckout')->once()->andThrow(new \RuntimeException('gateway down'));
        });
        $body = ['plan_id' => (string) $this->plan->getKey(), 'method' => 'momo'];

        $failed = $this->withHeaders($this->headers)->postJson('/api/v1/vip/checkout', $body)->assertStatus(503);

        $this->assertSame('failed', Payment::query()->where('payment_code', $failed->json('payment_code'))->firstOrFail()->status);
        // The guard is released, so an immediate retry is not refused as "already in progress".
        $this->partialMock(VipPaymentGatewayService::class, function ($mock): void {
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldReceive('createCheckout')->andThrow(new \RuntimeException('gateway down'));
        });
        $this->withHeaders($this->headers)->postJson('/api/v1/vip/checkout', $body)->assertStatus(503);
    }

    public function test_sepay_status_check_reconciles_a_paid_order_when_ipn_is_delayed(): void
    {
        $payment = $this->pendingPayment('sepay');
        config(['services.sepay.api_url' => 'https://api.sepay.example.test']);
        Http::fake([
            'https://api.sepay.example.test/v1/order?*' => Http::response(['data' => [[
                'order_id' => 'SEPAY-ORDER-QUERY',
                'order_invoice_number' => $payment->payment_code,
            ]]]),
            'https://api.sepay.example.test/v1/order/detail/'.$payment->payment_code => Http::response(['data' => [
                'order_invoice_number' => $payment->payment_code,
                'order_status' => 'CAPTURED',
                'order_currency' => 'VND',
                'order_amount' => '12000.00',
                'transactions' => [[
                    'transaction_status' => 'APPROVED',
                    'transaction_currency' => 'VND',
                    'transaction_amount' => '12000',
                    'transaction_id' => 'SEPAY-STATUS-QUERY-1',
                ]],
            ]]),
        ]);

        $this->withHeaders($this->headers)
            ->getJson('/api/v1/vip/transactions/'.$payment->payment_code)
            ->assertOk()
            ->assertJsonPath('data.status', 'success');

        $this->assertSame('success', $payment->fresh()->status);
        $this->assertTrue($this->user->fresh()->hasPremiumAccess());
    }

    public function test_sepay_status_reports_when_the_order_will_expire(): void
    {
        Http::fake(fn () => Http::response(['data' => []]));
        $payment = $this->pendingPayment('sepay');

        $this->withHeaders($this->headers)->getJson('/api/v1/vip/transactions/'.$payment->payment_code)
            ->assertOk()->assertJsonPath('data.expires_at', null);

        $payment->forceFill(['gateway_checkout_at' => now()->subMinutes(2)])->save();
        $expiresAt = $this->withHeaders($this->headers)->getJson('/api/v1/vip/transactions/'.$payment->payment_code)
            ->assertOk()->json('data.expires_at');

        $this->assertEqualsWithDelta(3 * 60, now()->diffInSeconds(Carbon::parse($expiresAt)), 5);
    }

    public function test_sepay_expiration_uses_the_provider_checkout_creation_time(): void
    {
        $this->assertTrue(app(VipPaymentGatewayService::class)->isConfigured('sepay'));
        $payment = $this->pendingPayment('sepay');
        $payment->forceFill(['created_at' => now()->subMinutes(30)])->save();

        Artisan::call('payments:expire-sepay');
        $this->assertSame('pending', $payment->fresh()->status);
        Http::assertNothingSent();

        $payment->forceFill(['gateway_checkout_at' => now()->subMinutes(6)])->save();
        Http::fake(function (HttpRequest $request) {
            if (str_ends_with($request->url(), '/v1/order/cancel')) {
                return Http::response(['success' => true]);
            }

            return Http::response(['data' => []]);
        });

        Artisan::call('payments:expire-sepay');

        Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/v1/order/cancel'));
        $this->assertSame('failed', $payment->fresh()->status);
    }

    public function test_verified_paid_callback_settles_an_order_already_marked_failed_or_stuck_processing(): void
    {
        $failed = $this->pendingPayment('momo');
        $failed->forceFill(['status' => 'failed'])->save();
        $this->postJson('/api/v1/vip/payments/momo/ipn', $this->signedMomoCallback($failed, 0, 'MOMO-LATE-PAID'))->assertNoContent();
        $this->assertSame('success', $failed->fresh()->status);
        $this->assertTrue($this->user->fresh()->hasPremiumAccess());

        $stuck = $this->pendingPayment('momo');
        $stuck->forceFill(['status' => 'processing', 'processing_at' => now()->subMinutes(6)])->save();
        $this->postJson('/api/v1/vip/payments/momo/ipn', $this->signedMomoCallback($stuck, 0, 'MOMO-STUCK-PAID'))->assertNoContent();
        $this->assertSame('success', $stuck->fresh()->status);

        $busy = $this->pendingPayment('momo');
        $busy->forceFill(['status' => 'processing', 'processing_at' => now()])->save();
        $this->postJson('/api/v1/vip/payments/momo/ipn', $this->signedMomoCallback($busy, 0, 'MOMO-BUSY-PAID'))->assertStatus(409);
        $this->assertSame('processing', $busy->fresh()->status);
    }

    public function test_gateway_transaction_id_cannot_be_reused_for_another_vip_order(): void
    {
        $firstPayment = $this->pendingPayment('momo');
        $secondPayment = $this->pendingPayment('momo');

        $this->postJson('/api/v1/vip/payments/momo/ipn', $this->signedMomoCallback($firstPayment, 0, 'MOMO-REUSED-TRANS'))
            ->assertNoContent();
        $this->postJson('/api/v1/vip/payments/momo/ipn', $this->signedMomoCallback($secondPayment, 0, 'MOMO-REUSED-TRANS'))
            ->assertStatus(409);

        $this->assertSame('success', $firstPayment->fresh()->status);
        $this->assertSame('pending', $secondPayment->fresh()->status);
        $this->assertSame(1, Subscription::query()->count());
    }

    public function test_momo_checkout_creates_signed_provider_request_and_returns_a_trusted_https_pay_url(): void
    {
        Http::fake([
            'https://momo.example.test/v2/gateway/api/create' => Http::response([
                'resultCode' => 0,
                'payUrl' => 'https://test-payment.momo.vn/gateway/pay?token=test',
            ]),
        ]);

        $response = $this->withHeaders($this->headers)->postJson('/api/v1/vip/checkout', [
            'plan_id' => (string) $this->plan->getKey(),
            'method' => 'momo',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.method', 'momo')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.checkout_url', 'https://test-payment.momo.vn/gateway/pay?token=test');

        Http::assertSent(function (HttpRequest $request): bool {
            $payload = $request->data();
            $canonical = 'accessKey=momo-test-access'
                .'&amount=12000'
                .'&extraData='.$payload['extraData']
                .'&ipnUrl=https://api.example.test/api/v1/vip/payments/momo/ipn'
                .'&orderId='.$payload['orderId']
                .'&orderInfo=Melodify VIP '.$payload['orderId']
                .'&partnerCode=MOMO_TEST_PARTNER'
                .'&redirectUrl=https://api.example.test/api/v1/vip/payments/momo/return'
                .'&requestId='.$payload['requestId']
                .'&requestType=captureWallet';

            return $request->url() === 'https://momo.example.test/v2/gateway/api/create'
                && $payload['signature'] === hash_hmac('sha256', $canonical, 'momo-test-secret');
        });
    }

    public function test_momo_ipn_verifies_signature_amount_and_grants_vip_only_once(): void
    {
        $payment = $this->pendingPayment('momo');
        $payload = $this->signedMomoCallback($payment, 0, 'MOMO-TRANS-123');

        $this->postJson('/api/v1/vip/payments/momo/ipn', array_replace($payload, ['signature' => str_repeat('0', 64)]))
            ->assertForbidden();
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertFalse($this->user->fresh()->hasPremiumAccess());

        $this->postJson('/api/v1/vip/payments/momo/ipn', $payload)->assertNoContent();
        $this->postJson('/api/v1/vip/payments/momo/ipn', $payload)->assertNoContent();

        $payment->refresh();
        $this->assertSame('success', $payment->status);
        $this->assertTrue($this->user->fresh()->hasPremiumAccess());
        $this->assertSame(1, Subscription::query()->where('payment_id', (string) $payment->getKey())->count());
        $this->assertSame(1, Transaction::query()->where('payment_id', (string) $payment->getKey())->count());

        $this->withHeaders($this->headers)
            ->getJson('/api/v1/vip/transactions/'.$payment->payment_code)
            ->assertOk()
            ->assertJsonPath('data.status', 'success')
            ->assertJsonPath('data.method', 'momo');
    }

    public function test_new_vip_purchase_extends_existing_manual_vip_expiration(): void
    {
        $expiry = now()->addDays(10)->startOfSecond();
        $this->user->forceFill(['is_premium' => 1, 'vip_expires_at' => $expiry])->save();
        $payment = $this->pendingPayment('momo');

        $this->postJson('/api/v1/vip/payments/momo/ipn', $this->signedMomoCallback($payment, 0, 'MOMO-EXTEND-1'))
            ->assertNoContent();

        $subscription = Subscription::query()->where('payment_id', (string) $payment->getKey())->firstOrFail();
        $this->assertTrue($subscription->start_date->equalTo($expiry));
        $this->assertTrue($this->user->fresh()->vip_expires_at->equalTo($expiry->copy()->addMonth()));
    }

    public function test_one_month_purchase_preserves_the_remaining_days_on_active_vip(): void
    {
        $expiry = now()->addDays(3)->startOfSecond();
        $this->user->forceFill(['is_premium' => 1, 'vip_expires_at' => $expiry])->save();
        Subscription::query()->create([
            'user_id' => (string) $this->user->getKey(),
            'plan_id' => (string) $this->plan->getKey(),
            'start_date' => now()->subDays(27),
            'end_date' => $expiry,
            'status' => 'active',
            'auto_renew' => false,
            'amount' => 12000,
        ]);
        $payment = $this->pendingPayment('momo');

        $this->postJson('/api/v1/vip/payments/momo/ipn', $this->signedMomoCallback($payment, 0, 'MOMO-THREE-DAYS-1'))
            ->assertNoContent();

        $subscription = Subscription::query()->where('payment_id', (string) $payment->getKey())->firstOrFail();
        $this->assertTrue($subscription->start_date->equalTo($expiry));
        $this->assertTrue($subscription->end_date->equalTo($expiry->copy()->addMonth()));
        $this->assertTrue($this->user->fresh()->vip_expires_at->equalTo($expiry->copy()->addMonth()));
    }

    public function test_three_month_vip_purchase_stacks_after_existing_one_month_subscription(): void
    {
        $firstPayment = $this->pendingPayment('momo');
        $this->postJson('/api/v1/vip/payments/momo/ipn', $this->signedMomoCallback($firstPayment, 0, 'MOMO-FIRST-1'))
            ->assertNoContent();
        $firstEnd = Subscription::query()->where('payment_id', (string) $firstPayment->getKey())->firstOrFail()->end_date;

        $this->plan->forceFill(['billing_months' => 3])->save();
        $secondPayment = $this->pendingPayment('momo');
        $this->postJson('/api/v1/vip/payments/momo/ipn', $this->signedMomoCallback($secondPayment, 0, 'MOMO-SECOND-1'))
            ->assertNoContent();

        $secondSubscription = Subscription::query()->where('payment_id', (string) $secondPayment->getKey())->firstOrFail();
        $this->assertTrue($secondSubscription->start_date->equalTo($firstEnd));
        $this->assertTrue($secondSubscription->end_date->equalTo($firstEnd->copy()->addMonths(3)));
        $this->assertTrue($this->user->fresh()->vip_expires_at->equalTo($firstEnd->copy()->addMonths(3)));
    }

    public function test_paid_package_does_not_remove_permanent_vip_access(): void
    {
        $this->user->forceFill(['is_premium' => 1, 'vip_expires_at' => null])->save();
        $payment = $this->pendingPayment('momo');

        $this->postJson('/api/v1/vip/payments/momo/ipn', $this->signedMomoCallback($payment, 0, 'MOMO-LIFETIME-1'))
            ->assertNoContent();

        $this->assertNull($this->user->fresh()->vip_expires_at);
        $this->assertTrue($this->user->fresh()->hasPremiumAccess());
    }

    public function test_vnpay_ipn_checks_signature_and_amount_before_settlement(): void
    {
        $payment = $this->pendingPayment('vnpay');
        $payload = $this->signedVnpayCallback($payment);

        $this->getJson('/api/v1/vip/payments/vnpay/ipn?'.http_build_query(array_replace($payload, ['vnp_SecureHash' => str_repeat('0', 128)])))
            ->assertOk()->assertJsonPath('RspCode', '97');
        $this->assertSame('pending', $payment->fresh()->status);

        $this->getJson('/api/v1/vip/payments/vnpay/ipn?'.http_build_query($payload))
            ->assertOk()->assertJsonPath('RspCode', '00');
        $this->assertSame('success', $payment->fresh()->status);
        $this->assertTrue($this->user->fresh()->hasPremiumAccess());
    }

    public function test_vnpay_ipn_rejects_a_signed_non_vnd_payment(): void
    {
        $payment = $this->pendingPayment('vnpay');
        $payload = $this->signedVnpayCallback($payment, 'USD');

        $this->getJson('/api/v1/vip/payments/vnpay/ipn?'.http_build_query($payload))
            ->assertOk()
            ->assertJsonPath('RspCode', '04');

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertFalse($this->user->fresh()->hasPremiumAccess());
    }

    public function test_vnpay_checkout_leaves_method_selection_to_the_gateway_by_default(): void
    {
        $response = $this->withHeaders($this->headers)->postJson('/api/v1/vip/checkout', [
            'plan_id' => (string) $this->plan->getKey(),
            'method' => 'vnpay',
        ]);

        $response->assertCreated()->assertJsonPath('data.method', 'vnpay');
        parse_str((string) parse_url((string) $response->json('data.checkout_url'), PHP_URL_QUERY), $query);
        $this->assertArrayNotHasKey('vnp_BankCode', $query);
        $this->assertSame(
            Carbon::createFromFormat('!YmdHis', $query['vnp_CreateDate'], 'Asia/Ho_Chi_Minh')
                ->addMinutes(10)
                ->format('YmdHis'),
            $query['vnp_ExpireDate'],
        );
    }

    public function test_zalopay_checkout_creates_a_signed_wallet_only_order(): void
    {
        Http::fake([
            'https://sb-openapi.zalopay.vn/v2/create' => Http::response([
                'return_code' => 1,
                'order_url' => 'https://gateway.zalopay.vn/openinapp?order=test-token',
                'qr_code' => 'test-qr-payload',
            ]),
        ]);

        $response = $this->withHeaders($this->headers)->postJson('/api/v1/vip/checkout', [
            'plan_id' => (string) $this->plan->getKey(),
            'method' => 'zalopay',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.method', 'zalopay')
            ->assertJsonPath('data.checkout_url', 'https://gateway.zalopay.vn/openinapp?order=test-token');

        Http::assertSent(function (HttpRequest $request): bool {
            $payload = $request->data();
            $embedData = json_decode((string) $payload['embed_data'], true);
            $signatureData = implode('|', [
                (string) $payload['app_id'],
                (string) $payload['app_trans_id'],
                (string) $payload['app_user'],
                (string) $payload['amount'],
                (string) $payload['app_time'],
                (string) $payload['embed_data'],
                (string) $payload['item'],
            ]);

            return $request->url() === 'https://sb-openapi.zalopay.vn/v2/create'
                && $payload['callback_url'] === 'https://api.example.test/api/v1/vip/payments/zalopay/callback'
                && $payload['expire_duration_seconds'] === 600
                && ($embedData['preferred_payment_method'] ?? null) === ['zalopay_wallet']
                && $payload['mac'] === hash_hmac('sha256', $signatureData, 'zalopay-test-key1');
        });
    }

    public function test_zalopay_callback_verifies_signature_order_amount_and_grants_vip_once(): void
    {
        $payment = $this->pendingPayment('zalopay');
        $payload = $this->signedZaloPayCallback($payment);

        $this->postJson('/api/v1/vip/payments/zalopay/callback', array_replace($payload, ['mac' => str_repeat('0', 64)]))
            ->assertForbidden();
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertFalse($this->user->fresh()->hasPremiumAccess());

        $wrongAmount = $this->signedZaloPayCallback($payment, 11000);
        $this->postJson('/api/v1/vip/payments/zalopay/callback', $wrongAmount)->assertStatus(409);
        $this->assertSame('pending', $payment->fresh()->status);

        $this->postJson('/api/v1/vip/payments/zalopay/callback', $payload)
            ->assertOk()
            ->assertJsonPath('return_code', 1);
        $this->postJson('/api/v1/vip/payments/zalopay/callback', $payload)
            ->assertOk()
            ->assertJsonPath('return_code', 1);

        $this->assertSame('success', $payment->fresh()->status);
        $this->assertTrue($this->user->fresh()->hasPremiumAccess());
        $this->assertSame(1, Subscription::query()->where('payment_id', (string) $payment->getKey())->count());
        $this->assertSame(1, Transaction::query()->where('payment_id', (string) $payment->getKey())->count());
    }

    public function test_momo_failed_result_does_not_activate_premium(): void
    {
        $payment = $this->pendingPayment('momo');
        $payload = $this->signedMomoCallback($payment, 1006, 'MOMO-CANCEL-1');

        $this->postJson('/api/v1/vip/payments/momo/ipn', $payload)->assertNoContent();

        $this->assertSame('cancelled', $payment->fresh()->status);
        $this->assertFalse($this->user->fresh()->hasPremiumAccess());
        $this->assertSame(0, Subscription::query()->count());
    }

    private function pendingPayment(string $method): Payment
    {
        $paymentCode = 'VIP'.Str::upper(Str::random(10));
        $payment = Payment::query()->create([
            'user_id' => (string) $this->user->getKey(),
            'payment_code' => $paymentCode,
            'amount' => 12000,
            'currency' => 'VND',
            'method' => $method,
            'status' => 'pending',
            'gateway_request_id' => $method === 'momo' ? 'REQ-TEST-123' : null,
            'gateway_order_id' => $method === 'zalopay' ? now('Asia/Ho_Chi_Minh')->format('ymd').'_'.$paymentCode : null,
        ]);
        PaymentDetail::query()->create([
            'payment_id' => (string) $payment->getKey(),
            'plan_id' => (string) $this->plan->getKey(),
            'item_name' => $this->plan->name,
            'unit_price' => 12000,
            'quantity' => 1,
            'subtotal' => 12000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 12000,
        ]);

        return $payment;
    }

    private function signedMomoCallback(Payment $payment, int $resultCode, string $transactionCode): array
    {
        $payload = [
            'partnerCode' => 'MOMO_TEST_PARTNER',
            'orderId' => (string) $payment->payment_code,
            'requestId' => 'REQ-TEST-123',
            'amount' => '12000',
            'orderInfo' => 'Melodify VIP '.$payment->payment_code,
            'orderType' => 'momo_wallet',
            'transId' => $transactionCode,
            'resultCode' => (string) $resultCode,
            'message' => $resultCode === 0 ? 'Successful.' : 'User cancelled.',
            'payType' => 'qr',
            'responseTime' => (string) now()->valueOf(),
            'extraData' => '',
        ];
        $payload['signature'] = $this->momoSignature($payload);

        return $payload;
    }

    private function momoSignature(array $payload): string
    {
        $fields = [
            'accessKey' => 'momo-test-access',
            'amount' => $payload['amount'],
            'extraData' => $payload['extraData'],
            'message' => $payload['message'],
            'orderId' => $payload['orderId'],
            'orderInfo' => $payload['orderInfo'],
            'orderType' => $payload['orderType'],
            'partnerCode' => $payload['partnerCode'],
            'payType' => $payload['payType'],
            'requestId' => $payload['requestId'],
            'responseTime' => $payload['responseTime'],
            'resultCode' => $payload['resultCode'],
            'transId' => $payload['transId'],
        ];

        return hash_hmac('sha256', implode('&', array_map(
            static fn (string $key, string $value): string => $key.'='.$value,
            array_keys($fields),
            array_values($fields),
        )), 'momo-test-secret');
    }

    private function signedZaloPayCallback(Payment $payment, int $amount = 12000): array
    {
        $data = json_encode([
            'app_id' => 12345,
            'app_trans_id' => (string) $payment->gateway_order_id,
            'app_time' => now()->valueOf(),
            'app_user' => (string) $payment->user_id,
            'amount' => $amount,
            'embed_data' => '{}',
            'item' => '[]',
            'zp_trans_id' => 987654321,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return [
            'data' => $data,
            'mac' => hash_hmac('sha256', $data, 'zalopay-test-key2'),
            'type' => 1,
        ];
    }

    private function signedVnpayCallback(Payment $payment, string $currency = 'VND'): array
    {
        $payload = [
            'vnp_Amount' => '1200000',
            'vnp_BankCode' => 'NCB',
            'vnp_CurrCode' => $currency,
            'vnp_OrderInfo' => 'Melodify VIP '.$payment->payment_code,
            'vnp_ResponseCode' => '00',
            'vnp_TmnCode' => 'VNPAYTEST',
            'vnp_TransactionNo' => 'VNP-TRANS-123',
            'vnp_TransactionStatus' => '00',
            'vnp_TxnRef' => (string) $payment->payment_code,
        ];
        ksort($payload, SORT_STRING);
        $payload['vnp_SecureHash'] = hash_hmac('sha512', http_build_query($payload, '', '&', PHP_QUERY_RFC1738), 'vnpay-test-secret');

        return $payload;
    }
}
