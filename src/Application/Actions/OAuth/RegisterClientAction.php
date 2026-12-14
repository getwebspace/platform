<?php declare(strict_types=1);

namespace App\Application\Actions\OAuth;

use App\Application\OAuth;
use App\Domain\Traits\UseThrottle;
use Slim\Psr7\Response;

/**
 * RFC 7591: an MCP client registers itself. Public clients only, there is no client secret
 */
class RegisterClientAction extends OAuthAction
{
    use UseThrottle;

    protected function handle(OAuth $oauth): Response
    {
        $ip = $this->getRequestRemoteIP();

        if ($this->isThrottled('oauth-client', '', $ip)) {
            return $this->fail('invalid_client_metadata', 'Too many registrations, try later', 429);
        }

        $data = json_decode((string) $this->request->getBody(), true);
        $uris = is_array($data) ? ($data['redirect_uris'] ?? null) : null;

        if (!is_array($uris) || !$uris || count($uris) > 10 || array_filter($uris, fn ($uri) => !OAuth::isRedirectUri($uri))) {
            return $this->fail('invalid_redirect_uri', 'redirect_uris: https, a loopback http address or an application scheme');
        }

        $this->throttleHit('oauth-client', '', $ip);

        $name = is_string($data['client_name'] ?? null) ? mb_substr(mb_trim(strip_tags($data['client_name'])), 0, 100) : '';
        $client = $oauth->registerClient($name, $uris);

        return $this->json([
            'client_id' => (string) $client->uuid,
            'client_name' => $client->name,
            'redirect_uris' => $client->redirect_uris,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
        ], 201);
    }
}
