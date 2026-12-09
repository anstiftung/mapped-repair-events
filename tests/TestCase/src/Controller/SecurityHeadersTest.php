<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;

class SecurityHeadersTest extends AppTestCase
{

    public function testPageHasSecurityHeaders(): void
    {
        $this->get('/');
        $this->assertResponseOk();
        $this->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function testWidgetCanBeEmbedded(): void
    {
        $this->get('/widgets/map');
        $this->assertResponseOk();
        $this->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertFalse($this->_response->hasHeader('X-Frame-Options'));
    }

}
