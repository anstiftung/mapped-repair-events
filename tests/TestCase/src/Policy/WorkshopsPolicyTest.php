<?php
declare(strict_types=1);

namespace App\Test\TestCase\Policy;

use App\Policy\WorkshopsPolicy;
use App\Test\TestCase\AppTestCase;
use Authorization\AuthorizationService;
use Authorization\IdentityDecorator;
use Authorization\IdentityInterface;
use Authorization\Policy\MapResolver;
use Cake\Http\ServerRequest;

class WorkshopsPolicyTest extends AppTestCase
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
            ->withParam('controller', 'Workshops')
            ->withParam('action', $action)
            ->withParam('pass', $pass);
        return (new WorkshopsPolicy())->canAccess($identity, $request) === true;
    }

    public function testEditNotExistingWorkshop(): void
    {
        $orga = $this->getIdentity('johndoe@mailinator.com');
        $this->assertTrue($this->canAccess($orga, 'edit', [2]));
        $this->assertFalse($this->canAccess($orga, 'edit', [999]));
        $this->assertFalse($this->canAccess($orga, 'edit', []));
    }

}
