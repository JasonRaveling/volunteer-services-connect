<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Tests\TestCase;

/** T-008: production URLs are always https. */
class ProductionConfigTest extends TestCase
{
    public function test_urls_use_https_in_production(): void
    {
        $this->app['env'] = 'production';
        (new AppServiceProvider($this->app))->boot();

        $this->assertStringStartsWith('https://', url('/login'));
        $this->assertStringStartsWith('https://', route('password.request'));
    }

    public function test_urls_keep_the_request_scheme_outside_production(): void
    {
        $this->assertSame('testing', $this->app->environment());

        $this->assertStringStartsWith('http://', url('/login'));
    }
}
