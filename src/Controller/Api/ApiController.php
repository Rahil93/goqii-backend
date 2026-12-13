<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Controller\AppController;
use App\Model\Entity\User;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;

/**
 * Base controller for the JSON REST API.
 *
 * Requests reaching these controllers have passed JwtAuthenticationMiddleware
 * and AuthorizationMiddleware (except routes listed in `Permissions.public`).
 */
abstract class ApiController extends AppController
{
    /**
     * The authenticated user (with Roles) set by JwtAuthenticationMiddleware.
     *
     * @return \App\Model\Entity\User
     */
    protected function identity(): User
    {
        /** @var \App\Model\Entity\User */
        return $this->request->getAttribute('identity');
    }

    /**
     * Whether the authenticated user has the admin role.
     *
     * @return bool
     */
    protected function isAdmin(): bool
    {
        foreach ((array)$this->identity()->roles as $role) {
            if ($role->slug === 'admin') {
                return true;
            }
        }

        return false;
    }

    /**
     * Build a JSON response.
     *
     * Every API response starts with `success`, `statusCode` and `message`;
     * `success` defaults from the status code and `message` from its reason phrase.
     *
     * @param array<string, mixed> $body Response payload
     * @param int $status HTTP status code
     * @return \Cake\Http\Response
     */
    protected function json(array $body, int $status = 200): Response
    {
        $response = $this->response->withStatus($status);
        $body = [
            'success' => $body['success'] ?? $status < 400,
            'statusCode' => $status,
            'message' => $body['message'] ?? $response->getReasonPhrase(),
        ] + $body;

        return $response
            ->withType('application/json')
            ->withStringBody((string)json_encode($body, JSON_UNESCAPED_SLASHES));
    }

    /**
     * Build a 422 response from an entity's validation / rule errors.
     *
     * @param \Cake\Datasource\EntityInterface $entity The invalid entity.
     * @return \Cake\Http\Response
     */
    protected function validationError(EntityInterface $entity): Response
    {
        return $this->json([
            'success' => false,
            'message' => 'Validation failed',
            'errors' => $entity->getErrors(),
        ], 422);
    }

    /**
     * Build a 404 response.
     *
     * @param string $message Error message
     * @return \Cake\Http\Response
     */
    protected function notFound(string $message = 'Resource not found'): Response
    {
        return $this->json(['success' => false, 'message' => $message], 404);
    }
}
