<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * RevokedToken Entity
 *
 * @property int $id
 * @property string $jti
 * @property int|null $user_id
 * @property \Cake\I18n\DateTime $expires_at
 * @property \Cake\I18n\DateTime|null $created
 */
class RevokedToken extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'jti' => true,
        'user_id' => true,
        'expires_at' => true,
        '*' => false,
    ];
}
