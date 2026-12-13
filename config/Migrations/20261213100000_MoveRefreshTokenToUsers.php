<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class MoveRefreshTokenToUsers extends BaseMigration
{
    /**
     * Replace the refresh_tokens and revoked_tokens tables with a single
     * refresh token per user, stored on the users row as a SHA-256 hash.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('revoked_tokens')->drop()->save();
        $this->table('refresh_tokens')->drop()->save();

        $this->table('users')
            ->addColumn('refresh_token', 'string', ['limit' => 64, 'null' => true, 'default' => null])
            ->addColumn('refresh_token_expires', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['refresh_token'], ['unique' => true, 'name' => 'uniq_users_refresh_token'])
            ->update();
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->table('users')
            ->removeIndexByName('uniq_users_refresh_token')
            ->removeColumn('refresh_token')
            ->removeColumn('refresh_token_expires')
            ->update();

        $this->table('revoked_tokens')
            ->addColumn('jti', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('user_id', 'integer', ['null' => true])
            ->addColumn('expires_at', 'datetime', ['null' => false])
            ->addColumn('created', 'datetime', ['null' => true])
            ->addIndex(['jti'], ['unique' => true, 'name' => 'uniq_revoked_tokens_jti'])
            ->addIndex(['expires_at'], ['name' => 'idx_revoked_tokens_expires_at'])
            ->addIndex(['user_id'], ['name' => 'idx_revoked_tokens_user_id'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->create();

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
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->create();
    }
}
