<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Model\Entity\User;
use App\Service\JwtService;
use Cake\ORM\Locator\LocatorAwareTrait;
use DomainException;
use Firebase\JWT\ExpiredException;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use UnexpectedValueException;

/**
 * Verifies the `Authorization: Bearer <jwt>` header.
 *
 * The token must also belong to the user's current session: its `sid` claim
 * must match the refresh token stored on the users row (cleared on logout).
 * On success the authenticated user (with Roles) is attached to the request
 * as the `identity` attribute and the decoded claims as `jwt`.
 * Routes listed in `Permissions.public` are skipped.
 */
class JwtAuthenticationMiddleware implements MiddlewareInterface
{
    use JsonErrorResponseTrait;
    use LocatorAwareTrait;

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request The request.
     * @param \Psr\Http\Server\RequestHandlerInterface $handler The request handler.
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($this->isPublicRoute($request)) {
            return $handler->handle($request);
        }

        $header = $request->getHeaderLine('Authorization');
        if (!preg_match('/^Bearer\s+(\S+)$/i', $header, $matches)) {
            return $this->unauthorized('Authentication token is missing');
        }

        $jwt = new JwtService();
        try {
            $claims = $jwt->decode($matches[1]);
        } catch (ExpiredException) {
            return $this->unauthorized('Token has expired');
        } catch (UnexpectedValueException | DomainException | InvalidArgumentException) {
            return $this->unauthorized('Invalid token');
        }

        $userId = isset($claims->sub) && ctype_digit((string)$claims->sub) ? (int)$claims->sub : null;
        $user = $userId === null ? null : $this->fetchTable('Users')->find()
            ->contain(['Roles'])
            ->where(['Users.id' => $userId])
            ->first();

        if (!$user instanceof User) {
            return $this->unauthorized('Invalid token');
        }

        // Logged out, or replaced by a newer login/refresh.
        if (!$jwt->isSessionActive($user, $claims)) {
            return $this->unauthorized('Session has ended, please log in again');
        }

        return $handler->handle(
            $request->withAttribute('identity', $user)->withAttribute('jwt', $claims),
        );
    }

    /**
     * @param string $message Error message
     * @return \Psr\Http\Message\ResponseInterface
     */
    protected function unauthorized(string $message): ResponseInterface
    {
        return $this->errorResponse(401, $message)->withHeader('WWW-Authenticate', 'Bearer');
    }
}
