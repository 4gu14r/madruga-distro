<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Verificação de e-mail no cadastro e recuperação de senha.
 */
class EmailFlowTest extends TestCase
{
    use RefreshDatabase;

    private function registerPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Novo Usuario',
            'email' => 'novo@example.com',
            'password' => 'senha-forte-123',
            'password_confirmation' => 'senha-forte-123',
        ], $overrides);
    }

    /** Simula um provedor de e-mail fora do ar / mal configurado (conexão recusada na hora). */
    private function breakMailTransport(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => 1,
            'mail.mailers.smtp.scheme' => 'smtp',
        ]);
        app('mail.manager')->forgetMailers();
    }

    private function unverifiedUser(): User
    {
        return User::factory()->unverified()->create();
    }

    // ------------------------------------------------------------------ cadastro

    public function test_registration_sends_the_verification_email_and_assigns_admin_to_the_first_owner(): void
    {
        Notification::fake();
        $this->seed(RoleAndPermissionSeeder::class);

        $this->post('/register', $this->registerPayload())
            ->assertRedirect(route('verification.notice', absolute: false));

        $user = User::where('email', 'novo@example.com')->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertTrue($user->hasRole('admin'));
        $this->assertFalse($user->hasRole('user'));
        Notification::assertSentTo($user, VerifyEmail::class);
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    public function test_the_first_business_owner_is_admin_even_when_a_developer_account_exists(): void
    {
        Notification::fake();
        $this->seed(RoleAndPermissionSeeder::class);

        $developer = User::factory()->create();
        $developer->assignRole(Role::findByName('Super Admin', 'web'));

        $this->post('/register', $this->registerPayload())
            ->assertRedirect(route('verification.notice', absolute: false));

        $owner = User::where('email', 'novo@example.com')->firstOrFail();

        $this->assertTrue($owner->hasRole('admin'));
        $this->assertFalse($owner->hasRole('Super Admin'));
    }

    public function test_subsequent_registrations_receive_the_regular_user_role(): void
    {
        Notification::fake();
        $this->seed(RoleAndPermissionSeeder::class);

        $this->post('/register', $this->registerPayload())
            ->assertRedirect(route('verification.notice', absolute: false));

        Auth::logout();

        $this->post('/register', $this->registerPayload(['email' => 'second@example.com']))
            ->assertRedirect(route('verification.notice', absolute: false));

        $owner = User::where('email', 'novo@example.com')->firstOrFail();
        $member = User::where('email', 'second@example.com')->firstOrFail();

        $this->assertTrue($owner->hasRole('admin'));
        $this->assertTrue($member->hasRole('user'));
        $this->assertFalse($member->hasRole('admin'));
    }

    public function test_registration_still_works_when_the_mail_provider_fails(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $this->breakMailTransport();

        $this->post('/register', $this->registerPayload())
            ->assertRedirect(route('verification.notice', absolute: false))
            ->assertSessionHas('status', 'verification-link-failed');

        $this->assertDatabaseHas('users', ['email' => 'novo@example.com']);
        $this->assertAuthenticated();
    }

    public function test_the_verification_email_is_written_in_portuguese(): void
    {
        app()->setLocale('pt_BR');
        $user = User::factory()->unverified()->create();

        $mail = (new VerifyEmail())->toMail($user);

        $this->assertStringContainsString('Verifique', $mail->subject);
        $this->assertStringContainsString('verificar', mb_strtolower(implode(' ', $mail->introLines)));
    }

    // ------------------------------------------------------------------ acesso bloqueado até verificar

    public function test_unverified_users_cannot_use_the_system_but_can_reach_the_profile(): void
    {
        $user = $this->unverifiedUser();

        foreach (['dashboard', 'products.index', 'stocks.index', 'suppliers.index', 'transitions.index', 'admin.users.index'] as $route) {
            $this->actingAs($user)->get(route($route))
                ->assertRedirect(route('verification.notice', absolute: false));
        }

        // Requisições JSON (ex.: os seletores da tela) recebem 403 em vez de redirecionamento.
        $this->actingAs($user)->getJson('/lookups/category')->assertForbidden();

        $this->withoutVite()->actingAs($user)->get(route('profile.edit'))->assertOk();
    }

    public function test_verified_users_pass_the_verification_gate(): void
    {
        $verified = User::factory()->create();
        $unverified = $this->unverifiedUser();

        // Mesma rota protegida por "verified": quem verificou passa, quem não verificou é barrado.
        $this->actingAs($verified)->getJson('/lookups/category')->assertOk();
        $this->actingAs($unverified)->getJson('/lookups/category')->assertForbidden();
    }

    // ------------------------------------------------------------------ link de verificação

    public function test_the_verification_link_verifies_the_email(): void
    {
        Event::fake([Verified::class]);
        $user = $this->unverifiedUser();

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->actingAs($user)->get($url)->assertRedirect(route('dashboard', absolute: false).'?verified=1');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        Event::assertDispatched(Verified::class);
    }

    public function test_a_link_with_a_wrong_hash_or_expired_signature_does_not_verify(): void
    {
        $user = $this->unverifiedUser();

        $wrongHash = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id, 'hash' => sha1('outro@example.com'),
        ]);
        $expired = URL::temporarySignedRoute('verification.verify', now()->subMinute(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);

        $this->actingAs($user)->get($wrongHash)->assertForbidden();
        $this->actingAs($user)->get($expired)->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_another_users_link_does_not_verify_the_logged_in_user(): void
    {
        $victim = $this->unverifiedUser();
        $other = $this->unverifiedUser();

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $victim->id, 'hash' => sha1($victim->email),
        ]);

        $this->actingAs($other)->get($url)->assertForbidden();

        $this->assertFalse($victim->fresh()->hasVerifiedEmail());
        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    // ------------------------------------------------------------------ reenvio

    public function test_resending_the_verification_email(): void
    {
        Notification::fake();
        $user = $this->unverifiedUser();

        $this->actingAs($user)->post(route('verification.send'))
            ->assertSessionHas('status', 'verification-link-sent');

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_resending_does_nothing_for_an_already_verified_user(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('verification.send'))
            ->assertRedirect(route('dashboard', absolute: false));

        Notification::assertNothingSent();
    }

    public function test_resending_reports_a_friendly_status_when_the_mail_provider_fails(): void
    {
        $user = $this->unverifiedUser();
        $this->breakMailTransport();

        $this->actingAs($user)->post(route('verification.send'))
            ->assertSessionHas('status', 'verification-link-failed');
    }

    public function test_resending_is_rate_limited(): void
    {
        Notification::fake();
        $user = $this->unverifiedUser();

        foreach (range(1, 6) as $i) {
            $this->actingAs($user)->post(route('verification.send'))->assertSessionHas('status');
        }

        $this->actingAs($user)->post(route('verification.send'))->assertStatus(429);
    }

    // ------------------------------------------------------------------ esqueci a senha

    public function test_forgot_password_sends_the_reset_link_for_a_registered_email(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status', 'auth.forgot_password.sent')
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_forgot_password_answers_the_same_for_an_unknown_email_and_sends_nothing(): void
    {
        Notification::fake();

        $this->post('/forgot-password', ['email' => 'ninguem@example.com'])
            ->assertSessionHas('status', 'auth.forgot_password.sent')
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_forgot_password_shows_an_error_when_the_mail_provider_fails(): void
    {
        $user = User::factory()->create();
        $this->breakMailTransport();

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHasErrors(['email' => 'auth.forgot_password.send_failed']);
    }

    public function test_forgot_password_requires_a_valid_email_format(): void
    {
        $this->post('/forgot-password', ['email' => 'isso-nao-e-email'])->assertSessionHasErrors('email');
    }

    public function test_forgot_and_reset_endpoints_are_rate_limited(): void
    {
        Notification::fake();

        foreach (range(1, 6) as $i) {
            $this->post('/forgot-password', ['email' => "x{$i}@example.com"])->assertSessionHasNoErrors();
        }

        $this->post('/forgot-password', ['email' => 'x7@example.com'])->assertStatus(429);
    }

    // ------------------------------------------------------------------ redefinir a senha

    public function test_reset_password_with_a_valid_token_changes_the_password_and_verifies_the_email(): void
    {
        Notification::fake();
        $user = $this->unverifiedUser();

        $this->post('/forgot-password', ['email' => $user->email]);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'nova-senha-123',
            'password_confirmation' => 'nova-senha-123',
        ])->assertRedirect(route('login'))->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertTrue(Hash::check('nova-senha-123', $user->password));
        $this->assertTrue($user->hasVerifiedEmail());
    }

    public function test_the_reset_token_works_only_once(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $payload = ['token' => $token, 'email' => $user->email, 'password' => 'nova-senha-123', 'password_confirmation' => 'nova-senha-123'];

        $this->post('/reset-password', $payload)->assertSessionHasNoErrors();
        $this->post('/reset-password', array_merge($payload, ['password' => 'outra-senha-456', 'password_confirmation' => 'outra-senha-456']))
            ->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('nova-senha-123', $user->fresh()->password));
    }

    public function test_reset_password_with_an_invalid_token_fails_and_keeps_the_old_password(): void
    {
        $user = User::factory()->create();
        $old = $user->password;

        $this->post('/reset-password', [
            'token' => 'token-invalido',
            'email' => $user->email,
            'password' => 'nova-senha-123',
            'password_confirmation' => 'nova-senha-123',
        ])->assertSessionHasErrors('email');

        $this->assertSame($old, $user->fresh()->password);
    }

    // ------------------------------------------------------------------ perfil

    public function test_changing_the_email_in_the_profile_requires_verification_again_and_sends_the_link(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => 'email-novo@example.com',
        ])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('email-novo@example.com', $user->email);
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_updating_the_profile_without_changing_the_email_keeps_it_verified(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => 'Nome Novo',
            'email' => $user->email,
        ])->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        Notification::assertNothingSent();
    }

    // ------------------------------------------------------------------ dados existentes

    public function test_the_migration_marks_existing_unverified_accounts_as_verified(): void
    {
        $legacy = $this->unverifiedUser();

        (require database_path('migrations/2026_12_14_090000_mark_existing_users_as_verified.php'))->up();

        $this->assertTrue($legacy->fresh()->hasVerifiedEmail());
    }

    // ------------------------------------------------------------------ comando mail:test

    public function test_mail_test_command_reports_when_nothing_is_really_sent(): void
    {
        config(['mail.default' => 'array']);

        $this->artisan('mail:test', ['email' => 'alguem@example.com'])
            ->expectsOutputToContain('NADA foi enviado de verdade')
            ->assertExitCode(0);
    }

    public function test_mail_test_command_rejects_an_invalid_address(): void
    {
        $this->artisan('mail:test', ['email' => 'invalido'])->assertExitCode(1);
    }

    public function test_mail_test_command_reports_provider_failures_without_leaking_the_password(): void
    {
        config(['mail.mailers.smtp.password' => 'SEGREDO-NAO-PODE-APARECER', 'mail.mailers.smtp.username' => 'usuario-secreto']);
        $this->breakMailTransport();

        $this->artisan('mail:test', ['email' => 'alguem@example.com'])
            ->doesntExpectOutputToContain('SEGREDO-NAO-PODE-APARECER')
            ->expectsOutputToContain('Falha ao enviar')
            ->assertExitCode(1);
    }
}
