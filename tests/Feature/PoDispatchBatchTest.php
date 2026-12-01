<?php

namespace Tests\Feature;

use App\Product;
use App\ProductInventory;
use App\ProductStockLedger;
use App\PurchaseOrder;
use App\PurchaseOrderItem;
use App\SaleInvoice;
use App\SaleInvoiceItem;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesRfdBatches;
use Tests\TestCase;

/**
 * PO Dispatch Planning → Update, and Undo on D.O. Ready.
 *
 * Planning blocks material against a D.O. rather than shipping it, so the
 * thing these tests hold down is that everything it moves comes back exactly
 * when the line is undone: the batch, the ledger, products.current_stock and
 * the order line's dispatched_qty — and that nothing comes back twice or at
 * a stage where the material has already gone.
 */
class PoDispatchBatchTest extends TestCase
{
    use DatabaseTransactions;
    use MakesRfdBatches;

    /** @var \App\User */
    private $admin;

    /** @var \App\Product */
    private $product;

    /**
     * The highest sale invoice line id before this test ran.
     *
     * purchase_order_items was reset at some point while sale_invoice_items
     * was not, so a freshly inserted order line gets an id that historical
     * invoice lines already point at. Every lookup here is kept above this
     * mark so a test only ever sees the rows it made itself.
     *
     * @var int
     */
    private $floor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin   = User::where('type', 'admin')->where('status', 1)->firstOrFail();
        $this->product = Product::where('status', 1)->firstOrFail();
        $this->floor   = (int) SaleInvoiceItem::max('id');
    }

    /** The D.O. line this test's order line produced. */
    private function lineFor(PurchaseOrderItem $item)
    {
        return $this->linesFor($item)->firstOrFail();
    }

    private function linesFor(PurchaseOrderItem $item)
    {
        return SaleInvoiceItem::where('purchase_order_item_id', $item->id)
            ->where('id', '>', $this->floor)
            ->orderBy('id');
    }

    /* ─────────────────────────── Issuing ─────────────────────────── */

    /** @test */
    public function issuing_blocks_the_qty_in_the_batch_it_names()
    {
        $item  = $this->orderLine(50);
        $batch = $this->rfdBatch($this->product->id, 200, 'PO-1001');
        $stock = $this->currentStock();

        $this->issue($item, $batch, 20)->assertJson(['status' => true]);

        $line = $this->lineFor($item);

        $this->assertEquals(20, $line->qty);
        $this->assertSame('inventory:' . $batch->id, $line->batch_ref, 'the batch is addressable, not just named');
        $this->assertSame('PO-1001', $line->batch_no, 'and the readable number is kept beside it');

        $this->assertEquals(180, $this->leftInBatch($batch), 'the qty is blocked in that batch');
        $this->assertEquals(20, PurchaseOrderItem::find($item->id)->dispatched_qty);
        $this->assertEquals($stock - 20, $this->currentStock(), 'and the old balance moves as it always did');
    }

    /** @test */
    public function the_blocked_qty_is_written_to_the_ledger()
    {
        $item  = $this->orderLine(50);
        $batch = $this->rfdBatch($this->product->id, 200, 'PO-LEDGER');

        $this->issue($item, $batch, 12)->assertJson(['status' => true]);

        $line   = $this->lineFor($item);
        $ledger = $this->ledgerFor($line);

        $this->assertCount(1, $ledger);
        $this->assertSame(ProductStockLedger::ENTRY_DEBIT, $ledger->first()->entry_type);
        $this->assertEquals(12, $ledger->first()->qty);
        $this->assertSame('PO-LEDGER', $ledger->first()->batch_no);
    }

    /** @test */
    public function more_than_the_batch_holds_is_refused_and_nothing_moves()
    {
        $item  = $this->orderLine(50);
        $batch = $this->rfdBatch($this->product->id, 8, 'PO-SMALL');
        $stock = $this->currentStock();

        $this->issue($item, $batch, 20)->assertJson(['status' => false]);

        $this->assertEquals(8, $this->leftInBatch($batch), 'the batch is untouched');
        $this->assertEquals(0, PurchaseOrderItem::find($item->id)->dispatched_qty);
        $this->assertEquals($stock, $this->currentStock());
        $this->assertSame(0, $this->linesFor($item)->count(), 'and no D.O. line was left behind');
    }

    /** @test */
    public function more_than_the_order_line_still_needs_is_refused()
    {
        $item  = $this->orderLine(10);
        $batch = $this->rfdBatch($this->product->id, 500, 'PO-OVER');

        $res = $this->issue($item, $batch, 25);

        $res->assertJson(['status' => false]);
        $this->assertContains('less then or equal to 10', $res->json('errors.total_stock_error'));
        $this->assertEquals(500, $this->leftInBatch($batch));
    }

    /** @test */
    public function a_fraction_of_a_kg_is_refused_rather_than_truncated()
    {
        $item  = $this->orderLine(50);
        $batch = $this->rfdBatch($this->product->id, 200, 'PO-FRACTION');

        // The invoice line, actual_qty and dispatched_qty are all whole kg.
        // Accepting 2.5 would store 2 and block 2.5, leaving the batch short.
        $this->issue($item, $batch, 2.5)->assertJson(['status' => false]);

        $this->assertEquals(200, $this->leftInBatch($batch));
        $this->assertSame(0, $this->linesFor($item)->count());
    }

    /** @test */
    public function a_batch_of_another_product_is_refused()
    {
        $other = Product::where('status', 1)->where('id', '!=', $this->product->id)->firstOrFail();
        $item  = $this->orderLine(50);
        $batch = $this->rfdBatch($other->id, 200, 'PO-OTHER');

        $this->issue($item, $batch, 5)->assertJson(['status' => false]);

        $this->assertEquals(200, $this->leftInBatch($batch));
    }

    /* ──────────── Drawing on several batches at once ──────────── */

    /**
     * Stores rarely have a whole order in one drum. One issue may name
     * several batches, each becoming its own D.O. line so every kilo stays
     * attributable to the batch it came out of.
     *
     * @test
     */
    public function one_issue_can_draw_on_several_batches()
    {
        $item  = $this->orderLine(100);
        $first = $this->rfdBatch($this->product->id, 25, 'PO-MULTI-A');
        $other = $this->rfdBatch($this->product->id, 90, 'PO-MULTI-B');
        $stock = $this->currentStock();

        $this->issueFrom($item, [[$first, 20], [$other, 30]])->assertJson(['status' => true]);

        $lines = $this->linesFor($item)->get();

        $this->assertCount(2, $lines, 'one line per batch');
        $this->assertEquals([20, 30], $lines->pluck('qty')->map(function ($q) { return (int) $q; })->all());
        $this->assertSame(['PO-MULTI-A', 'PO-MULTI-B'], $lines->pluck('batch_no')->all());

        $this->assertEquals(5, $this->leftInBatch($first), 'each batch gives up only its own share');
        $this->assertEquals(60, $this->leftInBatch($other));
        $this->assertEquals(50, PurchaseOrderItem::find($item->id)->dispatched_qty);
        $this->assertEquals($stock - 50, $this->currentStock());
    }

    /** Both lines land on one D.O., so the flow after this is unchanged. */
    /** @test */
    public function the_batches_of_one_issue_share_a_single_invoice()
    {
        $item  = $this->orderLine(100);
        $first = $this->rfdBatch($this->product->id, 50, 'PO-ONEDO-A');
        $other = $this->rfdBatch($this->product->id, 50, 'PO-ONEDO-B');

        $this->issueFrom($item, [[$first, 10], [$other, 15]])->assertJson(['status' => true]);

        $lines = $this->linesFor($item)->get();

        $this->assertCount(1, $lines->pluck('sale_invoice_id')->unique(), 'one invoice carries both');

        $invoice = SaleInvoice::find($lines->first()->sale_invoice_id);

        // 25 Kg at the line's product price, plus 18% — the invoice totals
        // the whole issue, not just its first batch.
        $this->assertEquals(2500, $invoice->price);
        $this->assertEquals(2950, $invoice->grand_total);
    }

    /** @test */
    public function a_batch_that_cannot_cover_its_row_refuses_the_whole_issue()
    {
        $item  = $this->orderLine(100);
        $good  = $this->rfdBatch($this->product->id, 50, 'PO-PART-OK');
        $short = $this->rfdBatch($this->product->id, 5, 'PO-PART-SHORT');
        $stock = $this->currentStock();

        $res = $this->issueFrom($item, [[$good, 20], [$short, 20]]);

        $res->assertJson(['status' => false]);
        $this->assertContains('PO-PART-SHORT', $res->json('errors.line_1'), 'the failing row is named');

        $this->assertEquals(50, $this->leftInBatch($good), 'the row that would have worked moved nothing either');
        $this->assertEquals(5, $this->leftInBatch($short));
        $this->assertEquals(0, PurchaseOrderItem::find($item->id)->dispatched_qty);
        $this->assertEquals($stock, $this->currentStock());
        $this->assertSame(0, $this->linesFor($item)->count());
    }

    /** @test */
    public function the_rows_together_cannot_exceed_what_the_order_needs()
    {
        $item  = $this->orderLine(30);
        $first = $this->rfdBatch($this->product->id, 100, 'PO-CAP-A');
        $other = $this->rfdBatch($this->product->id, 100, 'PO-CAP-B');

        $res = $this->issueFrom($item, [[$first, 20], [$other, 20]]);

        $res->assertJson(['status' => false]);
        $this->assertContains('less then or equal to 30', $res->json('errors.total_stock_error'));
        $this->assertSame(0, $this->linesFor($item)->count());
    }

    /**
     * The same batch twice is measured against what is left after the first
     * row, not against the opening figure twice over.
     *
     * @test
     */
    public function the_same_batch_twice_is_counted_once_over()
    {
        $item  = $this->orderLine(100);
        $batch = $this->rfdBatch($this->product->id, 25, 'PO-DUP');

        $this->issueFrom($item, [[$batch, 20], [$batch, 10]])->assertJson(['status' => false]);

        $this->assertEquals(25, $this->leftInBatch($batch));

        // Within what it holds, the two rows are merged into one D.O. line.
        $this->issueFrom($item, [[$batch, 15], [$batch, 10]])->assertJson(['status' => true]);

        $lines = $this->linesFor($item)->get();

        $this->assertCount(1, $lines, 'one line per batch, however the form was filled in');
        $this->assertEquals(25, $lines->first()->qty);
        $this->assertEquals(0, $this->leftInBatch($batch));
    }

    /** Rows the desk added and left blank are not an error. */
    /** @test */
    public function empty_rows_are_ignored()
    {
        $item  = $this->orderLine(100);
        $batch = $this->rfdBatch($this->product->id, 50, 'PO-BLANK');

        $this->issueFrom($item, [[$batch, 8], [null, '']])->assertJson(['status' => true]);

        $this->assertCount(1, $this->linesFor($item)->get());
        $this->assertEquals(42, $this->leftInBatch($batch));
    }

    /** @test */
    public function an_issue_with_no_rows_at_all_is_refused()
    {
        $item = $this->orderLine(100);
        $this->rfdBatch($this->product->id, 50, 'PO-NOROWS');

        $this->issueFrom($item, [[null, '']])->assertJson(['status' => false]);

        $this->assertSame(0, $this->linesFor($item)->count());
    }

    /** Each batch of a multi-batch issue can be given back on its own. */
    /** @test */
    public function one_batch_of_a_multi_batch_issue_can_be_undone_alone()
    {
        $item  = $this->orderLine(100);
        $first = $this->rfdBatch($this->product->id, 50, 'PO-UNDO-A');
        $other = $this->rfdBatch($this->product->id, 50, 'PO-UNDO-B');

        $this->issueFrom($item, [[$first, 10], [$other, 20]])->assertJson(['status' => true]);

        $lines = $this->linesFor($item)->get();
        $this->readyForDo($lines->first());

        $this->undo($lines->first())->assertStatus(200);

        $this->assertEquals(50, $this->leftInBatch($first), 'only the undone batch is credited');
        $this->assertEquals(30, $this->leftInBatch($other));
        $this->assertEquals(20, PurchaseOrderItem::find($item->id)->dispatched_qty);

        $invoice = SaleInvoice::find($lines->first()->sale_invoice_id);

        $this->assertNotNull($invoice, 'the invoice stays while it still has a line');
        $this->assertEquals(2000, $invoice->price, 'and is retotalled to what is left on it');
    }

    /* ──────────── Batches held back from dispatch orders ──────────── */

    /** @test */
    public function only_dispatch_order_batches_are_offered()
    {
        $item    = $this->orderLine(50);
        $offered = $this->rfdBatch($this->product->id, 40, 'PO-IN');

        $held = $this->rfdBatch($this->product->id, 40, 'PO-OUT');
        $held->used_in_dispatch_order = 0;
        $held->save();

        $refs = collect($this->batches($item)->json('batches'))->pluck('ref');

        $this->assertTrue($refs->contains('inventory:' . $offered->id));
        $this->assertFalse($refs->contains('inventory:' . $held->id),
            'a batch the entry desk held back is not offered');
    }

    /**
     * The dropdown is the gate, but a posted reference is checked too: the
     * tick can be cleared while a dialog is open.
     *
     * @test
     */
    public function a_batch_held_back_is_refused_even_when_posted()
    {
        $item  = $this->orderLine(50);
        $batch = $this->rfdBatch($this->product->id, 100, 'PO-HELD');
        $batch->used_in_dispatch_order = 0;
        $batch->save();

        $res = $this->issue($item, $batch, 5);

        $res->assertJson(['status' => false]);
        $this->assertContains('not marked for use in dispatch orders', $res->json('errors.line_0'));
        $this->assertEquals(100, $this->leftInBatch($batch));
    }

    /** Holding a batch back from orders leaves sampling alone. */
    /** @test */
    public function the_two_ticks_are_independent()
    {
        $item  = $this->orderLine(50);
        $batch = $this->rfdBatch($this->product->id, 100, 'PO-SAMPLE-ONLY');
        $batch->used_in_dispatch_order = 0;
        $batch->used_in_sample         = 1;
        $batch->save();

        $orders = collect($this->batches($item)->json('batches'))->pluck('ref');
        $this->assertFalse($orders->contains('inventory:' . $batch->id));

        $samples = collect(app(\App\Services\ProductBatchService::class)
            ->optionsForProduct($this->product->id, 'sample'))->pluck('ref');
        $this->assertTrue($samples->contains('inventory:' . $batch->id));
    }

    /** @test */
    public function a_product_with_no_batch_in_stock_is_offered_none()
    {
        $item = $this->orderLine(50);
        $this->rfdBatch($this->product->id, 0, 'PO-EMPTY');

        $this->assertSame([], $this->batches($item)->json('batches'));
    }

    /* ─────────────────────────── Undoing ─────────────────────────── */

    /** @test */
    public function undo_gives_the_qty_back_to_its_batch_and_reopens_the_line()
    {
        $item  = $this->orderLine(50);
        $batch = $this->rfdBatch($this->product->id, 200, 'PO-UNDO');
        $stock = $this->currentStock();

        $this->issue($item, $batch, 30)->assertJson(['status' => true]);
        $line = $this->lineFor($item);
        $this->readyForDo($line);

        $this->undo($line)->assertStatus(200)->assertJson(['status' => true]);

        $this->assertEquals(200, $this->leftInBatch($batch), 'back in the batch it came out of');
        $this->assertEquals(0, PurchaseOrderItem::find($item->id)->dispatched_qty, 'the line is pending again');
        $this->assertEquals($stock, $this->currentStock());
        $this->assertNull(SaleInvoiceItem::find($line->id));
        $this->assertNull(SaleInvoice::find($line->sale_invoice_id), 'the empty D.O. goes with it');
    }

    /** @test */
    public function undo_reverses_the_ledger_line()
    {
        $item  = $this->orderLine(50);
        $batch = $this->rfdBatch($this->product->id, 200, 'PO-UNDO-LEDGER');

        $this->issue($item, $batch, 9)->assertJson(['status' => true]);
        $line = $this->lineFor($item);
        $this->readyForDo($line);

        $this->undo($line)->assertStatus(200);

        $ledger = $this->ledgerFor($line);

        $this->assertCount(2, $ledger, 'the debit is left in place and reversed, not deleted');
        $this->assertSame(ProductStockLedger::ENTRY_CREDIT, $ledger->last()->entry_type);
        $this->assertEquals(9, $ledger->last()->qty);
    }

    /**
     * A PO whose last line was planned is marked executed, and PO Dispatch
     * Planning only lists approved orders. Undo has to put it back or the
     * line would never reappear.
     *
     * @test
     */
    public function undo_puts_an_executed_order_back_to_approved()
    {
        $item  = $this->orderLine(20);
        $batch = $this->rfdBatch($this->product->id, 200, 'PO-EXEC');

        $this->issue($item, $batch, 20)->assertJson(['status' => true]);

        $this->assertSame('executed', PurchaseOrder::find($item->purchase_order_id)->po_status,
            'the whole order is dispatched, so it closed');

        $line = $this->lineFor($item);
        $this->readyForDo($line);

        $this->undo($line)->assertStatus(200);

        $this->assertSame('approved', PurchaseOrder::find($item->purchase_order_id)->po_status,
            'and it is open again so the line shows on PO Dispatch Planning');
    }

    /** @test */
    public function undo_is_refused_once_an_invoice_has_been_raised()
    {
        $item  = $this->orderLine(50);
        $batch = $this->rfdBatch($this->product->id, 200, 'PO-BILLED');

        $this->issue($item, $batch, 15)->assertJson(['status' => true]);
        $line = $this->lineFor($item);

        $this->readyForDo($line);
        SaleInvoice::where('id', $line->sale_invoice_id)->update(['dealer_invoice_no' => 'INV-9']);

        $this->undo($line)->assertStatus(422);

        $this->assertEquals(185, $this->leftInBatch($batch), 'the material stays blocked');
        $this->assertEquals(15, PurchaseOrderItem::find($item->id)->dispatched_qty);
        $this->assertNotNull(SaleInvoiceItem::find($line->id));
    }

    /** @test */
    public function undoing_twice_gives_the_stock_back_only_once()
    {
        $item  = $this->orderLine(50);
        $batch = $this->rfdBatch($this->product->id, 200, 'PO-TWICE');

        $this->issue($item, $batch, 10)->assertJson(['status' => true]);
        $line = $this->lineFor($item);
        $this->readyForDo($line);

        $this->undo($line)->assertStatus(200);
        $this->undo($line)->assertStatus(422);

        $this->assertEquals(200, $this->leftInBatch($batch));
        $this->assertEquals(0, PurchaseOrderItem::find($item->id)->dispatched_qty);
    }

    /**
     * Lines planned before batch references existed carry only a typed batch
     * number. Undo still has to work on them — the product gets its qty back
     * and no batch is touched.
     *
     * @test
     */
    public function a_legacy_line_with_no_batch_reference_is_still_undone()
    {
        $item  = $this->orderLine(50);
        $stock = $this->currentStock();

        $invoice = new SaleInvoice();
        $invoice->purchase_order_id = $item->purchase_order_id;
        $invoice->gst_per           = 18;
        $invoice->save();

        $line = new SaleInvoiceItem();
        $line->sale_invoice_id        = $invoice->id;
        $line->purchase_order_item_id = $item->id;
        $line->product_id             = $this->product->id;
        $line->batch_no               = 'TYPED-IN';
        $line->qty                    = 7;
        $line->price                  = 0;
        $line->subtotal               = 0;
        $line->save();

        PurchaseOrderItem::where('id', $item->id)->increment('dispatched_qty', 7);
        Product::where('id', $this->product->id)->decrement('current_stock', 7);

        $this->undo($line)->assertStatus(200);

        $this->assertEquals($stock, $this->currentStock(), 'the product has its qty back');
        $this->assertEquals(0, PurchaseOrderItem::find($item->id)->dispatched_qty);
        $this->assertNull(SaleInvoiceItem::find($line->id));
    }

    /* ─────────────────────────── Helpers ─────────────────────────── */

    /** The single-batch shape the screen used to post. */
    private function issue(PurchaseOrderItem $item, ProductInventory $batch, $qty)
    {
        return $this->actingAs($this->admin)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/update-pro-dispatch-qty', [
                'order_item_id' => $item->id,
                'batch_ref'     => 'inventory:' . $batch->id,
                'issue_stock'   => $qty,
            ]);
    }

    /**
     * The multi-batch shape: issueFrom($item, [[$batch, 20], [$other, 30]]).
     */
    private function issueFrom(PurchaseOrderItem $item, array $pairs)
    {
        $lines = [];

        foreach ($pairs as $pair) {
            list($batch, $qty) = $pair;

            $lines[] = [
                'batch_ref' => $batch ? 'inventory:' . $batch->id : '',
                'qty'       => $qty,
            ];
        }

        return $this->actingAs($this->admin)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/update-pro-dispatch-qty', [
                'order_item_id' => $item->id,
                'lines'         => $lines,
            ]);
    }

    private function undo(SaleInvoiceItem $line)
    {
        return $this->actingAs($this->admin)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/undo-do-ready', ['sale_invoice_item_id' => $line->id]);
    }

    private function batches(PurchaseOrderItem $item)
    {
        return $this->actingAs($this->admin)
            ->get('/admin/po-dispatch-batches?order_item_id=' . $item->id);
    }

    /** The D.O. number Finalize D.O. would have put on the invoice. */
    private function readyForDo(SaleInvoiceItem $line)
    {
        SaleInvoice::where('id', $line->sale_invoice_id)->update([
            'do_number' => 1,
            'do_ref_no' => '1/2026-27',
            'do_date'   => date('Y-m-d H:i:s'),
        ]);
    }

    /** An approved PO with one pending line for this product. */
    private function orderLine($qty)
    {
        $orderId = DB::table('purchase_orders')->insertGetId([
            'action'                     => 'dealer',
            'po_status'                  => 'approved',
            'customer_purchase_order_no' => '',
            'po_ref_no'                  => 0,
            'po_ref_no_string'           => 'PO-TEST-' . uniqid(),
            'mode'                       => '',
            'price'                      => 0,
            'dealer_price'               => 0,
            'payment_term_type'          => '',
            'payment_term'               => '',
            'payment_discount_per'       => 0,
            'payment_discount'           => 0,
            'corporate_discount_per'     => 0,
            'corporate_discount'         => 0,
            'gst_per'                    => 18,
            'gst'                        => 0,
            'grand_total'                => 0,
            'remarks'                    => '',
            'comments'                   => '',
            'reason'                     => '',
            'edited_by'                  => '',
            'order_placed_by'            => '',
            'edited_by_id'               => 0,
            'po_date'                    => date('Y-m-d'),
            'created_at'                 => now(),
            'updated_at'                 => now(),
        ]);

        $itemId = DB::table('purchase_order_items')->insertGetId([
            'purchase_order_id'       => $orderId,
            'product_id'              => $this->product->id,
            'qty'                     => $qty,
            'actual_qty'              => $qty,
            'dispatched_qty'          => 0,
            'comments'                => '',
            'inherit_type'            => '',
            'dealer_qty_discount'     => 0,
            'dealer_special_discount' => 0,
            'batch_out_duration'      => '',
            'rm_cost'                 => 0,
            'formulation_cost'        => 0,
            'packing_cost'            => 0,
            'total_product_cost'      => 0,
            'dp_calculation_cost'     => 0,
            'company_mark_up'         => 0,
            'dealer_price'            => 0,
            'dealer_markup'           => 0,
            'freight'                 => 0,
            'market_price'            => 100,
            'net_price'               => 100,
            'product_price'           => 100,
            'spsod'                   => 0,
            'item_action'             => '',
            'customer_discounts'      => '',
            'created_at'              => now(),
            'updated_at'              => now(),
        ]);

        return PurchaseOrderItem::findOrFail($itemId);
    }

    private function leftInBatch(ProductInventory $batch)
    {
        return (float) ProductInventory::where('id', $batch->id)->value('remaining_stock');
    }

    private function currentStock()
    {
        return (float) Product::where('id', $this->product->id)->value('current_stock');
    }

    private function ledgerFor(SaleInvoiceItem $line)
    {
        return ProductStockLedger::where('reference_type', SaleInvoiceItem::class)
            ->where('reference_id', $line->id)
            ->orderBy('id')
            ->get();
    }
}
