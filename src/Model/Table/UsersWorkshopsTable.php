<?php
declare(strict_types=1);
namespace App\Model\Table;

use Cake\Database\Expression\QueryExpression;

/**
 * @extends \App\Model\Table\AppTable<\App\Model\Entity\UsersWorkshop>
 */
class UsersWorkshopsTable extends AppTable
{

    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setPrimaryKey([
            'user_uid',
            'workshop_uid'
        ]);
        $this->belongsTo('Users', [
            'foreignKey' => 'user_uid'
        ]);
        $this->belongsTo('Workshops', [
            'foreignKey' => 'workshop_uid'
        ]);
    }

    public function addApprovedUser(int $workshopUid, int $userUid): void
    {
        $this->replaceUser($workshopUid, $userUid, true);
    }

    public function replaceUser(int $workshopUid, int $userUid, bool $approved): void
    {
        $this->getConnection()->transactional(function () use ($workshopUid, $userUid, $approved): void {
            $this->deleteAll([
                'user_uid' => $userUid,
                'workshop_uid' => $workshopUid,
            ]);
            $this->insertQuery()
                ->insert(['user_uid', 'workshop_uid', 'created', 'approved'])
                ->values([
                    'user_uid' => $userUid,
                    'workshop_uid' => $workshopUid,
                    'created' => new QueryExpression('NOW()'),
                    'approved' => $approved ? new QueryExpression('NOW()') : null,
                ])
                ->execute();
        });
    }

}

?>