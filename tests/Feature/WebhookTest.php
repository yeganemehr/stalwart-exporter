<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_counts_the_recipients_of_queued_messages_by_sender_address(): void
    {
        $this->postEvents([
            $this->queued('1', 'alice@Example.com', ['bob@gmail.com', 'carol@yahoo.com']),
            $this->queued('2', 'alice@example.com', ['erin@gmail.com']),
            $this->queued('3', 'frank@other.net', ['grace@gmail.com']),
            ['id' => '4', 'createdAt' => '2026-12-06T10:00:00Z', 'type' => 'delivery.delivered', 'data' => []],
        ])->assertNoContent();

        $this->assertDatabaseHas('sent_recipients', ['address' => 'alice@example.com', 'total' => 3]);
        $this->assertDatabaseHas('sent_recipients', ['address' => 'frank@other.net', 'total' => 1]);
        $this->assertDatabaseCount('sent_recipients', 2);
    }

    #[Test]
    public function it_keeps_the_time_a_sender_was_first_seen(): void
    {
        $this->travelTo('2026-12-06 10:00:00');
        $this->postEvents([$this->queued('1', 'alice@example.com', ['bob@gmail.com'])])->assertNoContent();

        $this->travelTo('2026-12-06 11:00:00');
        $this->postEvents([$this->queued('2', 'alice@example.com', ['bob@gmail.com'])])->assertNoContent();

        $this->assertDatabaseHas('sent_recipients', [
            'address' => 'alice@example.com',
            'total' => 2,
            'created_at' => '2026-12-06 10:00:00',
        ]);
    }

    #[Test]
    public function a_retried_batch_is_counted_once(): void
    {
        $events = [$this->queued('1', 'alice@example.com', ['bob@gmail.com'])];

        $this->postEvents($events)->assertNoContent();
        $this->postEvents($events)->assertNoContent();
        $this->postEvents([$this->queued('2', 'alice@example.com', ['bob@gmail.com'])])->assertNoContent();

        $this->assertDatabaseHas('sent_recipients', ['address' => 'alice@example.com', 'total' => 2]);
    }

    #[Test]
    public function it_rejects_a_bad_signature(): void
    {
        $this->postEvents([$this->queued('1', 'alice@example.com', ['bob@gmail.com'])], 'wrong-secret')
            ->assertUnauthorized();

        $this->assertDatabaseEmpty('sent_recipients');
    }

    /**
     * @param  list<array<string,mixed>>  $events
     */
    private function postEvents(array $events, string $secret = 'test-webhook-secret'): TestResponse
    {
        $body = json_encode(['events' => $events]);
        $signature = base64_encode(hash_hmac('sha256', $body, $secret, true));

        return $this->call('POST', route('webhook'), server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => $signature,
        ], content: $body);
    }

    /**
     * @param  list<string>  $to
     * @return array<string,mixed>
     */
    private function queued(string $id, string $from, array $to): array
    {
        return [
            'id' => $id,
            'createdAt' => '2026-12-06T10:00:00Z',
            'type' => 'queue.authenticated-message-queued',
            'data' => [
                'queueId' => 'q'.$id,
                'from' => $from,
                'to' => $to,
                'size' => 1024,
            ],
        ];
    }
}
