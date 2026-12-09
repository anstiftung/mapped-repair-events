<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Traits\LoginTrait;
use Cake\Core\Configure;

class AdminWorknewsControllerTest extends AppTestCase
{
    use LoginTrait;

    public function setUp(): void
    {
        parent::setUp();
        $this->getTableLocator()->get('Workshops')->updateAll(['status' => APP_OFF], ['uid' => 11]);
    }

    private function countSubscriptions(int $workshopUid): int
    {
        return $this->getTableLocator()->get('Worknews')->find()->where(['workshop_uid' => $workshopUid])->count();
    }

    public function testIndexPreselectsFilteredWorkshop(): void
    {
        $this->loginAsAdmin();
        $this->get('/admin/worknews/index?key-standard=Worknews.workshop_uid&val-standard=2');
        $this->assertResponseOk();
        $this->assertResponseContains('move-worknews-button');
        $this->assertResponseContains('data-selected-source-workshop-uid="2"');
        $this->assertResponseContains('Test Workshop 2 (offline)');
    }

    public function testIndexWithoutFilterHasNoPreselection(): void
    {
        $this->loginAsAdmin();
        $this->get('/admin/worknews/index');
        $this->assertResponseOk();
        $this->assertResponseContains('data-selected-source-workshop-uid="0"');
    }

    public function testAjaxGetMoveCounts(): void
    {
        $this->loginAsAdmin();
        $this->configRequest(['headers' => ['X_REQUESTED_WITH' => 'XMLHttpRequest']]);
        $this->get('/admin/worknews/ajaxGetMoveCounts?sourceWorkshopUid=2&targetWorkshopUid=11');
        $this->assertResponseOk();
        $this->assertSame([
            'status' => 0,
            'msg' => '',
            'moveCount' => 2,
            'deleteCount' => 0,
        ], $this->getJsonResponseBody());
    }

    public function testMoveAll(): void
    {
        $this->loginAsAdmin();
        $this->post('/admin/worknews/moveAll', [
            'sourceWorkshopUid' => 2,
            'targetWorkshopUid' => 11,
        ]);
        $this->assertRedirect('/admin/worknews/index?key-standard=Worknews.workshop_uid&val-standard=11');
        $this->assertFlashMessage('2 Abos erfolgreich umgezogen.');
        $this->assertSame(0, $this->countSubscriptions(2));
        $this->assertSame(2, $this->countSubscriptions(11));
    }

    public function testMoveAllRejectsSameWorkshop(): void
    {
        $this->loginAsAdmin();
        $this->post('/admin/worknews/moveAll', [
            'sourceWorkshopUid' => 2,
            'targetWorkshopUid' => 2,
        ]);
        $this->assertRedirect();
        $this->assertFlashMessage('Initiative nicht gefunden.');
        $this->assertSame(2, $this->countSubscriptions(2));
    }

    public function testMoveAllRejectsDeletedTargetWorkshop(): void
    {
        $this->getTableLocator()->get('Workshops')->updateAll(['status' => APP_DELETED], ['uid' => 11]);
        $this->loginAsAdmin();
        $this->post('/admin/worknews/moveAll', [
            'sourceWorkshopUid' => 2,
            'targetWorkshopUid' => 11,
        ]);
        $this->assertFlashMessage('Initiative nicht gefunden.');
        $this->assertSame(2, $this->countSubscriptions(2));
        $this->assertSame(0, $this->countSubscriptions(11));
    }

    public function testMoveAllNotAllowedViaGet(): void
    {
        $this->loginAsAdmin();
        $this->get('/admin/worknews/moveAll?sourceWorkshopUid=2&targetWorkshopUid=11');
        $this->assertResponseCode(405);
        $this->assertSame(2, $this->countSubscriptions(2));
    }

    public function testMoveAllNotAllowedForOrga(): void
    {
        $this->loginAsOrga();
        $this->post('/admin/worknews/moveAll', [
            'sourceWorkshopUid' => 2,
            'targetWorkshopUid' => 11,
        ]);
        $this->assertRedirectContains(Configure::read('AppConfig.htmlHelper')->urlLogin());
        $this->assertSame(2, $this->countSubscriptions(2));
    }

    public function testAjaxGetMoveCountsNotAllowedForOrga(): void
    {
        $this->loginAsOrga();
        $this->get('/admin/worknews/ajaxGetMoveCounts?sourceWorkshopUid=2&targetWorkshopUid=11');
        $this->assertRedirectContains(Configure::read('AppConfig.htmlHelper')->urlLogin());
    }

}
