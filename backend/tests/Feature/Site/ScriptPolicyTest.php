<?php

namespace Tests\Feature\Site;

use App\Domains\Cms\User;
use App\Domains\Settings\Settings;
use App\Domains\Site\PageCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ScriptPolicyTest extends TestCase
{
    use RefreshDatabase;

    private const string HEADER = 'Content-Security-Policy';

    public function test_every_page_says_which_scripts_belong_to_it(): void
    {
        PageCache::store()->clear();
        $pages = [$this->get('/'), $this->get('/'), $this->get('/bestaat-niet/echt-niet'), $this->get('/login')];
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));
        foreach ([...$pages, $this->get('/dashboard'), $this->get('/projecten/aanmaken')] as $page) {
            $policy = (string) $page->headers->get(self::HEADER);
            $this->assertStringStartsWith("script-src 'self' ", $policy);
            $this->assertStringContainsString("; object-src 'none'; base-uri 'self'", $policy);
            // Either of these would let a script in a text run again.
            $this->assertStringNotContainsString('unsafe', $policy);
            $this->assertDoesNotMatchRegularExpression('~[ ](?:\*|https?:|data:|blob:)(?=[ ;])~', $policy);
        }
        $this->get('/sitemap.xml')->assertHeaderMissing(self::HEADER);
    }

    /** The browser would refuse it, without anybody noticing. */
    public function test_the_templates_have_no_script_that_the_policy_refuses(): void
    {
        app(Settings::class)->save([Settings::ANALYTICS_ID => 'G-ABC123', Settings::CLARITY_ID => 'abcdefghij', Settings::TURNSTILE_KEY => 'sleutel', Settings::TURNSTILE_SECRET => 'geheim']);
        foreach (['/', '/contact', '/login'] as $address) {
            preg_match_all('~<script\b([^>]*)>~i', (string) $this->get($address)->assertOk()->getContent(), $scripts);
            foreach ($scripts[1] as $attributes) {
                $this->assertMatchesRegularExpression('~\bsrc=|\btype="application/(?:ld\+)?json"~', $attributes);
            }
        }
    }
}
