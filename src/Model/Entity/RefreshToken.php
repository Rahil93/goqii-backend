<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * RefreshToken Entity
 *
 * @property int $id
 * @property int $user_id
 * @property string $token_hash
 * @property \Cake\I18n\DateTime $expires_at
 * @property \Cake\I18n\DateTime|null $revoked_at
 * @property int|null $replaced_by_id
 * @property \Cake\I18n\DateTime|null $created
 */
class RefreshToken extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'user_id' => true,
        'token_hash' => true,
        'expires_at' => true,
        'revoked_at' => true,
        'replaced_by_id' => true,
        '*' => false,
    ];

    /**
     * @var array<string>
     */
    protected array $_hidden = [
        'token_hash',
    ];

    /**
     * @return bool
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
