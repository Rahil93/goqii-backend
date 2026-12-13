<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\User;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Routing\Router;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use RuntimeException;

/**
 * Issues and verifies JWT access tokens and the per-user refresh token.
 *
 * Each user has at most one refresh token, stored on the users row as a
 * SHA-256 hash (`refresh_token`) with its expiry (`refresh_token_expires`).
 * Access tokens carry a `sid` claim (prefix of that hash), so clearing or
 * rotating the refresh token also ends the access tokens issued with it.
 *
 * Configured by the `Jwt` key in config/app_local.php.
 */
class JwtService
{
    use LocatorAwareTrait;

    /**
     * Length of the refresh token hash prefix embedded as the `sid` claim.
     */
    protected const SID_LENGTH = 16;

    protected string $secret;

    protected string $algorithm;

    protected int $ttl;

    protected int $refreshTtl;

    /**
     * Constructor
     */
    public function __construct()
    {
        $config = (array)Configure::read('Jwt');
        if (empty($config['secret'])) {
            throw new RuntimeException('JWT secret is not configured (Jwt.secret).');
        }

        $this->secret = (string)$config['secret'];
        $this->algorithm = (string)($config['algorithm'] ?? 'HS256');
        $this->ttl = (int)($config['ttl'] ?? 86400);
        $this->refreshTtl = (int)($config['refreshTtl'] ?? 2592000);
    }

    /**
     * Issue an access token plus a new refresh token (login and refresh).
     *
     * Replaces the user's stored refresh token, which ends any earlier session.
     *
     * @param \App\Model\Entity\User $user User with `roles` loaded.
     * @param string|null $expectedHash When given (refresh), rotate only if the
     *   stored hash still equals it; returns null if another request got there first.
     * @return array{token: string, expires_in: int, expires_at: \Cake\I18n\DateTime, refresh_token: string, refresh_expires_at: \Cake\I18n\DateTime}|null
     */
    public function issuePair(User $user, ?string $expectedHash = null): ?array
    {
        $refreshToken = bin2hex(random_bytes(32));
        $hash = hash('sha256', $refreshToken);
        $refreshExpires = DateTime::now()->addSeconds($this->refreshTtl);

        $conditions = ['id' => $user->id];
        if ($expectedHash !== null) {
            $conditions['refresh_token'] = $expectedHash;
        }
        $updated = $this->fetchTable('Users')->updateAll(
            ['refresh_token' => $hash, 'refresh_token_expires' => $refreshExpires],
            $conditions,
        );
        if ($updated === 0) {
            return null;
        }
        $user->refresh_token = $hash;
        $user->refresh_token_expires = $refreshExpires;
        $user->clean();

        return $this->issue($user, substr($hash, 0, self::SID_LENGTH)) + [
            'refresh_token' => $refreshToken,
            'refresh_expires_at' => $refreshExpires,
        ];
    }

    /**
     * Issue an access token for a user.
     *
     * @param \App\Model\Entity\User $user User with `roles` loaded.
     * @param string $sessionId Refresh token hash prefix to embed as the `sid` claim.
     * @return array{token: string, expires_in: int, expires_at: \Cake\I18n\DateTime}
     */
    public function issue(User $user, string $sessionId): array
    {
        $issuedAt = time();
        $expiresAt = $issuedAt + $this->ttl;

        $payload = [
            'iss' => Router::fullBaseUrl(),
            'sub' => (string)$user->id,
            'email' => $user->email,
            'roles' => array_map(fn($role) => $role->slug, (array)$user->roles),
            'iat' => $issuedAt,
            'nbf' => $issuedAt,
            'exp' => $expiresAt,
            'jti' => bin2hex(random_bytes(16)),
            'sid' => $sessionId,
        ];

        return [
            'token' => JWT::encode($payload, $this->secret, $this->algorithm),
            'expires_in' => $this->ttl,
            'expires_at' => DateTime::createFromTimestamp($expiresAt),
        ];
    }

    /**
     * Verify a token's signature and time claims and return its payload.
     *
     * @param string $token Encoded JWT.
     * @return object Decoded claims.
     * @throws \UnexpectedValueException When the token is invalid or expired.
     */
    public function decode(string $token): object
    {
        return JWT::decode($token, new Key($this->secret, $this->algorithm));
    }

    /**
     * Like decode(), but accept a token whose only problem is that it has expired.
     *
     * The signature is still verified. Used by the refresh endpoint to learn
     * which user the expired access token belonged to.
     *
     * @param string $token Encoded JWT.
     * @return object Decoded claims.
     * @throws \UnexpectedValueException When the token is invalid.
     */
    public function decodeAllowExpired(string $token): object
    {
        try {
            return $this->decode($token);
        } catch (ExpiredException $e) {
            return $e->getPayload();
        }
    }

    /**
     * Whether the access token's session is still the user's current one.
     *
     * False after logout (column cleared), after the refresh token expired, or
     * after a newer login/refresh rotated the refresh token.
     *
     * @param \App\Model\Entity\User $user The token's user.
     * @param object $claims Decoded access token claims.
     * @return bool
     */
    public function isSessionActive(User $user, object $claims): bool
    {
        if (!is_string($user->refresh_token) || $user->refresh_token === '') {
            return false;
        }
        if ($user->refresh_token_expires === null || $user->refresh_token_expires->isPast()) {
            return false;
        }
        if (!isset($claims->sid) || !is_string($claims->sid) || strlen($claims->sid) !== self::SID_LENGTH) {
            return false;
        }

        return hash_equals(substr($user->refresh_token, 0, self::SID_LENGTH), $claims->sid);
    }

    /**
     * Whether a presented refresh token matches the user's stored, unexpired one.
     *
     * @param \App\Model\Entity\User $user The user.
     * @param string $refreshToken Raw refresh token from the client.
     * @return bool
     */
    public function isValidRefreshToken(User $user, string $refreshToken): bool
    {
        if (!is_string($user->refresh_token) || $user->refresh_token === '') {
            return false;
        }
        if ($user->refresh_token_expires === null || $user->refresh_token_expires->isPast()) {
            return false;
        }

        return hash_equals($user->refresh_token, hash('sha256', $refreshToken));
    }

    /**
     * Log a user out everywhere by clearing their refresh token.
     *
     * @param int $userId User id.
     * @return void
     */
    public function clearRefreshToken(int $userId): void
    {
        $this->fetchTable('Users')->updateAll(
            ['refresh_token' => null, 'refresh_token_expires' => null],
            ['id' => $userId],
        );
    }
}
