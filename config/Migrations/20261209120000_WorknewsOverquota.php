<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class WorknewsOverquota extends BaseMigration
{
    public function change(): void
    {
        $this->table('worknews')
            ->addColumn('overquota', 'boolean', ['null' => false, 'default' => 0, 'after' => 'confirm'])
            ->update();
    }
}
