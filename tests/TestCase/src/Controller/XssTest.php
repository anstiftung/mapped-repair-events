<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\Mock\GeoServiceMock;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Traits\LoginTrait;
use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Event\EventInterface;

class XssTest extends AppTestCase
{
    use LoginTrait;

    private const string IMAGE_PAYLOAD = '.jpg" onerror="PROBE()" x="';

    /**
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event
     */
    public function controllerSpy(EventInterface $event, ?Controller $controller = null): void
    {
        parent::controllerSpy($event, $controller);
        $this->_controller->geoService = new GeoServiceMock();
    }

    public function tearDown(): void
    {
        $_GET = [];
        parent::tearDown();
    }

    /**
     * WidgetsController reads $_GET and echoes messages for invalid params
     * @param array<string, string> $params
     */
    private function getWidget(string $action, array $params): string
    {
        $_GET = $params;
        ob_start();
        $this->get('/widgets/' . $action);
        $output = (string) ob_get_clean();
        $this->assertResponseOk();
        return $output;
    }

    public function testWorkshopDetailWithValidEvent(): void
    {
        $this->get('/test-workshop?event=6,2040-01-02');
        $this->assertResponseOk();
        $this->assertResponseContains('initialDate : "2040-01-02"');
        $this->assertResponseContains('showEventDetail("[\u0022');
    }

    public function testMobileWorkshopDetailWithValidEvent(): void
    {
        $this->session(['isMobile' => true]);
        $this->get('/test-workshop?event=6,2040-01-02');
        $this->assertResponseOk();
        $this->assertResponseContains('showEventDetail("[\u00226\u0022,\u00222040-01-02\u0022]", true)');
    }

    public function testWorkshopDetailIgnoresInvalidEvent(): void
    {
        $events = [
            "1,PROBE';PROBE();//</script><script>PROBE()</script>",
            "1');PROBE();//,2040-01-02",
            '1,2040-13-45',
        ];
        foreach ($events as $event) {
            $_GET = ['event' => $event];
            $this->get('/test-workshop?event=' . rawurlencode($event));
            $this->assertResponseOk();
            $this->assertResponseNotContains('PROBE()');
            $this->assertResponseNotContains('initialDate');
            $this->assertResponseNotContains('Helper.showEventDetail(');
        }
        // tags are already removed from query params, the remaining value is valid
        $event = '1,2040-01-02</script><script>PROBE()</script>';
        $_GET = ['event' => $event];
        $this->get('/test-workshop?event=' . rawurlencode($event));
        $this->assertResponseOk();
        $this->assertResponseNotContains('PROBE()');

        $this->get('/test-workshop?event[]=1');
        $this->assertResponseOk();
        $this->assertResponseNotContains('initialDate');
    }

    public function testMapWidgetEscapesParams(): void
    {
        $payload = "');PROBE();//</script><script>PROBE()</script>";
        foreach (['map', 'mapWithFundings'] as $action) {
            $this->getWidget($action, [
                'lat' => '50.1',
                'lng' => '10.1',
                'zoomLevel' => '9' . $payload,
                'markerSrc' => 'https://example.com/a.png' . $payload,
                'foundMarkerSrc' => 'https://example.com/b.png' . $payload,
            ]);
            $this->assertResponseNotContains($payload);
            $this->assertResponseNotContains('<script>PROBE');
            $this->assertResponseContains(', 9, "https:\/\/example.com\/a.png\u0027);PROBE();\/\/\u003C\/script\u003E');
        }
    }

    public function testMapWidgetValidatesColors(): void
    {
        $invalidColors = [
            'abc</style><script>PROBE()</script>',
            'PROBE()abcdef',
            '#abc</style><script>PROBE()</script>',
            'rgb(1,2,3)</style><script>PROBE()</script>',
            'abc}body{color:PROBE',
            'abcde',
        ];
        foreach ($invalidColors as $color) {
            $output = $this->getWidget('map', ['buttonColor' => $color]);
            $this->assertStringContainsString('Der Wert für den Parameter "buttonColor" ist nicht gültig.', $output, $color);
            $this->assertStringNotContainsString('PROBE', $output);
            $this->assertResponseNotContains('PROBE');
        }

        $validColors = [
            'abc' => '#abc',
            'aabbcc' => '#aabbcc',
            'aabbcc80' => '#aabbcc80',
            '#AABBCC' => '#AABBCC',
            'red' => 'red',
            'rgb(1, 2, 3)' => 'rgb(1, 2, 3)',
            'rgba(1,2,3,0.5)' => 'rgba(1,2,3,0.5)',
            'hsl(120,50%,50%)' => 'hsl(120,50%,50%)',
            'hsla(120,50%,50%,0.5)' => 'hsla(120,50%,50%,0.5)',
        ];
        foreach ($validColors as $color => $expected) {
            $this->getWidget('map', ['buttonColor' => $color]);
            $this->assertResponseContains('.button, a.button { color: ' . $expected . ' ! important;}', $color);
        }
    }

    public function testProfileRejectsInvalidImage(): void
    {
        $data = [
            'referer' => '/',
            'Users' => [
                'nick' => 'MaxMuster',
                'firstname' => 'Max',
                'lastname' => 'Muster',
                'zip' => '12345',
                'email' => 'maxmuster@mailinator.com',
                'groups' => ['_ids' => [GROUPS_REPAIRHELPER]],
                'image' => '3' . self::IMAGE_PAYLOAD,
            ],
        ];
        $usersTable = $this->getTableLocator()->get('Users');
        $this->loginAsRepairhelper();
        $this->post('/users/profil', $data);
        $this->assertResponseOk();
        $this->assertResponseNotContains('" onerror="PROBE()"');
        $this->assertEmpty($usersTable->get(3)->image);

        $data['Users']['image'] = '3.jpg?1700000000';
        $this->post('/users/profil', $data);
        $this->assertResponseCode(302);
        $this->assertSame('3.jpg?1700000000', $usersTable->get(3)->image);
    }

    public function testWorkshopRejectsInvalidImage(): void
    {
        $this->loginAsOrga();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlWorkshopEdit(2), [
            'referer' => '/',
            'Workshops' => [
                'name' => 'Test Workshop',
                'url' => 'test-workshop',
                'use_custom_coordinates' => true,
                'lat' => 52.520008,
                'lng' => 13.404954,
                'image' => '2' . self::IMAGE_PAYLOAD,
            ],
        ]);
        $this->assertResponseOk();
        $this->assertResponseNotContains('" onerror="PROBE()"');
        $this->assertStringNotContainsString('PROBE', (string) $this->getTableLocator()->get('Workshops')->get(2)->image);
    }

    /**
     * values that were saved before the validation existed
     */
    public function testAlreadySavedInvalidImagesAreEscaped(): void
    {
        foreach (['Users' => 3, 'Workshops' => 2, 'Events' => 6] as $tableName => $uid) {
            $this->getTableLocator()->get($tableName)->updateAll(['image' => $uid . self::IMAGE_PAYLOAD], ['uid' => $uid]);
        }
        $containsPayload = [];
        foreach (['/', '/users/profile/3', '/aktive', '/test-workshop', '/orte', '/termine'] as $url) {
            $this->get($url);
            $this->assertResponseOk($url);
            $this->assertResponseNotContains('" onerror="PROBE()"', $url);
            if (str_contains((string) $this->_response->getBody(), '&quot; onerror=&quot;PROBE()')) {
                $containsPayload[] = $url;
            }
        }
        $this->assertContains('/users/profile/3', $containsPayload);
        $this->assertContains('/test-workshop', $containsPayload);
        $this->assertContains('/orte', $containsPayload);
    }

}
