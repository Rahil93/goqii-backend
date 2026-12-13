<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class InsertInitialData extends BaseMigration
{
    /**
     * Change Method.
     *
     * More information on this method is available here:
     * https://book.cakephp.org/migrations/5/guides/writing-migrations/migration-methods.html#the-change-method
     *
     * @return void
     */
    public function change(): void
    {
        $roles = [
            ['name' => 'Admin', 'slug' => 'admin'],
            ['name' => 'User', 'slug' => 'user'],
        ];

        $table = $this->table('roles');
        $table->insert($roles)->save();

        // 2. Insert initial users
        $users = [
            [
                'firstname' => 'John',
                'lastname' => 'Admin',
                'email' => 'admin@example.com',
                'password' => password_hash(
                    'Admin@123',
                    PASSWORD_DEFAULT
                ),
            ],
            [
                'firstname' => 'John',
                'lastname' => 'User',
                'email' => 'user@example.com',
                'password' => password_hash(
                    'User@123',
                    PASSWORD_DEFAULT
                ),
            ],
        ];

        $this->table('users')
            ->insert($users)
            ->save();

        // 3. Map users to roles
        $this->execute("
            INSERT INTO user_role (user_id, role_id)
            SELECT u.id, r.id
            FROM users u
            CROSS JOIN roles r
            WHERE
                (u.email = 'admin@example.com'
                    AND r.slug = 'admin')
                OR
                (u.email = 'user@example.com'
                    AND r.slug = 'user')
        ");
    }
}
