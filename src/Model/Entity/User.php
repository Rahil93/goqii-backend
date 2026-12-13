<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

class User extends Entity
{
    protected array $_accessible = [
        '*' => false,
        'firstname' => true,
        'lastname' => true,
        'email' => true,
        'password' => true,
        'created' => false,
        'updated' => false,
        'roles' => true,
        'tasks' => true,
    ];

    protected array $_hidden = [
        'password',
        'refresh_token',
        'refresh_token_expires',
    ];
}
