<?php

namespace App\Http\Controllers;

use App\SentRecipients;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

readonly class WebhookController
{
    private const MESSAGE_QUEUED = 'queue.authenticated-message-queued';

    public function __construct(
        public SentRecipients $sentRecipients,
        #[Config('stalwart.webhook_secret')]
        #[SensitiveParameter]
        public string $secret,
    ) {}

    public function __invoke(Request $request): Response
    {
        $this->ensureValidSignature($request);

        DB::transaction(function () use ($request) {
            $counts = [];

            foreach ($request->json('events', []) as $event) {
                if ($event['type'] !== self::MESSAGE_QUEUED) {
                    continue;
                }

                if (! $this->isFirstDelivery($event['id'])) {
                    continue;
                }

                $address = strtolower($event['data']['from']);
                $counts[$address] = ($counts[$address] ?? 0) + count($event['data']['to']);
            }

            $this->sentRecipients->add($counts);
        });

        return response()->noContent();
    }

    private function ensureValidSignature(Request $request): void
    {
        $hash = hash_hmac('sha256', $request->getContent(), $this->secret, true);
        $expected = base64_encode($hash);
        $signature = (string) $request->header('X-Signature');

        abort_unless(hash_equals($expected, $signature), 401);
    }

    private function isFirstDelivery(string $eventId): bool
    {
        return Cache::add("events.{$eventId}", true, now()->addDay());
    }
}
