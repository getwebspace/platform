<?php declare(strict_types=1);

namespace tests\API\Mcp;

use App\Domain\Casts\Reference\Type as ReferenceType;
use App\Domain\Service\Catalog\CategoryService;
use App\Domain\Service\Catalog\OrderService;
use App\Domain\Service\Parameter\ParameterService;
use App\Domain\Service\Reference\ReferenceService;
use App\Domain\Service\User\UserService;
use Psr\Http\Message\ResponseInterface;
use tests\TestCase;

/**
 * The server of the customers and the sign in through OAuth
 *
 * @internal
 *
 * #[CoversNothing]
 */
class McpClientTest extends TestCase
{
    private const SHOP = '/api/v1/mcp/shop';
    private const ACCOUNT = '/api/v1/mcp/account';
    private const CALLBACK = 'http://localhost:7777/callback';

    private const VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';

    public function setUp(): void
    {
        parent::setUp();

        // the throttling counters live in files and would outlive the test
        $this->getService(\Illuminate\Cache\FileStore::class)->flush();
    }

    private function enable(): void
    {
        $this->getService(ParameterService::class)->create(['name' => 'mcp_client_mode', 'value' => 'yes']);
    }

    private function http(string $method, string $url, array $options = []): ResponseInterface
    {
        return $this->createRequest()->request($method, $url, $options + ['allow_redirects' => false]);
    }

    private function body(ResponseInterface $response): array
    {
        return (array) json_decode((string) $response->getBody(), true);
    }

    private function mcp(string $url, string $method, array $params = [], ?string $token = null): ResponseInterface
    {
        return $this->http('POST', $url, [
            'headers' => array_filter(['Content-Type' => 'application/json', 'Authorization' => $token ? 'Bearer ' . $token : null]),
            'body' => json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params ?: new \stdClass()]),
        ]);
    }

    private function names(string $url, ?string $token = null): array
    {
        return array_column($this->body($this->mcp($url, 'tools/list', [], $token))['result']['tools'], 'name');
    }

    private function tool(string $url, string $name, array $args = [], ?string $token = null): array
    {
        $result = $this->body($this->mcp($url, 'tools/call', ['name' => $name, 'arguments' => $args ?: new \stdClass()], $token));

        if (!isset($result['result'])) {
            return [true, $result['error']['message']];
        }

        $text = $result['result']['content'][0]['text'];

        return [$result['result']['isError'], json_decode($text, true) ?? $text];
    }

    private function register(array $uris = [self::CALLBACK]): ResponseInterface
    {
        return $this->http('POST', '/oauth/register', ['body' => json_encode(['client_name' => 'Test agent', 'redirect_uris' => $uris])]);
    }

    private function query(string $client, array $extra = []): array
    {
        return $extra + [
            'response_type' => 'code',
            'client_id' => $client,
            'redirect_uri' => self::CALLBACK,
            'code_challenge' => mb_rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'state' => 'abc',
        ];
    }

    private function answer(ResponseInterface $response): array
    {
        $this->assertEquals(302, $response->getStatusCode(), (string) $response->getBody());
        parse_str((string) parse_url($response->getHeaderLine('Location'), PHP_URL_QUERY), $query);

        return $query;
    }

    private function exchange(string $client, string $code, string $verifier = self::VERIFIER): ResponseInterface
    {
        return $this->http('POST', '/oauth/token', ['form_params' => [
            'grant_type' => 'authorization_code',
            'client_id' => $client,
            'code' => $code,
            'redirect_uri' => self::CALLBACK,
            'code_verifier' => $verifier,
        ]]);
    }

    private function signIn(string $client, string $login, string $password): array
    {
        $code = $this->answer($this->http('POST', '/oauth/authorize', ['form_params' => $this->query($client, ['decision' => 'login', 'identifier' => $login, 'password' => $password])]))['code'];

        return $this->body($this->exchange($client, $code));
    }

    private function product(string $title = 'Phone', array $extra = []): object
    {
        $category = $this->getService(CategoryService::class)->create(['title' => 'Cat ' . $title, 'address' => 'c-' . uniqid()]);

        return $this->getService(\App\Domain\Service\Catalog\ProductService::class)->create($extra + [
            'title' => $title, 'address' => 'p-' . uniqid(), 'category_uuid' => $category->uuid, 'price' => 100,
        ]);
    }

    public function testOffByDefault(): void
    {
        foreach ([self::SHOP, self::ACCOUNT] as $url) {
            $this->assertEquals(404, $this->mcp($url, 'ping')->getStatusCode());
        }
        foreach (['/.well-known/oauth-protected-resource', '/.well-known/oauth-authorization-server', '/oauth/authorize'] as $url) {
            $this->assertEquals(404, $this->http('GET', $url)->getStatusCode(), $url);
        }
        $this->assertEquals(404, $this->register()->getStatusCode());
    }

    public function testDiscovery(): void
    {
        $this->enable();

        $response = $this->mcp(self::ACCOUNT, 'ping');
        $this->assertEquals(401, $response->getStatusCode());
        $this->assertStringContainsString('/.well-known/oauth-protected-resource/api/v1/mcp/account', $response->getHeaderLine('WWW-Authenticate'));

        $resource = $this->body($this->http('GET', '/.well-known/oauth-protected-resource/api/v1/mcp/account'));
        $this->assertStringEndsWith(self::ACCOUNT, $resource['resource']);
        $server = $this->body($this->http('GET', '/.well-known/oauth-authorization-server'));
        $this->assertEquals($resource['authorization_servers'][0], $server['issuer']);
        $this->assertEquals(['S256'], $server['code_challenge_methods_supported']);

        $this->assertEquals(201, $this->register(['https://claude.ai/callback', 'cursor://mcp/callback'])->getStatusCode());
        foreach ([[], ['http://evil.example/cb'], ['javascript:alert(1)'], ['https://a@evil.example/'], ['data:text/html,x']] as $uris) {
            $this->assertEquals(400, $this->register($uris)->getStatusCode(), json_encode($uris));
        }
    }

    public function testGuest(): void
    {
        $this->enable();
        $this->getService(ReferenceService::class)->create(['type' => ReferenceType::PAYMENT, 'title' => 'Cash']);
        $product = $this->product();
        $hidden = $this->product('Hidden', ['status' => 'delete']);

        $names = $this->names(self::SHOP);
        $this->assertEqualsCanonicalizing(['catalog_category_list', 'catalog_product_search', 'catalog_product_get', 'catalog_attribute_list', 'shop_info', 'order_create', 'order_status'], $names);

        [$error, $info] = $this->tool(self::SHOP, 'shop_info');
        $this->assertFalse($error);
        $this->assertEquals(['Cash'], $info['payment_methods']);

        // no tool of the staff or of an account is there, neither by name
        foreach (['catalog_order_list', 'user_list', 'me_get', 'my_order_list'] as $name) {
            $this->assertTrue($this->tool(self::SHOP, $name)[0], $name);
        }
        // nor does the server of the staff know the tools of the customers
        $this->getService(ParameterService::class)->create(['name' => 'entity_access', 'value' => 'all']);
        $this->assertNotContains('order_create', array_column($this->body($this->mcp('/api/v1/mcp', 'tools/list'))['result']['tools'], 'name'));

        $item = ['product_uuid' => (string) $product->uuid, 'count' => 2, 'price' => 1, 'price_type' => 'price_self'];

        [$error, $preview] = $this->tool(self::SHOP, 'order_create', ['items' => [$item], 'phone' => '+79001112233', 'dry_run' => true]);
        $this->assertFalse($error, json_encode($preview));
        $this->assertCount(0, $this->getService(OrderService::class)->read([]));

        [$error, $order] = $this->tool(self::SHOP, 'order_create', ['items' => [$item], 'phone' => '+79001112233', 'payment' => 'cash']);
        $this->assertFalse($error, json_encode($order));
        $this->assertEquals(200, $order['total']);
        $this->assertStringEndsWith('/cart/done/' . $order['uuid'], $order['order_url']);

        [$error, $state] = $this->tool(self::SHOP, 'order_status', ['uuid' => $order['uuid']]);
        $this->assertFalse($error);
        $this->assertArrayNotHasKey('phone', $state);

        foreach ([
            ['items' => [$item]],
            ['items' => [['product_uuid' => (string) $hidden->uuid, 'count' => 1]], 'phone' => '+79001112233'],
            ['items' => [['product_uuid' => (string) $product->uuid, 'count' => -1]], 'phone' => '+79001112233'],
        ] as $args) {
            $this->assertTrue($this->tool(self::SHOP, 'order_create', $args)[0], json_encode($args));
        }
    }

    public function testSignInAndOwnData(): void
    {
        $this->enable();
        $users = $this->getService(UserService::class);
        $ann = $users->create(['username' => 'ann', 'email' => 'ann@example.com', 'password' => 'ann-password']);
        $bob = $users->create(['username' => 'bob', 'email' => 'bob@example.com', 'password' => 'bob-password']);
        $product = $this->product();
        $alien = $this->getService(OrderService::class)->create(['user_uuid' => $bob->uuid, 'email' => 'bob@example.com', 'products' => [(string) $product->uuid => ['count' => 1]]]);
        $client = $this->body($this->register())['client_id'];

        $page = $this->http('GET', '/oauth/authorize', ['query' => $this->query($client)]);
        $this->assertEquals(200, $page->getStatusCode());
        $this->assertStringContainsString('Test agent', (string) $page->getBody());
        $this->assertEquals('DENY', $page->getHeaderLine('X-Frame-Options'));

        // never redirect to an address the application did not register
        $this->assertEquals(400, $this->http('GET', '/oauth/authorize', ['query' => $this->query($client, ['redirect_uri' => 'https://evil.example/'])])->getStatusCode());
        $this->assertEquals('invalid_request', $this->answer($this->http('GET', '/oauth/authorize', ['query' => $this->query($client, ['code_challenge_method' => 'plain'])]))['error']);
        $this->assertEquals('access_denied', $this->answer($this->http('POST', '/oauth/authorize', ['form_params' => $this->query($client, ['decision' => 'deny'])]))['error']);
        // "allow" without a session of the site gives nothing
        $this->assertEquals(200, $this->http('POST', '/oauth/authorize', ['form_params' => $this->query($client, ['decision' => 'allow'])])->getStatusCode());
        $this->assertEquals(200, $this->http('POST', '/oauth/authorize', ['form_params' => $this->query($client, ['decision' => 'login', 'identifier' => 'ann', 'password' => 'wrong'])])->getStatusCode());

        $answer = $this->answer($this->http('POST', '/oauth/authorize', ['form_params' => $this->query($client, ['decision' => 'login', 'identifier' => 'ann', 'password' => 'ann-password'])]));
        $this->assertEquals('abc', $answer['state']);
        // a wrong proof spends the code
        $this->assertEquals(400, $this->exchange($client, $answer['code'], str_repeat('x', 43))->getStatusCode());
        $this->assertEquals(400, $this->exchange($client, $answer['code'])->getStatusCode());

        $tokens = $this->signIn($client, 'ann', 'ann-password');
        $token = $tokens['access_token'];

        // the token opens the MCP of the customer and nothing else of the site
        $this->getService(ParameterService::class)->create(['name' => 'entity_access', 'value' => 'user']);
        $this->assertEquals(401, $this->http('GET', '/api/v1/user', ['headers' => ['access_token' => $token]])->getStatusCode());
        $this->assertEquals(401, $this->http('GET', '/api/v1/user', ['headers' => ['Authorization' => 'Bearer ' . $token]])->getStatusCode());
        $this->assertStringNotContainsString('You are signed in', (string) $this->http('GET', '/oauth/authorize', ['query' => $this->query($client), 'headers' => ['Cookie' => 'access_token=' . $token]])->getBody());

        $this->assertContains('me_get', $this->names(self::ACCOUNT, $token));
        $this->assertNotContains('user_list', $this->names(self::ACCOUNT, $token));
        [, $me] = $this->tool(self::ACCOUNT, 'me_get', [], $token);
        $this->assertEquals('ann@example.com', $me['email']);

        [$error, $me] = $this->tool(self::ACCOUNT, 'me_update', ['city' => 'Riga', 'email' => 'evil@example.com'], $token);
        $this->assertFalse($error, json_encode($me));
        $this->assertEquals('Riga', $me['city']);
        $this->assertEquals('ann@example.com', $me['email']);

        [$error, $order] = $this->tool(self::ACCOUNT, 'order_create', ['items' => [['product_uuid' => (string) $product->uuid, 'count' => 1]]], $token);
        $this->assertFalse($error, json_encode($order));
        [, $list] = $this->tool(self::ACCOUNT, 'my_order_list', [], $token);
        $this->assertEquals([$order['uuid']], array_column($list['items'], 'uuid'));
        $this->assertTrue($this->tool(self::ACCOUNT, 'my_order_get', ['uuid' => (string) $alien->uuid], $token)[0]);
        $this->assertTrue($this->tool(self::ACCOUNT, 'my_order_get', ['serial' => $alien->serial], $token)[0]);
        $this->assertFalse($this->tool(self::ACCOUNT, 'my_order_get', ['serial' => $order['serial']], $token)[0]);

        // refresh tokens rotate
        $refresh = fn (string $value) => $this->http('POST', '/oauth/token', ['form_params' => ['grant_type' => 'refresh_token', 'client_id' => $client, 'refresh_token' => $value]]);
        $next = $this->body($refresh($tokens['refresh_token']));
        $this->assertArrayHasKey('access_token', $next);
        $this->assertEquals(400, $refresh($tokens['refresh_token'])->getStatusCode());
        // and are not sessions of the site
        $this->assertArrayNotHasKey('access_token', $this->body($this->http('POST', '/auth/refresh-token', ['headers' => ['Accept' => 'application/json'], 'form_params' => ['token' => $next['refresh_token']]])));

        // a new password ends everything at once
        $users->update($users->read(['uuid' => $ann->uuid]), ['password' => 'other-password']);
        $this->assertEquals(401, $this->mcp(self::ACCOUNT, 'ping', [], $next['access_token'])->getStatusCode());
        $this->assertEquals(401, $this->mcp(self::SHOP, 'ping', [], $next['access_token'])->getStatusCode());
        $this->assertEquals(400, $refresh($next['refresh_token'])->getStatusCode());
    }

    public function testRegistrationAndThrottle(): void
    {
        $this->enable();
        $client = $this->body($this->register())['client_id'];
        $form = fn (array $data) => $this->http('POST', '/oauth/authorize', ['form_params' => $this->query($client, $data)]);
        $account = ['decision' => 'register', 'email' => 'new@example.com', 'firstname' => 'New', 'password' => 'long-password', 'password_again' => 'long-password'];

        $this->assertEquals(200, $form(['password' => 'short', 'password_again' => 'short'] + $account)->getStatusCode());

        $code = $this->answer($form($account))['code'];
        $token = $this->body($this->exchange($client, $code))['access_token'];
        [, $me] = $this->tool(self::ACCOUNT, 'me_get', [], $token);
        $this->assertEquals('new@example.com', $me['email']);

        // with confirmation switched on the account waits for the letter
        $this->getService(ParameterService::class)->create(['name' => 'user_confirmation', 'value' => 'on']);
        $response = $form(['email' => 'wait@example.com'] + $account);
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertStringContainsString('confirm your e-mail', (string) $response->getBody());

        $this->getService(ParameterService::class)->create(['name' => 'user_login_attempts', 'value' => '2']);
        $wrong = ['decision' => 'login', 'identifier' => 'new@example.com', 'password' => 'wrong'];
        $form($wrong);
        $form($wrong);
        $this->assertEquals(429, $form(['password' => 'long-password'] + $wrong)->getStatusCode());
    }
}
