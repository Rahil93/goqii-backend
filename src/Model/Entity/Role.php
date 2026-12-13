<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

class Role extends Entity
{
    protected array $_accessible = [
        '*' => false,
        'name' => true,
        'slug' => true,
        'description' => true,
        'created' => true,
        'updated' => true,
        'users' => true,
    ];
}
