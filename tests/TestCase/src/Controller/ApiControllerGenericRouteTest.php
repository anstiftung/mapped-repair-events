<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\Fixture\ApiTokensFixture;
use App\Test\TestCase\AppTestCase;

/**
 * the api actions must not be reachable via the generic route /{controller}/{action} (without ApiTokenAuthMiddleware)
 */
class ApiControllerGenericRouteTest extends AppTestCase
{

    /**
     * @return list<string>
     */
    private function getGenericRouteUrls(): array
    {
        return [
            '/api/getStatistics?city=Berlin',
            '/api/get-statistics?city=Berlin',
            '/api/getSplitter',
            '/api/getWorkshopsForHyperModeWebsite',
            '/api/getWorkshopsWithCityFilter?city=Berlin',
        ];
    }

    public function testGenericRouteWithoutTokenIsRejected(): void
    {
        foreach ($this->getGenericRouteUrls() as $url) {
            $this->get($url);
            $this->assertResponseCode(401, $url);
            $this->assertContentType('application/json');
        }
    }

    public function testGenericRouteWithTokenIsRejected(): void
    {
        foreach ($this->getGenericRouteUrls() as $url) {
            $this->configRequest([
                'headers' => [
                    'Authorization' => 'Bearer ' . ApiTokensFixture::VALID_STATISTICS_TOKEN,
                    'Origin' => 'http://localhost',
                ],
            ]);
            $this->get($url);
            $this->assertResponseCode(401, $url);
        }
    }

}
