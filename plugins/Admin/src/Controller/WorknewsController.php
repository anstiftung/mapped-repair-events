<?php
declare(strict_types=1);
namespace Admin\Controller;

use Cake\Event\EventInterface;
use Cake\Http\Response;
use Cake\View\JsonView;

class WorknewsController extends AdminAppController
{

    public function initialize(): void
    {
        parent::initialize();
        $this->addViewClasses([JsonView::class]);
    }

    public function beforeFilter(EventInterface $event): void
    {
        $this->searchUid = false;
        $this->searchName = false;
        $this->searchText = false;
        $this->searchStatus = false;

        $this->addSearchOptions([
            'Worknews.email' => [
                'name' => 'Worknews.email',
                'searchType' => 'search'
            ],
            'Worknews.workshop_uid' => [
                'name' => 'Worknews.workshop_uid',
                'searchType' => 'equal'
            ],
            'Worknews.confirm' => [
                'name' => 'Worknews.confirm',
                'searchType' => 'search',
                'negate' => true,
            ],
            'Worknews.overquota' => [
                'searchType' => 'equal',
                'extraDropdown' => true,
            ],
        ]);
        $this->generateSearchConditions('opt-1');

        parent::beforeFilter($event);
        $this->FormProtection->setConfig('unlockedActions', ['moveAll', 'setOverquotaMultiple']);

    }

    public function index(): void
    {
        parent::index();

        $conditions = [];
        $conditions = array_merge($this->conditions, $conditions);

        $worknewsTable = $this->getTableLocator()->get('Worknews');
        $query = $worknewsTable->find('all',#
        conditions: $conditions,
        contain: [
            'Workshops',
        ]);
        $objects = $this->paginate($query, [
            'order' => [
                'Worknews.created' => 'DESC',
            ]
        ]);
        foreach($objects as $object) {
            $object->worknews_count = $worknewsTable->getSubscribers($object->workshop_uid)->count();
        }
        $this->set('objects', $objects);

        $this->set('sourceWorkshops', $worknewsTable->getWorkshopsForMoveDropdown(true));
        $this->set('targetWorkshops', $worknewsTable->getWorkshopsForMoveDropdown(false));
        $this->set('selectedSourceWorkshopUid', $this->request->getQuery('key-standard') === 'Worknews.workshop_uid' ? (int) $this->request->getQuery('val-standard') : 0);
    }

    public function ajaxGetMoveCounts(): void
    {
        $this->request = $this->request->withParam('_ext', 'json');
        $worknewsTable = $this->getTableLocator()->get('Worknews');
        $counts = $worknewsTable->getMoveCounts(
            (int) $this->request->getQuery('sourceWorkshopUid'),
            (int) $this->request->getQuery('targetWorkshopUid'),
        );
        $this->set(['status' => 0, 'msg' => ''] + $counts);
        $this->viewBuilder()->setOption('serialize', ['status', 'msg', 'moveCount', 'deleteCount']);
    }

    public function setOverquotaMultiple(): Response
    {
        $this->request->allowMethod(['post']);

        $selectedIds = array_values(array_filter(
            array_map('intval', explode(',', (string) $this->request->getData('selectedIds', ''))),
            fn(int $id) => $id > 0,
        ));
        $overquota = (string) $this->request->getData('value') === '1';

        $worknewsTable = $this->getTableLocator()->get('Worknews');
        $affectedCount = $worknewsTable->setOverquotaMultiple($selectedIds, $overquota);
        $this->AppFlash->setFlashMessage($affectedCount . ' Abos erfolgreich auf Over Quota "' . ($overquota ? 'ja' : 'nein') . '" gesetzt.');
        return $this->redirect($this->getReferer());
    }

    public function moveAll(): Response
    {
        $this->request->allowMethod(['post']);

        $sourceWorkshopUid = (int) $this->request->getData('sourceWorkshopUid');
        $targetWorkshopUid = (int) $this->request->getData('targetWorkshopUid');

        $workshopsTable = $this->getTableLocator()->get('Workshops');
        if ($sourceWorkshopUid === $targetWorkshopUid || !$workshopsTable->exists(['Workshops.uid' => $targetWorkshopUid, 'Workshops.status >' => APP_DELETED])) {
            $this->AppFlash->setFlashError('Initiative nicht gefunden.');
            return $this->redirect($this->getReferer());
        }

        $worknewsTable = $this->getTableLocator()->get('Worknews');
        $counts = $worknewsTable->moveAll($sourceWorkshopUid, $targetWorkshopUid);

        $message = $counts['moveCount'] . ' Abos erfolgreich umgezogen.';
        if ($counts['deleteCount'] > 0) {
            $message .= ' ' . $counts['deleteCount'] . ' Abos gelöscht, weil sie bei der neuen Initiative bereits vorhanden waren.';
        }
        $this->AppFlash->setFlashMessage($message);
        return $this->redirect('/admin/worknews/index?' . http_build_query([
            'key-standard' => 'Worknews.workshop_uid',
            'val-standard' => $targetWorkshopUid,
        ]));
    }
}
