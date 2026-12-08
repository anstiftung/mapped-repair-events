<?php
declare(strict_types=1);

namespace App\Test\TestCase\Policy;

use App\Policy\EventsPolicy;
use App\Test\TestCase\AppTestCase;
use Authorization\AuthorizationService;
use Authorization\IdentityDecorator;
use Authorization\IdentityInterface;
use Authorization\Policy\MapResolver;
use Cake\Http\ServerRequest;

class EventsPolicyTest extends AppTestCase
{

    private function getIdentity(string $email): IdentityInterface
    {
        $user = $this->getTableLocator()->get('Users')->find('all',
            conditions: [
                'Users.email' => $email,
            ],
            contain: [
                'Groups',
            ]
        )->first();
        return new IdentityDecorator(new AuthorizationService(new MapResolver()), $user);
    }

    /**
     * @param list<int> $pass
     */
    private function canAccess(IdentityInterface $identity, string $action, array $pass): bool
    {
        $request = (new ServerRequest())
            ->withParam('controller', 'Events')
            ->withParam('action', $action)
            ->withParam('pass', $pass);
        return (new EventsPolicy())->canAccess($identity, $request) === true;
    }

    public function testAddAsOrga(): void
    {
        $this->getTableLocator()->get('Workshops')->updateAll(['status' => APP_ON], ['uid' => 11]);
        $orga = $this->getIdentity('johndoe@mailinator.com');
        $this->assertTrue($this->canAccess($orga, 'add', [2]));
        $this->assertFalse($this->canAccess($orga, 'add', [11]));
        $this->assertFalse($this->canAccess($orga, 'add', [999]));
        $this->assertFalse($this->canAccess($orga, 'add', []));
    }

    public function testNotExistingEvent(): void
    {
        $orga = $this->getIdentity('johndoe@mailinator.com');
        $this->assertTrue($this->canAccess($orga, 'delete', [6]));
        foreach (['edit', 'delete', 'duplicate', 'ajaxGetSeriesInfo'] as $action) {
            $this->assertFalse($this->canAccess($orga, $action, [999]), $action);
            $this->assertFalse($this->canAccess($orga, $action, []), $action);
        }

        $admin = $this->getIdentity('admin@mailinator.com');
        $this->assertFalse($this->canAccess($admin, 'delete', [999]));
    }

}
