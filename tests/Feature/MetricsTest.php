<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MetricsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<array<string,mixed>>
     */
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake(['stalwart.test/jmap/' => fn (Request $request) => $this->answer($request)]);
    }

    #[Test]
    public function it_needs_the_metrics_token(): void
    {
        $this->getJson(route('metrics'))->assertUnauthorized();

        $this->withToken('wrong')
            ->getJson(route('metrics'))
            ->assertUnauthorized();
    }

    #[Test]
    public function it_is_open_when_no_metrics_token_is_set(): void
    {
        config(['stalwart.metrics_token' => null]);

        $this->get(route('metrics'))->assertOk();
    }

    #[Test]
    public function it_exports_sent_recipients_and_storage_per_address(): void
    {
        DB::table('sent_recipients')->insert([
            'address' => 'alice@example.com',
            'total' => 7,
            'created_at' => '2026-12-06 10:00:00',
        ]);
        $this->accounts = [
            ['id' => 'a1', 'emailAddress' => 'Alice@example.com', 'usedDiskQuota' => 1000],
            ['id' => 'a2', 'emailAddress' => 'bob@example.com', 'usedDiskQuota' => 0],
        ];

        $response = $this->withToken('test-metrics-token')
            ->get(route('metrics'))
            ->assertOk();

        $response->assertHeader('Content-Type', 'application/openmetrics-text; version=1.0.0; charset=utf-8');
        $metrics = $response->getContent();
        $this->assertStringContainsString('stalwart_sent_recipients_total{domain="example.com",address="alice@example.com"} 7', $metrics);
        $this->assertStringContainsString('stalwart_sent_recipients_created{domain="example.com",address="alice@example.com"} 1796551200', $metrics);
        $this->assertStringEndsWith("# EOF\n", $metrics);
        $this->assertStringContainsString('stalwart_storage_bytes{domain="example.com",account="alice@example.com"} 1000', $metrics);
        $this->assertStringContainsString('stalwart_storage_bytes{domain="example.com",account="bob@example.com"} 0', $metrics);
    }

    #[Test]
    public function it_pages_through_all_accounts(): void
    {
        for ($i = 0; $i < 600; $i++) {
            $this->accounts[] = ['id' => "a{$i}", 'emailAddress' => "user{$i}@example.com", 'usedDiskQuota' => 1];
        }

        $response = $this->withToken('test-metrics-token')
            ->get(route('metrics'))
            ->assertOk();

        $this->assertStringContainsString('account="user599@example.com"} 1', $response->getContent());
        Http::assertSentCount(2);
    }

    /**
     * Answers a JMAP account query + get pair from $this->accounts.
     */
    private function answer(Request $request): mixed
    {
        $this->assertSame('Bearer test-api-key', $request->header('Authorization')[0]);

        [$query, $get] = $request['methodCalls'];
        $position = $query[1]['position'];
        $limit = $query[1]['limit'];
        $page = array_slice($this->accounts, $position, $limit);

        return Http::response([
            'methodResponses' => [
                ['x:Account/query', ['ids' => array_column($page, 'id'), 'total' => count($this->accounts)], $query[2]],
                ['x:Account/get', ['list' => $page], $get[2]],
            ],
        ]);
    }
}
