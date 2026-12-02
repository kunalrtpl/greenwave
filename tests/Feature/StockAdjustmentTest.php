<?php

namespace Tests\Feature;

use App\Product;
use App\ProductInventory;
use App\ProductStock;
use App\ProductStockLedger;
use App\SaleInvoice;
use App\SaleInvoiceItem;
use App\Services\BatchAdjustmentService;
use App\Services\ProductBatchService;
use App\Services\ProductStockService;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesRfdBatches;
use Tests\TestCase;

/**
 * Stock Adjustment — stores writing a batch down, and a batch's history.
 *
 * Two things are held down here. A write-off can never take more than the
 * batch holds and never puts stock in, because this screen is the one place
 * a stock figure could otherwise become whatever somebody typed. And the
 * history reconciles: received, less everything that went out, is what the
 * batch holds today.
 */
class StockAdjustmentTest extends TestCase
{
    use DatabaseTransactions;
    use MakesRfdBatches;

    /** @var \App\User */
    private $admin;

    /** @var \App\Product */
    private $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin   = User::where('type', 'admin')->where('status', 1)->firstOrFail();
        $this->product = Product::where('status', 1)->firstOrFail();
    }

    /* ─────────────────────────── Writing down ─────────────────────────── */

    /** @test */
    public function a_write_off_takes_the_qty_off_the_batch()
    {
        $batch = $this->received(100, 'ADJ-OK');
        $stock = $this->currentStock();

        $this->writeOff($batch, 30)->assertStatus(302);

        $this->assertEquals(70, $this->leftIn($batch), 'the batch is written down');
        $this->assertEquals($stock - 30, $this->currentStock(), 'and so is the old balance');
    }

    /** @test */
    public function a_write_off_is_recorded_in_the_ledger()
    {
        $batch = $this->received(100, 'ADJ-LEDGER');

        $this->writeOff($batch, 12, 'Leaked', 'Drum split in the van')->assertStatus(302);

        $line = ProductStockLedger::where('reference_type', ProductInventory::class)
            ->where('reference_id', $batch->id)
            ->where('source', ProductStockService::SOURCE_ADJUSTMENT)
            ->firstOrFail();

        $this->assertSame(ProductStockLedger::ENTRY_DEBIT, $line->entry_type);
        $this->assertEquals(12, $line->qty);
        $this->assertSame('ADJ-LEDGER', $line->batch_no);
        $this->assertSame('Drum split in the van', $line->notes);
        $this->assertContains('Leaked', $line->remarks, 'the reason reads in the remark');
        $this->assertSame($this->admin->name, $line->created_by_name, 'and who did it');
    }

    /**
     * The headline rule: a batch holding 100 cannot be written down by more
     * than 100, whatever the form says.
     *
     * @test
     */
    public function more_than_the_batch_holds_is_refused()
    {
        $batch = $this->received(100, 'ADJ-OVER');
        $stock = $this->currentStock();

        $this->writeOff($batch, 101)->assertStatus(302);

        $this->assertEquals(100, $this->leftIn($batch), 'nothing came off');
        $this->assertEquals($stock, $this->currentStock());
        $this->assertSame(0, $this->ledgerCount($batch), 'and nothing was logged as if it had');
    }

    /** The cap is what is *left*, not what was received. */
    /** @test */
    public function the_cap_follows_what_is_left_not_what_came_in()
    {
        $batch = $this->received(100, 'ADJ-LEFT');

        $this->writeOff($batch, 60)->assertStatus(302);
        $this->assertEquals(40, $this->leftIn($batch));

        // 50 was fine against the opening 100; against the 40 left it is not.
        $this->writeOff($batch, 50)->assertStatus(302);
        $this->assertEquals(40, $this->leftIn($batch), 'still 40 — the second one was refused');

        $this->writeOff($batch, 40)->assertStatus(302);
        $this->assertEquals(0, $this->leftIn($batch), 'emptying it exactly is allowed');
    }

    /** @test */
    public function stock_cannot_be_put_in_from_here()
    {
        $batch = $this->received(100, 'ADJ-NEG');

        foreach ([-10, 0] as $qty) {
            $this->writeOff($batch, $qty)->assertStatus(302);
        }

        $this->assertEquals(100, $this->leftIn($batch));
        $this->assertSame(0, $this->ledgerCount($batch));
    }

    /** @test */
    public function a_reason_is_required_and_has_to_be_one_of_the_listed_ones()
    {
        $batch = $this->received(100, 'ADJ-REASON');

        $this->writeOff($batch, 5, '')->assertStatus(302);
        $this->writeOff($batch, 5, 'Whatever I like')->assertStatus(302);

        $this->assertEquals(100, $this->leftIn($batch));
    }

    /** "Other" says nothing on its own, so it has to be written out. */
    /** @test */
    public function other_needs_a_remark()
    {
        $batch = $this->received(100, 'ADJ-OTHER');

        $this->writeOff($batch, 5, 'Other', '')->assertStatus(302);
        $this->assertEquals(100, $this->leftIn($batch));

        $this->writeOff($batch, 5, 'Other', 'Pallet crushed in the yard')->assertStatus(302);
        $this->assertEquals(95, $this->leftIn($batch));
    }

    /**
     * The screen draws its figure once; a dispatch can happen while the page
     * sits open. The service re-reads the batch under a lock.
     *
     * @test
     */
    public function a_batch_emptied_after_the_page_loaded_refuses_the_write_off()
    {
        $batch = $this->received(100, 'ADJ-RACE');

        // What happened while the dialog was open.
        ProductInventory::where('id', $batch->id)->update(['remaining_stock' => 5]);

        $this->writeOff($batch, 50)->assertStatus(302);

        $this->assertEquals(5, $this->leftIn($batch), 'the stale figure does not get to write it down');
        $this->assertSame(0, $this->ledgerCount($batch));
    }

    /* ─────────────────────────── The history ─────────────────────────── */

    /** @test */
    public function the_history_opens_with_the_receipt()
    {
        $batch = $this->received(100, 'ADJ-HIST');

        $rows = $this->history($batch);

        $this->assertCount(1, $rows);
        $this->assertSame('Received into stores', $rows[0]['what']);
        $this->assertEquals(100, $rows[0]['in']);
        $this->assertEquals(100, $rows[0]['balance']);
    }

    /**
     * What the client asked to see: the batch came in, some went to an
     * employee, stores wrote some off — and the running balance lands on
     * what the batch actually holds.
     *
     * @test
     */
    public function the_history_shows_every_movement_and_balances()
    {
        $batch = $this->received(100, 'ADJ-STORY');

        // Blocked against a dispatch order.
        $invoice = new SaleInvoice();
        $invoice->gst_per = 18;
        $invoice->save();

        $line = new SaleInvoiceItem();
        $line->sale_invoice_id = $invoice->id;
        $line->product_id      = $this->product->id;
        $line->batch_ref       = 'inventory:' . $batch->id;
        $line->batch_no        = 'ADJ-STORY';
        $line->qty             = 20;
        $line->price           = 0;
        $line->subtotal        = 0;
        $line->save();

        ProductInventory::where('id', $batch->id)->decrement('remaining_stock', 20);

        // Stores wrote some off.
        $this->writeOff($batch->fresh(), 15, 'Damaged')->assertStatus(302);

        $rows = $this->history($batch);
        $what = array_column($rows, 'what');

        $this->assertContains('Received into stores', $what);
        $this->assertContains('Blocked for a dispatch order', $what);
        $this->assertContains('Written off by stores', $what);

        $last = end($rows);

        $this->assertEquals(65, $last['balance'], '100 in, 20 out, 15 written off');
        $this->assertEquals($this->leftIn($batch), $last['balance'],
            'and the history agrees with the batch itself');
    }

    /** @test */
    public function the_history_names_who_wrote_the_stock_off()
    {
        $batch = $this->received(100, 'ADJ-WHO');

        $this->writeOff($batch, 8, 'Expired', 'Past shelf life')->assertStatus(302);

        $written = null;

        foreach ($this->history($batch) as $row) {
            if ($row['what'] === 'Written off by stores') { $written = $row; }
        }

        $this->assertNotNull($written);
        $this->assertSame($this->admin->name, $written['who']);
        $this->assertSame('Past shelf life', $written['note']);
        $this->assertEquals(8, $written['out']);
    }

    /* ─────────────────────────── The screen ─────────────────────────── */

    /** @test */
    public function the_listing_opens_on_batches_that_still_hold_something()
    {
        $withStock = $this->received(50, 'ADJ-LIST-FULL');
        $empty     = $this->received(50, 'ADJ-LIST-EMPTY');

        ProductInventory::where('id', $empty->id)->update(['remaining_stock' => 0]);

        $this->actingAs($this->admin)->get('/admin/stock-adjustment')
            ->assertStatus(200)
            ->assertSee('ADJ-LIST-FULL')
            ->assertDontSee('ADJ-LIST-EMPTY');

        // An emptied batch is one click away, because its history still matters.
        $this->actingAs($this->admin)->get('/admin/stock-adjustment?show=all')
            ->assertStatus(200)
            ->assertSee('ADJ-LIST-EMPTY');
    }

    /** @test */
    public function the_menu_entry_exists_so_the_screen_can_be_reached_and_granted()
    {
        $module = DB::table('modules')->where('view_route', 'admin/stock-adjustment')->first();

        $this->assertNotNull($module, 'the migration registered it');
        $this->assertEquals(59, $module->parent_id, 'under Working Section');
        $this->assertEquals(1, $module->shown_in_roles, 'and it can be granted on the role screen');
    }

    /* ─────────────────────────── Helpers ─────────────────────────── */

    /** A batch as Add Incoming Material leaves it: stock credited and logged. */
    private function received($qty, $batchNo)
    {
        $batch = $this->rfdBatch($this->product->id, $qty, $batchNo);

        DB::table('products')->where('id', $this->product->id)->increment('current_stock', $qty);

        ProductStockService::credit($this->product->id, $qty, [
            'bucket'    => ProductStock::BUCKET_INCOMING,
            'source'    => ProductStockService::SOURCE_INCOMING_MATERIAL,
            'reference' => $batch,
            'batch_no'  => $batchNo,
        ]);

        return $batch->fresh();
    }

    private function writeOff(ProductInventory $batch, $qty, $reason = 'Damaged', $remarks = '')
    {
        return $this->actingAs($this->admin)->post('/admin/stock-adjustment', [
            'batch_ref'       => 'inventory:' . $batch->id,
            'qty'             => $qty,
            'reason'          => $reason,
            'remarks'         => $remarks,
            'adjustment_date' => date('Y-m-d'),
        ]);
    }

    private function history(ProductInventory $batch)
    {
        $ref      = 'inventory:' . $batch->id;
        $resolved = array_get(app(ProductBatchService::class)->find([$ref]), $ref);

        return app(BatchAdjustmentService::class)->history($resolved);
    }

    private function leftIn(ProductInventory $batch)
    {
        return (float) ProductInventory::where('id', $batch->id)->value('remaining_stock');
    }

    private function currentStock()
    {
        return (float) Product::where('id', $this->product->id)->value('current_stock');
    }

    private function ledgerCount(ProductInventory $batch)
    {
        return ProductStockLedger::where('reference_type', ProductInventory::class)
            ->where('reference_id', $batch->id)
            ->where('source', ProductStockService::SOURCE_ADJUSTMENT)
            ->count();
    }
}
