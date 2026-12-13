<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateRevokedTokens extends BaseMigration
{
    /**
     * Denylist of revoked JWTs (by `jti` claim), written on logout and
     * checked by App\Middleware\JwtAuthenticationMiddleware.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('revoked_tokens')
            ->addColumn('jti', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('user_id', 'integer', ['null' => true])
            ->addColumn('expires_at', 'datetime', ['null' => false])
            ->addColumn('created', 'datetime', ['null' => true])
            ->addIndex(['jti'], ['unique' => true, 'name' => 'uniq_revoked_tokens_jti'])
            ->addIndex(['expires_at'], ['name' => 'idx_revoked_tokens_expires_at'])
            ->addIndex(['user_id'], ['name' => 'idx_revoked_tokens_user_id'])
            ->addForeignKey('user_id', 'users', 'id', [
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
            ])
            ->create();
    }
}
