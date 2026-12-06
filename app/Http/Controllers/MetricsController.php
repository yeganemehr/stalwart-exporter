<?php

namespace App\Http\Controllers;

use App\SentRecipients;
use App\StalwartClient;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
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
            '# TYPE stalwart_sent_recipients counter',
            '# HELP stalwart_sent_recipients Recipients of authenticated messages queued, by sender address.',
        ];
        foreach ($this->sentRecipients->all() as $sender) {
            $labels = $this->labels('address', $sender->address);
            $createdAt = Carbon::parse($sender->created_at)->getTimestamp();
            $lines[] = 'stalwart_sent_recipients_total'.$labels.' '.$sender->total;
            $lines[] = 'stalwart_sent_recipients_created'.$labels.' '.$createdAt;
        }

        $lines[] = '# TYPE stalwart_storage_bytes gauge';
        $lines[] = '# HELP stalwart_storage_bytes Disk space used by each account.';
        foreach ($this->stalwart->storagePerAccount() as $account => $bytes) {
            $labels = $this->labels('account', $account);
            $lines[] = 'stalwart_storage_bytes'.$labels.' '.$bytes;
        }

        $lines[] = '# EOF';

        return response(implode("\n", $lines)."\n")
            ->header('Content-Type', 'application/openmetrics-text; version=1.0.0; charset=utf-8');
    }

    private function ensureAuthorized(Request $request): void
    {
        if ($this->token === null) {
            return;
        }

        $token = (string) $request->bearerToken();

        abort_unless(hash_equals($this->token, $token), 401);
    }

    private function labels(string $addressLabel, string $address): string
    {
        $domain = $this->escape(Str::afterLast($address, '@'));
        $address = $this->escape($address);

        return "{domain=\"{$domain}\",{$addressLabel}=\"{$address}\"}";
    }

    private function escape(string $labelValue): string
    {
        return str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], $labelValue);
    }
}
