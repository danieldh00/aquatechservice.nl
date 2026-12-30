<?php

namespace Tests\Feature\Site;

use App\Domains\Cms\User;
use App\Domains\Settings\Setting;
use App\Domains\Settings\Settings;
use App\Domains\Site\CompanyDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** Instellingen, Footer en bedrijfsgegevens. */
final class CompanyDetailsTest extends TestCase
{
    use RefreshDatabase;

    private const string PATH = '/instellingen/footer';

    public function test_without_a_change_the_site_shows_what_it_always_did(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('footer.company.phone', '06-47212019')->where('footer.company.tel', '0647212019')
            ->where('footer.company.social', [['icon' => 'fa-instagram', 'name' => 'Instagram', 'url' => 'https://www.instagram.com/hvtberegening/']])
            ->where('footer.company.pages.1', ['path' => '/over-ons', 'label' => 'Over ons'])->has('footer.company.pages', 5)
            ->where('footer.company.documents.1.path', '/pdf/privacyverklaring-aquatech-service.pdf'));
        // The screen accepts its own start values.
        $this->signIn();
        $this->post(self::PATH, $this->values())->assertSessionHasNoErrors();
    }

    public function test_a_change_is_on_every_page_at_once_and_for_search_engines_too(): void
    {
        $this->get('/over-ons')->assertOk();
        $this->signIn();
        $this->get(self::PATH)->assertOk()->assertSee('Oenenburgweg 218');
        $this->post(self::PATH, $this->values([
            Settings::PHONE => '0341-123456',
            Settings::STREET => 'Dorpsstraat 1',
            Settings::INSTAGRAM => 'https://www.instagram.com/voorbeeld/',
            Settings::FACEBOOK => 'https://www.facebook.com/voorbeeld',
            Settings::WHATSAPP => '06-12345678',
            Settings::FOOTER_PAGES => "Contact | /contact\r\n\r\nWebshop | https://example.com/winkel?a=b",
        ]))->assertSessionHasNoErrors()->assertSessionHas('status');

        foreach (['/over-ons', '/contact', '/diensten/beregening-voor-tuin'] as $address) {
            $answer = $this->get($address)->assertOk();
            $company = data_get($answer->inertiaProps(), 'footer.company');
            $this->assertIsArray($company);
            $this->assertSame(['0341-123456', '0341123456', 'Dorpsstraat 1'], [$company['phone'], $company['tel'], $company['street']]);
            $this->assertSame(['https://www.instagram.com/voorbeeld/', 'https://www.facebook.com/voorbeeld', 'https://wa.me/31612345678'], array_column((array) $company['social'], 'url'));
            $this->assertSame([['path' => '/contact', 'label' => 'Contact'], ['path' => 'https://example.com/winkel?a=b', 'label' => 'Webshop']], $company['pages']);
            $html = (string) $answer->getContent();
            $this->assertStringContainsString('"telephone":"+31341123456"', $html);
            $this->assertStringContainsString('"streetAddress":"Dorpsstraat 1"', $html);
            $this->assertStringContainsString('"sameAs":["https://www.instagram.com/voorbeeld/","https://www.facebook.com/voorbeeld"]', $html);
        }
    }

    public function test_an_account_can_be_taken_away(): void
    {
        $this->signIn();
        $this->post(self::PATH, $this->values([Settings::INSTAGRAM => '']))->assertSessionHasNoErrors();

        $this->assertSame([], CompanyDetails::shown()['social']);
        $this->assertStringNotContainsString('sameAs', (string) $this->get('/')->getContent());
    }

    /** All of it is on every page, so nothing may run as a script, lead to nothing or break the page. */
    #[TestWith([Settings::PHONE, ''])]
    #[TestWith([Settings::PHONE, 'bel ons'])]
    #[TestWith([Settings::PHONE, '06-123'])]
    #[TestWith([Settings::PHONE, '0612345678;ext=1'])]
    #[TestWith([Settings::EMAIL, 'geen-adres'])]
    #[TestWith([Settings::EMAIL, 'a@example.com?bcc=b@example.com'])]
    #[TestWith([Settings::KVK, '1234'])]
    #[TestWith([Settings::POSTCODE, '0000'])]
    #[TestWith([Settings::STREET, ''])]
    #[TestWith([Settings::INSTAGRAM, '@voorbeeld'])]
    #[TestWith([Settings::INSTAGRAM, 'javascript:alert(1)//https://www.instagram.com/a'])]
    #[TestWith([Settings::INSTAGRAM, 'http://www.instagram.com/voorbeeld'])]
    #[TestWith([Settings::INSTAGRAM, 'https://www.instagram.com.example.com/voorbeeld'])]
    #[TestWith([Settings::INSTAGRAM, 'https://www.instagram.com/'])]
    #[TestWith([Settings::FACEBOOK, 'https://www.instagram.com/voorbeeld'])]
    #[TestWith([Settings::WHATSAPP, 'https://wa.me/1'])]
    #[TestWith([Settings::FOOTER_PAGES, ''])]
    #[TestWith([Settings::FOOTER_PAGES, 'Contact'])]
    #[TestWith([Settings::FOOTER_PAGES, ' | /contact'])]
    #[TestWith([Settings::FOOTER_PAGES, 'Contact | contact'])]
    #[TestWith([Settings::FOOTER_PAGES, 'Contact | javascript:alert(1)'])]
    #[TestWith([Settings::FOOTER_PAGES, 'Contact | //example.com'])]
    #[TestWith([Settings::FOOTER_PAGES, 'Contact | /\\example.com'])]
    #[TestWith([Settings::FOOTER_PAGES, 'Weg | /diensten/bestaat-niet'])]
    #[TestWith([Settings::FOOTER_PAGES, "Contact | /contact\nNog eens | /contact"])]
    #[TestWith([Settings::FOOTER_DOCUMENTS, 'Privacyverklaring | /pdf/bestaat-niet.pdf'])]
    #[TestWith([Settings::FOOTER_DOCUMENTS, 'Voorwaarden | /pdf/algemene-voorwaarden-aquatech-service.pdf'])]
    public function test_wrong_input_is_refused_and_nothing_is_saved(string $field, string $value): void
    {
        $this->signIn();
        $this->post(self::PATH, $this->values([$field => $value, Settings::CITY => 'Ander']))->assertSessionHasErrors([$field]);

        $this->assertSame(0, Setting::query()->count());
    }

    public function test_endless_and_strange_input_is_refused(): void
    {
        $this->signIn();
        $many = implode("\n", array_map(static fn (int $i): string => "Link {$i} | /contact?{$i}", range(1, 13)));
        $this->post(self::PATH, $this->values([Settings::FOOTER_PAGES => $many]))->assertSessionHasErrors([Settings::FOOTER_PAGES]);
        $this->post(self::PATH, $this->values([Settings::FOOTER_PAGES => str_repeat('a', 5001)]))->assertSessionHasErrors([Settings::FOOTER_PAGES]);
        $this->post(self::PATH, [...$this->values(), Settings::FOOTER_PAGES => ['x'], Settings::PHONE => ['x'], Settings::INSTAGRAM => ['x']])
            ->assertSessionHasErrors([Settings::FOOTER_PAGES, Settings::PHONE, Settings::INSTAGRAM]);

        $this->assertSame(0, Setting::query()->count());
    }

    /**
     * @param  array<string, string>  $changes
     * @return array<string, string>
     */
    private function values(array $changes = []): array
    {
        $settings = app(Settings::class);
        $values = [];
        foreach ([Settings::PHONE, Settings::EMAIL, Settings::STREET, Settings::POSTCODE, Settings::CITY, Settings::KVK, Settings::INSTAGRAM,
            Settings::FACEBOOK, Settings::LINKEDIN, Settings::WHATSAPP, Settings::FOOTER_PAGES, Settings::FOOTER_DOCUMENTS] as $name) {
            $values[$name] = $settings->get($name);
        }

        return [...$values, ...$changes];
    }

    private function signIn(): void
    {
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));
    }
}
