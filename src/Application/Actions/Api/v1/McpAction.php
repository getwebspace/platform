<?php declare(strict_types=1);

namespace App\Application\Actions\Api\v1;

use App\Application\Actions\Api\ActionApi;
use App\Domain\AbstractException;
use App\Domain\AbstractMcpPrompt;
use App\Domain\AbstractMcpResource;
use App\Domain\AbstractMcpTool;
use App\Domain\Models\ApiKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * MCP server (Model Context Protocol), Streamable HTTP transport without SSE
 * Tools are registered in container 'mcp', plugins add own tools via addMcpTool()
 */
class McpAction extends ActionApi
{
    public const SERVER_NAME = 'webspace-platform';

    /**
     * Supported protocol versions, first is preferred
     */
    public const PROTOCOL_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    // JSON-RPC errors
    private const PARSE_ERROR = -32700;
    private const INVALID_REQUEST = -32600;
    private const METHOD_NOT_FOUND = -32601;
    private const INVALID_PARAMS = -32602;
    private const RESOURCE_NOT_FOUND = -32002;

    protected function action(): \Slim\Psr7\Response
    {
        // server does not open SSE stream
        if (!$this->isPost()) {
            return $this->response->withHeader('Allow', 'POST')->withStatus(405);
        }

        // a key that was sent but is not valid must not turn into a silent anonymous access
        if ($this->hasRejectedCredentials()) {
            $this->response->getBody()->write('Invalid API key');

            return $this->response->withHeader('Content-Type', 'text/plain; charset=utf-8')->withStatus(401);
        }

        return $this->serve();
    }

    /**
     * JSON-RPC part, after the caller is known
     */
    protected function serve(): \Slim\Psr7\Response
    {
        $message = json_decode((string) $this->request->getBody(), true);

        if (!is_array($message) || !$message) {
            return $this->respondWithJson($this->error(null, self::PARSE_ERROR, 'Parse error'))->withStatus(400);
        }

        // batch (protocol 2025-03-26)
        if (array_is_list($message)) {
            $result = array_values(array_filter(array_map(fn ($item) => $this->handle($item), $message)));
        } else {
            $result = $this->handle($message);
        }

        // only notifications or responses were received
        if (!$result) {
            return $this->response->withStatus(202);
        }

        return $this->respondWithJson($result);
    }

    private function handle(mixed $message): ?array
    {
        if (!is_array($message) || ($message['jsonrpc'] ?? null) !== '2.0' || !is_string($message['method'] ?? null)) {
            // response from client to server request, nothing to do
            if (is_array($message) && (isset($message['result']) || isset($message['error']))) {
                return null;
            }

            return $this->error($message['id'] ?? null, self::INVALID_REQUEST, 'Invalid Request');
        }

        // notification: no response
        if (!array_key_exists('id', $message)) {
            return null;
        }

        $id = $message['id'];
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        return match ($message['method']) {
            'initialize' => $this->result($id, $this->initialize($params)),
            'ping' => $this->result($id, new \stdClass()),
            'tools/list' => $this->result($id, ['tools' => $this->getTools()->map(fn (AbstractMcpTool $tool) => $tool->getDefinition())->values()->all()]),
            'tools/call' => $this->callTool($id, $params),
            'prompts/list' => $this->result($id, ['prompts' => $this->getPrompts()->map(fn (AbstractMcpPrompt $prompt) => $prompt->getDefinition())->values()->all()]),
            'prompts/get' => $this->getPrompt($id, $params),
            'resources/list' => $this->result($id, ['resources' => $this->getResources()->map(fn (AbstractMcpResource $resource) => $resource->getDefinition())->values()->all()]),
            'resources/templates/list' => $this->result($id, ['resourceTemplates' => []]),
            'resources/read' => $this->readResource($id, $params),
            default => $this->error($id, self::METHOD_NOT_FOUND, 'Method not found: ' . $message['method']),
        };
    }

    private function initialize(array $params): array
    {
        $version = $params['protocolVersion'] ?? null;

        return [
            'protocolVersion' => in_array($version, self::PROTOCOL_VERSIONS, true) ? $version : self::PROTOCOL_VERSIONS[0],
            'capabilities' => [
                'tools' => ['listChanged' => false],
                'prompts' => ['listChanged' => false],
                'resources' => ['subscribe' => false, 'listChanged' => false],
            ],
            'serverInfo' => [
                'name' => self::SERVER_NAME,
                'title' => $this->parameter('common_title', 'WebSpace Platform'),
                'version' => !empty($_ENV['COMMIT_SHA']) ? mb_substr($_ENV['COMMIT_SHA'], 0, 7) : '1.0.0',
            ],
            'instructions' => implode(' ', array_filter([
                'Tools of online store: ' . $this->parameter('common_homepage', ''),
                $this->parameter('common_description', ''),
            ])),
        ];
    }

    /**
     * Tools available for current request
     *
     * @return Collection<string, AbstractMcpTool>
     */
    protected function getTools(): Collection
    {
        $apiKey = $this->getApiKey();

        return $this->container->get('mcp')->get()->filter(fn (AbstractMcpTool $tool) => $tool->isAllowed($apiKey));
    }

    /**
     * Prompts whose tools are all available to the caller
     *
     * @return Collection<string, AbstractMcpPrompt>
     */
    protected function getPrompts(): Collection
    {
        $tools = $this->getTools()->keys()->all();

        return $this->container->get('mcp')->prompts()->filter(fn (AbstractMcpPrompt $prompt) => $prompt->isAvailable($tools));
    }

    /**
     * @return Collection<string, AbstractMcpResource>
     */
    protected function getResources(): Collection
    {
        $apiKey = $this->getApiKey();

        return $this->container->get('mcp')->resources()->filter(fn (AbstractMcpResource $resource) => $resource->isAllowed($apiKey));
    }

    private function getPrompt(mixed $id, array $params): array
    {
        $name = $params['name'] ?? null;
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        /** @var null|AbstractMcpPrompt $prompt */
        $prompt = is_string($name) ? $this->getPrompts()->get($name) : null;

        if ($prompt === null) {
            return $this->error($id, self::INVALID_PARAMS, 'Unknown prompt: ' . (is_string($name) ? $name : ''));
        }

        foreach ($prompt->getArguments() as $argument) {
            if ($argument['required'] && blank($args[$argument['name']] ?? null)) {
                return $this->error($id, self::INVALID_PARAMS, 'Missing required argument: ' . $argument['name']);
            }
        }

        try {
            return $this->result($id, [
                'description' => $prompt::DESCRIPTION,
                'messages' => [
                    ['role' => 'user', 'content' => ['type' => 'text', 'text' => $prompt->render($args)]],
                ],
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->error($id, self::INVALID_PARAMS, $e->getMessage());
        }
    }

    private function readResource(mixed $id, array $params): array
    {
        $uri = $params['uri'] ?? null;

        /** @var null|AbstractMcpResource $resource */
        $resource = is_string($uri) ? $this->getResources()->get($uri) : null;

        if ($resource === null) {
            return $this->error($id, self::RESOURCE_NOT_FOUND, 'Resource not found: ' . (is_string($uri) ? $uri : ''));
        }

        try {
            return $this->result($id, [
                'contents' => [
                    ['uri' => $resource::URI, 'mimeType' => $resource::MIME, 'text' => $resource->read()],
                ],
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('MCP resource failed', ['uri' => $uri, 'exception' => $e->getMessage()]);

            return $this->error($id, self::INVALID_PARAMS, 'Cannot read the resource');
        }
    }

    protected function getApiKey(): ?ApiKey
    {
        $apiKey = $this->request->getAttribute('apikey');

        return $apiKey instanceof ApiKey ? $apiKey : null;
    }

    private function callTool(mixed $id, array $params): array
    {
        $name = $params['name'] ?? null;
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        /** @var null|AbstractMcpTool $tool */
        $tool = is_string($name) ? $this->getTools()->get($name) : null;

        if ($tool === null) {
            return $this->error($id, self::INVALID_PARAMS, 'Unknown tool: ' . (is_string($name) ? $name : ''));
        }

        $this->prepare($tool);

        if (($problem = $this->argumentProblem($tool, $args)) !== null) {
            return $this->result($id, ['content' => [['type' => 'text', 'text' => $problem]], 'isError' => true]);
        }

        $dryRun = !empty($args['dry_run']);
        // a tool with its own dry run gets the argument, the others are run in a rolled back transaction
        $own = $tool::DRY_RUN_SELF;

        if (!$own) {
            unset($args['dry_run']);
        }

        if ($dryRun && ($tool::READ_ONLY || !($tool::DRY_RUN || $own))) {
            return $this->result($id, [
                'content' => [['type' => 'text', 'text' => $tool::READ_ONLY ? 'dry_run is for tools that change data, this one only reads' : 'This tool does not support dry_run']],
                'isError' => true,
            ]);
        }

        try {
            $result = $dryRun && !$own ? $this->dryRun($tool, $args) : $tool->execute($args);

            $this->logger->info('MCP tool call', ['tool' => $name]);
            $this->audit($tool, $args, $dryRun, true);

            return $this->result($id, [
                'content' => [
                    ['type' => 'text', 'text' => $this->encode($dryRun && !$own ? $this->markDryRun($result) : $result)],
                ],
                'isError' => false,
            ]);
        } catch (AbstractException $e) {
            $text = $e->getDescription() ?: $e->getTitle();
        } catch (\DomainException|\InvalidArgumentException $e) {
            $text = $e->getMessage();
        } catch (\Throwable $e) {
            $this->logger->error('MCP tool call failed', ['tool' => $name, 'exception' => $e->getMessage()]);

            $text = 'Internal error';
        }

        $this->audit($tool, $args, $dryRun, false, $text);

        // error of the tool is a result for the model, not protocol error
        return $this->result($id, [
            'content' => [
                ['type' => 'text', 'text' => $text],
            ],
            'isError' => true,
        ]);
    }

    protected function prepare(AbstractMcpTool $tool): void
    {
        $tool->setApiKey($this->getApiKey());
    }

    /**
     * Who is written into the journal
     */
    protected function actor(): array
    {
        $apiKey = $this->getApiKey();

        return $apiKey ? ['key' => ['uuid' => (string) $apiKey->uuid, 'title' => $apiKey->title]] : [];
    }

    /**
     * A list or an object where the schema asks for a single value (a string, a number, a flag) is a mistake of the caller:
     * the tools are written for what the schema says, and would turn it into the text "Array"
     */
    private function argumentProblem(AbstractMcpTool $tool, array $args): ?string
    {
        $properties = $tool->getInputSchema()['properties'] ?? [];

        if (!is_array($properties)) {
            return null;
        }

        foreach ($properties as $field => $schema) {
            $type = $schema['type'] ?? null;
            $scalar = is_array($type) ? !array_diff($type, ['string', 'integer', 'number', 'boolean', 'null']) : in_array($type, ['string', 'integer', 'number', 'boolean'], true);

            if ($scalar && isset($args[$field]) && is_array($args[$field])) {
                return 'Argument ' . $field . ' must be a single value, not a list';
            }
        }

        return null;
    }

    /**
     * Run the tool in a transaction that is always rolled back; events are muted so that plugins do not react
     */
    private function dryRun(AbstractMcpTool $tool, array $args): mixed
    {
        $this->db->beginTransaction();

        try {
            return $this->container->get(\App\Application\PubSub::class)->silently(fn () => $tool->execute($args));
        } finally {
            $this->db->rollBack();
        }
    }

    private function markDryRun(mixed $result): array
    {
        $result = is_array($result) ? $result : ['result' => $result];

        return ['dry_run' => true, 'note' => 'Nothing was saved. Show this to the operator and repeat the call without dry_run to apply.'] + $result;
    }

    /**
     * Journal of what was changed through MCP: who (API key), which tool, with what, and the outcome. Lives in the application log
     */
    private function audit(AbstractMcpTool $tool, array $args, bool $dryRun, bool $ok, ?string $error = null): void
    {
        if ($tool::READ_ONLY) {
            return;
        }

        $this->logger->notice('MCP write', array_filter($this->actor() + [
            'tool' => $tool::NAME,
            'dry_run' => $dryRun,
            'ok' => $ok,
            'error' => $error,
            'arguments' => $this->shorten($args),
            'ip' => $this->getRequestRemoteIP(),
        ], fn ($value) => $value !== null));
    }

    /**
     * Long texts (HTML of a page) would flood the log
     */
    private function shorten(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($item) => $this->shorten($item), $value);
        }

        return is_string($value) && mb_strlen($value) > 200 ? mb_substr($value, 0, 200) . '... (' . mb_strlen($value) . ' chars)' : $value;
    }

    /**
     * A key in the request, but neither a valid API key nor a signed-in user came out of it
     */
    private function hasRejectedCredentials(): bool
    {
        if ($this->getApiKey() !== null || $this->request->getAttribute('user')) {
            return false;
        }

        return str_starts_with($this->request->getHeaderLine('Authorization'), 'Bearer ')
            || $this->request->getHeaderLine('key') !== ''
            || $this->request->getHeaderLine('apikey') !== ''
            || $this->request->getHeaderLine('access_token') !== ''
            || !blank($this->request->getQueryParams()['apikey'] ?? null)
            || !blank($this->request->getQueryParams()['access_token'] ?? null);
    }

    private function encode(mixed $result): string
    {
        if (is_string($result)) {
            return $result;
        }
        if (is_array($result) || is_a($result, Collection::class) || is_a($result, Model::class)) {
            $result = array_serialize($result);
        }

        return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function result(mixed $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    private function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
