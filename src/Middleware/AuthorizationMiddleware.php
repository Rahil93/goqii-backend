<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Model\Entity\User;
use Cake\Core\Configure;
use Cake\ORM\Locator\LocatorAwareTrait;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Checks the authenticated user may access the matched route.
 *
 * Must run after JwtAuthenticationMiddleware. Rules come from
 * config/permissions.php:
 *
 * - `admin` role may access everything.
 * - `Permissions.routes` maps `Controller.action` (or `Controller.*`) to the
 *   role slugs allowed. Unmapped routes are denied.
 * - `Permissions.owned` restricts listed actions on a controller to records
 *   the user owns (route pass param 0 is the record id).
 */
class AuthorizationMiddleware implements MiddlewareInterface
{
    use JsonErrorResponseTrait;
    use LocatorAwareTrait;

    /**
     * @param ServerRequestInterface $request The request.
     * @param RequestHandlerInterface $handler The request handler.
     * @return ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($this->isPublicRoute($request)) {
            return $handler->handle($request);
        }

        $user = $request->getAttribute('identity');
        if (!$user instanceof User) {
            return $this->errorResponse(401, 'Authentication required')->withHeader('WWW-Authenticate', 'Bearer');
        }

        $roles = array_map(fn($role) => (string) $role->slug, (array) $user->roles);
        if (in_array('admin', $roles, true)) {
            return $handler->handle($request);
        }

        [$controller, $action] = $this->routeTarget($request);
        $routes = (array) Configure::read('Permissions.routes');
        $allowed = $routes["{$controller}.{$action}"] ?? $routes["{$controller}.*"] ?? null;

        if (!is_array($allowed) || !array_intersect($roles, $allowed)) {
            return $this->forbidden();
        }

        $owned = Configure::read("Permissions.owned.{$controller}");
        if (is_array($owned) && in_array($action, (array) $owned['actions'], true)) {
            $id = ((array) $request->getAttribute('params', [])['pass'] ?? [])[0] ?? null;
            if ($id !== null) {
                $table = $this->fetchTable((string) $owned['table']);
                $primaryKey = (string) $table->getPrimaryKey();
                $field = (string) $owned['field'];

                $record = $table->find()
                    ->select([$primaryKey, $field])
                    ->where([$table->aliasField($primaryKey) => $id])
                    ->first();

                if ($record === null) {
                    return $this->errorResponse(404, 'Resource not found');
                }
                if ((int) $record->get($field) !== (int) $user->id) {
                    return $this->forbidden();
                }
            }
        }

        return $handler->handle($request);
    }

    /**
     * @return ResponseInterface
     */
    protected function forbidden(): ResponseInterface
    {
        return $this->errorResponse(403, 'You do not have permission to access this resource');
    }
}
