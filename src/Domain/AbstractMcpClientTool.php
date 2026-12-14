<?php declare(strict_types=1);

namespace App\Domain;

use App\Domain\Models\ApiKey;
use App\Domain\Models\User;

/**
 * MCP tool of a customer: works with what belongs to the caller only
 */
abstract class AbstractMcpClientTool extends AbstractMcpTool
{
    /**
     * Only for a signed in customer
     */
    public const SIGNED_IN = false;

    public const PRIVATE = true;

    protected ?User $user = null;

    protected string $ip = '';

    public function setCustomer(?User $user, string $ip): static
    {
        $this->user = $user;
        $this->ip = $ip;

        return $this;
    }

    /**
     * Never part of the server of the staff, whatever the key is
     */
    public function isAllowed(?ApiKey $apiKey): bool
    {
        return false;
    }

    protected function customer(): User
    {
        return $this->user ?? throw new \DomainException('Sign in is required');
    }
}
