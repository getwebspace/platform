<?php declare(strict_types=1);

namespace App\Application\Actions\OAuth;

use App\Application\OAuth;
use Slim\Psr7\Response;

/**
 * RFC 9728: who signs users in for the MCP endpoint
 */
class ResourceMetadataAction extends OAuthAction
{
    protected function handle(OAuth $oauth): Response
    {
        $issuer = $oauth->issuer($this->request->getUri());
        $name = str_ends_with($this->request->getUri()->getPath(), '/shop') ? 'shop' : 'account';

        return $this->json([
            'resource' => $issuer . OAuth::RESOURCES[$name],
            'authorization_servers' => [$issuer],
            'bearer_methods_supported' => ['header'],
        ]);
    }
}
