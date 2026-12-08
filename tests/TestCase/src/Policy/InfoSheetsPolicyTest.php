<?php
declare(strict_types=1);

namespace App\Test\TestCase\Policy;

use App\Policy\InfoSheetsPolicy;
use App\Test\TestCase\AppTestCase;
use Authorization\AuthorizationService;
use Authorization\IdentityDecorator;
use Authorization\IdentityInterface;
use Authorization\Policy\MapResolver;
use Cake\Http\ServerRequest;

class InfoSheetsPolicyTest extends AppTestCase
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
            ->withParam('controller', 'InfoSheets')
            ->withParam('action', $action)
            ->withParam('pass', $pass);
        return (new InfoSheetsPolicy())->canAccess($identity, $request) === true;
    }

    public function testFullDownload(): void
    {
        $this->assertTrue($this->canAccess($this->getIdentity('admin@mailinator.com'), 'fullDownload', []));
        $this->assertFalse($this->canAccess($this->getIdentity('johndoe@mailinator.com'), 'fullDownload', []));
        $this->assertFalse($this->canAccess($this->getIdentity('maxmuster@mailinator.com'), 'fullDownload', []));
    }

    public function testDownload(): void
    {
        $this->assertTrue($this->canAccess($this->getIdentity('admin@mailinator.com'), 'download', [11]));

        $orga = $this->getIdentity('johndoe@mailinator.com');
        $this->assertTrue($this->canAccess($orga, 'download', [2]));
        $this->assertFalse($this->canAccess($orga, 'download', [11]));
        $this->assertFalse($this->canAccess($orga, 'download', [999]));
        $this->assertFalse($this->canAccess($orga, 'download', []));

        $this->assertFalse($this->canAccess($this->getIdentity('maxmuster@mailinator.com'), 'download', [2]));
    }

    public function testAdd(): void
    {
        $this->assertTrue($this->canAccess($this->getIdentity('admin@mailinator.com'), 'add', [12]));

        $orga = $this->getIdentity('johndoe@mailinator.com');
        $this->assertTrue($this->canAccess($orga, 'add', [6]));
        $this->assertFalse($this->canAccess($orga, 'add', [12]));
        $this->assertFalse($this->canAccess($orga, 'add', [999]));
        $this->assertFalse($this->canAccess($orga, 'add', []));

        $this->assertFalse($this->canAccess($this->getIdentity('maxmuster@mailinator.com'), 'add', [6]));
    }

    public function testEditNotExistingInfoSheet(): void
    {
        $orga = $this->getIdentity('johndoe@mailinator.com');
        $this->assertTrue($this->canAccess($orga, 'edit', [7]));
        $this->assertFalse($this->canAccess($orga, 'edit', [999]));
        $this->assertFalse($this->canAccess($orga, 'delete', []));
    }

}
