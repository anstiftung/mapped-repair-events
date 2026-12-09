<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\Core\Configure;
use App\Model\Entity\User;
use Cake\Event\EventInterface;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\TestEmailTransport;
use Cake\I18n\DateTime;
use App\Model\Table\UsersTable;
use Cake\Controller\Controller;
use App\Test\Mock\GeoServiceMock;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Traits\LoginTrait;
use App\Test\TestCase\Traits\QueueTrait;
use Cake\TestSuite\IntegrationTestTrait;
use App\Test\TestCase\Traits\UserAssertionsTrait;
use App\Test\TestCase\Traits\LogFileAssertionsTrait;
use Authentication\PasswordHasher\DefaultPasswordHasher;

class UsersControllerTest extends AppTestCase
{
    use IntegrationTestTrait;
    use UserAssertionsTrait;
    use EmailTrait;
    use LogFileAssertionsTrait;
    use LoginTrait;
    use QueueTrait;

    /**
     * @var array<string, mixed>
     */
    private array $validUserData = [
        'nick' => 'JohnDoeA<img onerror="alert();" />',
        'firstname' => 'John<img onerror="alert();" />',
        'lastname' => 'DoeA',
        'zip' => '12345',
        'email' => 'johndoeA@mailinator.com',
        'privacy_policy_accepted' => 1,
        'categories' => [
            '_ids' => [87],
        ],
        'skills' => [
            '_ids' => [
                0 => 1,
                1 => 'new skill',
            ],
        ],
    ];

    /**
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event
     */
    public function controllerSpy(EventInterface $event, ?Controller $controller = null): void
    {
		parent::controllerSpy($event, $controller);
		$this->_controller->geoService = new GeoServiceMock();
	}

    public function testAll(): void
    {
        $this->get(Configure::read('AppConfig.htmlHelper')->urlUsers());
        $this->doUserPrivacyAssertions();
        $users = $this->viewVariable('users');
        $this->assertEquals(3, count($users));
    }

    public function testPublicProfileFieldsPrivate(): void
    {
        $this->get(Configure::read('AppConfig.htmlHelper')->urlUserProfile(1));
        $this->doUserPrivacyAssertions();
        $this->assertResponseContains('<h1>JohnDoe</h1>');
        $this->assertResponseNotContains('Weitere Kontaktmöglichkeiten');
        $this->assertResponseNotContains('my-additional@email.com');
        $this->assertResponseNotRegExp('`'.preg_quote('[javascript protected email address]</span>').'`');
    }

    public function testPublicProfileFieldsNotPrivate(): void
    {
        $this->get(Configure::read('AppConfig.htmlHelper')->urlUserProfile(3));
        $this->assertResponseNotContains('<h1>MaxMuster</h1>');
        $this->assertResponseContains('<span class="public-name-wrapper">Max Muster</span>');
        $this->assertResponseRegExp('`'.preg_quote('[javascript protected email address]</span>').'`');
        $this->assertResponseContains('<span class="address-wrapper">Test Street 4, 66546</span>');
        $this->assertResponseContains('>Weitere Kontaktmöglichkeiten</b><ul><li>my-additional@email.com</li>');
    }

    public function testProfileEdit(): void
    {
        $this->loginAsOrga();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlUserEdit(1, true), [
            'referer' => '/',
            'Users' => [
                'nick' => 'JohnDoeB',
                'firstname' => 'JohnX',
                'lastname' => 'DoeB',
                'zip' => '12345',
                'email' => 'johndowx@mailinator.com',
            ],
        ]);

        $usersTable = $this->getTableLocator()->get('Users');
        $user = $usersTable->get(1);
        $this->assertEquals('JohnDoeB', $user->nick);
        $this->assertEquals('JohnX', $user->firstname);
        $this->assertEquals('DoeB', $user->lastname);
        $this->assertEquals('12345', $user->zip);
        $this->assertEquals('johndowx@mailinator.com', $user->email);

    }

    public function testProfileEditNonAdminCannotAddAdminGroup(): void
    {
        $this->loginAsRepairhelper();
        $this->post('/users/profil', [
            'referer' => '/',
            'Users' => [
                'nick' => 'MaxMuster',
                'firstname' => 'Max',
                'lastname' => 'Muster',
                'zip' => '12345',
                'email' => 'maxmuster@mailinator.com',
                'groups' => ['_ids' => [GROUPS_REPAIRHELPER, GROUPS_ADMIN]],
            ],
        ]);
        $this->assertResponseOk();
        $this->assertNoRedirect();

        $user = $this->getTableLocator()->get('Users')->get(3, contain: ['Groups']);
        $groupIds = array_map(fn($group) => $group->id, $user->groups);
        $this->assertNotContains(GROUPS_ADMIN, $groupIds);
    }

    public function testProfileEditNonAdminCanChangeOwnGroups(): void
    {
        $this->loginAsRepairhelper();
        $this->post('/users/profil', [
            'referer' => '/',
            'Users' => [
                'nick' => 'MaxMuster',
                'firstname' => 'Max',
                'lastname' => 'Muster',
                'zip' => '12345',
                'email' => 'maxmuster@mailinator.com',
                'groups' => ['_ids' => [GROUPS_REPAIRHELPER, GROUPS_ORGA]],
            ],
        ]);
        $this->assertRedirectContains('/');

        $user = $this->getTableLocator()->get('Users')->get(3, contain: ['Groups']);
        $groupIds = array_map(fn($group) => $group->id, $user->groups);
        sort($groupIds);
        $this->assertEquals([GROUPS_REPAIRHELPER, GROUPS_ORGA], $groupIds);
    }

    public function testProfileEditCannotOverwriteOtherUser(): void
    {
        $usersTable = $this->getTableLocator()->get('Users');
        $otherUserBefore = $usersTable->get(8);

        $this->loginAsRepairhelper();
        $this->post('/users/profil', [
            'referer' => '/',
            'Users' => [
                'uid' => 8,
                'nick' => 'MaxMusterNew',
                'firstname' => 'Max',
                'lastname' => 'Muster',
                'zip' => '12345',
                'email' => 'maxmuster-new@mailinator.com',
                'confirm' => 'abc',
                'groups' => ['_ids' => [GROUPS_REPAIRHELPER]],
            ],
        ]);
        $this->assertRedirectContains('/');

        $otherUserAfter = $usersTable->get(8);
        $this->assertEquals($otherUserBefore->email, $otherUserAfter->email);
        $this->assertEquals($otherUserBefore->nick, $otherUserAfter->nick);

        // own profile is saved, but not the fields outside of the whitelist
        $ownUser = $usersTable->get(3);
        $this->assertEquals('MaxMusterNew', $ownUser->nick);
        $this->assertEquals('maxmuster-new@mailinator.com', $ownUser->email);
        $this->assertNotEquals('abc', $ownUser->confirm);
    }

    public function testProfileEditStatusOnlyChangeableByAdmin(): void
    {
        $usersTable = $this->getTableLocator()->get('Users');
        $data = [
            'referer' => '/',
            'Users' => [
                'nick' => 'MaxMuster',
                'firstname' => 'Max',
                'lastname' => 'Muster',
                'zip' => '12345',
                'email' => 'maxmuster@mailinator.com',
                'status' => APP_OFF,
                'groups' => ['_ids' => [GROUPS_REPAIRHELPER]],
            ],
        ];

        $this->loginAsRepairhelper();
        $this->post('/users/profil', $data);
        $this->assertRedirectContains('/');
        $this->assertEquals(APP_ON, $usersTable->get(3)->status);

        $this->loginAsAdmin();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlUserEdit(3, false), $data);
        $this->assertRedirectContains('/');
        $this->assertEquals(APP_OFF, $usersTable->get(3)->status);
    }

    public function testProfileEditCannotChangeOtherAssociations(): void
    {
        $this->loginAsRepairhelper();
        $this->post('/users/profil', [
            'referer' => '/',
            'Users' => [
                'nick' => 'MaxMuster',
                'firstname' => 'Max',
                'lastname' => 'Muster',
                'zip' => '12345',
                'email' => 'maxmuster@mailinator.com',
                'groups' => ['_ids' => [GROUPS_REPAIRHELPER]],
                'categories' => [['id' => 87, 'name' => 'Changed']],
                'workshops' => ['_ids' => [11]],
                'owner_workshops' => [['uid' => 11, 'name' => 'Changed']],
            ],
        ]);

        $category = $this->getTableLocator()->get('Categories')->get(87);
        $this->assertNotEquals('Changed', $category->name);

        $workshop = $this->getTableLocator()->get('Workshops')->get(11);
        $this->assertNotEquals('Changed', $workshop->name);
        $this->assertNotEquals(3, $workshop->owner);

        $userWorkshops = $this->getTableLocator()->get('UsersWorkshops')->find()->where([
            'user_uid' => 3,
            'workshop_uid' => 11,
        ])->count();
        $this->assertEquals(0, $userWorkshops);
    }

    public function testRegisterCannotChangeOtherAssociations(): void
    {
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlRegisterOrga(),
            [
                'Users' => array_merge($this->validUserData, [
                    'owner_workshops' => [['uid' => 11, 'name' => 'Changed']],
                ]),
            ]
        );
        $this->assertRedirectContains('/');

        $workshop = $this->getTableLocator()->get('Workshops')->get(11);
        $this->assertNotEquals('Changed', $workshop->name);
        $this->assertEquals(1, $workshop->owner);
    }

    public function testRegisterIgnoresStatusAndConfirmFromRequest(): void
    {
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlRegisterOrga(),
            [
                'status' => APP_ON,
                'confirm' => 'manipulated',
                'Users' => $this->validUserData,
            ]
        );
        $this->assertRedirectContains('/');

        $user = $this->getTableLocator()->get('Users')->find()->where(['Users.email' => $this->validUserData['email']])->first();
        $this->assertEquals(APP_OFF, $user->status);
        $this->assertNotEquals('manipulated', $user->confirm);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $user->confirm);
    }

    public function testPasswortAendernKeepsAmpersandUntouched(): void
    {
        $this->loginAsOrga();
        $oldPassword = 'Old&Password12';
        $newPassword = 'New&Password34';
        $this->setPasswordForUser(1, $oldPassword);

        $this->post(Configure::read('AppConfig.htmlHelper')->urlPasswortAendern(), [
            'Users' => [
                'password' => $oldPassword,
                'password_new_1' => $newPassword,
                'password_new_2' => $newPassword,
            ],
        ]);

        $this->assertRedirectContains('/');

        $usersTable = $this->getTableLocator()->get('Users');
        $user = $usersTable->get(1);
        $passwordHasher = new DefaultPasswordHasher();

        $this->assertTrue($passwordHasher->check($newPassword, (string) $user->password));
        $this->assertFalse($passwordHasher->check($oldPassword, (string) $user->password));
    }

    private function requestNewPassword(string $email): void
    {
        $this->post(Configure::read('AppConfig.htmlHelper')->urlNeuesPasswortAnfordern(), [
            'Users' => [
                'email' => $email,
            ],
        ]);
        $this->assertRedirectContains(Configure::read('AppConfig.htmlHelper')->urlLogin());
        $this->assertFlashMessage('Falls ein Account mit dieser E-Mail-Adresse existiert, haben wir dir einen Link zum Zurücksetzen des Passworts geschickt.');
        $this->runAndAssertQueue();
    }

    public function testNeuesPasswortAnfordern(): void
    {
        $usersTable = $this->getTableLocator()->get('Users');
        $oldPasswordHash = (string) $usersTable->get(1)->password;

        $this->requestNewPassword('johndoe@mailinator.com');
        $this->assertSame($oldPasswordHash, (string) $usersTable->get(1)->password);
        $this->assertMailCount(1);
        $this->assertMailContainsHtmlAt(0, '/users/neuesPasswortBestaetigen/');

        // no second mail while the link is valid
        $this->requestNewPassword('johndoe@mailinator.com');
        $this->assertMailCount(1);

        $this->assertSame(1, preg_match('#/users/neuesPasswortBestaetigen/[a-f0-9]{64}#', TestEmailTransport::getMessages()[0]->getBodyHtml(), $matches));
        $confirmUrl = $matches[0] ?? '';

        $this->get($confirmUrl);
        $this->assertRedirectContains(Configure::read('AppConfig.htmlHelper')->urlLogin());
        $this->assertFlashMessage('Dir wurde ein neues Passwort zugeschickt.');
        $newPasswordHash = (string) $usersTable->get(1)->password;
        $this->assertNotSame($oldPasswordHash, $newPasswordHash);
        $this->assertNull($usersTable->get(1)->password_reset_token);
        $this->runAndAssertQueue();
        $this->assertMailCount(2);
        $this->assertMailContainsHtmlAt(1, 'hier ist es');

        // link can only be used once
        $this->get($confirmUrl);
        $this->assertRedirectContains(Configure::read('AppConfig.htmlHelper')->urlNeuesPasswortAnfordern());
        $this->assertSame($newPasswordHash, (string) $usersTable->get(1)->password);
    }

    public function testNeuesPasswortAnfordernWithUnknownEmail(): void
    {
        $this->requestNewPassword('unknown@mailinator.com');
        $this->assertMailCount(0);
    }

    public function testNeuesPasswortBestaetigenWithExpiredToken(): void
    {
        $usersTable = $this->getTableLocator()->get('Users');
        $oldPasswordHash = (string) $usersTable->get(1)->password;
        $token = str_repeat('a', 64);
        $usersTable->updateAll([
            'password_reset_token' => hash('sha256', $token),
            'password_reset_expires' => DateTime::now()->subMinutes(1),
        ], [
            'uid' => 1,
        ]);
        $this->get('/users/neuesPasswortBestaetigen/' . $token);
        $this->assertRedirectContains(Configure::read('AppConfig.htmlHelper')->urlNeuesPasswortAnfordern());
        $this->assertSame($oldPasswordHash, (string) $usersTable->get(1)->password);
    }

    public function testRegisterOrga(): void
    {
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlRegisterOrga(),
            [
                'Users' => $this->validUserData,
            ]
        );
        $this->assertRedirectContains('/');

        $expectedNewUserUid = 13;
        $user = $this->getRegisteredUser();
        $this->assertEquals($user->uid, $expectedNewUserUid);
        $this->assertEquals($user->nick, 'JohnDoeA');
        $this->assertEquals($user->email, $this->validUserData['email']);
        $this->assertEquals($user->firstname, 'John');
        $this->assertEquals(count($user->groups), 1);
        $this->assertEquals($user->password, null);
        $this->assertEquals($user->groups[0]->id, GROUPS_ORGA);
        $this->assertNotEquals($user->groups[0]->id, GROUPS_REPAIRHELPER);
        $this->assertEquals($user->categories[0]->id, 87);
        $this->assertEquals($user->skills[0]->id, 1);

        $skillsTable = $this->getTableLocator()->get('Skills');
        $skills = $skillsTable->find('all')->toArray();
        $this->assertCount(2, $skills);
        $this->assertEquals($expectedNewUserUid, $skills[1]->owner);

        $this->get('/users/activate/' . $user->confirm);

        $user = $this->getRegisteredUser();
        $this->runAndAssertQueue();

        $this->assertMailCount(2);
        $this->assertMailContainsHtmlAt(1, 'Passwort');

        $this->assertEquals($user->confirm, User::STATUS_OK);
        $this->assertNotEquals($user->password, null);
        $this->assertRedirectContains(Configure::read('AppConfig.htmlHelper')->urlUserHome());

    }

    public function testActivateWithStatusOkDoesNotLogin(): void
    {
        // already activated users carry confirm = STATUS_OK
        $usersTable = $this->getTableLocator()->get('Users');
        $usersTable->updateAll(['confirm' => User::STATUS_OK], ['uid' => 1]);

        $this->get('/users/activate/' . User::STATUS_OK);
        $this->assertResponseOk();
        $this->assertSessionNotHasKey('Auth');
        $this->assertNoRedirect();
        $this->assertMailCount(0);
    }

    public function testActivateWithInvalidCodeDoesNotLogin(): void
    {
        $this->get('/users/activate/' . md5('not-existing'));
        $this->assertResponseOk();
        $this->assertSessionNotHasKey('Auth');
        $this->assertMailCount(0);
    }

    public function testRegisterValidationsEmail(): void
    {
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlRegisterOrga(),
            [
                'Users' => [
                    'email' => 'johndoe@mailinator.com',
                ]
            ]
        );
        $this->assertResponseContains('Diese E-Mail-Adresse wird bereits verwendet.');
        $this->assertNoRedirect();
    }

    public function testRegisterValidationsMxRecord(): void
    {
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlRegisterOrga(),
            [
                'Users' => [
                    'email' => 'johndoe@gadsfadsewcadfaees.com',
                ]
            ]
        );
        $this->assertResponseContains('Bitte trage eine gültige E-Mail-Adresse ein.');
        $this->assertNoRedirect();
    }

    public function testDeleteRepairhelperUserWithNonDeletedWorkshop(): void
    {
        $userUid = 1;
        $usersTable = $this->getTableLocator()->get('Users');
        $workshopsTable = $this->getTableLocator()->get('Workshops');
        $groupsTable = $this->getTableLocator()->get('Groups');
        $user = $usersTable->get($userUid, contain: [
            'Groups',
            'OwnerWorkshops',
        ]);
        // change user to repairhelper
        $user->groups = [
            $groupsTable->get(GROUPS_REPAIRHELPER)
        ];
        $usersTable->save($user);

        // 1. try to delete user with workshop relation
        $usersTable->delete($user);
        $this->assertFalse($user->hasErrors());

        // 3. check changed owner of workshops
        $workshop = $workshopsTable->get($user->owner_workshops[0]->uid);
        $this->assertEquals(8, $workshop->owner);

        // 4. check successfully deleted user
        $user = $usersTable->find('all',
            conditions: [
                'Users.uid' => $userUid,
            ],
        )->first();
        $this->assertEmpty($user);
    }

    public function testDeleteLastOrgaUserWithNonDeletedWorkshop(): void
    {

        $userUid = 1;
        $usersTable = $this->getTableLocator()->get('Users');
        $workshopsTable = $this->getTableLocator()->get('Workshops');
        $user = $usersTable->get($userUid);

        // 1. try to delete user with workshop relation
        $usersTable->delete($user);
        $this->assertArrayHasKey('workshops', $user->getErrors());
        $this->assertEquals('Der User ist bei folgenden Initiativen als letzte(r) Organisator*in zugeordnet: Test Workshop', $user->getErrors()['workshops'][0]);

        // 2. manually remove workshop relation
        $ownerAndAssociatedWorkshopId = 2;
        $this->loginAsAdmin();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlUserWorkshopResign('user', $userUid, $ownerAndAssociatedWorkshopId));

        // 3. successfully delete user
        $user = $usersTable->get($userUid,
            contain: [
                'OwnerWorkshops',
            ]
        );
        $usersTable->delete($user);

        // 4. check changed owner of workshops
        $workshop = $workshopsTable->get($user->owner_workshops[0]->uid);
        $this->assertEquals(8, $workshop->owner);

        $user = $usersTable->find('all',
            conditions: [
                'Users.uid' => $userUid,
            ],
        )->first();
        $this->assertEmpty($user);

    }

    public function testDeleteLastOrgaUserWithDeletedWorkshop(): void
    {

        $userUid = 1;
        $workshopUid = 2;
        $usersTable = $this->getTableLocator()->get('Users');
        $workshopsTable = $this->getTableLocator()->get('Workshops');

        $workshop = $workshopsTable->get($workshopUid);
        $workshop->status = APP_DELETED;
        $workshopsTable->save($workshop);

        $user = $usersTable->get($userUid);

        // delete user with workshop (status deleted) relation
        $usersTable->delete($user);
        $this->assertFalse($user->hasErrors());

        // check if workshop owner of deleted workshops (-1) were set to 0 automatically
        $workshop = $workshopsTable->get($workshopUid);
        $this->assertEquals(0, $workshop->owner);

        // check if all workshop associations the user were removed automatically
        $userWorkshopsTable = $this->getTableLocator()->get('UsersWorkshops');
        $usersWorkshops = $userWorkshopsTable->find('all', conditions: [
            'UsersWorkshops.user_uid' => $userUid,
        ])->toArray();
        $this->assertEmpty($usersWorkshops);

        // approve if user is deleted
        $user = $usersTable->find('all',
            conditions: [
                'Users.uid' => $userUid,
            ],
        )->first();
        $this->assertEmpty($user);

    }


        private function setPasswordForUser(int $userUid, string $password): void
        {
            $usersTable = $this->getTableLocator()->get('Users');
            $user = $usersTable->get($userUid);
            $user = $usersTable->patchEntity($user, [
                'password' => $password,
            ], ['validate' => false, 'accessibleFields' => ['password' => true]]);
            $usersTable->saveOrFail($user);
        }
    private function getRegisteredUser(): User
    {
        /** @var UsersTable $usersTable */
        $usersTable = $this->getTableLocator()->get('Users');
        /** @var User $user */
        $user = $usersTable->find('all',
        conditions: [
            $usersTable->aliasField('email') => $this->validUserData['email']
        ],
        contain: [
            'Groups',
            'Categories',
            'Skills',
        ])->first();
        $user->revertPrivatizeData();
        return $user;
    }

}
?>