<?php

namespace Tests\Feature;

use App\Mail\DynamicMail;
use App\Product;
use App\ProductInventory;
use App\PurchaseOrder;
use App\PurchaseOrderItem;
use App\SaleInvoice;
use App\SaleInvoiceItem;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\MakesRfdBatches;
use Tests\TestCase;

/**
 * Bill Ready → Add Transport: the dispatch email and its COAs.
 *
 * A dispatch covers whatever is on the lorry, which is routinely several
 * products out of several batches. Two things are held down here: every
 * line of every invoice reaches the email, and the certificate for each
 * batch that actually went out is attached to it — once, named for the
 * batch rather than for the file on disk.
 */
class DispatchCoaEmailTest extends TestCase
{
    use DatabaseTransactions;
    use MakesRfdBatches;

    /** @var \App\User */
    private $admin;

    /** @var \App\Product */
    private $product;

    /** @var array absolute paths written by this test, removed after it */
    private $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin   = User::where('type', 'admin')->where('status', 1)->firstOrFail();
        $this->product = Product::where('status', 1)->firstOrFail();

        Mail::fake();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    /* ─────────────────────────── The COAs ─────────────────────────── */

    /** @test */
    public function the_coa_of_each_dispatched_batch_is_attached()
    {
        $first  = $this->batchWithCoa(100, 'COA-B1');
        $second = $this->batchWithCoa(100, 'COA-B2');

        $invoice = $this->invoice([[$first, 10], [$second, 20]]);

        $this->dispatch($invoice);

        $names = $this->attachmentNames();

        $this->assertCount(2, $names, 'one per batch');
        $this->assertContains('COA-COA-B1.pdf', $names);
        $this->assertContains('COA-COA-B2.pdf', $names);
    }

    /** Named for the batch — the stored filename tells a dealer nothing. */
    /** @test */
    public function an_attachment_is_named_after_its_batch()
    {
        $batch = $this->batchWithCoa(100, 'BN-7788');

        $this->dispatch($this->invoice([[$batch, 5]]));

        $this->assertSame(['COA-BN-7788.pdf'], $this->attachmentNames());
    }

    /** @test */
    public function one_batch_on_two_lines_is_attached_once()
    {
        $batch = $this->batchWithCoa(100, 'COA-SAME');

        // The same drum filling two lines of the same invoice.
        $this->dispatch($this->invoice([[$batch, 10], [$batch, 15]]));

        $this->assertSame(['COA-COA-SAME.pdf'], $this->attachmentNames());
    }

    /** @test */
    public function a_batch_with_no_coa_contributes_nothing_and_the_email_still_goes()
    {
        $withCoa = $this->batchWithCoa(100, 'COA-HAS');
        $without = $this->rfdBatch($this->product->id, 100, 'COA-NONE');

        $this->dispatch($this->invoice([[$withCoa, 10], [$without, 10]]));

        $this->assertSame(['COA-COA-HAS.pdf'], $this->attachmentNames());
        Mail::assertSent(DynamicMail::class);
    }

    /** @test */
    public function a_dispatch_with_no_coa_at_all_still_sends()
    {
        $batch = $this->rfdBatch($this->product->id, 100, 'COA-BARE');

        $this->dispatch($this->invoice([[$batch, 10]]));

        $this->assertSame([], $this->attachmentNames());
        Mail::assertSent(DynamicMail::class);
    }

    /** A line carrying only a typed batch number points at no row. */
    /** @test */
    public function a_line_with_no_batch_reference_contributes_nothing()
    {
        $invoice = $this->invoice([]);

        $line = new SaleInvoiceItem();
        $line->sale_invoice_id        = $invoice->id;
        $line->purchase_order_item_id = $this->orderItem->id;
        $line->product_id             = $this->product->id;
        $line->batch_no               = 'TYPED-IN';
        $line->qty                    = 10;
        $line->price                  = 0;
        $line->subtotal               = 0;
        $line->save();

        $this->dispatch($invoice);

        $this->assertSame([], $this->attachmentNames());
    }

    /* ───────────────── Every line reaches the email ───────────────── */

    /**
     * The bug this sat on: the email loaded `item`, a hasOne, so an invoice
     * carrying several lines put one of them in the email and dropped the
     * rest. A dispatch of three products listed one.
     *
     * @test
     */
    public function every_line_of_the_invoice_reaches_the_email()
    {
        $other = Product::where('status', 1)->where('id', '!=', $this->product->id)->firstOrFail();

        $a = $this->batchWithCoa(100, 'COA-M1');
        $b = $this->rfdBatch($other->id, 100, 'COA-M2');

        $invoice = $this->invoice([[$a, 10]]);
        $this->line($invoice, $b, 20, $other->id);

        $this->dispatch($invoice);

        $items    = $this->mailData()['dispatched_items'];
        $products = array_column($items, 'product_name');

        $this->assertCount(2, $items, 'both products are listed');
        $this->assertContains($this->product->product_name, $products);
        $this->assertContains($other->product_name, $products);
    }

    /** @test */
    public function the_email_names_the_batches_whose_coa_went_with_it()
    {
        $batch = $this->batchWithCoa(100, 'COA-NAMED');

        $this->dispatch($this->invoice([[$batch, 10]]));

        $this->assertSame(['COA-NAMED'], $this->mailData()['coa_batches']);
    }

    /* ─────────────────────────── Helpers ─────────────────────────── */

    /** @var \App\PurchaseOrderItem */
    private $orderItem;

    /** An RFD batch with a COA file actually on disk. */
    private function batchWithCoa($qty, $batchNo)
    {
        $batch = $this->rfdBatch($this->product->id, $qty, $batchNo);

        $name = 'coa-test-' . uniqid() . '.pdf';
        $path = public_path('InventoryMedias/' . $name);

        file_put_contents($path, "%PDF-1.4\n%%EOF\n");
        $this->files[] = $path;

        $batch->coa = $name;
        $batch->save();

        return $batch->fresh();
    }

    /** A dealer PO with one approved line, made once per test. */
    private function order()
    {
        if ($this->orderItem) {
            return $this->orderItem;
        }

        $orderId = DB::table('purchase_orders')->insertGetId([
            'action' => 'dealer', 'po_status' => 'approved', 'dealer_id' => 1,
            'customer_purchase_order_no' => '', 'po_ref_no' => 0,
            'po_ref_no_string' => 'PO-COA-' . uniqid(), 'mode' => '',
            'price' => 0, 'dealer_price' => 0, 'payment_term_type' => '', 'payment_term' => '',
            'payment_discount_per' => 0, 'payment_discount' => 0, 'corporate_discount_per' => 0,
            'corporate_discount' => 0, 'gst_per' => 18, 'gst' => 0, 'grand_total' => 0,
            'remarks' => '', 'comments' => '', 'reason' => '', 'edited_by' => '',
            'order_placed_by' => '', 'edited_by_id' => 0, 'po_date' => date('Y-m-d'),
            'trader_po' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $itemId = DB::table('purchase_order_items')->insertGetId([
            'purchase_order_id' => $orderId, 'product_id' => $this->product->id,
            'qty' => 1000, 'actual_qty' => 1000, 'dispatched_qty' => 0, 'comments' => '',
            'inherit_type' => '', 'dealer_qty_discount' => 0, 'dealer_special_discount' => 0,
            'batch_out_duration' => '', 'rm_cost' => 0, 'formulation_cost' => 0,
            'packing_cost' => 0, 'total_product_cost' => 0, 'dp_calculation_cost' => 0,
            'company_mark_up' => 0, 'dealer_price' => 0, 'dealer_markup' => 0, 'freight' => 0,
            'market_price' => 100, 'net_price' => 100, 'product_price' => 100, 'spsod' => 0,
            'item_action' => '', 'customer_discounts' => '',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->orderItem = PurchaseOrderItem::findOrFail($itemId);
    }

    /** An invoice sitting at Bill Ready, with a line per [batch, qty]. */
    private function invoice(array $lines)
    {
        $item = $this->order();

        $invoice = new SaleInvoice();
        $invoice->purchase_order_id = $item->purchase_order_id;
        $invoice->dealer_id         = 1;
        $invoice->gst_per           = 18;
        $invoice->do_number         = 1;
        $invoice->do_ref_no         = '1/2026-27';
        $invoice->dealer_invoice_no = 'INV-' . uniqid();
        $invoice->save();

        foreach ($lines as $pair) {
            $this->line($invoice, $pair[0], $pair[1]);
        }

        return $invoice;
    }

    private function line(SaleInvoice $invoice, ProductInventory $batch, $qty, $productId = null)
    {
        $line = new SaleInvoiceItem();
        $line->sale_invoice_id        = $invoice->id;
        $line->purchase_order_item_id = $this->order()->id;
        $line->product_id             = $productId ?: $this->product->id;
        $line->batch_ref              = 'inventory:' . $batch->id;
        $line->batch_no               = $batch->supplier_batch_no;
        $line->qty                    = $qty;
        $line->price                  = 0;
        $line->subtotal               = 0;
        $line->save();

        return $line;
    }

    private function dispatch(SaleInvoice $invoice)
    {
        return $this->actingAs($this->admin)->post('/admin/update-bulk-transport-details', [
            'sale_invoice_ids' => (string) $invoice->id,
            'dealer_id'        => $invoice->dealer_id,
            'transport_name'   => 'Test Roadways',
            'lr_no'            => 'LR-' . uniqid(),
            'dispatch_date'    => date('Y-m-d'),
        ]);
    }

    /** The data the dispatch mailable was built with. */
    private function mailData()
    {
        $data = null;

        Mail::assertSent(DynamicMail::class, function ($mail) use (&$data) {
            $data = $mail->mailData;

            return true;
        });

        return $data ?: [];
    }

    private function attachmentNames()
    {
        $names = [];

        foreach (array_get($this->mailData(), '_attachments', []) as $attachment) {
            $names[] = is_array($attachment) ? $attachment['as'] : basename($attachment);
        }

        sort($names);

        return $names;
    }
}
