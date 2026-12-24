<?php

namespace Tests\Feature;

use App\Http\Controllers\Tenant\IntegrationController;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Services\Integrations\IntegrationException;
use App\Services\Integrations\UrcaClient;
use App\Services\Integrations\UrcaSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Each step of the "مزامنة مع يوركا" modal: normalize link → login/load stores → sync → errors. */
class UrcaIntegrationFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', ['--path' => database_path('migrations/tenant'), '--realpath' => true]);
        Event::fake();
    }

    // Step 1: the link field.

    public function test_step1_link_with_scheme_slash_and_path_is_normalized(): void
    {
        $this->assertSame('https://a1111.urca-eg.com', UrcaClient::normalizeUrl('https://a1111.urca-eg.com/'));
        $this->assertSame('https://a1111.urca-eg.com', UrcaClient::normalizeUrl('a1111.urca-eg.com'));
        $this->assertSame('https://a1111.urca-eg.com', UrcaClient::normalizeUrl('A1111.URCA-EG.com/admin/login'));
    }

    public function test_step1_company_name_only_becomes_a_subdomain_of_urca_eg(): void
    {
        $this->assertSame('https://a1111.urca-eg.com', UrcaClient::normalizeUrl('a1111'));
        $this->assertSame('https://a1111.urca-eg.com', UrcaClient::normalizeUrl(' A1111/ '));
        $this->assertSame('http://localhost:8000', UrcaClient::normalizeUrl('http://localhost:8000'));
    }

    public function test_step1_garbage_link_is_rejected(): void
    {
        $this->expectException(IntegrationException::class);

        UrcaClient::normalizeUrl('https://');
    }

    // Step 2: "تحميل المخازن".

    public function test_step2_load_stores_logs_in_returns_stores_logs_out_and_saves_settings(): void
    {
        $this->fakeErp();

        $response = $this->stores(['url' => 'https://a1111.urca-eg.com/', 'username' => 'a@a.com', 'password' => 'secret']);

        $this->assertSame(200, $response->status());
        $this->assertSame([['id' => 7, 'name' => 'الرئيسي']], $response->getData(true)['stores']);

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://a1111.urca-eg.com/api/commerce-app/login'
            && $r['username'] === 'a@a.com' && $r['password'] === 'secret');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://a1111.urca-eg.com/api/commerce-app/logout' && $r->hasHeader('Authorization', 'Bearer tok'));

        $public = IntegrationController::publicSettings()['urca'];
        $this->assertSame('https://a1111.urca-eg.com', $public['url']);
        $this->assertTrue($public['has_password']);
        $this->assertArrayNotHasKey('password', $public);
    }

    public function test_step2_missing_fields_fail_validation(): void
    {
        foreach (['url' => ['username' => 'a'], 'username' => ['url' => 'x.com'], 'password' => ['url' => 'x.com', 'username' => 'a']] as $field => $data) {
            try {
                $this->stores($data);
                $this->fail("Expected validation error on {$field}.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors());
            }
        }
    }

    public function test_step2_saved_password_is_reused_only_for_the_same_account(): void
    {
        $this->fakeErp();
        $this->stores(['url' => 'a1111.urca-eg.com', 'username' => 'a@a.com', 'password' => 'secret']);

        $this->assertSame(200, $this->stores(['url' => 'a1111.urca-eg.com', 'username' => 'a@a.com'])->status());

        $this->expectException(ValidationException::class);
        $this->stores(['url' => 'a1111.urca-eg.com', 'username' => 'other@a.com']);
    }

    public function test_step2_erp_without_the_route_returns_the_exact_reported_error(): void
    {
        Http::fake(['*' => Http::response(['message' => 'The route api/commerce-app/login could not be found.'], 404)]);

        $response = $this->stores(['url' => 'a1111.urca-eg.com', 'username' => 'a@a.com', 'password' => 'secret']);

        $this->assertSame(422, $response->status());
        $this->assertSame('The route api/commerce-app/login could not be found.', $response->getData(true)['message']);
    }

    public function test_step2_non_json_404_gives_the_arabic_hint(): void
    {
        Http::fake(['*' => Http::response('<html>Not Found</html>', 404)]);

        $response = $this->stores(['url' => 'a1111.urca-eg.com', 'username' => 'a@a.com', 'password' => 'secret']);

        $this->assertSame(422, $response->status());
        $this->assertStringContainsString('الرابط لا يدعم مزامنة المتجر', $response->getData(true)['message']);
    }

    public function test_step2_wrong_password_message_comes_from_the_erp(): void
    {
        Http::fake(['*/login' => Http::response(['success' => false, 'message' => 'اسم المستخدم أو كلمة المرور غير صحيحة.'], 422)]);

        $response = $this->stores(['url' => 'a1111.urca-eg.com', 'username' => 'a@a.com', 'password' => 'bad']);

        $this->assertSame(422, $response->status());
        $this->assertSame('اسم المستخدم أو كلمة المرور غير صحيحة.', $response->getData(true)['message']);
    }

    public function test_step2_unreachable_erp_gives_a_connection_message(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 6'));

        $response = $this->stores(['url' => 'a1111.urca-eg.com', 'username' => 'a@a.com', 'password' => 'secret']);

        $this->assertSame(422, $response->status());
        $this->assertStringContainsString('تعذر الاتصال بيوركا', $response->getData(true)['message']);
    }

    public function test_step2_login_without_token_is_an_error(): void
    {
        Http::fake(['*/login' => Http::response(['success' => true, 'stores' => []])]);

        $response = $this->stores(['url' => 'a1111.urca-eg.com', 'username' => 'a@a.com', 'password' => 'secret']);

        $this->assertSame(422, $response->status());
    }

    // Step 3: "مزامنة".

    public function test_step3_sync_requires_a_store(): void
    {
        $this->expectException(ValidationException::class);

        $this->sync(['url' => 'a1111.urca-eg.com', 'username' => 'a@a.com', 'password' => 'secret']);
    }

    public function test_step3_sync_imports_items_and_remembers_store_and_time(): void
    {
        $this->fakeErp([['id' => 1, 'code' => 'A1', 'name' => 'صنف', 'price' => 12, 'qty' => 4]]);

        $response = $this->sync(['url' => 'a1111.urca-eg.com', 'username' => 'a@a.com', 'password' => 'secret', 'store_id' => 7, 'store_name' => 'الرئيسي']);

        $this->assertSame(200, $response->status());
        $this->assertSame(1, $response->getData(true)['summary']['created']);
        $this->assertSame(1, Product::query()->count());

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/api/commerce-app/products') && $r['store_id'] == 7);

        $public = IntegrationController::publicSettings()['urca'];
        $this->assertSame(7, $public['store_id']);
        $this->assertSame('الرئيسي', $public['store_name']);
        $this->assertNotNull($public['last_synced_at']);
    }

    public function test_step3_sync_failure_is_reported_and_does_not_save_a_sync_time(): void
    {
        Http::fake([
            '*/login' => Http::response(['success' => true, 'token' => 'tok', 'stores' => []]),
            '*/products*' => Http::response(['success' => false, 'message' => 'المخزن غير موجود.'], 404),
            '*/logout' => Http::response(['success' => true]),
        ]);

        $response = $this->sync(['url' => 'a1111.urca-eg.com', 'username' => 'a@a.com', 'password' => 'secret', 'store_id' => 99]);

        $this->assertSame(422, $response->status());
        $this->assertSame('المخزن غير موجود.', $response->getData(true)['message']);
        $this->assertNull(StoreSetting::current()->integrations['urca']['last_synced_at'] ?? null);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api/commerce-app/logout'));
    }

    /** @param array<string, mixed> $data */
    private function stores(array $data)
    {
        return app(IntegrationController::class)->stores(Request::create('/', 'POST', $data), 'urca');
    }

    /** @param array<string, mixed> $data */
    private function sync(array $data)
    {
        return app(IntegrationController::class)->sync(Request::create('/', 'POST', $data), 'urca', app(UrcaSyncService::class));
    }

    /** @param list<array<string, mixed>> $items */
    private function fakeErp(array $items = []): void
    {
        Http::fake([
            '*/api/commerce-app/login' => Http::response(['success' => true, 'token' => 'tok', 'stores' => [['id' => 7, 'name' => 'الرئيسي']]]),
            '*/api/commerce-app/products*' => Http::response(['success' => true, 'data' => $items, 'next_after_id' => null]),
            '*/api/commerce-app/logout' => Http::response(['success' => true]),
        ]);
    }
}
