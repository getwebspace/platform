<?php declare(strict_types=1);

namespace App\Application\Actions\OAuth;

use App\Application\OAuth;
use App\Domain\AbstractAction;
use Slim\Psr7\Response;

/**
 * Nothing of OAuth exists while the client mode is off
 */
abstract class OAuthAction extends AbstractAction
{
    protected function action(): Response
    {
        if (!$this->container->get(OAuth::class)->isEnabled()) {
            return $this->response->withStatus(404);
        }

        // a preflight of a browser client
        if ($this->request->getMethod() === 'OPTIONS') {
            return $this->response->withStatus(204);
        }

        return $this->handle($this->container->get(OAuth::class));
    }

    abstract protected function handle(OAuth $oauth): Response;

    protected function json(array $data, int $status = 200): Response
    {
        $this->response->getBody()->write(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $this->response
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store')
            ->withStatus($status);
    }

    protected function fail(string $error, string $description, int $status = 400): Response
    {
        return $this->json(['error' => $error, 'error_description' => $description], $status);
    }
}
