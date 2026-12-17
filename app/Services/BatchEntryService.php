<?php

namespace App\Services;

use App\Label;
use App\PackingStockLedger;
use App\ProductInventory;
use App\ProductStockLedger;
use App\Services\PackingStockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Removing a batch that was received by mistake.
 *
 * Add Incoming Material is a stock movement, not a note: it credits the
 * product's incoming stock and writes a ledger line against the batch. So a
 * batch cannot simply be deleted — everything receiving it did has to be
 * taken back, and only while nothing has happened to it since.
 *
 * "Nothing has happened to it" is deliberately strict. A batch is kept the
 * moment anything points at it or anything has come out of it, because a
 * reference is what lets a sample, a D.O. or a trial be traced back to the
 * drum it came from; deleting the batch under them would leave those
 * documents naming a batch that no longer exists, and
 * App\Services\ProductBatchService could no longer resolve them.
 *
 * Undoing a dispatch puts the qty back, so remaining_stock alone would say
 * "untouched" for a batch that is still named on a cancelled document's
 * history. That is why every table carrying a batch_ref is checked as well.
 *
 * Grep the daily log for "[batch-entry]".
 */
class BatchEntryService
{
    /** Everything this service writes to the log is tagged with this. */
    const LOG_TAG = '[batch-entry]';

    /**
     * Every table that can name a batch, and what to say when one does.
     *
     * Listed here rather than guessed at, so adding a new consumer of
     * batch_ref is one line and the delete guard tightens with it.
     */
    private function references()
    {
        return [
            'sale_invoice_items'       => 'it is on a dispatch order',
            'sampling_dispatches'      => 'it has gone out on a sample dispatch',
            'sample_submissions'       => 'it is on a sample submission',
            'sample_stock_adjustments' => 'it is on a stock adjustment',
            'stock_transfer_items'     => 'it is on a stock transfer',
            'user_dvr_products'        => 'it was used in a trial',
        ];
    }

    /**
     * Why this batch cannot be deleted, or null when it can.
     *
     * The message is written to be shown to the person hovering the disabled
     * button, so it says what is holding the batch rather than naming a table.
     *
     * @param  ProductInventory $batch
     * @return string|null
     */
    public function blockedReason(ProductInventory $batch)
    {
        $ref = 'inventory:' . $batch->id;

        foreach ($this->references() as $table => $reason) {
            if (!\Schema::hasTable($table) || !\Schema::hasColumn($table, 'batch_ref')) {
                continue;
            }

            if (DB::table($table)->where('batch_ref', $ref)->exists()) {
                return 'This batch cannot be deleted — ' . $reason . '.';
            }
        }

        // A catch-all for anything that took stock out without recording a
        // reference, including the older screens.
        $received = round((float) $batch->stock, 3);
        $left     = round((float) $batch->remaining_stock, 3);

        if ($left < $received) {
            return 'This batch cannot be deleted — '
                . ProductInventory::qty($received - $left) . ' Kg has already gone out of it.';
        }

        // Production has planned against it.
        if (\Schema::hasTable('batch_sheet_requirements')
            && DB::table('batch_sheet_requirements')->where('product_inventory_id', $batch->id)->exists()) {
            return 'This batch cannot be deleted — a production batch sheet is using it.';
        }

        return null;
    }

    /** Convenience for a listing: true when the delete button may be live. */
    public function canDelete(ProductInventory $batch)
    {
        return $this->blockedReason($batch) === null;
    }

    /**
     * The same answer for a whole page of batches, in a handful of queries.
     *
     * blockedReason() asks one question per table per batch, which is fine
     * for one row and roughly two hundred queries for a listing. This asks
     * each table once for the whole page instead.
     *
     * @param  iterable $batches
     * @return array [batch id => reason|null]
     */
    public function blockedReasons($batches)
    {
        $out  = [];
        $refs = [];

        foreach ($batches as $batch) {
            $out[$batch->id]               = null;
            $refs['inventory:' . $batch->id] = $batch->id;
        }

        if (!$refs) {
            return $out;
        }

        $ids = array_values($refs);

        foreach ($this->references() as $table => $reason) {
            if (!\Schema::hasTable($table) || !\Schema::hasColumn($table, 'batch_ref')) {
                continue;
            }

            $used = DB::table($table)->whereIn('batch_ref', array_keys($refs))
                ->distinct()->pluck('batch_ref');

            foreach ($used as $ref) {
                $id = isset($refs[$ref]) ? $refs[$ref] : null;

                // First reason wins, so the most specific one is kept.
                if ($id && $out[$id] === null) {
                    $out[$id] = 'This batch cannot be deleted — ' . $reason . '.';
                }
            }
        }

        if (\Schema::hasTable('batch_sheet_requirements')) {
            foreach (DB::table('batch_sheet_requirements')->whereIn('product_inventory_id', $ids)
                        ->distinct()->pluck('product_inventory_id') as $id) {
                if (isset($out[$id]) && $out[$id] === null) {
                    $out[$id] = 'This batch cannot be deleted — a production batch sheet is using it.';
                }
            }
        }

        // Anything that took stock out without recording a reference.
        foreach ($batches as $batch) {
            if ($out[$batch->id] !== null) {
                continue;
            }

            $received = round((float) $batch->stock, 3);
            $left     = round((float) $batch->remaining_stock, 3);

            if ($left < $received) {
                $out[$batch->id] = 'This batch cannot be deleted — '
                    . ProductInventory::qty($received - $left) . ' Kg has already gone out of it.';
            }
        }

        return $out;
    }

    /**
     * Takes the batch back out: the stock it credited, its ledger line, its
     * own child rows, and then the batch itself.
     *
     * @param  ProductInventory $batch
     * @return string|null null on success, or the reason it was refused
     */
    public function delete(ProductInventory $batch)
    {
        return DB::transaction(function () use ($batch) {

            // Re-read under a lock: the check the screen drew its button from
            // is however many minutes old, and a dispatch may have taken
            // stock out of this batch since.
            $locked = ProductInventory::where('id', $batch->id)->lockForUpdate()->first();

            if (!$locked) {
                return 'That batch has already been deleted.';
            }

            $reason = $this->blockedReason($locked);

            if ($reason !== null) {
                Log::warning(self::LOG_TAG . ' delete refused: ' . $reason, [
                    'product_inventory_id' => $locked->id,
                    'batch_no'             => $locked->supplier_batch_no,
                ]);

                return $reason;
            }

            $this->reverseLedger($locked);

            // The legacy balance this screen has always kept, mirrored from
            // ProductInventory::createOSPInventory().
            if ($locked->product_id && (float) $locked->stock != 0) {
                DB::table('products')->where('id', $locked->product_id)
                    ->decrement('current_stock', (float) $locked->stock);
            }

            // The packs this entry took out of stores go back.
            $this->returnPacking($locked);

            // Labels have no ledger of their own, so the column is the
            // whole record and bumping it is the whole return.
            if ($locked->label_id && $locked->labels_consumed > 0) {
                Label::where('id', $locked->label_id)->increment('stock', $locked->labels_consumed);
            }

            foreach (['product_inventory_checklists', 'product_inventory_media', 'product_inventory_histories'] as $child) {
                if (\Schema::hasTable($child)) {
                    DB::table($child)->where('product_inventory_id', $locked->id)->delete();
                }
            }

            Log::info(self::LOG_TAG . ' deleted batch ' . $locked->supplier_batch_no
                . ', ' . ProductInventory::qty($locked->stock) . ' Kg taken back out of stock', [
                    'product_inventory_id' => $locked->id,
                    'product_id'           => $locked->product_id,
                    'qty'                  => (float) $locked->stock,
                    'by'                   => \Auth::check() ? \Auth::user()->id : null,
                ]);

            $locked->delete();

            return null;
        });
    }

    /**
     * Reverses the credit receiving this batch wrote.
     *
     * The original line is looked up rather than a fresh debit written, so
     * the ledger reads as a movement and its reversal. A batch received
     * before the ledger existed simply has none.
     */
    private function reverseLedger(ProductInventory $batch)
    {
        $credit = ProductStockLedger::where('reference_type', ProductInventory::class)
            ->where('reference_id', $batch->id)
            ->where('entry_type', ProductStockLedger::ENTRY_CREDIT)
            ->orderBy('id', 'DESC')
            ->first();

        if (!$credit) {
            return;
        }

        $already = ProductStockLedger::where('reference_type', ProductInventory::class)
            ->where('reference_id', $batch->id)
            ->where('entry_type', ProductStockLedger::ENTRY_DEBIT)
            ->exists();

        if ($already) {
            return;
        }

        ProductStockService::reverse($credit, [
            'reference_type' => ProductInventory::class,
            'reference_id'   => $batch->id,
            'reason'         => 'Entry deleted',
            'allow_negative' => true,
        ]);
    }

    /**
     * Puts the packs this entry consumed back into packing stock.
     *
     * Receiving the batch debited the packing type through
     * App\Services\PackingStockService, which writes a ledger line and
     * moves packing_types.stock together. Deleting it has to go back the
     * same way.
     *
     * Bumping the column on its own would land the right number in stores
     * and leave the ledger a line short, so Packing Stock Adjustment would
     * show a history ending at a balance the column no longer agrees with
     * — and its sheet would report itself off by exactly these packs. The
     * figure and the story it is told by have to move together.
     *
     * The original debit is reversed rather than a fresh credit written,
     * so the history reads as a movement and its reversal. An entry made
     * before the packing ledger existed has no line to reverse; its packs
     * still go back, as a credit of their own.
     */
    private function returnPacking(ProductInventory $batch)
    {
        /*
         | Nothing came out of stores for this entry, so nothing goes back.
         |
         | Checked before the columns rather than after: an entry made
         | against the supplier's own packing can still carry a type and a
         | pack count for the record, and crediting stores for packing it
         | never gave out would invent stock.
         */
        if (!$batch->packing_consumption) {
            return;
        }

        if (!$batch->packing_type_id || $batch->packs_consumed <= 0) {
            return;
        }

        $debit = PackingStockLedger::where('packing_type_id', $batch->packing_type_id)
            ->where('source', PackingStockService::SOURCE_FINISHED_PRODUCT)
            ->where('reference_id', $batch->id)
            ->where('entry_type', PackingStockLedger::ENTRY_DEBIT)
            ->orderBy('id', 'DESC')
            ->first();

        if ($debit) {
            // Already given back — a delete that got as far as this and
            // was retried must not hand the packs over twice.
            $already = PackingStockLedger::where('packing_type_id', $batch->packing_type_id)
                ->where('reference_id', $batch->id)
                ->where('entry_type', PackingStockLedger::ENTRY_CREDIT)
                ->exists();

            if ($already) {
                return;
            }

            // reverse() copies the original line's label, which on the
            // way back would read "Used on a finished product entry"
            // against packs coming in. Said properly here so the stored
            // row is right, not only what the screens make of it.
            PackingStockService::reverse($debit, [
                'source_label' => 'Finished Product Entry Deleted',
                'reason'       => 'Finished product entry deleted',
            ]);

            return;
        }

        PackingStockService::credit($batch->packing_type_id, $batch->packs_consumed, [
            'source'       => PackingStockService::SOURCE_FINISHED_PRODUCT,
            'reference_id' => $batch->id,
            'reference_no' => $batch->supplier_batch_no,
            'reason'       => 'Finished product entry deleted',
            'notes'        => 'Entry predates the packing ledger',
        ]);
    }
}
