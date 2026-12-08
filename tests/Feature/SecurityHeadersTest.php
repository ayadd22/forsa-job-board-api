<?php

namespace Tests\Feature;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_security_headers_are_added_to_responses(): void
    {
        $response = $this->get('/up');

        $response->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');

        $response->assertHeader('X-Frame-Options', 'DENY');

        $response->assertHeader(
            'Referrer-Policy',
            'strict-origin-when-cross-origin'
        );

        $response->assertHeader(
            'Content-Security-Policy',
            "default-src 'self'; frame-ancestors 'none'; object-src 'none';"
        );

        $this->assertFalse(
            $response->headers->has('X-Powered-By')
        );
    }
}
