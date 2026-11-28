<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_test/request-origin', fn (Request $request): array => ['secure' => $request->secure(), 'url' => url('/tickets'), 'ip' => $request->ip()]);
    }

    public function test_https_forwarded_by_the_container_proxy_is_honoured(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '10.89.0.12'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '41.57.100.20', 'X-Forwarded-Host' => 'mufambi.example', 'X-Forwarded-Port' => '443'])
            ->getJson('/_test/request-origin')
            ->assertOk()
            ->assertJson(['secure' => true, 'url' => 'https://mufambi.example/tickets', 'ip' => '41.57.100.20']);
    }

    public function test_forwarded_headers_from_a_public_address_are_ignored(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '41.57.100.20'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '1.2.3.4'])
            ->getJson('/_test/request-origin')
            ->assertOk()
            ->assertJson(['secure' => false, 'ip' => '41.57.100.20']);
    }
}
