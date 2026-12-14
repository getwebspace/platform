<?php declare(strict_types=1);

namespace App\Application\Actions\OAuth;

use App\Application\OAuth;
use Slim\Psr7\Response;

class TokenAction extends OAuthAction
{
    protected function handle(OAuth $oauth): Response
    {
        $param = fn (string $name): string => is_string($value = $this->getBodyParam($name)) ? $value : '';

        $tokens = match ($param('grant_type')) {
            'authorization_code' => $oauth->exchangeCode($param('code'), $param('client_id'), $param('redirect_uri'), $param('code_verifier')),
            'refresh_token' => $oauth->refresh($param('refresh_token'), $param('client_id')),
            default => false,
        };

        if ($tokens === false) {
            return $this->fail('unsupported_grant_type', 'authorization_code or refresh_token');
        }

        return $tokens === null ? $this->fail('invalid_grant', 'The code or the refresh token is not valid') : $this->json($tokens);
    }
}
