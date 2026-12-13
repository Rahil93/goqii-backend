<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\RefreshToken;
use Cake\I18n\DateTime;
use Cake\ORM\Table;

/**
 * Refresh tokens. Only the SHA-256 hash of each token is stored.
 *
 * @method \App\Model\Entity\RefreshToken newEntity(array $data, array $options = [])
 */
class RefreshTokensTable extends Table
{
    /**
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('refresh_tokens');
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
     * Create a new refresh token for a user.
     *
     * Also purges rows whose tokens have expired.
     *
     * @param int $userId User id.
     * @param int $ttl Lifetime in seconds.
     * @return array{token: string, entity: \App\Model\Entity\RefreshToken}
     */
    public function issue(int $userId, int $ttl): array
    {
        $this->deleteAll(['expires_at <' => DateTime::now()]);

        $token = bin2hex(random_bytes(32));
        $entity = $this->newEntity([
            'user_id' => $userId,
            'token_hash' => $this->hashToken($token),
            'expires_at' => DateTime::now()->addSeconds($ttl),
        ]);
        $this->saveOrFail($entity);

        return ['token' => $token, 'entity' => $entity];
    }

    /**
     * @param string $token Plain refresh token.
     * @return \App\Model\Entity\RefreshToken|null
     */
    public function findByToken(string $token): ?RefreshToken
    {
        /** @var \App\Model\Entity\RefreshToken|null */
        return $this->find()->where(['token_hash' => $this->hashToken($token)])->first();
    }

    /**
     * Revoke a token if it is not revoked yet.
     *
     * The conditional update makes this atomic, so two concurrent refreshes
     * with the same token can't both succeed.
     *
     * @param int $id Refresh token id.
     * @return bool True when this call revoked it, false when it was already revoked.
     */
    public function revokeIfActive(int $id): bool
    {
        return $this->updateAll(
            ['revoked_at' => DateTime::now()],
            ['id' => $id, 'revoked_at IS' => null],
        ) === 1;
    }

    /**
     * Record which token replaced a rotated one.
     *
     * @param int $id Rotated (old) token id.
     * @param int $replacedById New token id.
     * @return void
     */
    public function markReplaced(int $id, int $replacedById): void
    {
        $this->updateAll(['replaced_by_id' => $replacedById], ['id' => $id]);
    }

    /**
     * Revoke one of a user's tokens (used on logout).
     *
     * @param int $id Refresh token id.
     * @param int $userId Owner; tokens of other users are left untouched.
     * @return void
     */
    public function revokeForUser(int $id, int $userId): void
    {
        $this->updateAll(
            ['revoked_at' => DateTime::now()],
            ['id' => $id, 'user_id' => $userId, 'revoked_at IS' => null],
        );
    }

    /**
     * Revoke every active token of a user (used on refresh-token reuse).
     *
     * @param int $userId User id.
     * @return void
     */
    public function revokeAllForUser(int $userId): void
    {
        $this->updateAll(
            ['revoked_at' => DateTime::now()],
            ['user_id' => $userId, 'revoked_at IS' => null],
        );
    }

    /**
     * @param string $token Plain refresh token.
     * @return string
     */
    protected function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
