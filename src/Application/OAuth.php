<?php declare(strict_types=1);

namespace App\Application;

use App\Domain\Casts\User\Status as UserStatus;
use App\Domain\Models\OAuthClient;
use App\Domain\Models\OAuthGrant;
use App\Domain\Models\User;
use App\Domain\Traits\HasParameters;
use App\Domain\Traits\UseSecurity;
use Illuminate\Cache\ArrayStore as ArrayCache;
use Psr\Container\ContainerInterface;

/**
 * The authorization server of the MCP client mode (OAuth 2.1: public clients, PKCE S256, rotated refresh tokens)
 */
class OAuth
{
    use HasParameters;
    use UseSecurity;

    public const RESOURCES = ['shop' => '/api/v1/mcp/shop', 'account' => '/api/v1/mcp/account'];

    public const CODE_TTL = 300;
    public const ACCESS_TTL = 3600;
    public const REFRESH_TTL = 2592000;

    private const SUBJECT = 'mcp-access';

    protected ContainerInterface $container;

    protected ArrayCache $arrayCache;

    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
        $this->arrayCache = $container->get(ArrayCache::class);
    }

    public function isEnabled(): bool
    {
        return $this->parameter('mcp_client_mode', 'no') === 'yes' && $this->parameter('mcp_is_enabled', 'yes') !== 'no';
    }

    /**
     * Public address of the site: the configured one, the request is only a fallback
     */
    public function issuer(\Psr\Http\Message\UriInterface $uri): string
    {
        $homepage = mb_rtrim((string) $this->parameter('common_homepage', ''), '/');

        return $homepage !== '' ? $homepage : $uri->getScheme() . '://' . $uri->getAuthority();
    }

    /**
     * https anywhere, http only on the machine of the user, or an own scheme of a desktop application
     */
    public static function isRedirectUri(mixed $uri): bool
    {
        if (!is_string($uri) || mb_strlen($uri) > 500 || preg_match('/[\s#\\\]/', $uri) === 1) {
            return false;
        }

        $parts = parse_url($uri);
        $scheme = mb_strtolower($parts['scheme'] ?? '');

        return match (true) {
            $scheme === 'https' => !empty($parts['host']) && !isset($parts['user']),
            $scheme === 'http' => in_array($parts['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true) && !isset($parts['user']),
            default => preg_match('/^[a-z][a-z0-9+.\-]{2,}$/', $scheme) === 1
                && !in_array($scheme, ['javascript', 'data', 'file', 'vbscript', 'blob', 'about', 'ftp', 'ws', 'wss', 'mailto', 'tel'], true),
        };
    }

    public function registerClient(string $name, array $uris): OAuthClient
    {
        // applications that never signed anybody in are forgotten after a month
        OAuthClient::query()
            ->where('date', '<', datetime('-30 days')->format('Y-m-d H:i:s'))
            ->whereNotIn('uuid', OAuthGrant::query()->select('client_uuid'))
            ->delete();

        return OAuthClient::create(['name' => $name, 'redirect_uris' => array_values($uris)]);
    }

    public function client(mixed $uuid): ?OAuthClient
    {
        return is_string($uuid) && \Ramsey\Uuid\Uuid::isValid($uuid) ? OAuthClient::query()->find($uuid) : null;
    }

    /**
     * Exact match; a loopback address may come with any port (RFC 8252)
     */
    public static function redirectMatches(OAuthClient $client, string $uri): bool
    {
        $strip = fn (string $value): string => preg_replace('#^(http://(?:localhost|127\.0\.0\.1|\[::1\])):\d+#', '$1', $value);

        foreach ($client->redirect_uris as $allowed) {
            if ($strip($allowed) === $strip($uri)) {
                return self::isRedirectUri($uri);
            }
        }

        return false;
    }

    public function issueCode(OAuthClient $client, User $user, string $redirectUri, string $challenge, string $resource): string
    {
        return $this->grant('code', $client->uuid, $user, ['redirect_uri' => $redirectUri, 'challenge' => $challenge, 'resource' => $resource], self::CODE_TTL);
    }

    /**
     * @return null|array tokens, null when the code is not good: used, expired, of another client or wrong proof
     */
    public function exchangeCode(string $code, string $clientUuid, string $redirectUri, string $verifier): ?array
    {
        $grant = $this->take('code', $code, $clientUuid);

        if (
            $grant === null
            || $grant->data['redirect_uri'] !== $redirectUri
            || !hash_equals($grant->data['challenge'], mb_rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='))
        ) {
            return null;
        }

        return $this->tokens($grant);
    }

    public function refresh(string $token, string $clientUuid): ?array
    {
        $grant = $this->take('refresh', $token, $clientUuid);

        return $grant === null ? null : $this->tokens($grant);
    }

    /**
     * The user an access token stands for. Checked against the database on every request:
     * a blocked account or a changed password ends the access at once
     */
    public function userOfToken(string $token, string $issuer): ?User
    {
        try {
            $payload = $this->decodeJWT($token);
        } catch (\Exception $e) {
            return null;
        }

        $data = (array) ($payload['data'] ?? []);

        if (($payload['sub'] ?? '') !== self::SUBJECT || !str_starts_with((string) ($data['aud'] ?? ''), $issuer . '/')) {
            return null;
        }

        $user = $this->activeUser((string) ($data['user'] ?? ''));

        return $user && hash_equals($this->fingerprint($user), (string) ($data['pwd'] ?? '')) ? $user : null;
    }

    private function activeUser(string $uuid): ?User
    {
        return \Ramsey\Uuid\Uuid::isValid($uuid) ? User::query()->where('uuid', $uuid)->where('status', UserStatus::WORK)->first() : null;
    }

    private function fingerprint(User $user): string
    {
        return hash('sha256', 'mcp|' . $user->uuid . '|' . ($user->getAttributes()['password'] ?? ''));
    }

    private function grant(string $type, string $clientUuid, User $user, array $data, int $ttl): string
    {
        OAuthGrant::query()->where('expires', '<', datetime('now')->format('Y-m-d H:i:s'))->delete();

        $secret = bin2hex(random_bytes(32));

        OAuthGrant::create([
            'hash' => hash('sha256', $secret),
            'type' => $type,
            'client_uuid' => $clientUuid,
            'user_uuid' => $user->uuid,
            'data' => $data + ['pwd' => $this->fingerprint($user)],
            'expires' => datetime('now')->addSeconds($ttl),
        ]);

        return $secret;
    }

    /**
     * Read and delete: a code or a refresh token works once, also for two requests at the same moment
     */
    private function take(string $type, string $secret, string $clientUuid): ?OAuthGrant
    {
        $query = fn () => OAuthGrant::query()->where('hash', hash('sha256', $secret))->where('type', $type)->where('client_uuid', $clientUuid);
        $grant = $query()->where('expires', '>=', datetime('now')->format('Y-m-d H:i:s'))->first();

        return $grant !== null && $query()->delete() === 1 ? $grant : null;
    }

    private function tokens(OAuthGrant $grant): ?array
    {
        $user = $this->activeUser((string) $grant->user_uuid);

        if ($user === null || !hash_equals($this->fingerprint($user), (string) $grant->data['pwd'])) {
            return null;
        }

        $resource = (string) $grant->data['resource'];

        return [
            // "uuid" of the token is left empty: the site reads it as a signed in visitor, this token must open the MCP only
            'access_token' => $this->encodeJWT(self::SUBJECT, null, ['user' => (string) $user->uuid, 'aud' => $resource, 'pwd' => $this->fingerprint($user)], self::ACCESS_TTL),
            'token_type' => 'Bearer',
            'expires_in' => self::ACCESS_TTL,
            'refresh_token' => $this->grant('refresh', (string) $grant->client_uuid, $user, ['resource' => $resource], self::REFRESH_TTL),
        ];
    }
}
