<?php

namespace App\Http\Controllers;

use App\SentRecipients;
use App\StalwartClient;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use SensitiveParameter;

readonly class MetricsController
{
    public function __construct(
        public SentRecipients $sentRecipients,
        public StalwartClient $stalwart,
        #[Config('stalwart.metrics_token')]
        #[SensitiveParameter]
        public ?string $token,
    ) {}

    public function __invoke(Request $request): Response
    {
        $this->ensureAuthorized($request);

        $lines = [
            '# HELP stalwart_sent_recipients_total Recipients of authenticated messages queued, by sender address.',
            '# TYPE stalwart_sent_recipients_total counter',
        ];
        foreach ($this->sentRecipients->all() as $address => $total) {
            $lines[] = $this->sample('stalwart_sent_recipients_total', 'address', $address, $total);
        }

        $lines[] = '# HELP stalwart_storage_bytes Disk space used by each account.';
        $lines[] = '# TYPE stalwart_storage_bytes gauge';
        foreach ($this->stalwart->storagePerAccount() as $account => $bytes) {
            $lines[] = $this->sample('stalwart_storage_bytes', 'account', $account, $bytes);
        }

        return response(implode("\n", $lines)."\n")
            ->header('Content-Type', 'text/plain; version=0.0.4');
    }

    private function ensureAuthorized(Request $request): void
    {
        if ($this->token === null) {
            return;
        }

        $token = (string) $request->bearerToken();

        abort_unless(hash_equals($this->token, $token), 401);
    }

    private function sample(string $metric, string $addressLabel, string $address, int $value): string
    {
        $domain = $this->escape(Str::afterLast($address, '@'));
        $address = $this->escape($address);

        return "{$metric}{domain=\"{$domain}\",{$addressLabel}=\"{$address}\"} {$value}";
    }

    private function escape(string $labelValue): string
    {
        return str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], $labelValue);
    }
}
