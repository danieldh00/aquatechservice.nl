<?php

namespace Tests\Feature\Cms;

use App\Domains\Cms\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class LoginTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array{string, string}> */
    public static function screens(): array
    {
        return [
            ['GET', '/dashboard'], ['GET', '/bezoekcijfers'], ['GET', '/profiel'], ['POST', '/profiel'], ['POST', '/sitemap/generate'],
            ['GET', '/page/content/index'], ['GET', '/page/edit/1'], ['POST', '/page/update/1'], ['POST', '/page/content/store'],
            ['GET', '/projecten/beheren'], ['DELETE', '/projecten/destroy/1/destroy'], ['GET', '/works/beheren'],
            ['POST', '/works/1/photos'], ['POST', '/workImage/update/1'], ['DELETE', '/workImage/destroy/1'],
            ['GET', '/step/beheren'], ['GET', '/review/beheren'], ['GET', '/project/cms/images'],
            ['GET', '/instellingen'], ['GET', '/instellingen/metingen'], ['GET', '/instellingen/werkgebied'], ['POST', '/instellingen/werkgebied'], ['POST', '/instellingen/metingen'], ['GET', '/instellingen/microsoft'],
            ['GET', '/updates'], ['GET', '/updates/status'], ['POST', '/updates'],
            ['GET', '/gebruikers'], ['POST', '/gebruikers'], ['POST', '/gebruikers/1'], ['DELETE', '/gebruikers/1'],
            ['GET', '/archief'], ['POST', '/archief/terugzetten'], ['POST', '/archief/verwijderen'],
        ];
    }

    #[DataProvider('screens')]
    public function test_a_guest_must_log_in(string $method, string $path): void
    {
        $this->call($method, $path)->assertRedirect('/login');
    }

    public function test_logging_in_and_out(): void
    {
        $user = $this->user();
        $this->get('/login')->assertOk()
            ->assertInertia(static fn (AssertableInertia $page) => $page->component('LoginPage', false))
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->post('/login', ['email' => 'Beheer@Example.com', 'password' => 'geheim-wachtwoord'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->get('/login')->assertRedirect('/dashboard');

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_a_wrong_password_is_refused_and_too_many_block(): void
    {
        $this->user();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'beheer@example.com', 'password' => 'fout'])
                ->assertSessionHasErrors(['email' => 'Deze combinatie van e-mailadres en wachtwoord klopt niet.']);
        }
        $this->post('/login', ['email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_one_visitor_cannot_go_through_many_accounts(): void
    {
        $this->user();
        for ($i = 0; $i < 30; $i++) {
            $this->post('/login', ['email' => "iemand{$i}@example.com", 'password' => 'fout']);
        }
        $good = ['email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord'];
        $this->post('/login', $good)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.9'])->post('/login', $good)->assertRedirect('/dashboard');
    }

    public function test_changing_the_password_needs_the_current_one(): void
    {
        $user = $this->user();
        $new = ['name' => 'Nieuw', 'email' => 'nieuw@example.com', 'password' => 'een-ander-wachtwoord', 'password_confirmation' => 'een-ander-wachtwoord'];

        $this->actingAs($user)->post('/profiel', [...$new, 'current_password' => 'fout'])->assertSessionHasErrors('current_password');
        $this->actingAs($user)->post('/profiel', [...$new, 'current_password' => 'geheim-wachtwoord'])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('nieuw@example.com', $user->email);
        $this->assertTrue(Hash::check('een-ander-wachtwoord', $user->password));
    }

    public function test_a_new_password_ends_the_other_sessions(): void
    {
        $user = $this->user();
        $this->post('/login', ['email' => $user->email, 'password' => 'geheim-wachtwoord']);
        $this->get('/dashboard')->assertOk();

        // As if it was changed in another browser.
        User::query()->findOrFail($user->id)->update(['password' => 'een-ander-wachtwoord']);
        $this->app->make('auth')->forgetGuards();
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_the_current_password_cannot_be_guessed(): void
    {
        $this->actingAs($this->user());
        $data = ['name' => 'Beheer', 'email' => 'beheer@example.com'];
        for ($i = 0; $i < 5; $i++) {
            $this->post('/profiel', [...$data, 'current_password' => 'fout'])->assertSessionHasErrors('current_password');
        }
        $this->post('/profiel', [...$data, 'current_password' => 'geheim-wachtwoord'])->assertSessionHasErrors('current_password');
    }

    public function test_the_command_makes_a_user_with_a_password(): void
    {
        $this->assertSame(0, Artisan::call('cms:gebruiker', ['email' => 'nieuw@example.com', '--naam' => 'Nieuw']));
        $user = User::query()->where('email', 'nieuw@example.com')->firstOrFail();
        preg_match_all('/\S{12,}/', Artisan::output(), $words);
        $this->assertNotEmpty(array_filter($words[0], static fn (string $word): bool => Hash::check($word, $user->password)));
    }

    public function test_managing_the_users(): void
    {
        $this->actingAs($me = $this->user());
        $data = ['name' => 'Collega', 'email' => 'Collega@Example.com', 'password' => 'een-lang-wachtwoord', 'own_password' => 'geheim-wachtwoord'];
        $this->post('/gebruikers', [...$data, 'own_password' => 'fout'])->assertSessionHasErrors('own_password');
        $this->post('/gebruikers', [...$data, 'password' => 'kort'])->assertSessionHasErrors('password');
        $this->post('/gebruikers', [...$data, 'password' => ''])->assertSessionHasErrors('password');
        $this->post('/gebruikers', [...$data, 'email' => 'beheer@example.com'])->assertSessionHasErrors('email');
        $this->assertSame(1, User::query()->count());

        $this->post('/gebruikers', $data)->assertSessionHasNoErrors();
        $colleague = User::query()->where('email', 'collega@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('een-lang-wachtwoord', $colleague->password));
        $this->get("/gebruikers/{$colleague->id}")->assertOk()->assertDontSee($colleague->password);

        // Without a new password the old one stays, with one the remembered browsers are signed out.
        $token = $colleague->getRememberToken();
        $this->post("/gebruikers/{$colleague->id}", [...$data, 'name' => 'Ander', 'password' => ''])->assertSessionHasNoErrors();
        $colleague->refresh();
        $this->assertSame(['Ander', $token], [$colleague->name, $colleague->getRememberToken()]);
        $this->post("/gebruikers/{$colleague->id}", [...$data, 'password' => 'een-nieuw-wachtwoord'])->assertSessionHasNoErrors();
        $colleague->refresh();
        $this->assertTrue(Hash::check('een-nieuw-wachtwoord', $colleague->password));
        $this->assertNotSame($token, $colleague->getRememberToken());

        // The own account is under Mijn profiel.
        $this->get('/gebruikers')->assertInertia(static fn (AssertableInertia $page) => $page->has('rows', 2)
            ->where('rows.0.editPath', '/profiel')->where('rows.0.destroyPath', null));
        $this->delete("/gebruikers/{$me->id}")->assertForbidden();
        $this->post("/gebruikers/{$me->id}", $data)->assertForbidden();
        $this->delete("/gebruikers/{$colleague->id}")->assertRedirect('/gebruikers');
        $this->assertSame(1, User::query()->count());
    }

    private function user(): User
    {
        return User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']);
    }
}
