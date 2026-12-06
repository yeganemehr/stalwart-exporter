<?php

namespace App;

use Illuminate\Support\Facades\DB;

readonly class SentRecipients
{
    /**
     * @param  array<string,int>  $counts  recipients to add, keyed by sender address
     */
    public function add(array $counts): void
    {
        foreach ($counts as $address => $count) {
            DB::table('sent_recipients')->upsert(
                ['address' => $address, 'total' => $count],
                ['address'],
                ['total' => DB::raw('total + excluded.total')],
            );
        }
    }

    /**
     * @return array<string,int> total recipients, keyed by sender address
     */
    public function all(): array
    {
        return DB::table('sent_recipients')
            ->pluck('total', 'address')
            ->all();
    }
}
