<?php

namespace Tests\Feature;

use Tests\TestCase;

class ResponseSecurityHeadersTest extends TestCase
{
    public function test_login_keeps_same_origin_fullscreen_frames_and_disables_private_page_storage(): void
    {
        $response = $this->get('/login');
        $response->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }
}
