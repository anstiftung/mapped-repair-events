<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Controller\AppController;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Traits\LoginTrait;
use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use ReflectionMethod;

class OpenRedirectTest extends AppTestCase
{

    use LoginTrait;

    private function getLocalUrl(string $url): string
    {
        $controller = new AppController(new ServerRequest([
            'environment' => [
                'HTTP_HOST' => 'www.example.org',
            ],
        ]));
        $method = new ReflectionMethod($controller, 'getLocalUrl');
        return $method->invoke($controller, $url);
    }

    public function testGetLocalUrl(): void
    {
        $this->assertSame('/termine?refererParams=x', $this->getLocalUrl('/termine?refererParams=x'));
        $this->assertSame('/termine?a=1', $this->getLocalUrl('https://www.example.org/termine?a=1'));
        $this->assertSame('/', $this->getLocalUrl('https://www.example.org'));
        $this->assertSame('/', $this->getLocalUrl(''));

        $this->assertSame('/', $this->getLocalUrl('https://evil.example/termine'));
        $this->assertSame('/', $this->getLocalUrl('//evil.example/termine'));
        $this->assertSame('/', $this->getLocalUrl('/\\evil.example/termine'));
        $this->assertSame('/', $this->getLocalUrl('https://www.example.org.evil.example/'));
        $this->assertSame('/', $this->getLocalUrl('javascript:alert(1)'));
        $this->assertSame('/', $this->getLocalUrl('evil.example'));
    }

    public function testExternalRefererFromPostIsNotUsed(): void
    {
        $this->loginAsOrga();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventDelete(6), [
            'referer' => 'https://evil.example/phishing',
        ]);
        $this->assertRedirect();
        $this->assertHeaderNotContains('Location', 'evil.example');
    }

    public function testExternalHttpRefererIsNotUsed(): void
    {
        $this->loginAsOrga();
        $this->configRequest([
            'headers' => [
                'Referer' => 'https://evil.example/phishing',
            ],
        ]);
        $this->post(Configure::read('AppConfig.htmlHelper')->urlInfoSheetDelete(7));
        $this->assertRedirect();
        $this->assertHeaderNotContains('Location', 'evil.example');
    }

}
