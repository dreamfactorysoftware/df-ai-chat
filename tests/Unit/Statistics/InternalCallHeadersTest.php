<?php

declare(strict_types=1);

namespace DreamFactory\Core\AIChat\Tests\Unit\Statistics;

use DreamFactory\Core\AIChat\Services\DataToolClient;
use DreamFactory\Core\AIChat\Services\McpToolClient;
use DreamFactory\Core\Statistics\Config;
use DreamFactory\Core\Statistics\InternalHop;
use DreamFactory\Core\Statistics\LineFormat;
use DreamFactory\Core\Statistics\StatContext;
use DreamFactory\Core\Testing\TestCase;
use DreamFactory\Core\Utility\TraceId;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Request;

/**
 * Chat tool calls to this server's own API carry the internal-call header used by request statistics.
 */
class InternalCallHeadersTest extends TestCase
{
    private array $server = [];
    private array $history = [];

    public function stage()
    {
        // no database needed
    }

    public function setUp(): void
    {
        if (!class_exists(StatContext::class)) {
            $this->markTestSkipped('The installed df-core has no request statistics.');
        }
        parent::setUp();
        $this->server = $_SERVER;
        unset($_SERVER['SERVER_PORT']);
        config([
            'app.url'                      => 'http://df.test',
            'ai-chat.internal_api_url'     => 'http://df.test/api/v2',
            'df.stats.internal_base_url'   => '',
            'mcp.daemon.internal_base_url' => null,
            'mcp.system_daemon.base_url'   => null,
        ]);
        $this->resetStatics();
    }

    public function tearDown(): void
    {
        if (class_exists(StatContext::class)) {
            $_SERVER = $this->server;
            $this->resetStatics();
        }
        parent::tearDown();
    }

    private function resetStatics(): void
    {
        Config::reset();
        StatContext::reset();
        InternalHop::reset();
        TraceId::reset();
    }

    /** Replaces the tool client's HTTP client with a mock that keeps the configured default headers. */
    private function mockHttp(object $toolClient, string $body, int $responses): void
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler(array_map(fn () => new Response(200, [], $body), range(1, $responses))));
        $stack->push(Middleware::history($this->history));
        $prop = new \ReflectionProperty($toolClient, 'client');
        $old = $prop->getValue($toolClient);
        $prop->setValue($toolClient, new Client(['handler' => $stack, 'headers' => $old->getConfig('headers')]));
    }

    private function assertInternalCall($req, int $svc): void
    {
        $this->assertSame('tok', $req->getHeaderLine('X-DreamFactory-Session-Token'), 'client headers kept');
        $this->assertSame('key', $req->getHeaderLine('X-DreamFactory-API-Key'));
        $hop = $req->getHeaderLine(InternalHop::HEADER);
        $this->assertMatchesRegularExpression('/^v1\.\d+\.chat\.' . $svc . '\.[A-Za-z0-9_-]{22}$/', $hop);
        $inbound = Request::create('/api/v2/db/_table/t');
        $inbound->headers->set(InternalHop::HEADER, $hop);
        $inbound->headers->set(TraceId::HEADER, $req->getHeaderLine(TraceId::HEADER));
        $this->assertSame(['chat', $svc], InternalHop::verify($inbound));
    }

    public function testDataToolCallsCarryTheInternalCallHeader(): void
    {
        $client = new DataToolClient('tok', 'key', 9);
        $this->mockHttp($client, '{"resource":[]}', 2);

        $client->getTables('db');
        $client->getTableData('db', 'orders', ['limit' => 5]);

        $this->assertCount(2, $this->history);
        foreach ($this->history as $t) {
            $this->assertInternalCall($t['request'], 9);
        }
        $this->assertSame('limit=5', $this->history[1]['request']->getUri()->getQuery(), 'query options kept');
        $this->assertNotSame('', StatContext::snapshot()['trace8']);
    }

    public function testMcpToolCallsCarryTheInternalCallHeader(): void
    {
        $client = new McpToolClient('tok', 'key', 9);
        $this->mockHttp($client, '{"jsonrpc":"2.0","id":"1","result":{"content":[]}}', 2);

        $client->callTool('mcp', 'list_tables', []);
        $client->listTools('mcp');

        $this->assertCount(2, $this->history);
        foreach ($this->history as $t) {
            $this->assertInternalCall($t['request'], 9);
            $this->assertSame('/api/v2/mcp/rpc', $t['request']->getUri()->getPath());
        }
    }

    public function testCallsToAnotherHostCarryOnlyTheTrace(): void
    {
        config(['ai-chat.internal_api_url' => 'http://other.example/api/v2']);
        $client = new DataToolClient('tok', 'key', 9);
        $this->mockHttp($client, '{"resource":[]}', 1);

        $client->getTables('db');

        $req = $this->history[0]['request'];
        $this->assertSame('', $req->getHeaderLine(InternalHop::HEADER));
        $this->assertNotSame('', $req->getHeaderLine(TraceId::HEADER));
        $this->assertSame(LineFormat::HOP_UNTRUSTED_BASE, StatContext::snapshot()['flags'] & LineFormat::HOP_UNTRUSTED_BASE);
    }
}
