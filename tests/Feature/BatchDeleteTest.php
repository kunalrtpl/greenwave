<?php

namespace Tests\Feature;

use App\Product;
use App\ProductInventory;
use App\ProductStock;
use App\ProductStockLedger;
use App\SaleInvoice;
use App\SaleInvoiceItem;
use App\Services\BatchEntryService;
use App\Services\ProductStockService;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesRfdBatches;
use Tests\TestCase;

/**
 * Deleting a batch received by mistake, from the RFD entry list.
 *
 * Receiving a batch credits stock and writes a ledger line, so the two
 * things held down here are that deleting one takes all of that back, and
 * that a batch anything has used cannot be deleted at all — the reference is
 * what lets a sample or a D.O. be traced to the drum it came from.
 */
class BatchDeleteTest extends TestCase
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

    /* ─────────────────────── A batch nothing has used ─────────────────────── */

    /** @test */
    public function an_unused_batch_can_be_deleted()
    {
        $batch = $this->received(400, 'DEL-FREE');
        $stock = $this->currentStock();

        $this->assertNull($this->service()->blockedReason($batch), 'nothing is holding it');

        $this->deleteBatch($batch)->assertStatus(302);

        $this->assertNull(ProductInventory::find($batch->id));
        $this->assertEquals($stock - 400, $this->currentStock(), 'the qty it credited is taken back');
    }

    /** @test */
    public function deleting_reverses_the_ledger_entry()
    {
        $batch  = $this->received(250, 'DEL-LEDGER');
        $before = $this->ledgerBalance();

        $this->assertCount(1, $this->ledgerFor($batch), 'receiving wrote one credit');

        $this->deleteBatch($batch)->assertStatus(302);

        $lines = $this->ledgerFor($batch);

        $this->assertCount(2, $lines, 'the credit is left in place and reversed, not deleted');
        $this->assertSame(ProductStockLedger::ENTRY_DEBIT, $lines->last()->entry_type);
        $this->assertEquals(250, $lines->last()->qty);
        $this->assertEquals($before - 250, $this->ledgerBalance(), 'and the balance comes back down');
    }

    /** @test */
    public function deleting_takes_its_child_rows_with_it()
    {
        $batch = $this->received(100, 'DEL-CHILD');

        DB::table('product_inventory_checklists')->insert([
            'product_inventory_id' => $batch->id,
            'created_at'           => now(),
            'updated_at'           => now(),
        ]);

        $this->deleteBatch($batch)->assertStatus(302);

        $this->assertSame(0, DB::table('product_inventory_checklists')
            ->where('product_inventory_id', $batch->id)->count());
    }

    /* ─────────────────────── A batch something has used ─────────────────────── */

    /** @test */
    public function a_batch_with_stock_gone_out_cannot_be_deleted()
    {
        $batch = $this->received(400, 'DEL-PARTLY');

        // Something took 60 Kg without leaving a reference — an older screen.
        $batch->remaining_stock = 340;
        $batch->save();

        $reason = $this->service()->blockedReason($batch->fresh());

        $this->assertNotNull($reason);
        $this->assertContains('60 Kg has already gone out', $reason);

        $this->deleteBatch($batch)->assertStatus(302);

        $this->assertNotNull(ProductInventory::find($batch->id), 'it is still there');
    }

    /** @test */
    public function a_batch_on_a_dispatch_order_cannot_be_deleted()
    {
        $batch = $this->received(400, 'DEL-ONDO');

        $invoice = new SaleInvoice();
        $invoice->gst_per = 18;
        $invoice->save();

        $line = new SaleInvoiceItem();
        $line->sale_invoice_id = $invoice->id;
        $line->product_id      = $this->product->id;
        $line->batch_ref       = 'inventory:' . $batch->id;
        $line->batch_no        = 'DEL-ONDO';
        $line->qty             = 10;
        $line->price           = 0;
        $line->subtotal        = 0;
        $line->save();

        // The qty is back in the batch — the D.O. was undone — but the line
        // still names it, so the batch has to stay.
        $reason = $this->service()->blockedReason($batch->fresh());

        $this->assertNotNull($reason, 'a reference holds it even when the stock came back');
        $this->assertContains('dispatch order', $reason);

        $this->deleteBatch($batch)->assertStatus(302);
        $this->assertNotNull(ProductInventory::find($batch->id));
    }

    /**
     * The screen draws its buttons once; a dispatch can happen while the page
     * sits open. The service re-reads under a lock before it deletes.
     *
     * @test
     */
    public function a_batch_used_after_the_page_loaded_is_still_refused()
    {
        $batch = $this->received(400, 'DEL-RACE');
        $stock = $this->currentStock();

        // What the screen saw when it drew a live Delete button.
        $this->assertNull($this->service()->blockedReason($batch));

        // What happened next.
        ProductInventory::where('id', $batch->id)->update(['remaining_stock' => 100]);

        $reason = $this->service()->delete($batch);

        $this->assertNotNull($reason, 'the stale button does not get to delete it');
        $this->assertNotNull(ProductInventory::find($batch->id));
        $this->assertEquals($stock, $this->currentStock(), 'and no stock moved');
    }

    /* ─────────────────────────── The listing ─────────────────────────── */

    /** @test */
    public function the_listing_says_which_batches_are_held()
    {
        $free = $this->received(400, 'DEL-LIST-FREE');
        $held = $this->received(400, 'DEL-LIST-HELD');

        $held->remaining_stock = 10;
        $held->save();

        $reasons = $this->service()->blockedReasons(
            ProductInventory::whereIn('id', [$free->id, $held->id])->get()
        );

        $this->assertNull($reasons[$free->id]);
        $this->assertNotNull($reasons[$held->id]);
        $this->assertContains('already gone out', $reasons[$held->id]);
    }

    /** The bulk answer has to match the one-at-a-time answer exactly. */
    /** @test */
    public function the_bulk_check_agrees_with_the_single_check()
    {
        $free = $this->received(400, 'DEL-AGREE-FREE');
        $held = $this->received(400, 'DEL-AGREE-HELD');

        $held->remaining_stock = 1;
        $held->save();

        $batches = ProductInventory::whereIn('id', [$free->id, $held->id])->get();
        $bulk    = $this->service()->blockedReasons($batches);

        foreach ($batches as $batch) {
            $this->assertSame(
                $this->service()->blockedReason($batch),
                $bulk[$batch->id],
                'batch ' . $batch->supplier_batch_no
            );
        }
    }

    /** @test */
    public function deleting_a_batch_that_is_already_gone_says_so()
    {
        $batch = $this->received(100, 'DEL-TWICE');

        $this->assertNull($this->service()->delete($batch));
        $this->assertContains('already been deleted', $this->service()->delete($batch));
    }

    /* ─────────────────────────── Helpers ─────────────────────────── */

    private function service()
    {
        return app(BatchEntryService::class);
    }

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

    /** Named deleteBatch, not delete: the base TestCase owns delete(). */
    private function deleteBatch(ProductInventory $batch)
    {
        return $this->actingAs($this->admin)->post('/admin/delete-osp-entry/' . $batch->id);
    }

    private function currentStock()
    {
        return (float) Product::where('id', $this->product->id)->value('current_stock');
    }

    private function ledgerBalance()
    {
        return (float) ProductStock::where('product_id', $this->product->id)->value('incoming_stock');
    }

    private function ledgerFor(ProductInventory $batch)
    {
        return ProductStockLedger::where('reference_type', ProductInventory::class)
            ->where('reference_id', $batch->id)
            ->orderBy('id')
            ->get();
    }
}
