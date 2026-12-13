<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\I18n\DateTime;
use Cake\ORM\Table;

/**
 * Denylist of revoked JWTs, keyed by the token's `jti` claim.
 *
 * @method \App\Model\Entity\RevokedToken newEntity(array $data, array $options = [])
 */
class RevokedTokensTable extends Table
{
    /**
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('revoked_tokens');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp', [
            'events' => [
                'Model.beforeSave' => ['created' => 'new'],
            ],
        ]);

        $this->belongsTo('Users', [
            'foreignKey' => 'user_id',
        ]);
    }

    /**
     * Whether the token with this `jti` has been revoked.
     *
     * @param string $jti Token id claim.
     * @return bool
     */
    public function isRevoked(string $jti): bool
    {
        return $this->exists(['jti' => $jti]);
    }

    /**
     * Revoke a token until its expiry. Idempotent.
     *
     * Also purges rows for tokens that have expired anyway, since the
     * signature check already rejects those.
     *
     * @param string $jti Token id claim.
     * @param int|null $userId Owner of the token.
     * @param int $exp Token expiry (unix timestamp).
     * @return void
     */
    public function revoke(string $jti, ?int $userId, int $exp): void
    {
        $this->deleteAll(['expires_at <' => DateTime::now()]);

        if ($this->isRevoked($jti)) {
            return;
        }

        $this->saveOrFail($this->newEntity([
            'jti' => $jti,
            'user_id' => $userId,
            'expires_at' => DateTime::createFromTimestamp($exp),
        ]));
    }
}
