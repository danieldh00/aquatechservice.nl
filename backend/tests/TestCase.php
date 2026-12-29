<?php

namespace Tests;

use App\Domains\Cms\Http\RequireMfa;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The tests run without a build of the frontend.
        $this->withoutVite();
        // The users in the tests have no MFA; MfaTest puts it back.
        $this->withoutMiddleware(RequireMfa::class);
    }
}
