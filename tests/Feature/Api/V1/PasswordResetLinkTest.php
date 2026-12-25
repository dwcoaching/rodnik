<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

test('the emailed link sets a new password and revokes every api token', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'mobile@example.com']);
    $user->createToken('Phone');
    $other = User::factory()->create();
    $other->createToken('Phone');

    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertStatus(202)->assertContent('');

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
        $this->post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'correct-horse-battery',
        ])->assertSessionHasNoErrors();

        return true;
    });

    expect(Hash::check('correct-horse-battery', $user->refresh()->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0)
        ->and($other->tokens()->count())->toBe(1);
});

test('an unknown email gets the same answer and no email', function () {
    Notification::fake();

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])->assertStatus(202)->assertContent('');

    Notification::assertNothingSent();
});

test('a malformed email is refused', function (mixed $email) {
    $this->postJson('/api/v1/auth/forgot-password', ['email' => $email])
        ->assertUnprocessable()->assertJsonValidationErrors('email');
})->with([null, 'not-an-email', [['a@example.com']]]);

test('reset requests are limited per email and per address', function () {
    // Jobs sent after the response pile up in the test's single application and would run again on every request.
    Bus::fake();

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'one@example.com'])->assertStatus(202);
    }
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ONE@example.com'])->assertTooManyRequests();

    foreach (range(1, 25) as $attempt) {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => "user{$attempt}@example.com"])->assertStatus(202);
    }
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'last@example.com'])->assertTooManyRequests();
});
