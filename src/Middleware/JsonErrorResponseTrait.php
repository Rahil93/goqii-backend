<?php
declare(strict_types=1);

namespace App\Middleware;

use Cake\Core\Configure;
use Cake\Http\Response;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Shared helpers for the API auth middlewares.
 */
trait JsonErrorResponseTrait
{
    /**
     * Build a JSON error response matching the API's response shape.
     *
     * @param int $status HTTP status code
     * @param string $message Error message
     * @return \Cake\Http\Response
     */
    protected function errorResponse(int $status, string $message): Response
    {
        return (new Response())
            ->withStatus($status)
            ->withType('application/json')
            ->withStringBody((string)json_encode([
                'success' => false,
                'statusCode' => $status,
                'message' => $message,
            ], JSON_UNESCAPED_SLASHES));
    }

    /**
     * Get the matched route's controller and action.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request The request.
     * @return array{0: string, 1: string}
     */
    protected function routeTarget(ServerRequestInterface $request): array
    {
        $params = (array)$request->getAttribute('params', []);

        return [(string)($params['controller'] ?? ''), (string)($params['action'] ?? '')];
    }

    /**
     * Whether the matched route is listed in `Permissions.public`.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request The request.
     * @return bool
     */
    protected function isPublicRoute(ServerRequestInterface $request): bool
    {
        [$controller, $action] = $this->routeTarget($request);

        return in_array("{$controller}.{$action}", (array)Configure::read('Permissions.public'), true);
    }
}
