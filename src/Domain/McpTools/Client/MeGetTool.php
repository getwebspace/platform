<?php declare(strict_types=1);

namespace App\Domain\McpTools\Client;

use App\Domain\AbstractMcpClientTool;
use App\Domain\Models\User;

class MeGetTool extends AbstractMcpClientTool
{
    public const NAME = 'me_get';
    public const TITLE = 'My profile';
    public const DESCRIPTION = 'The profile of the signed in person.';
    public const SIGNED_IN = true;

    public function execute(array $args = []): mixed
    {
        return $this->profile($this->customer());
    }

    protected function profile(User $user): array
    {
        return [
            'username' => $user->username ?: null,
            'email' => $user->email ?: null,
            'phone' => $user->phone ?: null,
            'firstname' => $user->firstname,
            'lastname' => $user->lastname,
            'patronymic' => $user->patronymic,
            'country' => $user->country,
            'city' => $user->city,
            'address' => $user->address,
            'postcode' => $user->postcode,
            'allow_mail' => (bool) $user->is_allow_mail,
        ];
    }
}
