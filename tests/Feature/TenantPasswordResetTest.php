<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class TenantPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_link_notification_is_sent_to_existing_user(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'buyer@example.com']);

        $status = Password::sendResetLink(['email' => $user->email]);

        $this->assertSame(Password::RESET_LINK_SENT, $status);
        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_unknown_email_does_not_send_a_notification(): void
    {
        Notification::fake();

        $status = Password::sendResetLink(['email' => 'missing@example.com']);

        $this->assertSame(Password::INVALID_USER, $status);
        Notification::assertNothingSent();
    }

    public function test_password_can_be_reset_with_a_valid_token(): void
    {
        $user = User::factory()->create([
            'email' => 'buyer@example.com',
            'password' => 'old-password',
        ]);

        $token = Password::broker()->createToken($user);

        $status = Password::reset(
            [
                'email' => $user->email,
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
                'token' => $token,
            ],
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password])->save();
            },
        );

        $this->assertSame(Password::PASSWORD_RESET, $status);
        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }
}
