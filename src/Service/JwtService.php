<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\User;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Routing\Router;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use RuntimeException;

/**
 * Issues and verifies JWT access tokens for the REST API.
 *
 * Configured by the `Jwt` key in config/app_local.php.
 */
class JwtService
{
    use LocatorAwareTrait;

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
     * The access token's `sid` claim holds the refresh token id, so logout
     * can revoke the refresh token of the same session.
     *
     * @param \App\Model\Entity\User $user User with `roles` loaded.
     * @return array{token: string, expires_in: int, expires_at: \Cake\I18n\DateTime, refresh_token: string, refresh_expires_at: \Cake\I18n\DateTime, refresh_token_id: int}
     */
    public function issuePair(User $user): array
    {
        /** @var \App\Model\Table\RefreshTokensTable $refreshTokens */
        $refreshTokens = $this->fetchTable('RefreshTokens');
        $refresh = $refreshTokens->issue($user->id, $this->refreshTtl);

        return $this->issue($user, $refresh['entity']->id) + [
            'refresh_token' => $refresh['token'],
            'refresh_expires_at' => $refresh['entity']->expires_at,
            'refresh_token_id' => $refresh['entity']->id,
        ];
    }

    /**
     * Issue an access token for a user.
     *
     * @param \App\Model\Entity\User $user User with `roles` loaded.
     * @param int|null $sessionId Refresh token id to embed as the `sid` claim.
     * @return array{token: string, expires_in: int, expires_at: \Cake\I18n\DateTime}
     */
    public function issue(User $user, ?int $sessionId = null): array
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
        ];
        if ($sessionId !== null) {
            $payload['sid'] = $sessionId;
        }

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
}
