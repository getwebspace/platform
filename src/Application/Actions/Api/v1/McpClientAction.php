<?php declare(strict_types=1);

namespace App\Application\Actions\Api\v1;

use App\Application\OAuth;
use App\Domain\AbstractMcpClientTool;
use App\Domain\AbstractMcpTool;
use App\Domain\Models\ApiKey;
use App\Domain\Models\User;
use Illuminate\Support\Collection;

/**
 * MCP server for the customers of the site: /api/v1/mcp/shop (a guest may work) and
 * /api/v1/mcp/account (sign in through OAuth is required). API keys mean nothing here,
 * and only the tools registered for customers exist
 */
class McpClientAction extends McpAction
{
    private ?User $customer = null;

    protected function action(): \Slim\Psr7\Response
    {
        /** @var OAuth $oauth */
        $oauth = $this->container->get(OAuth::class);

        if (!$oauth->isEnabled()) {
            return $this->response->withStatus(404);
        }
        if ($this->request->getMethod() === 'OPTIONS') {
            return $this->response->withStatus(204);
        }

        $issuer = $oauth->issuer($this->request->getUri());
        $header = $this->request->getHeaderLine('Authorization');
        $token = str_starts_with($header, 'Bearer ') ? mb_trim(mb_substr($header, 7)) : '';
        $this->customer = $token !== '' ? $oauth->userOfToken($token, $issuer) : null;
        $account = str_ends_with($this->request->getUri()->getPath(), '/account');

        // a token that does not work is never silently a guest
        if ($this->customer === null && ($account || $token !== '')) {
            $name = $account ? 'account' : 'shop';

            return $this->response
                ->withHeader('WWW-Authenticate', 'Bearer resource_metadata="' . $issuer . '/.well-known/oauth-protected-resource' . OAuth::RESOURCES[$name] . '"' . ($token !== '' ? ', error="invalid_token"' : ''))
                ->withHeader('Access-Control-Expose-Headers', 'WWW-Authenticate')
                ->withStatus(401);
        }

        return $this->serve();
    }

    protected function getApiKey(): ?ApiKey
    {
        return null;
    }

    protected function getTools(): Collection
    {
        return $this->container->get('mcp')->clientTools()->filter(
            fn (AbstractMcpTool $tool) => !($tool instanceof AbstractMcpClientTool) || !$tool::SIGNED_IN || $this->customer !== null
        );
    }

    protected function getPrompts(): Collection
    {
        return collect();
    }

    protected function getResources(): Collection
    {
        return collect();
    }

    protected function prepare(AbstractMcpTool $tool): void
    {
        $tool->setApiKey(null);

        if ($tool instanceof AbstractMcpClientTool) {
            $tool->setCustomer($this->customer, $this->getRequestRemoteIP());
        }
    }

    protected function actor(): array
    {
        return ['user' => $this->customer ? (string) $this->customer->uuid : 'guest'];
    }
}
