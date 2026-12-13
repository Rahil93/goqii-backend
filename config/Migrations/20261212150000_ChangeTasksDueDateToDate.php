<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class ChangeTasksDueDateToDate extends BaseMigration
{
    /**
     * Store tasks.due_date as a date only (no time part).
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('tasks')
            ->changeColumn('due_date', 'date', ['null' => true])
            ->update();
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->table('tasks')
            ->changeColumn('due_date', 'datetime', ['null' => true])
            ->update();
    }
}
