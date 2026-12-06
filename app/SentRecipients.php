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
        $now = now();

        foreach ($counts as $address => $count) {
            DB::table('sent_recipients')->upsert(
                ['address' => $address, 'total' => $count, 'created_at' => $now],
                ['address'],
                ['total' => DB::raw('total + excluded.total')],
            );
        }
    }

    /**
     * @return list<object{address: string, total: int, created_at: string}>
     */
    public function all(): array
    {
        return DB::table('sent_recipients')
            ->get()
            ->all();
    }
}
