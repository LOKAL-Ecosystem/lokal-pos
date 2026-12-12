<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Identity\Models\Branch;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Numbers without gaps or repeats, per branch and day: JKT01-261211-0042. */
class DocumentNumber
{
    public const ORDER = 'order';

    public const RECEIPT = 'receipt';

    public const PURCHASE = 'purchase';

    public const GOODS_RECEIPT = 'goods_receipt';

    /** Call inside the transaction that uses the number: it holds the lock. */
    public function next(Branch $branch, string $type, CarbonInterface $date): string
    {
        $key = ['branch_id' => $branch->id, 'type' => $type, 'business_date' => $date->toDateString()];
        $sequences = fn () => DB::table('document_sequences')->where($key);

        // Inserting over an existing row would take a shared lock first and deadlock.
        if (! $sequences()->exists()) {
            DB::table('document_sequences')->insertOrIgnore($key);
        }

        $number = (int) $sequences()->lockForUpdate()->value('last_number') + 1;
        $sequences()->update(['last_number' => $number]);

        return sprintf('%s-%s-%04d', $branch->code, $date->format('ymd'), $number);
    }
}
