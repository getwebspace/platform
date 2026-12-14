<?php declare(strict_types=1);

namespace App\Domain\McpTools\Client;

use App\Application\PubSub;
use App\Domain\Service\User\UserService;

class MeUpdateTool extends MeGetTool
{
    public const NAME = 'me_update';
    public const TITLE = 'Change my profile';
    public const DESCRIPTION = 'Changes the name and the delivery address of the signed in person, and whether they get mailings. Login, e-mail, phone and password are changed on the site only.';
    public const READ_ONLY = false;

    private const STRINGS = ['firstname', 'lastname', 'patronymic', 'country', 'city', 'address', 'postcode'];

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => array_fill_keys(self::STRINGS, ['type' => 'string']) + ['allow_mail' => ['type' => 'boolean']],
        ];
    }

    public function execute(array $args = []): mixed
    {
        $user = $this->customer();
        $data = array_map(fn ($value) => mb_substr(mb_trim((string) $value), 0, 500), array_intersect_key($args, array_flip(self::STRINGS)));

        if (array_key_exists('allow_mail', $args)) {
            $data['is_allow_mail'] = (bool) $args['allow_mail'];
        }
        if (!$data) {
            throw new \InvalidArgumentException('Nothing to change');
        }

        $user = $this->container->get(UserService::class)->update($user, $data);
        $this->container->get(PubSub::class)->publish('common:user:profile', $user);

        return $this->profile($user);
    }
}
