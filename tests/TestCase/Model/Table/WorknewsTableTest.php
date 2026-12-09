<?php
declare(strict_types=1);
namespace App\Test\TestCase\Model\Table;

use App\Model\Table\WorknewsTable;
use App\Model\Table\WorkshopsTable;
use App\Test\TestCase\AppTestCase;

class WorknewsTableTest extends AppTestCase
{
    protected WorknewsTable $Worknews;
    protected WorkshopsTable $Workshops;

    public function setUp(): void
    {
        parent::setUp();
        $this->Worknews = $this->getTableLocator()->get('Worknews');
        $this->Workshops = $this->getTableLocator()->get('Workshops');
        $this->Workshops->updateAll(['status' => APP_OFF], ['uid' => 11]);
    }

    private function addSubscription(int $workshopUid, string $email): void
    {
        $this->Worknews->insertQuery()
            ->insert(['workshop_uid', 'email', 'confirm'])
            ->values(['workshop_uid' => $workshopUid, 'email' => $email, 'confirm' => 'ok'])
            ->execute();
    }

    /**
     * @return array<string>
     */
    private function getEmails(int $workshopUid): array
    {
        return $this->Worknews->find()
            ->where(['workshop_uid' => $workshopUid])
            ->orderBy(['email' => 'ASC'])
            ->all()
            ->extract('email')
            ->toList();
    }

    public function testGetWorkshopsForMoveDropdownWithSubscriptionsOnly(): void
    {
        $this->assertSame([
            2 => 'Test Workshop (2)',
        ], $this->Worknews->getWorkshopsForMoveDropdown(true));
    }

    public function testGetWorkshopsForMoveDropdownAll(): void
    {
        $this->assertSame([
            2 => 'Test Workshop',
            11 => 'Test Workshop 2 (offline)',
        ], $this->Worknews->getWorkshopsForMoveDropdown(false));
    }

    public function testGetWorkshopsForMoveDropdownExcludesDeletedWorkshops(): void
    {
        $this->addSubscription(11, 'deleted-workshop@mailinator.com');
        $this->Workshops->updateAll(['status' => APP_DELETED], ['uid' => 11]);

        $this->assertSame([2 => 'Test Workshop'], $this->Worknews->getWorkshopsForMoveDropdown(false));
        $this->assertSame([2 => 'Test Workshop (2)'], $this->Worknews->getWorkshopsForMoveDropdown(true));
    }

    public function testGetWorkshopsForMoveDropdownTruncatesLongNames(): void
    {
        $this->Workshops->updateAll(['name' => str_repeat('a', 80)], ['uid' => 2]);

        $label = $this->Worknews->getWorkshopsForMoveDropdown(false)[2];
        $this->assertSame(str_repeat('a', 59) . '…', $label);
    }

    public function testGetMoveCountsWithoutSubscriptionsAtTarget(): void
    {
        $this->assertSame(['moveCount' => 2, 'deleteCount' => 0], $this->Worknews->getMoveCounts(2, 11));
    }

    public function testMoveAllWithoutSubscriptionsAtTarget(): void
    {
        $result = $this->Worknews->moveAll(2, 11);

        $this->assertSame(['deleteCount' => 0, 'moveCount' => 2], $result);
        $this->assertSame([], $this->getEmails(2));
        $this->assertSame(['worknews-test-1@mailinator.com', 'worknews-test@mailinator.com'], $this->getEmails(11));
    }

    public function testMoveAllDeletesSubscriptionsAlreadyExistingAtTarget(): void
    {
        $this->addSubscription(11, 'worknews-test@mailinator.com');
        $this->addSubscription(11, 'only-at-target@mailinator.com');
        $existingAtTargetId = $this->Worknews->find()->where(['workshop_uid' => 11, 'email' => 'worknews-test@mailinator.com'])->firstOrFail()->id;
        $movedBefore = $this->Worknews->find()->where(['workshop_uid' => 2, 'email' => 'worknews-test-1@mailinator.com'])->firstOrFail();

        $this->assertSame(['moveCount' => 1, 'deleteCount' => 1], $this->Worknews->getMoveCounts(2, 11));

        $result = $this->Worknews->moveAll(2, 11);

        $this->assertSame(['deleteCount' => 1, 'moveCount' => 1], $result);
        $this->assertSame([], $this->getEmails(2));
        $this->assertSame([
            'only-at-target@mailinator.com',
            'worknews-test-1@mailinator.com',
            'worknews-test@mailinator.com',
        ], $this->getEmails(11));

        $this->assertSame($existingAtTargetId, $this->Worknews->find()->where(['workshop_uid' => 11, 'email' => 'worknews-test@mailinator.com'])->firstOrFail()->id);

        $movedAfter = $this->Worknews->get($movedBefore->id);
        $this->assertSame(11, $movedAfter->workshop_uid);
        $this->assertSame($movedBefore->confirm, $movedAfter->confirm);
        $this->assertSame($movedBefore->unsub, $movedAfter->unsub);
    }

    public function testMoveAllLeavesOtherWorkshopsUntouched(): void
    {
        $this->Worknews->moveAll(2, 11);
        $this->assertSame(['worknews-test@mailinator.com'], $this->getEmails(100));
    }

}
