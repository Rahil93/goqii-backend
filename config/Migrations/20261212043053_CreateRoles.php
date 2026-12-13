<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateRoles extends BaseMigration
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
        $table = $this->table('roles');
        $table->addColumn("name", "string", ['limit' => 100, 'null' => false])
            ->addColumn("slug", "string", ['limit' => 100, 'null' => false])
            ->addColumn("description", "text", ['null' => true])
            ->addTimestamps()
            ->addIndex(['name'], ['unique' => true])
            ->addIndex(['slug'], ['unique' => true])
            ->create();
    }

    public function up(): void
    {
        $roles = [
            ['name' => 'Admin', 'slug' => 'admin'],
            ['name' => 'User', 'slug' => 'user'],
        ];

        $table = $this->table('roles');
        $table->insert($roles)->save();
    }

    public function down(): void
    {
        $this->execute(
            "DELETE FROM roles WHERE slug IN ('admin', 'user')"
        );
    }
}
