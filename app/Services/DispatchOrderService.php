<?php

namespace App\Services;

use App\Product;
use App\ProductInventory;
use App\ProductStock;
use App\ProductStockLedger;
use App\PurchaseOrder;
use App\PurchaseOrderItem;
use App\SaleInvoice;
use App\SaleInvoiceItem;
use App\Support\ProductBatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Material an order line takes out of stores, and giving it back.
 *
 * PO Dispatch Planning does not ship anything. It blocks material against a
 * D.O. so nobody else can plan the same drums, and the D.O. then travels
 * through Finalize D.O., D.O. Ready and Bill Ready before it physically goes.
 * Until it is billed the admin may change their mind, so every effect of
 * issuing a line has to be exactly undoable.
 *
 * That is the whole reason this class exists: issue() and undo() are written
 * beside each other so what one does the other gives back, and no screen has
 * to remember the list. Four things move together:
 *
 *   the batch       product_inventories.remaining_stock, by reference
 *   the ledger      a debit in product_stock_ledgers, reversed on undo
 *   the old balance products.current_stock, as the screen always did
 *   the order       purchase_order_items.dispatched_qty, and the PO's status
 *
 * The batch is the part that is new. A line used to carry a batch number the
 * desk typed, which names nothing stock can be given back to; it now carries
 * a reference as well ("inventory:45"), so undo puts the qty back into the
 * very batch it came out of. Lines saved before this have no reference and
 * are undone without touching any batch — the qty goes back to the product
 * and the log says no batch could be credited.
 *
 * Everything runs inside one transaction with the batch row locked, so two
 * desks planning the same batch at the same moment cannot both be told there
 * is enough. Grep the daily log for "[do-stock]".
 */
class DispatchOrderService
{
    /** Everything this service writes to the log is tagged with this. */
    const LOG_TAG = '[do-stock]';

    /** The route a batch has to be marked for to go out on an order. */
    const ROUTE = 'dispatch_order';

    /**
     * Blocks material against a PO line and opens its D.O.
     *
     * One call may draw on several batches at once — 20 Kg out of 1000 and
     * 30 Kg out of 1001 — because that is how stores actually fill an order
     * when no single batch covers it. Each batch becomes its own line on one
     * D.O., so every kilo stays attributable to the drum it came out of and
     * each can be undone on its own later.
     *
     * The whole thing is one transaction: if any batch cannot cover its share
     * the request is refused and nothing at all is saved, so the desk never
     * ends up with half an issue it has to unpick by hand.
     *
     * @param  array $data order_item_id, plus either lines[] of
     *                     {batch_ref, qty} or a single batch_ref/issue_stock
     * @return SaleInvoiceItem[]
     * @throws ValidationException
     */
    public function issue(array $data)
    {
        return DB::transaction(function () use ($data) {

            $item = PurchaseOrderItem::where('id', array_get($data, 'order_item_id'))
                ->lockForUpdate()
                ->first();

            if (!$item) {
                $this->refuse('total_stock_error', 'That order line no longer exists.', $data);
            }

            $pending = (int) $item->actual_qty - (int) $item->dispatched_qty;
            $lines   = $this->resolveLines($data, $item, $pending);
            $total   = array_sum(array_column($lines, 'qty'));

            $order = PurchaseOrder::where('id', $item->purchase_order_id)->first();

            // One invoice carrying every batch this issue drew on. Finalize
            // D.O. groups invoices into a D.O. per party, so splitting across
            // batches changes nothing further down the flow.
            $invoice = new SaleInvoice();
            $invoice->purchase_order_id = $item->purchase_order_id;
            $invoice->dealer_id         = $order ? $order->dealer_id : null;
            $invoice->customer_id       = $order ? $order->customer_id : null;
            $invoice->gst_per           = 18;
            $invoice->save();

            $price = (float) $item->product_price;
            $rows  = [];

            foreach ($lines as $line) {
                $batch = $line['batch'];
                $qty   = $line['qty'];

                $row = new SaleInvoiceItem();
                $row->sale_invoice_id        = $invoice->id;
                $row->purchase_order_item_id = $item->id;
                $row->product_id             = $item->product_id;
                $row->batch_ref              = $batch->ref();
                $row->batch_no               = $batch->batchNo;
                $row->qty                    = $qty;
                $row->price                  = $price;
                $row->subtotal               = $price * $qty;
                $row->save();

                $this->blockBatch($batch, $qty, $row, $item);

                Log::info(self::LOG_TAG . ' blocked ' . $this->trim($qty) . ' of batch ' . $batch->batchNo, [
                    'sale_invoice_item_id' => $row->id,
                    'sale_invoice_id'      => $invoice->id,
                    'order_item_id'        => $item->id,
                    'product_id'           => $item->product_id,
                    'qty'                  => $qty,
                    'batch_ref'            => $batch->ref(),
                    'batch_no'             => $batch->batchNo,
                ]);

                $rows[] = $row;
            }

            $gst = ($price * $total * $invoice->gst_per) / 100;

            $invoice->price       = $price * $total;
            $invoice->gst         = $gst;
            $invoice->grand_total = ($price * $total) + $gst;
            $invoice->save();

            PurchaseOrderItem::where('id', $item->id)->increment('dispatched_qty', $total);

            // The balance this screen has always kept. product_stocks is the
            // book that replaces it and is written above; both move together
            // until the changeover is finished.
            Product::where('id', $item->product_id)->decrement('current_stock', $total);

            $this->closeOrderIfDone($item->purchase_order_id);

            return $rows;
        });
    }

    /**
     * Gives a planned line back: the qty returns to its batch and the PO line
     * is pending again, so it reappears on PO Dispatch Planning.
     *
     * @param  SaleInvoiceItem $line
     * @return array ['qty' => float, 'batch_no' => string|null]
     * @throws ValidationException
     */
    public function undo(SaleInvoiceItem $line)
    {
        return DB::transaction(function () use ($line) {

            $line = SaleInvoiceItem::where('id', $line->id)->lockForUpdate()->first();

            if (!$line) {
                $this->refuse('undo', 'That line has already been undone.');
            }

            $invoice = $line->sale_invoice_id
                ? SaleInvoice::where('id', $line->sale_invoice_id)->lockForUpdate()->first()
                : null;

            // Past D.O. Ready the material has been billed and may already be
            // on a lorry. Undoing it there would credit stock that is gone.
            if ($invoice && trim((string) $invoice->dealer_invoice_no) !== '') {
                $this->refuse(
                    'undo',
                    'Invoice ' . $invoice->dealer_invoice_no . ' has already been raised for this D.O., so it cannot be undone here.'
                );
            }

            $qty       = (float) $line->qty;
            $productId = (int) $line->product_id;
            $orderItem = $line->purchase_order_item_id
                ? PurchaseOrderItem::where('id', $line->purchase_order_item_id)->lockForUpdate()->first()
                : null;

            $batchNo = $this->releaseBatch($line, $qty);

            if ($qty > 0 && $productId) {
                Product::where('id', $productId)->increment('current_stock', $qty);
            }

            if ($orderItem) {
                // Never below zero: an older line may have been undone once
                // already by hand, and a negative dispatched_qty would make
                // the PO look like it is owed more than it ordered.
                $back = min($qty, (float) $orderItem->dispatched_qty);

                if ($back > 0) {
                    PurchaseOrderItem::where('id', $orderItem->id)->decrement('dispatched_qty', $back);
                }

                $this->reopenOrder($orderItem->purchase_order_id);
            }

            $line->delete();

            $this->settleInvoice($invoice);

            Log::info(self::LOG_TAG . ' undone ' . $this->trim($qty)
                . ($batchNo ? ', returned to batch ' . $batchNo : ', no batch to return it to'), [
                    'sale_invoice_item_id' => $line->id,
                    'sale_invoice_id'      => $line->sale_invoice_id,
                    'order_item_id'        => $line->purchase_order_item_id,
                    'product_id'           => $productId,
                    'qty'                  => $qty,
                    'batch_ref'            => $line->batch_ref,
                    'batch_no'             => $batchNo,
                ]);

            return ['qty' => $qty, 'batch_no' => $batchNo];
        });
    }

    /**
     * The batches this screen may offer for a product: what stores hold, less
     * anything the entry desk did not tick "Used in Dispatch Order".
     */
    public function batchesFor($productId)
    {
        return app(ProductBatchService::class)->optionsForProduct($productId, self::ROUTE);
    }

    /* ─────────────────────────── Internals ─────────────────────────── */

    /**
     * The batches and quantities this issue is made of, each one checked.
     *
     * Accepts the multi-batch shape — lines[] of {batch_ref, qty} — and the
     * single pair the screen used to post, so anything still sending one
     * batch keeps working unchanged.
     *
     * Checks run against a running tally rather than the opening figures:
     * two lines naming the same batch are measured against what is left
     * after the first, and the total against what the order still needs.
     *
     * @return array [['batch' => ProductBatch, 'qty' => int], ...]
     */
    private function resolveLines(array $data, PurchaseOrderItem $item, $pending)
    {
        $posted = array_get($data, 'lines');

        if (!is_array($posted) || !$posted) {
            // The single-batch shape: one batch_ref with one issue_stock.
            $posted = [[
                'batch_ref' => array_get($data, 'batch_ref'),
                'qty'       => array_get($data, 'issue_stock'),
            ]];
        }

        // Rows the desk added and left blank are not an error, they are just
        // not part of the issue.
        $posted = array_values(array_filter($posted, function ($line) {
            return is_array($line)
                && (trim((string) array_get($line, 'batch_ref')) !== ''
                    || trim((string) array_get($line, 'qty')) !== '');
        }));

        if (!$posted) {
            $this->refuse('total_stock_error', 'Add at least one batch to issue from.', $data);
        }

        if ($pending <= 0) {
            $this->refuse('total_stock_error', 'This order line is already fully dispatched.', $data);
        }

        $lines   = [];
        $claimed = [];
        $total   = 0;

        foreach ($posted as $i => $line) {
            $key = 'line_' . $i;
            $qty = $this->wholeQty(array_get($line, 'qty'), $key, $data);

            $batch = $this->requireBatch(array_get($line, 'batch_ref'), $item, $key, $data);
            $ref   = $batch->ref();

            // What this batch has left after the earlier lines of this same
            // request have taken their share.
            $taken = isset($claimed[$ref]) ? $claimed[$ref] : 0;
            $left  = round($batch->remainingQty - $taken, 3);

            if ($qty > $left + 0.0001) {
                $this->refuse(
                    $key,
                    'Batch ' . $batch->batchNo . ' has only ' . ProductInventory::qty($left) . ' Kg left'
                        . ($taken > 0 ? ' — ' . ProductInventory::qty($taken) . ' Kg of it is already on this issue' : '')
                        . '.',
                    $data
                );
            }

            $claimed[$ref] = $taken + $qty;
            $total        += $qty;

            // The same batch twice in one request is merged, so the D.O.
            // carries one line per batch however the form was filled in.
            if (isset($lines[$ref])) {
                $lines[$ref]['qty'] += $qty;
            } else {
                $lines[$ref] = ['batch' => $batch, 'qty' => $qty];
            }
        }

        if ($total > $pending) {
            $this->refuse(
                'total_stock_error',
                'Your requested issue qty must be less then or equal to ' . $pending,
                $data
            );
        }

        return array_values($lines);
    }

    /**
     * One line's qty, as a whole number of kg.
     *
     * Order quantities are whole kg throughout — actual_qty, dispatched_qty
     * and the invoice line are all integers — so a fraction is refused rather
     * than silently truncated, which would leave the batch short by the part
     * that was dropped.
     */
    private function wholeQty($value, $key, array $data)
    {
        if (!is_numeric($value)) {
            $this->refuse($key, 'Please enter the issue stock.', $data);
        }

        $qty = (float) $value;

        if ($qty <= 0) {
            $this->refuse($key, 'Issue stock has to be more than zero.', $data);
        }

        if (round($qty, 3) != round($qty)) {
            $this->refuse($key, 'Issue stock has to be a whole number of Kg.', $data);
        }

        return (int) round($qty);
    }

    /**
     * The batch a line is going out of, locked and checked.
     *
     * The dropdown only offers batches marked for dispatch orders, but the
     * posted reference is checked too: a form can sit open while the mark is
     * cleared, and nothing should leave on a batch stores have held back.
     */
    private function requireBatch($ref, PurchaseOrderItem $item, $key, array $data)
    {
        $ref   = is_string($ref) ? trim($ref) : '';
        $batch = $ref ? array_get(app(ProductBatchService::class)->lock([$ref]), $ref) : null;

        if (!$batch) {
            $this->refuse($key, 'Select the batch this material is going out of.', $data);
        }

        if ((int) $batch->productId !== (int) $item->product_id) {
            $this->refuse($key, 'Batch ' . $batch->batchNo . ' belongs to a different product.', $data);
        }

        if (!$batch->allows(self::ROUTE)) {
            $this->refuse($key, 'Batch ' . $batch->batchNo . ' is not marked for use in dispatch orders.', $data);
        }

        return $batch;
    }

    /** Takes the qty out of the batch and records the debit against the line. */
    private function blockBatch(ProductBatch $batch, $qty, SaleInvoiceItem $line, PurchaseOrderItem $item)
    {
        $batch->consume($qty);

        // Written even if product_stocks has drifted below the qty: a wrong
        // balance is fixed with an adjustment, not by losing the movement.
        ProductStockService::debit($item->product_id, $qty, [
            'bucket'         => ProductStock::BUCKET_INCOMING,
            'source'         => ProductStockService::SOURCE_DISPATCH_ORDER,
            'reference'      => $line,
            'reference_no'   => optional($item->purchase_order)->po_ref_no_string,
            'batch_no'       => $batch->batchNo,
            'reason'         => 'Blocked for dispatch',
            'allow_negative' => true,
        ]);
    }

    /**
     * Puts the qty back where it came from and reverses the debit.
     *
     * @return string|null the batch number it went back to, if there was one
     */
    private function releaseBatch(SaleInvoiceItem $line, $qty)
    {
        $this->reverseLedger($line);

        if (!$line->batch_ref || $qty <= 0) {
            if ($qty > 0) {
                // A line from before references were recorded, or one typed
                // in by an older screen. The product gets its qty back but no
                // batch can be credited, so stores' batch figures stay as
                // they are and this is the only record of why.
                Log::warning(self::LOG_TAG . ' no batch reference on the line, nothing returned to a batch', [
                    'sale_invoice_item_id' => $line->id,
                    'product_id'           => $line->product_id,
                    'qty'                  => $qty,
                    'batch_no'             => $line->batch_no,
                ]);
            }

            return null;
        }

        $batch = array_get(app(ProductBatchService::class)->lock([$line->batch_ref]), $line->batch_ref);

        if (!$batch) {
            Log::warning(self::LOG_TAG . ' batch ' . $line->batch_ref . ' could not be found, nothing returned to it', [
                'sale_invoice_item_id' => $line->id,
                'product_id'           => $line->product_id,
                'qty'                  => $qty,
            ]);

            return null;
        }

        $batch->release($qty);

        return $batch->batchNo;
    }

    /**
     * Reverses the debit this line wrote, if it wrote one.
     *
     * The original line is looked up rather than a fresh credit written, so
     * the ledger reads as a movement and its reversal instead of as two
     * unrelated entries. Lines from before the ledger simply have none.
     */
    private function reverseLedger(SaleInvoiceItem $line)
    {
        $debit = ProductStockLedger::where('reference_type', SaleInvoiceItem::class)
            ->where('reference_id', $line->id)
            ->where('entry_type', ProductStockLedger::ENTRY_DEBIT)
            ->orderBy('id', 'DESC')
            ->first();

        if (!$debit) {
            return;
        }

        $already = ProductStockLedger::where('reference_type', SaleInvoiceItem::class)
            ->where('reference_id', $line->id)
            ->where('entry_type', ProductStockLedger::ENTRY_CREDIT)
            ->exists();

        if ($already) {
            return;
        }

        ProductStockService::reverse($debit, [
            'reference_type' => SaleInvoiceItem::class,
            'reference_id'   => $line->id,
            'reason'         => 'Undone from D.O. Ready',
        ]);
    }

    /** The invoice is only there to carry lines; with none left it goes too. */
    private function settleInvoice($invoice)
    {
        if (!$invoice) {
            return;
        }

        $lines = SaleInvoiceItem::where('sale_invoice_id', $invoice->id)->get();

        if ($lines->isEmpty()) {
            $invoice->delete();

            return;
        }

        $price = round((float) $lines->sum('subtotal'), 2);
        $gst   = round(($price * (float) $invoice->gst_per) / 100, 2);

        $invoice->price       = $price;
        $invoice->gst         = $gst;
        $invoice->grand_total = round($price + $gst, 2);
        $invoice->save();
    }

    /** Nothing left pending on the PO means the PO is done. */
    private function closeOrderIfDone($purchaseOrderId)
    {
        $pending = PurchaseOrderItem::where('purchase_order_id', $purchaseOrderId)
            ->whereColumn('actual_qty', '!=', 'dispatched_qty')
            ->count();

        if ($pending == 0) {
            PurchaseOrder::where('id', $purchaseOrderId)->update(['po_status' => 'executed']);
        }
    }

    /**
     * An undone line is pending again, so the PO has to be approved again —
     * PO Dispatch Planning only lists approved orders, and a PO left as
     * executed would hide the line the admin just asked to get back.
     */
    private function reopenOrder($purchaseOrderId)
    {
        $pending = PurchaseOrderItem::where('purchase_order_id', $purchaseOrderId)
            ->whereColumn('actual_qty', '!=', 'dispatched_qty')
            ->count();

        if ($pending > 0) {
            PurchaseOrder::where('id', $purchaseOrderId)
                ->where('po_status', 'executed')
                ->update(['po_status' => 'approved']);
        }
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

    private function trim($value)
    {
        return ProductInventory::qty($value) . ' Kg';
    }
}
