<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class PasswordResetToken extends BaseMigration
{
    public function change(): void
    {
        $this->table('users')
            ->addColumn('password_reset_token', 'string', ['limit' => 64, 'null' => true, 'default' => null])
            ->addColumn('password_reset_expires', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['password_reset_token'])
            ->update();
    }
}
