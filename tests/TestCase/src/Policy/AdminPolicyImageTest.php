<?php
declare(strict_types=1);

namespace App\Test\TestCase\Policy;

use App\Model\Entity\User;
use App\Policy\AdminPolicy;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Traits\LoginTrait;
use Authorization\AuthorizationService;
use Authorization\IdentityDecorator;
use Authorization\IdentityInterface;
use Authorization\Policy\MapResolver;
use Cake\Http\ServerRequest;

class AdminPolicyImageTest extends AppTestCase
{

    use LoginTrait;

    private function getUser(string $email): IdentityInterface
    {
        /** @var User $user */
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

    private function canSaveImage(?IdentityInterface $user, string $objectType, int|string $uid, string $action = 'ajaxMiniUploadFormSaveUploadedImage'): bool
    {
        $request = (new ServerRequest())
            ->withParam('plugin', 'Admin')
            ->withParam('controller', 'Intern')
            ->withParam('action', $action)
            ->withParsedBody([
                'uid' => $uid,
                'objectType' => $objectType,
            ]);
        return (new AdminPolicy())->canAccess($user, $request) === true;
    }

    private function canDeleteImage(?IdentityInterface $user, int $uid): bool
    {
        $request = (new ServerRequest())
            ->withParam('plugin', 'Admin')
            ->withParam('controller', 'Intern')
            ->withParam('action', 'ajaxMiniUploadFormDeleteImage')
            ->withParam('pass', [$uid]);
        return (new AdminPolicy())->canAccess($user, $request) === true;
    }

    public function testSaveImageAsOrga(): void
    {
        $orga = $this->getUser('johndoe@mailinator.com');
        $this->assertTrue($this->canSaveImage($orga, 'users', 1));
        $this->assertTrue($this->canSaveImage($orga, 'workshops', 2));
        $this->assertTrue($this->canSaveImage($orga, 'events', 6));

        $this->assertFalse($this->canSaveImage($orga, 'users', 3));
        $this->assertFalse($this->canSaveImage($orga, 'workshops', 11));
        $this->assertFalse($this->canSaveImage($orga, 'events', 12));
        $this->assertFalse($this->canSaveImage($orga, 'posts', 4));
        $this->assertFalse($this->canSaveImage($orga, 'posts', 4, 'ajaxMiniUploadFormSaveUploadedImagesMultiple'));

        // objectType must match the type of the uid
        $this->assertFalse($this->canSaveImage($orga, 'users', 2));
        $this->assertFalse($this->canSaveImage($orga, 'workshops', 1));
        $this->assertFalse($this->canSaveImage($orga, 'pages', 5));
        $this->assertFalse($this->canSaveImage($orga, '../users', 1));
    }

    public function testSaveImageAsRepairhelper(): void
    {
        $repairhelper = $this->getUser('maxmuster@mailinator.com');
        $this->assertTrue($this->canSaveImage($repairhelper, 'users', 3));
        $this->assertFalse($this->canSaveImage($repairhelper, 'users', 1));
        $this->assertFalse($this->canSaveImage($repairhelper, 'workshops', 2));
        $this->assertFalse($this->canSaveImage($repairhelper, 'events', 6));
    }

    public function testSaveImageAsAdmin(): void
    {
        $admin = $this->getUser('admin@mailinator.com');
        $this->assertTrue($this->canSaveImage($admin, 'users', 1));
        $this->assertTrue($this->canSaveImage($admin, 'workshops', 11));
        $this->assertTrue($this->canSaveImage($admin, 'events', 12));
        $this->assertTrue($this->canSaveImage($admin, 'posts', 4));
        $this->assertTrue($this->canSaveImage($admin, 'posts', 4, 'ajaxMiniUploadFormSaveUploadedImagesMultiple'));
        $this->assertFalse($this->canSaveImage($admin, 'pages', 5));
        $this->assertFalse($this->canSaveImage($admin, 'workshops', 1));
    }

    public function testSaveImageWithoutLogin(): void
    {
        $this->assertFalse($this->canSaveImage(null, 'users', 1));
    }

    public function testDeleteImage(): void
    {
        $orga = $this->getUser('johndoe@mailinator.com');
        $this->assertTrue($this->canDeleteImage($orga, 1));
        $this->assertTrue($this->canDeleteImage($orga, 2));
        $this->assertTrue($this->canDeleteImage($orga, 6));
        $this->assertFalse($this->canDeleteImage($orga, 3));
        $this->assertFalse($this->canDeleteImage($orga, 11));
        $this->assertFalse($this->canDeleteImage($orga, 12));
        $this->assertFalse($this->canDeleteImage($orga, 999));

        $admin = $this->getUser('admin@mailinator.com');
        $this->assertTrue($this->canDeleteImage($admin, 11));
    }

    public function testSaveImageOfOtherWorkshopIsRedirectedToLogin(): void
    {
        $this->loginAsOrga();
        $this->configRequest([
            'headers' => [
                'X_REQUESTED_WITH' => 'XMLHttpRequest',
            ]
        ]);
        $this->post('/admin/intern/ajaxMiniUploadFormSaveUploadedImage', [
            'uid' => 11,
            'objectType' => 'workshops',
            'filename' => '/tmp/images/doesnotexist.jpg',
        ]);
        $this->assertRedirectContains('/users/login');
    }

    public function testDeleteImageOfOtherUserIsRedirectedToLogin(): void
    {
        $this->loginAsRepairhelper();
        $this->get('/admin/intern/ajaxMiniUploadFormDeleteImage/1');
        $this->assertRedirectContains('/users/login');
    }

}
