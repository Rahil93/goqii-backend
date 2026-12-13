<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

class UserRolesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('user_role');

        // Composite primary key
        $this->setPrimaryKey(['user_id', 'role_id']);

        $this->belongsTo('Users', [
            'foreignKey' => 'user_id',
        ]);

        $this->belongsTo('Roles', [
            'foreignKey' => 'role_id',
        ]);
    }
}
