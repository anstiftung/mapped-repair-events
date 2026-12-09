<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Cache\Cache;

class LoginRateLimitTest extends AppTestCase
{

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

    private function login(string $email, string $password): void
    {
        $this->post('/users/login', [
            'email' => $email,
            'password' => $password,
        ]);
    }

    public function testLoginIsBlockedAfterTooManyAttemptsForEmail(): void
    {
        $email = 'johndoe@mailinator.com';
        $password = 'Correct&Password12';
        $this->getTableLocator()->get('Users')->updateAll(
            ['password' => (new DefaultPasswordHasher())->hash($password)],
            ['uid' => 1],
        );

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

}
