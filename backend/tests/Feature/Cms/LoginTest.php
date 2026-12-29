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
            ['GET', '/dashboard'], ['GET', '/profiel'], ['POST', '/profiel'], ['POST', '/sitemap/generate'],
            ['GET', '/page/content/index'], ['GET', '/page/edit/1'], ['POST', '/page/update/1'], ['POST', '/page/content/store'],
            ['GET', '/projecten/beheren'], ['DELETE', '/projecten/destroy/1/destroy'], ['GET', '/works/beheren'],
            ['POST', '/works/1/photos'], ['POST', '/workImage/update/1'], ['DELETE', '/workImage/destroy/1'],
            ['GET', '/step/beheren'], ['GET', '/review/beheren'], ['GET', '/project/cms/images'],
            ['GET', '/updates'], ['GET', '/updates/status'], ['POST', '/updates'],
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

    private function user(): User
    {
        return User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']);
    }
}
