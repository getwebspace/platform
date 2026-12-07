<?php declare(strict_types=1);

namespace App\Application\Middlewares;

use App\Domain\AbstractMiddleware;
use App\Domain\Models\User;
use App\Domain\Service\User\Exception\UserNotFoundException;
use App\Domain\Service\User\UserService;
use App\Domain\Traits\UseSecurity;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Request;
use Slim\Psr7\Response;

class AuthorizationMiddleware extends AbstractMiddleware
{
    use UseSecurity;

    /**
     * @throws \Exception
     */
    public function __invoke(Request $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $access_token = $request->getCookieParams()['access_token'] ?? null;

        if ($access_token) {
            try {
                $uuid = $this->decodeJWT($access_token)['uuid'] ?? null;

                if ($uuid && \Ramsey\Uuid\Uuid::isValid($uuid)) {
                    /** @var UserService $userService */
                    $userService = $this->container->get(UserService::class);

                    /** @var User $user */
                    $user = $userService->read([
                        'uuid' => $uuid,
                        'status' => \App\Domain\Casts\User\Status::WORK,
                    ]);

                    $request = $request->withAttribute('user', $user);
                }
            } catch (ExpiredException|SignatureInvalidException $e) {
                // 307 keeps the method and the body: a posted form comes back to its own address;
                // not 308: browsers cache it for good, and the cached pair page <-> refresh is a redirect loop
                return (new Response())
                    ->withHeader('Location', '/auth/refresh-token?redirect=' . $this->target($request))
                    ->withHeader('Cache-Control', 'no-store')
                    ->withStatus(307);
            } catch (\RuntimeException|UserNotFoundException $e) {
                return (new Response())
                    ->withHeader('Location', '/auth/logout?redirect=' . $this->target($request))
                    ->withStatus(307);
            }
        }

        return $handler->handle($request);
    }

    /**
     * Where the visitor was going, with its query, encoded to travel as one parameter
     */
    private function target(Request $request): string
    {
        $uri = $request->getUri();

        return rawurlencode($uri->getPath() . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : ''));
    }
}
