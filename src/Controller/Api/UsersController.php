<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Model\Entity\User;
use App\Service\JwtService;
use Cake\Http\Response;

/**
 * Users REST API
 *
 * @property \App\Model\Table\UsersTable $Users
 */
class UsersController extends ApiController
{
    /**
     * Maximum number of users returned by index().
     */
    protected const INDEX_LIMIT = 50;

    /**
     * List users (admin only), e.g. to pick a task owner.
     *
     * GET /api/users?search=
     * Header: Authorization: Bearer <token>
     *
     * Returns only id, firstname, lastname and email, at most INDEX_LIMIT rows.
     *
     * @return \Cake\Http\Response
     */
    public function index(): Response
    {
        $this->request->allowMethod('get');

        // Defence in depth: config/permissions.php already restricts this to admins.
        if (!$this->isAdmin()) {
            return $this->json(['success' => false, 'message' => 'Forbidden'], 403);
        }

        $query = $this->fetchTable('Users')->find()
            ->select(['Users.id', 'Users.firstname', 'Users.lastname', 'Users.email'])
            ->orderBy(['Users.firstname' => 'ASC', 'Users.lastname' => 'ASC', 'Users.id' => 'ASC'])
            ->limit(self::INDEX_LIMIT);

        $search = $this->request->getQuery('search');
        if ($search !== null && !is_string($search)) {
            return $this->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => ['search' => ['scalar' => 'search must be a string']],
            ], 422);
        }

        $search = trim((string)$search);
        if ($search !== '') {
            if (mb_strlen($search) > 100) {
                return $this->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => ['search' => ['maxLength' => 'search must be at most 100 characters']],
                ], 422);
            }

            // Escape LIKE wildcards so the term is matched literally.
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $query->where(['OR' => [
                'Users.firstname LIKE' => $like,
                'Users.lastname LIKE' => $like,
                'Users.email LIKE' => $like,
            ]]);
        }

        return $this->json([
            'success' => true,
            'message' => 'Users retrieved successfully',
            'data' => $query->disableHydration()->all()->toList(),
        ]);
    }

    /**
     * Register a new user with the default "user" role.
     *
     * POST /api/users/register
     * Body: {"firstname": "", "lastname": "", "email": "", "password": ""}
     *
     * @return \Cake\Http\Response
     */
    public function register(): Response
    {
        $this->request->allowMethod('post');

        $users = $this->fetchTable('Users');
        $user = $users->newEntity((array)$this->request->getData(), [
            'fields' => ['firstname', 'lastname', 'email', 'password'],
        ]);

        if ($user->hasErrors()) {
            return $this->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $user->getErrors(),
            ], 422);
        }

        // Hash after validation so the length rule applies to the raw password.
        $user->password = password_hash((string)$user->password, PASSWORD_DEFAULT);
        $user->roles = [
            $this->fetchTable('Roles')->find()->where(['slug' => 'user'])->firstOrFail(),
        ];

        $saved = $users->getConnection()->transactional(
            fn() => $users->save($user, ['associated' => ['Roles']]),
        );

        if (!$saved instanceof User) {
            // Application rules (e.g. unique email) are checked on save.
            return $this->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $user->getErrors(),
            ], 422);
        }

        return $this->json([
            'success' => true,
            'message' => 'User registered successfully',
            'data' => [
                'id' => $saved->id,
                'firstname' => $saved->firstname,
                'lastname' => $saved->lastname,
                'email' => $saved->email,
                'created' => $saved->created,
            ],
        ], 201);
    }

    /**
     * Log a user in with email and password and return an access token (JWT) and a refresh token.
     *
     * POST /api/users/login
     * Body: {"email": "", "password": ""}
     *
     * @return \Cake\Http\Response
     */
    public function login(): Response
    {
        $this->request->allowMethod('post');

        $email = $this->request->getData('email');
        $password = $this->request->getData('password');

        $errors = [];
        foreach (['email' => $email, 'password' => $password] as $field => $value) {
            if (!is_string($value) || trim($value) === '') {
                $errors[$field] = ['_required' => 'This field is required'];
            }
        }
        if ($errors) {
            return $this->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $errors,
            ], 422);
        }

        $users = $this->fetchTable('Users');
        /** @var \App\Model\Entity\User|null $user */
        $user = $users->find()
            ->contain(['Roles'])
            ->where(['Users.email' => trim($email)])
            ->first();

        // Verify against a dummy hash when the user is missing so response
        // timing doesn't reveal which emails are registered.
        $hash = $user?->password ?? '$2y$10$usesomesillystringforsaltOR2uK/Kv1zVHgWdC8bS9aOEq5rDs6S';
        if (!password_verify($password, $hash) || $user === null) {
            return $this->json([
                'success' => false,
                'message' => 'Invalid email or password',
            ], 401);
        }

        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $user->password = password_hash($password, PASSWORD_DEFAULT);
            $users->save($user);
        }

        $pair = (new JwtService())->issuePair($user);

        return $this->tokenResponse('Login successful', $user, $pair);
    }

    /**
     * Exchange a refresh token for a new access token and refresh token.
     *
     * Refresh tokens are single-use: the presented one is revoked. Presenting
     * an already-rotated token again (likely stolen) revokes all of the user's
     * refresh tokens.
     *
     * POST /api/users/refresh
     * Body: {"refresh_token": ""}
     *
     * @return \Cake\Http\Response
     */
    public function refresh(): Response
    {
        $this->request->allowMethod('post');

        $token = $this->request->getData('refresh_token');
        if (!is_string($token) || trim($token) === '') {
            return $this->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => ['refresh_token' => ['_required' => 'This field is required']],
            ], 422);
        }

        /** @var \App\Model\Table\RefreshTokensTable $refreshTokens */
        $refreshTokens = $this->fetchTable('RefreshTokens');
        $row = $refreshTokens->findByToken(trim($token));

        if ($row === null || $row->isExpired()) {
            return $this->json(['success' => false, 'message' => 'Invalid or expired refresh token'], 401);
        }

        if ($row->revoked_at !== null) {
            if ($row->replaced_by_id !== null) {
                $refreshTokens->revokeAllForUser($row->user_id);
            }

            return $this->json(['success' => false, 'message' => 'Refresh token has been revoked'], 401);
        }

        /** @var \App\Model\Entity\User|null $user */
        $user = $this->fetchTable('Users')->find()
            ->contain(['Roles'])
            ->where(['Users.id' => $row->user_id])
            ->first();
        if ($user === null) {
            return $this->json(['success' => false, 'message' => 'Invalid or expired refresh token'], 401);
        }

        $pair = $refreshTokens->getConnection()->transactional(function () use ($refreshTokens, $row, $user) {
            // Lost a race with a concurrent refresh using the same token.
            if (!$refreshTokens->revokeIfActive($row->id)) {
                return null;
            }
            $pair = (new JwtService())->issuePair($user);
            $refreshTokens->markReplaced($row->id, $pair['refresh_token_id']);

            return $pair;
        });

        if ($pair === null) {
            $refreshTokens->revokeAllForUser($row->user_id);

            return $this->json(['success' => false, 'message' => 'Refresh token has been revoked'], 401);
        }

        return $this->tokenResponse('Token refreshed successfully', $user, $pair);
    }

    /**
     * Return the authenticated user.
     *
     * GET /api/users/me
     * Header: Authorization: Bearer <token>
     *
     * @return \Cake\Http\Response
     */
    public function me(): Response
    {
        $this->request->allowMethod('get');

        /** @var \App\Model\Entity\User $user */
        $user = $this->request->getAttribute('identity');

        return $this->json([
            'success' => true,
            'message' => 'User retrieved successfully',
            'data' => [
                'id' => $user->id,
                'firstname' => $user->firstname,
                'lastname' => $user->lastname,
                'email' => $user->email,
                'roles' => array_map(fn($role) => $role->slug, (array)$user->roles),
            ],
        ]);
    }

    /**
     * Log out by revoking the presented token until it expires.
     *
     * POST /api/users/logout
     * Header: Authorization: Bearer <token>
     *
     * @return \Cake\Http\Response
     */
    public function logout(): Response
    {
        $this->request->allowMethod('post');

        /** @var \App\Model\Entity\User $user */
        $user = $this->request->getAttribute('identity');
        /** @var object{jti: string, exp: int} $claims */
        $claims = $this->request->getAttribute('jwt');

        /** @var \App\Model\Table\RevokedTokensTable $revokedTokens */
        $revokedTokens = $this->fetchTable('RevokedTokens');
        $revokedTokens->revoke((string)$claims->jti, $user->id, (int)$claims->exp);

        // Also revoke the refresh token issued with this access token.
        if (isset($claims->sid) && is_numeric($claims->sid)) {
            /** @var \App\Model\Table\RefreshTokensTable $refreshTokens */
            $refreshTokens = $this->fetchTable('RefreshTokens');
            $refreshTokens->revokeForUser((int)$claims->sid, $user->id);
        }

        return $this->json([
            'success' => true,
            'message' => 'Logged out successfully',
        ]);
    }

    /**
     * Build the login/refresh response.
     *
     * @param string $message Response message.
     * @param \App\Model\Entity\User $user User with `roles` loaded.
     * @param array<string, mixed> $pair Result of JwtService::issuePair().
     * @return \Cake\Http\Response
     */
    protected function tokenResponse(string $message, User $user, array $pair): Response
    {
        // Each user has a single role (assigned at registration).
        $role = $user->roles[0] ?? null;

        return $this->json([
            'success' => true,
            'message' => $message,
            'data' => [
                'token' => $pair['token'],
                'token_type' => 'Bearer',
                'expires_in' => $pair['expires_in'],
                'expires_at' => $pair['expires_at'],
                'refresh_token' => $pair['refresh_token'],
                'refresh_expires_at' => $pair['refresh_expires_at'],
                'user' => [
                    'id' => $user->id,
                    'firstname' => $user->firstname,
                    'lastname' => $user->lastname,
                    'email' => $user->email,
                    'role' => $role ? ['id' => $role->id, 'name' => $role->name, 'slug' => $role->slug] : null,
                ],
            ],
        ]);
    }
}
