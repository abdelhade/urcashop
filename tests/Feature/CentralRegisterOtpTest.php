<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Stancl\Tenancy\Events\DeletingTenant;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\TestCase;

class CentralRegisterOtpTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'http://localhost';

    /** @return array<string, string> */
    private function payload(array $override = []): array
    {
        return array_merge([
            'store_name' => 'متجر النور',
            'subdomain' => 'noor-otp',
            'currency' => 'EGP',
            'owner_name' => 'أحمد',
            'email' => 'Ahmed@Example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], $override);
    }

    /** Sends the OTP and returns the plain code captured from the outgoing mail. */
    private function requestCode(array $override = []): string
    {
        $code = null;
        Mail::shouldReceive('raw')->once()->andReturnUsing(function (string $text) use (&$code) {
            preg_match('/\d{6}/', $text, $m);
            $code = $m[0];
        });

        $this->postJson(self::URL.'/register/otp', $this->payload($override))->assertOk()->assertJson(['sent' => true]);

        return $code;
    }

    public function test_otp_is_validated_before_sending_and_creates_nothing(): void
    {
        Mail::shouldReceive('raw')->never();

        $this->postJson(self::URL.'/register/otp', $this->payload(['subdomain' => 'admin']))
            ->assertStatus(422)->assertJsonValidationErrors('subdomain');

        $this->assertSame(0, Tenant::count());
    }

    public function test_register_without_or_with_wrong_code_is_rejected(): void
    {
        $this->requestCode();

        $this->postJson(self::URL.'/register', $this->payload())->assertStatus(422)->assertJsonValidationErrors('otp');
        $this->postJson(self::URL.'/register', $this->payload(['otp' => '000000']))
            ->assertStatus(422)->assertJsonValidationErrors('otp');

        $this->assertSame(0, Tenant::count());
    }

    public function test_code_is_burned_after_five_wrong_guesses(): void
    {
        $code = $this->requestCode();
        $wrong = $code === '111111' ? '222222' : '111111';

        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::URL.'/register', $this->payload(['otp' => $wrong]))->assertStatus(422);
        }

        // Even the right code no longer works.
        $this->postJson(self::URL.'/register', $this->payload(['otp' => $code]))
            ->assertStatus(422)->assertJsonValidationErrors('otp');
        $this->assertSame(0, Tenant::count());
    }

    public function test_code_cannot_be_used_with_a_different_email(): void
    {
        $code = $this->requestCode();

        $this->postJson(self::URL.'/register', $this->payload(['email' => 'other@example.com', 'otp' => $code]))
            ->assertStatus(422)->assertJsonValidationErrors('otp');
    }

    public function test_resend_is_rate_limited_per_email(): void
    {
        $this->requestCode();

        $this->postJson(self::URL.'/register/otp', $this->payload())->assertStatus(429);
    }

    public function test_correct_code_is_accepted_once_and_then_burned(): void
    {
        // Tenant creation itself is covered elsewhere; a taken domain stops the flow right after the OTP check.
        Event::fake([TenantCreated::class, DeletingTenant::class, TenantDeleted::class]);
        $taken = Tenant::create(['id' => 'taken', 'name' => 'Taken', 'plan' => 'free', 'status' => 'active']);
        $taken->domains()->create(['domain' => 'noor-otp.localhost']);

        $code = $this->requestCode();

        // OTP passes, so the failure is about the domain, not the code.
        $this->postJson(self::URL.'/register', $this->payload(['otp' => $code]))
            ->assertSessionHasErrors('subdomain')->assertSessionDoesntHaveErrors('otp');

        $this->assertNull(Cache::get('register-otp:'.sha1('ahmed@example.com')));
        $this->postJson(self::URL.'/register', $this->payload(['otp' => $code]))
            ->assertStatus(422)->assertJsonValidationErrors('otp');
    }
}

