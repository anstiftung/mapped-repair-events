<?php
declare(strict_types=1);
namespace App\Model\Entity;

use Cake\ORM\Entity;

class InfoSheet extends Entity
{

    protected array $_accessible = [
        '*' => true,
        'uid' => false,
        'event_uid' => false,
        'owner' => false,
        'status' => false,
        'created' => false,
        'updated' => false,
        'updated_by' => false,
        'currently_updated_by' => false,
        'currently_updated_start' => false,
    ];

}
