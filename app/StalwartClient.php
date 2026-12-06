<?php

namespace App;

use App\Exceptions\StalwartRequestException;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

readonly class StalwartClient
{
    private const PAGE_SIZE = 500;

    public function __construct(
        #[Config('stalwart.url')]
        public string $url,
        #[Config('stalwart.api_key')]
        #[SensitiveParameter]
        public string $apiKey,
    ) {}

    /**
     * @return array<string,int> bytes used by each account, keyed by its email address
     */
    public function storagePerAccount(): array
    {
        $storage = [];

        foreach ($this->fetchAll('Account', ['emailAddress', 'usedDiskQuota']) as $account) {
            $address = strtolower($account['emailAddress']);
            $storage[$address] = $account['usedDiskQuota'];
        }

        return $storage;
    }

    /**
     * @param  list<string>  $properties
     * @return list<array<string,mixed>>
     */
    private function fetchAll(string $type, array $properties): array
    {
        $objects = [];
        $position = 0;

        do {
            $responses = $this->call([
                ["x:{$type}/query", [
                    'position' => $position,
                    'limit' => self::PAGE_SIZE,
                    'calculateTotal' => true,
                ], 'query'],
                ["x:{$type}/get", [
                    '#ids' => [
                        'resultOf' => 'query',
                        'name' => "x:{$type}/query",
                        'path' => '/ids',
                    ],
                    'properties' => $properties,
                ], 'get'],
            ]);

            array_push($objects, ...$responses['get']['list']);
            $position += self::PAGE_SIZE;
        } while ($position < $responses['query']['total']);

        return $objects;
    }

    /**
     * @param  list<array{string, array<string,mixed>, string}>  $methodCalls
     * @return array<string,array<string,mixed>> method responses keyed by call id
     *
     * @throws StalwartRequestException
     */
    private function call(array $methodCalls): array
    {
        $response = Http::baseUrl($this->url)
            ->withToken($this->apiKey)
            ->acceptJson()
            ->timeout(30)
            ->post('/jmap/', [
                'using' => ['urn:ietf:params:jmap:core', 'urn:stalwart:jmap'],
                'methodCalls' => $methodCalls,
            ])
            ->throw();

        $responses = [];

        foreach ($response->json('methodResponses') as [$name, $arguments, $callId]) {
            if ($name === 'error') {
                throw new StalwartRequestException("Stalwart call '{$callId}' failed: {$arguments['type']}");
            }

            $responses[$callId] = $arguments;
        }

        return $responses;
    }
}
