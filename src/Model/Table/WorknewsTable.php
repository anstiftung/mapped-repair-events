<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Core\Configure;
use Cake\Validation\Validator;
use App\Model\Entity\Worknews;
use App\Mailer\AppMailer;
use Cake\ORM\Query\SelectQuery;
use App\Model\Entity\Workshop;
use App\Model\Entity\Event;

/**
 * @extends \App\Model\Table\AppTable<\App\Model\Entity\Worknews>
 */
class WorknewsTable extends AppTable
{

    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setPrimaryKey('id');
        $this->belongsTo('Workshops', [
            'foreignKey' => 'workshop_uid'
        ]);
        $this->addBehavior('Timestamp');
    }

    /**
     * @param array<int> $ids
     */
    public function setOverquotaMultiple(array $ids, bool $overquota): int
    {
        if (empty($ids)) {
            return 0;
        }
        return $this->updateAll(['overquota' => $overquota], ['id IN' => $ids]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->email('email', true, 'Bitte trage eine gültige E-Mail-Adresse ein.');
        $validator->notEmptyString('email', 'Bitte trage deine E-Mail-Adresse ein.');
        $validator->add('email', 'unique', [
            'rule' => ['validateUnique', ['scope' => 'workshop_uid']],
            'provider' => 'table',
            'message' => 'Diese E-Mail-Adresse wird bereits verwendet.'
        ]);
        return $validator;
    }

    /** @return \Cake\ORM\Query\SelectQuery<\App\Model\Entity\Worknews> */
    public function getSubscribers(int $workshopUid): SelectQuery
    {
        $subscribers = $this->find('all',
        conditions: [
            'Worknews.workshop_uid' => $workshopUid,
            'Worknews.confirm' => Worknews::STATUS_OK,
        ],
        contain: [
            'Workshops',
        ]);
        /** @var \Cake\ORM\Query\SelectQuery<\App\Model\Entity\Worknews> $subscribers */
        return $subscribers;
    }

    /**
     * @return array<int, string>
     */
    public function getWorkshopsForMoveDropdown(bool $withSubscriptionsOnly): array
    {
        $query = $this->Workshops->find()
            ->select(['uid', 'name', 'status', 'count' => $this->find()->func()->count('Worknews.id')])
            ->leftJoin(['Worknews' => 'worknews'], ['Worknews.workshop_uid = Workshops.uid'])
            ->where(['Workshops.status >' => APP_DELETED, 'Workshops.name <>' => ''])
            ->groupBy(['Workshops.uid'])
            ->orderBy(['Workshops.name' => 'ASC'])
            ->disableHydration();
        if ($withSubscriptionsOnly) {
            $query->having(['count >' => 0]);
        }
        return $query->all()->combine('uid', fn($workshop) =>
            mb_strimwidth($workshop['name'], 0, 60, '…')
            . ($workshop['status'] === APP_OFF ? ' (offline)' : '')
            . ($withSubscriptionsOnly ? ' (' . $workshop['count'] . ')' : '')
        )->toArray();
    }

    /**
     * @return array{moveCount: int, deleteCount: int}
     */
    public function getMoveCounts(int $sourceWorkshopUid, int $targetWorkshopUid): array
    {
        $deleteCount = $this->find()->where($this->getDuplicateConditions($sourceWorkshopUid, $targetWorkshopUid))->count();
        $total = $this->find()->where(['workshop_uid' => $sourceWorkshopUid])->count();
        return ['moveCount' => $total - $deleteCount, 'deleteCount' => $deleteCount];
    }

    /**
     * @return array{moveCount: int, deleteCount: int}
     */
    public function moveAll(int $sourceWorkshopUid, int $targetWorkshopUid): array
    {
        return $this->getConnection()->transactional(fn() => [
            'deleteCount' => $this->deleteAll($this->getDuplicateConditions($sourceWorkshopUid, $targetWorkshopUid)),
            'moveCount' => $this->updateAll(['workshop_uid' => $targetWorkshopUid], ['workshop_uid' => $sourceWorkshopUid]),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function getDuplicateConditions(int $sourceWorkshopUid, int $targetWorkshopUid): array
    {
        $emailsAtTarget = $this->find()->select(['email'])->where(['workshop_uid' => $targetWorkshopUid])->all()->extract('email')->toList();
        return ['workshop_uid' => $sourceWorkshopUid, 'email IN' => $emailsAtTarget ?: ['']];
    }

    /**
     * @param \Cake\ORM\Query\SelectQuery<\App\Model\Entity\Worknews> $subscribers
     * @param array<string> $dirtyFields
     * @param array<string, mixed> $originalValues
     */
    public function sendNotifications(SelectQuery $subscribers, string $subject, string $template, Workshop $workshop, Event $event, array $dirtyFields = [], array $originalValues = []): void
    {
        $email = new AppMailer();
        $email->viewBuilder()->setTemplate($template);
        foreach ($subscribers as $subscriber) {
            $email->setTo($subscriber->email)
            ->setReplyTo($workshop->email)
            ->setSubject($subject)
            ->setViewVars([
                'url' => Configure::read('AppConfig.htmlHelper')->urlEventDetail($workshop->url, $event->uid, $event->datumstart),
                'unsub' => $subscriber->unsub,
                'workshop' => $workshop,
                'event' => $event,
                'dirtyFields' => $dirtyFields,
                'originalValues' => $originalValues,
            ]);
            $email->addToQueue();
        }
    }

}
?>