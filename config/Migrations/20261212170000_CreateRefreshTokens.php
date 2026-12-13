<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateRefreshTokens extends BaseMigration
{
    /**
     * Refresh tokens (stored as SHA-256 hashes), issued on login and rotated
     * on every use of POST /api/users/refresh.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('refresh_tokens')
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('token_hash', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('expires_at', 'datetime', ['null' => false])
            ->addColumn('revoked_at', 'datetime', ['null' => true])
            ->addColumn('replaced_by_id', 'integer', ['null' => true])
            ->addColumn('created', 'datetime', ['null' => true])
            ->addIndex(['token_hash'], ['unique' => true, 'name' => 'uniq_refresh_tokens_token_hash'])
            ->addIndex(['user_id'], ['name' => 'idx_refresh_tokens_user_id'])
            ->addIndex(['expires_at'], ['name' => 'idx_refresh_tokens_expires_at'])
            ->addForeignKey('user_id', 'users', 'id', [
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
            ])
            ->create();
    }
}
