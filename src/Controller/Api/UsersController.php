<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Model\Entity\User;
use App\Service\JwtService;
use Cake\Http\Response;
use DomainException;
use InvalidArgumentException;
use UnexpectedValueException;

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
        if ($pair === null) {
            return $this->json(['success' => false, 'message' => 'Invalid email or password'], 401);
        }

        return $this->tokenResponse('Login successful', $user, $pair);
    }

    /**
     * Exchange a refresh token for a new access token and refresh token.
     *
     * Call this when the access token has expired. Each user has one refresh
     * token, stored on their row. A matching token is replaced by a new one
     * (single use). If it is missing, expired or wrong, the stored token is
     * cleared, which logs the user out.
     *
     * POST /api/users/refresh
     * Header: Authorization: Bearer <access token, may be expired>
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

        // The (possibly expired) access token identifies the user. Its signature
        // must be valid; only the expiry is ignored.
        $header = $this->request->getHeaderLine('Authorization');
        if (!preg_match('/^Bearer\s+(\S+)$/i', $header, $matches)) {
            return $this->json(['success' => false, 'message' => 'Authentication token is missing'], 401);
        }

        $jwt = new JwtService();
        try {
            $claims = $jwt->decodeAllowExpired($matches[1]);
        } catch (UnexpectedValueException | DomainException | InvalidArgumentException) {
            return $this->json(['success' => false, 'message' => 'Invalid token'], 401);
        }

        $userId = isset($claims->sub) && ctype_digit((string)$claims->sub) ? (int)$claims->sub : null;
        /** @var \App\Model\Entity\User|null $user */
        $user = $userId === null ? null : $this->fetchTable('Users')->find()
            ->contain(['Roles'])
            ->where(['Users.id' => $userId])
            ->first();
        if ($user === null) {
            return $this->json(['success' => false, 'message' => 'Invalid token'], 401);
        }

        // Missing, expired, wrong, already-used or from another session:
        // end the user's session.
        if (!$jwt->isSessionActive($user, $claims) || !$jwt->isValidRefreshToken($user, trim($token))) {
            $jwt->clearRefreshToken($user->id);

            return $this->json([
                'success' => false,
                'message' => 'Invalid or expired refresh token, please log in again',
            ], 401);
        }

        // Rotate only if the stored token is still the one just checked, so two
        // concurrent refreshes with the same token can't both succeed.
        $pair = $jwt->issuePair($user, (string)$user->refresh_token);
        if ($pair === null) {
            $jwt->clearRefreshToken($user->id);

            return $this->json([
                'success' => false,
                'message' => 'Invalid or expired refresh token, please log in again',
            ], 401);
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
     * Log out by clearing the user's refresh token. Access tokens issued with
     * it stop working immediately (JwtAuthenticationMiddleware checks it).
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
        (new JwtService())->clearRefreshToken($user->id);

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
