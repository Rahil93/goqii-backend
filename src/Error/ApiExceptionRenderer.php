<?php
declare(strict_types=1);

namespace App\Error;

use App\Middleware\JsonErrorResponseTrait;
use Cake\Controller\Exception\MissingActionException;
use Cake\Error\Renderer\WebExceptionRenderer;
use Cake\Http\Exception\HttpException;
use Cake\Http\Exception\MissingControllerException;
use Cake\Routing\Exception\MissingRouteException;
use Psr\Http\Message\ResponseInterface;

/**
 * Renders uncaught exceptions on /api URLs (e.g. 405 wrong method, 404 unknown
 * route, 500) in the API's `{success, statusCode, message}` shape. Other URLs
 * use the default CakePHP error pages.
 */
class ApiExceptionRenderer extends WebExceptionRenderer
{
    use JsonErrorResponseTrait;

    /**
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function render(): ResponseInterface
    {
        $path = $this->request?->getUri()->getPath() ?? '';
        if (!str_starts_with($path, '/api/') && $path !== '/api') {
            return parent::render();
        }

        $code = $this->getHttpCode($this->error);
        $message = $this->_message($this->error, $code);
        // Don't leak class names for URLs that match no API endpoint.
        if (
            $this->error instanceof MissingControllerException ||
            $this->error instanceof MissingActionException ||
            $this->error instanceof MissingRouteException
        ) {
            $message = 'Endpoint not found';
        }
        $response = $this->errorResponse($code, $message);

        if ($this->error instanceof HttpException) {
            foreach ($this->error->getHeaders() as $name => $value) {
                $response = $response->withHeader($name, $value);
            }
        }

        return $response;
    }
}
