<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateTasks extends BaseMigration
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
        $table = $this->table('tasks');
        $table->addColumn('title', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('description', 'text', ['null' => true])
            ->addColumn('status', 'enum', [
                'values' => ['todo', 'in-progress', 'done'],
                'default' => 'todo',
                'null' => false,
            ])
            ->addColumn('priority', 'enum', [
                'values' => ['low', 'medium', 'high', 'urgent'],
                'default' => 'medium',
                'null' => false,
            ])
            ->addColumn('due_date', 'datetime', [
                'null' => true,
            ])
            ->addColumn('owner_id', 'integer', [
                'null' => true,
            ])
            ->addTimestamps()
            ->addIndex(['status'], [
                'name' => 'idx_tasks_status',
            ])
            ->addIndex(['owner_id'], [
                'name' => 'idx_tasks_owner_id',
            ])
            ->addIndex(['due_date'], [
                'name' => 'idx_tasks_due_date',
            ])
            ->addForeignKey('owner_id', 'users', 'id', [
                'delete' => 'SET_NULL',
                'update' => 'CASCADE',
            ])
            ->create();
    }
}
