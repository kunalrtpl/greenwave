<?php

namespace App\Services;

use App\ProductInventory;
use App\ProductStock;
use App\ProductStockLedger;
use App\Support\ProductBatch;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Stores writing a batch down — a drum leaked, a lot expired, a count was wrong.
 *
 * This is the stores side of an adjustment and only ever takes stock *out*:
 * putting stock in is what Add Incoming Material is for, and letting one
 * screen do both is how a stock figure quietly becomes whatever somebody
 * typed. A qty is taken off one named batch, so the write-down is as
 * traceable as a sample handed to a customer.
 *
 * Deliberately NOT App\Services\SampleStockAdjustmentService, and deliberately
 * not the sample_stock_adjustments table. That one is the employee's own
 * write-off: its rows are keyed by user_id and
 * App\Services\EmployeeBatchStockService subtracts them from what that
 * employee is holding. A stores adjustment written there would reduce some
 * employee's holding as a side effect of stores correcting a drum.
 *
 * The log is product_stock_ledgers, which already records every movement of
 * a product with its batch, its reason, and who did it — so an adjustment is
 * one more line in the same book the receipt and the dispatches are in, and
 * the batch's whole history reads in one place.
 *
 * Batches are addressed by reference and taken from through
 * App\Support\ProductBatch, never from product_inventories directly. RFD
 * material is the only source today, but production job cards will make
 * batches too and those will land in the same ledger. When they do, they
 * arrive here by adding one class to
 * App\Services\ProductBatchService::sources() — this service, its history
 * and the screen above it do not change.
 *
 * Grep the daily log for "[batch-adjust]".
 */
class BatchAdjustmentService
{
    /** Everything this service writes to the log is tagged with this. */
    const LOG_TAG = '[batch-adjust]';

    /** What stores may give as a reason, in the order they are offered. */
    public static function reasons()
    {
        return [
            'Damaged'          => 'Damaged',
            'Leaked'           => 'Leaked / spilled',
            'Expired'          => 'Expired',
            'Quality Rejected' => 'Rejected on quality',
            'Count Correction' => 'Physical count correction',
            'Other'            => 'Other',
        ];
    }

    /**
     * Takes a qty off a batch, whichever book the batch lives in.
     *
     * @param  string $ref  the batch reference, e.g. "inventory:45"
     * @param  array  $data qty, reason, remarks, adjustment_date
     * @return ProductStockLedger the line that recorded it
     * @throws ValidationException
     */
    public function reduce($ref, array $data)
    {
        return DB::transaction(function () use ($ref, $data) {

            // Locked, and re-read: the figure the screen drew is however many
            // minutes old and a dispatch may have taken stock out since.
            $batch = array_get(app(ProductBatchService::class)->lock([$ref]), $ref);

            if (!$batch) {
                $this->refuse('batch', 'That batch no longer exists.', $data);
            }

            $qty = $this->qty(array_get($data, 'qty'), $batch, $data);

            $reason  = trim((string) array_get($data, 'reason'));
            $remarks = trim((string) array_get($data, 'remarks'));

            if ($reason === '' || !array_key_exists($reason, self::reasons())) {
                $this->refuse('reason', 'Choose why this stock is being written off.', $data);
            }

            if ($reason === 'Other' && $remarks === '') {
                $this->refuse('remarks', 'Say what the reason is.', $data);
            }

            // Through the source, so a production batch comes off its own
            // book the day production job cards exist.
            $batch->consume($qty);

            // The ledger is the record. Written against the source's own row,
            // so the batch's history can be read back off reference_id.
            $line = ProductStockService::debit($batch->productId, $qty, [
                'bucket'         => ProductStock::BUCKET_INCOMING,
                'source'         => ProductStockService::SOURCE_ADJUSTMENT,
                'reference'      => $batch->model,
                'batch_no'       => $batch->batchNo,
                'reason'         => $reason,
                'notes'          => $remarks,
                'allow_negative' => true,
            ]);

            // The legacy balance this module has always kept alongside.
            if ($batch->productId) {
                DB::table('products')->where('id', $batch->productId)->decrement('current_stock', $qty);
            }

            Log::info(self::LOG_TAG . ' ' . ProductInventory::qty($qty) . ' Kg written off batch '
                . $batch->batchNo . ' — ' . $reason, [
                    'batch_ref'  => $batch->ref(),
                    'product_id' => $batch->productId,
                    'qty'        => $qty,
                    'left'       => $batch->remainingQty,
                    'remarks'    => $remarks,
                    'by'         => \Auth::check() ? \Auth::user()->id : null,
                ]);

            return $line;
        });
    }

    /**
     * Everything that has happened to one batch, oldest first.
     *
     * Assembled from the documents themselves rather than from the ledger,
     * because the ledger carries a batch *number* and numbers may repeat
     * across products — the documents carry the batch reference, which is
     * unique. The running balance it ends on is the batch's remaining_stock.
     *
     * @return array [['on' => date, 'what' => ..., 'who' => ..., 'in' => f, 'out' => f, 'note' => ...], ...]
     */
    public function history(ProductBatch $batch)
    {
        $ref  = $batch->ref();
        $rows = [$this->openingLine($batch)];

        // Out on a sample challan.
        if (\Schema::hasTable('sampling_dispatches')) {
            $dispatches = DB::table('sampling_dispatches as d')
                ->leftJoin('users as u', 'u.id', '=', 'd.dispatch_user_id')
                ->leftJoin('dealers as de', 'de.id', '=', 'd.dispatch_dealer_id')
                ->leftJoin('customers as c', 'c.id', '=', 'd.dispatch_customer_id')
                ->where('d.batch_ref', $ref)
                ->select(
                    'd.id', 'd.dispatch_qty', 'd.dispatch_date', 'd.created_at', 'd.dispatch_ref_no',
                    'd.is_received',
                    'u.name as to_user', 'de.business_name as to_dealer', 'c.name as to_customer'
                )
                ->get();

            foreach ($dispatches as $d) {
                $to = $d->to_user ?: ($d->to_dealer ?: $d->to_customer);

                $rows[] = [
                    'on'   => $d->dispatch_date ?: substr((string) $d->created_at, 0, 10),
                    'at'   => (string) $d->created_at,
                    'what' => 'Sample dispatched' . ($to ? ' to ' . $to : ''),
                    'kind' => 'out',
                    'who'  => null,
                    'in'   => 0,
                    'out'  => (float) $d->dispatch_qty,
                    'note' => trim(($d->dispatch_ref_no ? 'Challan ' . $d->dispatch_ref_no : '')
                                . ($d->is_received ? ' · received' : ' · in transit')),
                ];
            }
        }

        // Blocked against a dispatch order.
        if (\Schema::hasTable('sale_invoice_items')) {
            $lines = DB::table('sale_invoice_items as i')
                ->leftJoin('sale_invoices as si', 'si.id', '=', 'i.sale_invoice_id')
                ->where('i.batch_ref', $ref)
                ->select('i.id', 'i.qty', 'i.created_at', 'si.do_ref_no', 'si.dealer_invoice_no')
                ->get();

            foreach ($lines as $l) {
                $doc = $l->dealer_invoice_no ?: ($l->do_ref_no ?: null);

                $rows[] = [
                    'on'   => substr((string) $l->created_at, 0, 10),
                    'at'   => (string) $l->created_at,
                    'what' => 'Blocked for a dispatch order',
                    'kind' => 'out',
                    'who'  => null,
                    'in'   => 0,
                    'out'  => (float) $l->qty,
                    'note' => $doc ? 'D.O. / Invoice ' . $doc : 'Not yet numbered',
                ];
            }
        }

        // Stores' own write-downs, and anything that reversed one.
        foreach (ProductStockLedger::where('reference_type', get_class($batch->model))
                    ->where('reference_id', $batch->model->getKey())
                    ->where('source', ProductStockService::SOURCE_ADJUSTMENT)
                    ->orderBy('id')->get() as $line) {

            $isOut = $line->entry_type === ProductStockLedger::ENTRY_DEBIT;

            $rows[] = [
                'on'   => substr((string) $line->created_at, 0, 10),
                'at'   => (string) $line->created_at,
                'what' => $isOut ? 'Written off by stores' : 'Write-off reversed',
                'kind' => $isOut ? 'adjust' : 'in',
                'who'  => $line->created_by_name,
                'in'   => $isOut ? 0 : (float) $line->qty,
                'out'  => $isOut ? (float) $line->qty : 0,
                'note' => $line->notes ?: $line->remarks,
            ];
        }

        usort($rows, function ($a, $b) {
            return strcmp($a['at'], $b['at']);
        });

        // A running balance, so the last line is what the batch holds today.
        $balance = 0;

        foreach ($rows as $i => $row) {
            $balance = round($balance + $row['in'] - $row['out'], 3);
            $rows[$i]['balance'] = $balance;
        }

        return $rows;
    }

    /* ─────────────────────────── Internals ─────────────────────────── */

    /**
     * The line the batch starts on — how it came into existence.
     *
     * RFD material knows exactly when it was received, how much, from whom
     * and with what remark, so that is used when the batch is one of those.
     * A source that does not expose those — production, when it arrives —
     * still gets an opening line, with the qty worked back from what is left
     * plus everything that has gone out, so the running balance below always
     * lands on the batch's real figure.
     */
    private function openingLine(ProductBatch $batch)
    {
        $model = $batch->model;

        if ($model instanceof ProductInventory) {
            return [
                'on'   => $model->incoming_date ?: substr((string) $model->created_at, 0, 10),
                'at'   => (string) $model->created_at,
                'what' => 'Received into stores',
                'kind' => 'in',
                'who'  => optional(User::find($model->added_by))->name,
                'in'   => (float) $model->stock,
                'out'  => 0,
                'note' => $model->remarks,
            ];
        }

        return [
            'on'   => $batch->receivedOn,
            'at'   => '',
            'what' => 'Batch opened (' . $batch->source->label() . ')',
            'kind' => 'in',
            'who'  => null,
            'in'   => round($batch->remainingQty + $this->totalOut($batch->ref()), 3),
            'out'  => 0,
            'note' => null,
        ];
    }

    /** Everything that has left a batch, for sources that do not say what they opened with. */
    private function totalOut($ref)
    {
        $out = 0;

        foreach (['sampling_dispatches' => 'dispatch_qty', 'sale_invoice_items' => 'qty'] as $table => $column) {
            if (\Schema::hasTable($table)) {
                $out += (float) DB::table($table)->where('batch_ref', $ref)->sum($column);
            }
        }

        return $out;
    }

    /**
     * The qty, checked against what the batch still holds.
     *
     * Only ever positive: this screen writes stock down, and a negative here
     * would be a way to create stock without a receipt behind it.
     */
    private function qty($value, ProductBatch $batch, array $data)
    {
        if (!is_numeric($value)) {
            $this->refuse('qty', 'Enter the qty to write off.', $data);
        }

        $qty  = round((float) $value, 3);
        $left = round((float) $batch->remainingQty, 3);

        if ($qty <= 0) {
            $this->refuse('qty', 'The qty has to be more than zero. This screen only takes stock out.', $data);
        }

        if ($qty > $left + 0.0001) {
            $this->refuse('qty', 'Batch ' . $batch->batchNo . ' has only '
                . ProductInventory::qty($left) . ' Kg left.', $data);
        }

        return $qty;
    }

    /**
     * Refuses the whole thing, logged first: the transaction is rolled back,
     * so the log is the only record that it was tried.
     */
    private function refuse($key, $message, array $context = [])
    {
        Log::warning(self::LOG_TAG . ' refused, nothing moved: ' . $message, $context);

        throw ValidationException::withMessages([$key => $message]);
    }
}
