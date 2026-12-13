<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

class UserRole extends Entity
{
    protected array $_accessible = [
        '*' => false,
        'user_id' => true,
        'role_id' => true,
        'user' => true,
        'role' => true,
    ];
}
