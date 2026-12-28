<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Cache\Cache;
use PHPUnit\Framework\Attributes\DataProvider;

class LoginRateLimitTest extends AppTestCase
{

    private const string EMAIL = 'johndoe@mailinator.com';
    private const string PASSWORD = 'Correct&Password12';

    private bool $cacheWasEnabled;

    public function setUp(): void
    {
        parent::setUp();
        $this->cacheWasEnabled = Cache::enabled();
        Cache::enable();
        Cache::clear();
    }

    public function tearDown(): void
    {
        Cache::clear();
        if (!$this->cacheWasEnabled) {
            Cache::disable();
        }
        parent::tearDown();
    }

    private function setPassword(): void
    {
        $this->getTableLocator()->get('Users')->updateAll(
            ['password' => (new DefaultPasswordHasher())->hash(self::PASSWORD)],
            ['uid' => 1],
        );
    }

    private function login(string $email, string $password): void
    {
        $this->post('/users/login', [
            'email' => $email,
            'password' => $password,
        ]);
    }

    public function testLoginIsBlockedAfterTooManyAttemptsForEmail(): void
    {
        $email = self::EMAIL;
        $password = self::PASSWORD;
        $this->setPassword();

        for ($i = 0; $i < 10; $i++) {
            $this->login($email, 'wrong-password');
            $this->assertResponseOk();
        }

        $this->login($email, $password);
        $this->assertResponseCode(429);
        $this->assertResponseContains('Zu viele Anmeldeversuche');
        $this->assertSession(null, 'Auth');

        $this->login('other@mailinator.com', 'wrong-password');
        $this->assertResponseOk();
    }

    public function testLoginWorksOnLoginUrl(): void
    {
        $this->setPassword();
        $this->login(self::EMAIL, self::PASSWORD);
        $this->assertResponseCode(302);
        $this->assertSession(1, 'Auth');
    }

    #[DataProvider('otherUrlsProvider')]
    public function testLoginIsNotPossibleOnOtherUrls(string $url): void
    {
        $this->setPassword();
        $this->post($url, [
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ]);
        $this->assertSession(null, 'Auth');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherUrlsProvider(): array
    {
        return [
            'trailing slash' => ['/users/login/'],
            'upper case' => ['/Users/login'],
            'extension' => ['/users/login.html'],
            'url encoded' => ['/users/%6cogin'],
            'home' => ['/'],
            'other page' => ['/termine'],
        ];
    }

    public function testLoginIsBlockedForOtherHttpMethods(): void
    {
        $this->setPassword();
        for ($i = 0; $i < 10; $i++) {
            $this->put('/users/login', ['email' => self::EMAIL, 'password' => 'wrong-password']);
        }

        $this->put('/users/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        $this->assertResponseCode(429);
        $this->assertSession(null, 'Auth');
    }

    public function testLoginIsBlockedForDifferentSpellingsOfEmail(): void
    {
        $this->setPassword();
        foreach (['jöhndoe', 'jóhndoe', 'jòhndoe', 'jôhndoe', 'johndöe', 'johndóe', 'johndòe', 'johndôe', 'johndoé', 'johndoè'] as $name) {
            $this->login($name . '@mailinator.com', 'wrong-password');
            $this->assertResponseOk();
        }

        $this->login('johndoê@mailinator.com', self::PASSWORD);
        $this->assertResponseCode(429);
        $this->assertSession(null, 'Auth');
    }

    public function testLoginFormPostsToLoginUrl(): void
    {
        $this->get('/users/login/?redirect=%2Fusers%2Fwelcome');
        $this->assertResponseContains('action="/users/login?redirect=%2Fusers%2Fwelcome"');
    }

}
