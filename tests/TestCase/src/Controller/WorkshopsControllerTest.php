<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Model\Entity\Worknews;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Traits\LogFileAssertionsTrait;
use App\Test\TestCase\Traits\LoginTrait;
use App\Test\TestCase\Traits\UserAssertionsTrait;
use Cake\Core\Configure;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\StringCompareTrait;
use App\Services\GeoService;
use App\Test\TestCase\Traits\QueueTrait;
use Cake\I18n\Date;
use Cake\Event\EventInterface;
use Cake\Controller\Controller;
use App\Test\Mock\GeoServiceMock;
use Cake\Datasource\EntityInterface;

class WorkshopsControllerTest extends AppTestCase
{
    use LoginTrait;
    use UserAssertionsTrait;
    use StringCompareTrait;
    use EmailTrait;
    use LogFileAssertionsTrait;
    use QueueTrait;

    /**
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event
     */
    public function controllerSpy(EventInterface $event, ?Controller $controller = null): void
    {
		parent::controllerSpy($event, $controller);
		$this->_controller->geoService = new GeoServiceMock();
	}

    public function testAjaxGetAllWorkshopsWithFundingsForMap(): void
    {
        $this->configRequest([
            'headers' => [
                'X_REQUESTED_WITH' => 'XMLHttpRequest',
            ]
        ]);
        $this->get('/workshops/ajaxGetAllWorkshopsForMap?keyword=workshops-with-fundings');
        $this->assertResponseOk();
    }

    public function testDifferentAjaxRequests(): void
    {
        $this->configRequest([
            'headers' => [
                'X_REQUESTED_WITH' => 'XMLHttpRequest',
            ]
        ]);
        $expectedResult = (string)file_get_contents(TESTS . 'comparisons' . DS . 'workshops-for-map.json');
        $expectedNextEventDate = Date::now()->addDays(7)->format('Y-m-d');
        $expectedResult = $this->correctExpectedDate($expectedResult, $expectedNextEventDate);
        $this->get('/workshops/ajaxGetAllWorkshopsForMap');
        $this->assertResponseContains($expectedResult);
        $this->assertResponseOk();

        $this->configRequest([
            'headers' => [
                'X_REQUESTED_WITH' => 'XMLHttpRequest',
            ]
        ]);
        $expectedResult = (string)file_get_contents(TESTS . 'comparisons' . DS . 'workshops-for-map-workshop-uid-2.json');
        $expectedNextEventDate = Date::now()->addDays(7)->format('Y-m-d');
        $expectedResult = $this->correctExpectedDate($expectedResult, $expectedNextEventDate);
        $this->get('/workshops/ajaxGetAllWorkshopsForMap?workshopUid=2');
        $this->assertResponseContains($expectedResult);
        $this->assertResponseOk();

    }

    private function getWorkshopDetailViaAjax(int $workshopUid): void
    {
        $this->configRequest([
            'headers' => ['X_REQUESTED_WITH' => 'XMLHttpRequest'],
        ]);
        $this->get('/workshops/ajaxGetWorkshopDetail/' . $workshopUid);
    }

    public function testAjaxGetWorkshopDetailNotLoggedIn(): void
    {
        $this->getWorkshopDetailViaAjax(2);
        $this->assertRedirectContains('/users/login');
        $this->assertResponseNotContains('"workshop"');
    }

    public function testAjaxGetWorkshopDetailAsRepairhelper(): void
    {
        $this->loginAsRepairhelper();
        $this->getWorkshopDetailViaAjax(2);
        $this->assertRedirectContains('/users/login');
    }

    public function testAjaxGetWorkshopDetailAsOrgaOfOtherWorkshop(): void
    {
        $this->loginAsOrga();
        $this->getWorkshopDetailViaAjax(11);
        $this->assertRedirectContains('/users/login');
    }

    public function testAjaxGetWorkshopDetailAsOrgaOfInactiveWorkshop(): void
    {
        $this->getTableLocator()->get('Workshops')->updateAll(['status' => APP_OFF], ['uid' => 2]);
        $this->loginAsOrga();
        $this->getWorkshopDetailViaAjax(2);
        $this->assertResponseOk();

        $workshop = json_decode((string)$this->_response->getBody(), true, flags: JSON_THROW_ON_ERROR)['workshop'];
        $this->assertSame([
            'adresszusatz',
            'street',
            'zip',
            'city',
            'country',
            'use_custom_coordinates',
            'lat',
            'lng',
            'categories',
        ], array_keys($workshop));
        $this->assertSame('Berlin', $workshop['city']);
        $this->assertSame('Deutschland', $workshop['country']['name_de']);
        $this->assertNotEmpty($workshop['categories']);
        $this->assertSame(['id'], array_keys($workshop['categories'][0]));
    }

    public function testAjaxGetWorkshopDetailAsAdminWithDeletedWorkshop(): void
    {
        $this->executeLogFileAssertions = false;
        $this->getTableLocator()->get('Workshops')->updateAll(['status' => APP_DELETED], ['uid' => 2]);
        $this->loginAsAdmin();
        $this->getWorkshopDetailViaAjax(2);
        $this->assertResponseCode(404);
    }

    public function testWorkshopCalendarMarksEditableSeriesOccurrences(): void
    {
        $this->getTableLocator()->get('Events')->updateAll([
            'series_uid' => '12025fb9-84dd-43c6-b2f6-d27001a5933a',
        ], ['uid' => 9]);
        $this->loginAsAdmin();
        $this->configRequest([
            'headers' => ['X_REQUESTED_WITH' => 'XMLHttpRequest'],
        ]);
        $this->get('/workshops/ajaxGetAllWorkshopsForMap?workshopUid=2');
        $this->assertResponseOk();

        $response = json_decode((string)$this->_response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        $events = array_column($response['workshops'][0]['Workshop']['Events'], null, 'uid');
        $this->assertTrue($events[9]['isSeriesOccurrence']);
        $this->assertArrayNotHasKey('series_uid', $events[9]);
        $this->assertArrayNotHasKey('isSeriesOccurrence', $events[6]);
    }

    public function testWorkshopDetail(): void
    {
        $this->get(Configure::read('AppConfig.htmlHelper')->urlWorkshopDetail('test-workshop'));
        $this->assertResponseOk();
        $this->assertResponseNotEmpty();
        $this->doUserPrivacyAssertions();
    }

    public function testWorkshopSearchWithExceptionKeyword(): void
    {
        $this->get(Configure::read('AppConfig.htmlHelper')->urlWorkshops('aachen'));
        $this->assertResponseOk();
        $this->assertResponseNotEmpty();
        $this->assertResponseContains('<div class="numbers">0 Initiativen gefunden</div>');
    }

    public function testWorkshopSearchWithNonExceptionKeyword(): void
    {
        $this->get(Configure::read('AppConfig.htmlHelper')->urlWorkshops('Test'));
        $this->assertResponseOk();
        $this->assertResponseNotEmpty();
        $this->assertResponseContains('<div class="numbers">1 Initiative gefunden</div>');
    }

    public function testApplyToWorkshopAsRepairhelper(): void
    {

        $this->executeLogFileAssertions = false;

        $workshopUid = 2;
        $userUid = 3;
        $this->loginAsRepairhelper();

        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlUserWorkshopApplicationUser(),
            [
                'referer' => '/',
                'users_workshops' => [
                    'workshop_uid' => $workshopUid,
                    'user_uid' => $userUid,
                ]
            ]
        );
        $this->runAndAssertQueue();

        $workshopsTable = $this->getTableLocator()->get('Workshops');
        $workshop = $workshopsTable->find('all',
        conditions: [
            'Workshops.uid' => $workshopUid,
        ],
        contain: [
            'Users',
        ])->first();

        $this->assertEquals(2, count($workshop->users));
        $this->assertEquals($userUid, $workshop->users[1]->uid);
        $this->assertEquals(null, $workshop->users[1]->_joinData->approved);

        $this->assertMailCount(1);
        $this->assertMailContainsAt(0, 'Max Muster (maxmuster@mailinator.com) möchte bei ');
        $this->assertMailSentToAt(0, 'johndoe@mailinator.com');

        $this->get(Configure::read('AppConfig.htmlHelper')->urlWorkshopEdit($workshopUid));
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/users/login?redirect=%2Finitiativen%2Fbearbeiten%2F2');

    }

    public function testApplyAsUserFormRenders(): void
    {
        $this->loginAsRepairhelper();
        $this->get(Configure::read('AppConfig.htmlHelper')->urlUserWorkshopApplicationUser());
        $this->assertResponseOk();

        $this->loginAsAdmin();
        $this->get(Configure::read('AppConfig.htmlHelper')->urlUserWorkshopApplicationUser());
        $this->assertResponseOk();
    }

    public function testApplyToWorkshopAsAdminIsApprovedImmediately(): void
    {
        $this->loginAsAdmin();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlUserWorkshopApplicationUser(), [
            'referer' => '/',
            'users_workshops' => [
                'workshop_uid' => 2,
                'user_uid' => 3,
            ],
        ]);
        $this->assertRedirect();
        $relation = $this->getUserWorkshopRelation(3, 2);
        $this->assertNotNull($relation->created);
        $this->assertNotNull($relation->approved);
        $this->assertMailCount(0);
    }

    public function testApplyIsNotReachableAsAction(): void
    {
        $this->loginAsRepairhelper();
        $this->post('/workshops/apply/users_workshops/user_uid/Users/3', [
            'users_workshops' => [
                'workshop_uid' => 2,
            ],
        ]);
        $this->assertResponseCode(404);
    }

    private function addPendingUserToWorkshop(int $userUid, int $workshopUid): void
    {
        $usersWorkshopsTable = $this->getTableLocator()->get('UsersWorkshops');
        $usersWorkshopsTable->saveOrFail($usersWorkshopsTable->newEntity([
            'user_uid' => $userUid,
            'workshop_uid' => $workshopUid,
        ]));
    }

    private function getUserWorkshopRelation(int $userUid, int $workshopUid): ?EntityInterface
    {
        return $this->getTableLocator()->get('UsersWorkshops')->find()->where([
            'user_uid' => $userUid,
            'workshop_uid' => $workshopUid,
        ])->first();
    }

    public function testUserApproveNotAllowedForNonOrgaTeamMember(): void
    {
        $this->addPendingUserToWorkshop(3, 2);
        $this->loginAsRepairhelper();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlUserWorkshopApprove('user', 3, 2));
        $this->assertNull($this->getUserWorkshopRelation(3, 2)->approved);
    }

    public function testUserApproveAllowedForOrgaTeamMember(): void
    {
        $this->addPendingUserToWorkshop(3, 2);
        $this->loginAsOrga();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlUserWorkshopApprove('user', 3, 2));
        $this->assertRedirect();
        $this->assertNotNull($this->getUserWorkshopRelation(3, 2)->approved);
    }

    public function testUserRefuseNotAllowedForNonOrgaTeamMember(): void
    {
        $this->addPendingUserToWorkshop(3, 2);
        $this->loginAsRepairhelper();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlUserWorkshopRefuse('user', 1, 2));
        $this->assertNotNull($this->getUserWorkshopRelation(1, 2));
    }

    public function testUserRefuseAllowedForOrgaTeamMember(): void
    {
        $this->addPendingUserToWorkshop(3, 2);
        $this->loginAsOrga();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlUserWorkshopRefuse('user', 3, 2));
        $this->assertRedirect();
        $this->assertNull($this->getUserWorkshopRelation(3, 2));
    }

    public function testUserResignOnlyForOwnUser(): void
    {
        $this->addPendingUserToWorkshop(3, 2);
        $this->loginAsRepairhelper();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlUserWorkshopResign('user', 1, 2));
        $this->assertNotNull($this->getUserWorkshopRelation(1, 2));

        $this->post(Configure::read('AppConfig.htmlHelper')->urlUserWorkshopResign('user', 3, 2));
        $this->assertRedirect();
        $this->assertNull($this->getUserWorkshopRelation(3, 2));
    }

    public function testUserActionsNotAllowedViaGet(): void
    {
        $this->executeLogFileAssertions = false;
        $this->addPendingUserToWorkshop(3, 2);
        $this->loginAsOrga();
        $htmlHelper = Configure::read('AppConfig.htmlHelper');

        $this->get($htmlHelper->urlUserWorkshopApprove('user', 3, 2));
        $this->assertResponseCode(405);
        $this->assertNull($this->getUserWorkshopRelation(3, 2)->approved);

        $this->get($htmlHelper->urlUserWorkshopRefuse('user', 3, 2));
        $this->assertResponseCode(405);
        $this->assertNotNull($this->getUserWorkshopRelation(3, 2));

        $this->get($htmlHelper->urlUserWorkshopResign('user', 1, 2));
        $this->assertResponseCode(405);
        $this->assertNotNull($this->getUserWorkshopRelation(1, 2));
    }

    public function testUserDeleteIsNotReachableAsAction(): void
    {
        $this->loginAsRepairhelper();
        $this->get('/workshops/userDelete/user/1/2');
        $this->assertNotNull($this->getUserWorkshopRelation(1, 2));
    }

    public function testEditWorkshopAsOrgaCannotChangeProtectedFieldsAndAssociations(): void
    {
        $workshopsTable = $this->getTableLocator()->get('Workshops');
        $otherWorkshopBefore = $workshopsTable->get(11);

        $this->loginAsOrga();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlWorkshopEdit(2), [
            'referer' => '/',
            'Workshops' => [
                'uid' => 11,
                'owner' => 3,
                'name' => 'Changed Workshop',
                'url' => 'changed-workshop',
                'use_custom_coordinates' => true,
                'lat' => 52.520008,
                'lng' => 13.404954,
                'users' => ['_ids' => [3]],
                'categories' => [['id' => 87, 'name' => 'Changed']],
            ],
        ]);
        $this->assertRedirect();

        $otherWorkshopAfter = $workshopsTable->get(11);
        $this->assertEquals($otherWorkshopBefore->name, $otherWorkshopAfter->name);

        $workshop = $workshopsTable->get(2);
        $this->assertEquals('Changed Workshop', $workshop->name);
        $this->assertEquals(1, $workshop->owner);
        $this->assertNull($this->getUserWorkshopRelation(3, 2));
        $this->assertNotEquals('Changed', $this->getTableLocator()->get('Categories')->get(87)->name);
    }

    public function testAddWorkshopWithCustomCoordinates(): void
    {

        $workshopForPost = [
            'name' => 'test initiative',
            'url' => 'test-initiative',
            'use_custom_coordinates' => true,
            'lat' => 52.520008,
            'lng' => 13.404954,
            'province_id' => 1,
        ];

        $this->loginAsOrga();
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlWorkshopNew(),
            [
                'referer' => '/',
                'Workshops' => $workshopForPost,
            ]
        );
        $this->runAndAssertQueue();

        $workshopsTable = $this->getTableLocator()->get('Workshops');
        $workshop = $workshopsTable->find('all', conditions: [
            'Workshops.url' => $workshopForPost['url']
        ])->first();

        $this->assertEquals($workshop->name, $workshopForPost['name']);
        $this->assertEquals($workshop->url, $workshopForPost['url']);
        $this->assertEquals($workshop->province_id, $workshopForPost['province_id']);

        // creator is added as approved team member
        $relation = $this->getUserWorkshopRelation(1, $workshop->uid);
        $this->assertNotNull($relation->created);
        $this->assertNotNull($relation->approved);

        $this->assertMailCount(1);
        $this->assertMailSentTo(Configure::read('AppConfig.debugMailAddress'));
        $this->assertMailContainsHtmlAt(0, '"test initiative" erstellt');

    }

    public function testAddWorkshopWithWrongGeoData(): void
    {

        $workshopForPost = [
            'name' => 'test initiative',
            'url' => 'test-initiative',
            'use_custom_coordinates' => true,
            'lat' => 13.404954, // wrong - data swapped: lat = lng
            'lng' => 52.520008, // wrong - data swapped: lng = lat
        ];

        $this->loginAsOrga();
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlWorkshopNew(),
            [
                'referer' => '/',
                'Workshops' => $workshopForPost
            ]
        );

        $this->assertResponseContains(GeoService::ERROR_OUT_OF_BOUNDING_BOX);
        $this->assertMailCount(0);

    }

    public function testAddWorkshopWithDuplicateCoordinatesShowsWarning(): void
    {
        $workshopForPost = [
            'name' => 'duplicate initiative',
            'url' => 'duplicate-initiative',
            'use_custom_coordinates' => true,
            'lat' => 52.532,
            'lng' => 13.384,
            'province_id' => 1,
        ];

        $this->loginAsOrga();
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlWorkshopNew(),
            [
                'referer' => '/',
                'Workshops' => $workshopForPost,
            ],
        );

        $this->assertResponseContains('Es gibt bereits eine Initiative mit den gleichen Koordinaten');
        $this->assertResponseContains('Test Workshop');

        $workshopsTable = $this->getTableLocator()->get('Workshops');
        $workshop = $workshopsTable->find('all', conditions: [
            'Workshops.url' => $workshopForPost['url'],
        ])->first();
        $this->assertNull($workshop);
    }

    public function testAddWorkshopWithDuplicateCoordinatesAndConfirmation(): void
    {
        $workshopForPost = [
            'name' => 'duplicate initiative',
            'url' => 'duplicate-initiative',
            'use_custom_coordinates' => true,
            'lat' => 52.532,
            'lng' => 13.384,
            'province_id' => 1,
            'confirm_duplicate_coordinates' => '1',
        ];

        $this->loginAsOrga();
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlWorkshopNew(),
            [
                'referer' => '/',
                'Workshops' => $workshopForPost,
            ],
        );

        $workshopsTable = $this->getTableLocator()->get('Workshops');
        $workshop = $workshopsTable->find('all', conditions: [
            'Workshops.url' => $workshopForPost['url'],
        ])->first();

        $this->assertNotNull($workshop);
        $this->assertEquals('duplicate initiative', $workshop->name);
    }


    public function testEditWorkshopAsOrga(): void
    {
        $this->loginAsOrga();
        $workshopUid = 2;
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlWorkshopEdit($workshopUid),
            [
                'referer' => '/',
                'Workshops' => [
                    'name' => 'Test Workshop',
                    'url' => 'test-workshop',
                    'use_custom_coordinates' => true,
                    'text' => '<iframe></iframe>workshop info',
                    'lat' => 52.520008,
                    'lng' => 13.404954,
                    'province_id' => 1,
                ]
            ]
        );
        $this->runAndAssertQueue();

        $this->assertMailCount(1);
        $this->assertMailSentTo(Configure::read('AppConfig.debugMailAddress'));
        $this->assertMailContainsHtmlAt(0, '"Test Workshop" geändert');

        $workshopsTable = $this->getTableLocator()->get('Workshops');
        $workshop = $workshopsTable->find('all', conditions: [
            'Workshops.uid' => $workshopUid,
        ])->first();
        $this->assertEquals('workshop info', $workshop->text);

    }

    public function testAjaxGetWorkshopsAndUsersForTags(): void
    {
        $this->configRequest([
            'headers' => [
                'X_REQUESTED_WITH' => 'XMLHttpRequest'
            ],
        ]);
        $expectedResult = (string)file_get_contents(TESTS . 'comparisons' . DS . 'data-for-vow-tags-widget.json');
        $expectedResult = $this->correctServerName($expectedResult);
        $this->get('/workshops/ajaxGetWorkshopsAndUsersForTags?tags[]=3dreparieren');
        $this->assertResponseContains($expectedResult);
    }


    public function testAjaxGetWorkshopsAndUsersForTagsExcludesInactiveUsers(): void
    {
        $this->getTableLocator()->get('Users')->updateAll(['status' => APP_OFF], ['uid' => 1]);
        $this->configRequest([
            'headers' => [
                'X_REQUESTED_WITH' => 'XMLHttpRequest'
            ],
        ]);
        $this->get('/workshops/ajaxGetWorkshopsAndUsersForTags?tags[]=3dreparieren');
        $this->assertResponseOk();
        $this->assertSame([], json_decode((string) $this->_response->getBody(), true)['users']);
    }

    public function testDeleteWorkshop(): void
    {
        $this->loginAsAdmin();
        $this->configRequest([
            'headers' => [
                'X_REQUESTED_WITH' => 'XMLHttpRequest',
            ]
        ]);
        $this->post('/admin/intern/ajaxSetObjectStatusToDeleted', [
            'id' => 2,
            'object_type' => 'workshops',
        ]);
        $workshopsTable = $this->getTableLocator()->get('Workshops');
        $workshops = $workshopsTable->get(2);
        $this->assertEquals(APP_DELETED, $workshops->status);

        // get all worknews and check if they were deleted correctly
        $worknewsTable = $this->getTableLocator()->get('Worknews');
        $worknews = $worknewsTable->find()->all();
        $this->assertEquals(1, count($worknews));
    }


    public function testWorknewsSubscribeCannotOverwriteExistingSubscription(): void
    {
        $worknewsTable = $this->getTableLocator()->get('Worknews');
        $existing = $worknewsTable->find()->where(['Worknews.email' => 'worknews-test@mailinator.com', 'Worknews.workshop_uid' => 2])->first();

        $this->post(Configure::read('AppConfig.htmlHelper')->urlWorkshopDetail('test-workshop'), [
            'botEwX482' => 1,
            'Worknews' => [
                'id' => $existing->id,
                'workshop_uid' => 2,
                'email' => 'new-subscriber@mailinator.com',
                'confirm' => Worknews::STATUS_OK,
            ],
        ]);

        $existingAfter = $worknewsTable->get($existing->id);
        $this->assertEquals('worknews-test@mailinator.com', $existingAfter->email);
        $this->assertEquals(Worknews::STATUS_OK, $existingAfter->confirm);

        $new = $worknewsTable->find()->where(['Worknews.email' => 'new-subscriber@mailinator.com'])->first();
        $this->assertNotNull($new);
        $this->assertNotEquals(Worknews::STATUS_OK, $new->confirm);
    }

}
?>