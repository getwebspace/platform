<?php declare(strict_types=1);

namespace App\Application\Actions\OAuth;

use App\Application\OAuth;
use Slim\Psr7\Response;

/**
 * RFC 8414: the addresses and abilities of the authorization server
 */
class ServerMetadataAction extends OAuthAction
{
    protected function handle(OAuth $oauth): Response
    {
        $issuer = $oauth->issuer($this->request->getUri());

        return $this->json([
            'issuer' => $issuer,
            'authorization_endpoint' => $issuer . '/oauth/authorize',
            'token_endpoint' => $issuer . '/oauth/token',
            'registration_endpoint' => $issuer . '/oauth/register',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
        ]);
    }
}
