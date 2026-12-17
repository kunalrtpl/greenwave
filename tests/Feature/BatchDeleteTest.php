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

    /* ─────────────────── COA and the QC report ─────────────────── */

    /** @test */
    public function a_document_can_be_attached_after_the_batch_was_entered()
    {
        $batch = $this->received(100, 'DOC-ADD');

        $this->assertSame('', (string) $batch->coa, 'entered without one');

        $this->attach($batch, 'coa')->assertStatus(302);

        $saved = ProductInventory::find($batch->id)->coa;

        $this->assertNotEmpty($saved);
        $this->assertStringStartsWith('coa-', $saved);
        $this->assertFileExists(public_path('InventoryMedias/' . $saved));

        @unlink(public_path('InventoryMedias/' . $saved));
    }

    /** Replacing takes the old file off disk; nothing points at it any more. */
    /** @test */
    public function replacing_a_document_deletes_the_one_it_replaced()
    {
        $batch = $this->received(100, 'DOC-REPLACE');

        $this->attach($batch, 'qc_report')->assertStatus(302);
        $first = ProductInventory::find($batch->id)->qc_report;

        $this->attach($batch, 'qc_report')->assertStatus(302);
        $second = ProductInventory::find($batch->id)->qc_report;

        $this->assertNotSame($first, $second, 'a new file is stored');
        $this->assertFileNotExists(public_path('InventoryMedias/' . $first), 'and the old one is gone');
        $this->assertFileExists(public_path('InventoryMedias/' . $second));

        @unlink(public_path('InventoryMedias/' . $second));
    }

    /** @test */
    public function only_the_two_documents_can_be_written_through_this_route()
    {
        $batch = $this->received(100, 'DOC-FIELD');

        $this->attach($batch, 'remarks')->assertStatus(302);

        $this->assertSame('Test batch', ProductInventory::find($batch->id)->remarks,
            'the row is untouched');
    }

    /** @test */
    public function a_document_has_to_be_a_pdf_or_an_image()
    {
        $batch = $this->received(100, 'DOC-TYPE');

        $this->actingAs($this->admin)->post('/admin/inventory/batch-document', [
            'id'    => $batch->id,
            'field' => 'coa',
            'file'  => \Illuminate\Http\UploadedFile::fake()->create('notes.txt', 4),
        ])->assertStatus(302);

        $this->assertSame('', (string) ProductInventory::find($batch->id)->coa);
    }

    /* ──────────────── The packs the entry consumed ──────────────── */

    /**
     * Receiving a batch debits packing stock through PackingStockService,
     * which moves the column and writes a ledger line together. Deleting it
     * has to go back the same way.
     *
     * @test
     */
    public function deleting_a_batch_puts_its_packs_back()
    {
        $packing = $this->packingWithStock(200);
        $batch   = $this->receivedInPacking(1000, 'PK-BACK', $packing, 10);

        $this->assertSame(190, $this->packsInStores($packing), 'the entry took ten packs');

        $this->deleteBatch($batch)->assertStatus(302);

        $this->assertSame(200, $this->packsInStores($packing), 'and the delete gave them back');
    }

    /**
     * The figure and the story it is told by have to move together. A
     * column bumped on its own would leave Packing Stock Adjustment showing
     * a history ending at a balance the column no longer agrees with.
     *
     * @test
     */
    public function the_packs_come_back_through_the_ledger_not_around_it()
    {
        $packing = $this->packingWithStock(500);
        $batch   = $this->receivedInPacking(400, 'PK-LEDGER', $packing, 8);

        $before = $this->packingLines($packing)->count();

        $this->deleteBatch($batch)->assertStatus(302);

        $lines = $this->packingLines($packing);

        $this->assertCount($before + 1, $lines, 'the return is a line of its own');

        $last = $lines->last();

        $this->assertSame('credit', $last->entry_type);
        $this->assertEquals(8, $last->qty);
        $this->assertEquals(
            $this->packsInStores($packing),
            (int) $last->stock_after,
            'the ledger has to come out at what the column holds'
        );
    }

    /**
     * The return is packs coming back, and has to read that way.
     *
     * reverse() copies the original line's label, so without saying
     * otherwise the credit would read "Used on a finished product entry"
     * against stock moving the other way — which is how it looked on the
     * history popup before this was fixed.
     *
     * @test
     */
    public function the_return_does_not_read_as_another_withdrawal()
    {
        $packing = $this->packingWithStock(400);
        $batch   = $this->receivedInPacking(900, 'PK-WORDS', $packing, 9);

        $this->deleteBatch($batch)->assertStatus(302);

        $rows = app(\App\Services\PackingAdjustmentService::class)->history($packing->fresh());
        $last = end($rows);

        $this->assertSame(9, $last['in'], 'packs coming back');
        $this->assertSame(0, $last['out']);
        $this->assertNotContains('Used on', $last['what'], $last['what']);
        $this->assertContains('returned', strtolower($last['what']));
    }

    /**
     * The same line, read by the other two screens that show this ledger.
     * All three ask PackingStockService, so they cannot drift apart.
     *
     * @test
     */
    public function a_use_and_its_return_read_differently_everywhere()
    {
        $out = \App\Services\PackingStockService::describe(
            \App\PackingStockLedger::ENTRY_DEBIT,
            \App\Services\PackingStockService::SOURCE_FINISHED_PRODUCT
        );
        $in = \App\Services\PackingStockService::describe(
            \App\PackingStockLedger::ENTRY_CREDIT,
            \App\Services\PackingStockService::SOURCE_FINISHED_PRODUCT
        );

        $this->assertNotSame($out, $in, 'a use and a return are not the same event');
        $this->assertContains('Used', $out);
        $this->assertContains('returned', $in);

        // A receipt and its deletion, likewise.
        $this->assertNotSame(
            \App\Services\PackingStockService::describe(
                \App\PackingStockLedger::ENTRY_CREDIT,
                \App\Services\PackingStockService::SOURCE_PACKING_RECEIPT
            ),
            \App\Services\PackingStockService::describe(
                \App\PackingStockLedger::ENTRY_DEBIT,
                \App\Services\PackingStockService::SOURCE_PACKING_RECEIPT
            )
        );
    }

    /** @test */
    public function the_return_names_the_entry_it_came_from()
    {
        $packing = $this->packingWithStock(100);
        $batch   = $this->receivedInPacking(250, 'PK-NAMED', $packing, 5);

        $this->deleteBatch($batch)->assertStatus(302);

        $last = $this->packingLines($packing)->last();

        $this->assertEquals($batch->id, $last->reference_id);
        $this->assertEquals('PK-NAMED', $last->reference_no);

        // 'reason' is not a column — PackingStockService folds it into the
        // remark, which is the line Packing Stock Adjustment shows.
        $this->assertContains('deleted', strtolower((string) $last->remarks));
    }

    /** @test */
    public function a_batch_that_consumed_nothing_leaves_packing_stock_alone()
    {
        $packing = $this->packingWithStock(60);
        $before  = $this->packingLines($packing)->count();

        $batch = $this->received(300, 'PK-NONE');

        $this->deleteBatch($batch)->assertStatus(302);

        $this->assertSame(60, $this->packsInStores($packing));
        $this->assertCount($before, $this->packingLines($packing), 'no line for packing never used');
    }

    /**
     * An entry made before the packing ledger existed has no debit to
     * reverse. Its packs still go back — as a credit of their own, rather
     * than being silently dropped.
     *
     * @test
     */
    public function an_entry_older_than_the_ledger_still_gives_its_packs_back()
    {
        $packing = $this->packingWithStock(120);

        $batch = $this->received(500, 'PK-OLD-ENTRY');
        $batch->packing_type_id = $packing->id;
        $batch->packs_consumed  = 6;
        $batch->no_of_packs     = 6;
        /* What the migration gives a row like this: an entry carrying a
           pack count did take those packs out of stores, whether or not a
           ledger existed to say so at the time. */
        $batch->packing_consumption = 1;
        $batch->save();

        // The column alone, the way the old screen moved it — no ledger line.
        \App\PackingType::where('id', $packing->id)->decrement('stock', 6);

        $this->deleteBatch($batch)->assertStatus(302);

        $this->assertSame(120, $this->packsInStores($packing));

        $last = $this->packingLines($packing)->last();

        $this->assertSame('credit', $last->entry_type);
        $this->assertEquals(6, $last->qty);
    }

    /**
     * A batch something has come out of is kept, so its packs stay out too
     * — nothing is handed back on a delete that did not happen.
     *
     * @test
     */
    public function a_refused_delete_does_not_hand_the_packs_back()
    {
        $packing = $this->packingWithStock(300);
        $batch   = $this->receivedInPacking(1000, 'PK-HELD', $packing, 20);

        // Stock has gone out of it, which is what holds a batch.
        $batch->remaining_stock = 400;
        $batch->save();

        $this->deleteBatch($batch)->assertStatus(302);

        $this->assertNotNull(ProductInventory::find($batch->id), 'the batch is kept');
        $this->assertSame(280, $this->packsInStores($packing), 'so the packs stay out');
    }

    /* ─────────────────────────── Helpers ─────────────────────────── */

    /** A packing type with packs in stores, received the way the screen does. */
    private function packingWithStock($packs)
    {
        $packing = new \App\PackingType();
        $packing->name               = 'BD Pack ' . uniqid();
        $packing->tare_weight        = 0;
        $packing->price              = 0;
        $packing->stock              = 0;
        $packing->lab_sample         = 0;
        $packing->additional_packing = 0;
        $packing->status             = 1;
        $packing->save();

        $this->actingAs($this->admin);

        \App\PackingSizeInventory::createPMInventory([
            'packing_type_id' => $packing->id,
            'incoming_date'   => date('Y-m-d'),
            'stock'           => $packs,
            'remarks'         => '',
        ]);

        return $packing->fresh();
    }

    /** A batch received in that packing, debiting it the way the form does. */
    private function receivedInPacking($qty, $batchNo, \App\PackingType $packing, $packs)
    {
        $batch = $this->received($qty, $batchNo);

        $batch->packing_type_id     = $packing->id;
        $batch->packs_consumed      = $packs;
        $batch->no_of_packs         = $packs;
        $batch->net_fill_size       = $packs > 0 ? round($qty / $packs, 3) : 0;
        // Ours, so the packs really did leave stores.
        $batch->packing_consumption = 1;
        $batch->save();

        \App\Services\PackingStockService::debit($packing->id, $packs, [
            'source'       => \App\Services\PackingStockService::SOURCE_FINISHED_PRODUCT,
            'reference'    => $batch,
            'reference_no' => $batchNo,
        ]);

        return $batch->fresh();
    }

    /* ─────────── Packing that was never ours ─────────── */

    /**
     * An entry made against the supplier's own packing gives nothing back.
     *
     * The batch still carries a packing type and a pack count — that is
     * what the material arrived in, and it is recorded either way. What
     * it does not carry is a debit against our stores, so crediting them
     * on delete would invent packs nobody gave out.
     *
     * @test
     */
    public function deleting_an_entry_that_consumed_no_packing_gives_nothing_back()
    {
        $packing = $this->packingWithStock(400);
        $batch   = $this->receivedInPacking(900, 'PK-NOT-OURS-DEL', $packing, 9);

        // The same entry, but against packing that was never ours.
        \App\PackingStockLedger::where('reference_id', $batch->id)->delete();
        \App\PackingType::where('id', $packing->id)->update(['stock' => 400]);
        $batch->packing_consumption = 0;
        $batch->save();

        $before = $this->packsInStores($packing);
        $lines  = $this->packingLines($packing);

        $this->deleteBatch($batch)->assertStatus(302);

        $this->assertSame($before, $this->packsInStores($packing), 'stores untouched');
        $this->assertCount($lines->count(), $this->packingLines($packing), 'no line written');
    }

    /** The batch still goes, of course — only the packing is left alone. */
    /** @test */
    public function the_entry_itself_is_still_deleted()
    {
        $packing = $this->packingWithStock(400);
        $batch   = $this->receivedInPacking(900, 'PK-NOT-OURS-GONE', $packing, 9);

        \App\PackingStockLedger::where('reference_id', $batch->id)->delete();
        $batch->packing_consumption = 0;
        $batch->save();

        $this->deleteBatch($batch)->assertStatus(302);

        $this->assertNull(\App\ProductInventory::find($batch->id));
    }

    private function packsInStores(\App\PackingType $packing)
    {
        return (int) \App\PackingType::where('id', $packing->id)->value('stock');
    }

    private function packingLines(\App\PackingType $packing)
    {
        return \App\PackingStockLedger::where('packing_type_id', $packing->id)
            ->orderBy('id')
            ->get();
    }


    /** Posts a small PDF as one of the batch's documents. */
    private function attach(ProductInventory $batch, $field)
    {
        return $this->actingAs($this->admin)->post('/admin/inventory/batch-document', [
            'id'    => $batch->id,
            'field' => $field,
            'file'  => \Illuminate\Http\UploadedFile::fake()->create('report.pdf', 12, 'application/pdf'),
        ]);
    }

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
