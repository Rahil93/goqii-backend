<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

class RolesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('roles');
        $this->setPrimaryKey('id');
        $this->setDisplayField('name');

        $this->addBehavior('Timestamp', [
            'created' => 'created',
            'modified' => 'updated',
        ]);

        $this->belongsToMany('Users', [
            'through' => 'UserRoles',
            'foreignKey' => 'role_id',
            'targetForeignKey' => 'user_id',
        ]);
    }
}
