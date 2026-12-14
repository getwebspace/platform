<?php declare(strict_types=1);

namespace App\Application\Actions\OAuth;

use App\Application\Auth\BasicAuthProvider;
use App\Application\Csrf;
use App\Application\OAuth;
use App\Application\PubSub;
use App\Domain\AbstractException;
use App\Domain\Casts\User\Status as UserStatus;
use App\Domain\Models\OAuthClient;
use App\Domain\Models\User;
use App\Domain\Service\User\Exception\UserNotConfirmedException;
use App\Domain\Traits\UseConfirmation;
use App\Domain\Traits\UseThrottle;
use Slim\Psr7\Response;

/**
 * The page where a person lets an application act for them: sign in, create an account,
 * or (already signed in on the site) just allow
 */
class AuthorizeAction extends OAuthAction
{
    use UseConfirmation;
    use UseThrottle;

    private const PARAMS = ['response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'resource', 'scope'];

    protected function handle(OAuth $oauth): Response
    {
        $params = [];

        foreach (self::PARAMS as $name) {
            $value = $this->getParam($name, '');
            $params[$name] = is_string($value) ? $value : '';
        }

        $client = $oauth->client($params['client_id']);

        // without a known application and its own address there is nowhere safe to send the person back to
        if ($client === null || !OAuth::redirectMatches($client, $params['redirect_uri'])) {
            return $this->page(null, $params, ['error' => 'Unknown application or return address'])->withStatus(400);
        }

        $issuer = $oauth->issuer($this->request->getUri());
        $resources = array_map(fn (string $path) => $issuer . $path, array_values(OAuth::RESOURCES));
        $resource = mb_rtrim($params['resource'], '/') ?: $issuer . OAuth::RESOURCES['account'];

        if (
            $params['response_type'] !== 'code'
            || $params['code_challenge_method'] !== 'S256'
            || preg_match('/^[A-Za-z0-9\-_]{43}$/', $params['code_challenge']) !== 1
        ) {
            return $this->back($params, ['error' => 'invalid_request', 'error_description' => 'response_type=code with PKCE S256 is required']);
        }
        if (!in_array($resource, $resources, true)) {
            return $this->back($params, ['error' => 'invalid_target']);
        }

        if (!$this->isPost()) {
            return $this->page($client, $params);
        }

        $allow = fn (User $user): Response => $this->back($params, [
            'code' => $oauth->issueCode($client, $user, $params['redirect_uri'], $params['code_challenge'], $resource),
            'iss' => $issuer,
        ]);

        $user = $this->request->getAttribute('user', false);

        switch ($this->getBodyParam('decision')) {
            case 'deny':
                return $this->back($params, ['error' => 'access_denied']);

            case 'allow':
                if ($user instanceof User && Csrf::isValid($user, $this->getBodyParam(Csrf::FIELD))) {
                    return $allow($user);
                }

                return $this->page($client, $params);

            case 'register':
                return $this->register($client, $params, $allow);

            default:
                return $this->login($client, $params, $allow);
        }
    }

    private function login(OAuthClient $client, array $params, callable $allow): Response
    {
        $identifier = mb_trim((string) $this->getBodyParam('identifier', ''));
        $password = (string) $this->getBodyParam('password', '');
        $ip = $this->getRequestRemoteIP();

        if ($this->isThrottled('oauth-login', $identifier, $ip)) {
            return $this->page($client, $params, ['error' => 'Too many attempts, try later'])->withStatus(429);
        }

        try {
            if ($identifier !== '' && $password !== '') {
                $user = (new BasicAuthProvider($this->container))->login(['identifier' => $identifier, 'password' => $password], []);
                $this->throttleClear('oauth-login', $identifier, $ip);

                return $allow($user);
            }
        } catch (UserNotConfirmedException $e) {
            return $this->page($client, $params, ['error' => 'Confirm your e-mail first: follow the link in the letter']);
        } catch (AbstractException $e) {
            // one answer for a wrong name and a wrong password
        }

        $this->throttleHit('oauth-login', $identifier, $ip);

        return $this->page($client, $params, ['error' => 'Wrong login or password']);
    }

    private function register(OAuthClient $client, array $params, callable $allow): Response
    {
        if (!$this->canRegister()) {
            return $this->page($client, $params, ['error' => 'Registration is closed']);
        }

        $ip = $this->getRequestRemoteIP();

        if ($this->isThrottled('oauth-register', '', $ip)) {
            return $this->page($client, $params, ['error' => 'Too many attempts, try later'])->withStatus(429);
        }

        $email = mb_trim((string) $this->getBodyParam('email', ''));
        $password = (string) $this->getBodyParam('password', '');

        if ($email === '' || mb_strlen($password) < 8) {
            return $this->page($client, $params, ['error' => 'E-mail and a password of 8 characters at least are required', 'register' => true]);
        }

        $this->throttleHit('oauth-register', '', $ip);
        $confirmation = $this->isConfirmationRequired($email);

        try {
            $user = $this->container->get(\App\Application\Auth::class)->register('BasicAuthProvider', [
                'email' => $email,
                'firstname' => mb_trim((string) $this->getBodyParam('firstname', '')),
                'password' => $password,
                'password_again' => (string) $this->getBodyParam('password_again', ''),
                'is_allow_mail' => (bool) $this->getBodyParam('is_allow_mail', false),
                'status' => $confirmation ? UserStatus::CONFIRMATION : UserStatus::WORK,
            ])['user'];
        } catch (AbstractException $e) {
            return $this->page($client, $params, ['error' => $e->getTitle(), 'register' => true]);
        }

        if ($confirmation) {
            $this->container->get(PubSub::class)->publish('common:user:confirmation', ['user' => $user, 'token' => $this->issueConfirmationToken($user)]);

            return $this->page($client, $params, ['notice' => 'We have sent a letter: confirm your e-mail, then sign in here']);
        }

        return $allow($user);
    }

    private function canRegister(): bool
    {
        return $this->parameter('user_is_enabled', 'yes') !== 'no';
    }

    private function back(array $params, array $answer): Response
    {
        $uri = $params['redirect_uri'];
        $answer += array_filter(['state' => $params['state']], fn ($value) => $value !== '');

        return $this->response
            ->withHeader('Location', $uri . (str_contains($uri, '?') ? '&' : '?') . http_build_query($answer))
            ->withHeader('Cache-Control', 'no-store')
            ->withStatus(302);
    }

    private function page(?OAuthClient $client, array $params, array $data = []): Response
    {
        $user = $this->request->getAttribute('user', false);

        return $this->respondWithTemplate('oauth/authorize.twig', $data + [
            'client' => $client,
            'host' => $client ? (parse_url($params['redirect_uri'], PHP_URL_HOST) ?: parse_url($params['redirect_uri'], PHP_URL_SCHEME)) : '',
            'params' => array_filter($params, fn ($value) => $value !== ''),
            'csrf' => Csrf::token($user),
            'can_register' => $this->canRegister(),
            'site' => $this->parameter('common_title', 'WebSpace Platform'),
        ])
            // the consent must not be clickable through a frame of another site
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Content-Security-Policy', "frame-ancestors 'none'")
            ->withHeader('Cache-Control', 'no-store');
    }
}
