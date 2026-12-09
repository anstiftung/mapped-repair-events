<?php
declare(strict_types=1);
namespace App\Model\Entity;

use Cake\ORM\Entity;

class Worknews extends Entity
{

    const STATUS_OK = 'ok';

    protected array $_accessible = [
        '*' => true,
        'id' => false,
        'confirm' => false,
        'unsub' => false,
        'created' => false,
        'modified' => false,
    ];

}
