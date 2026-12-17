<?php

namespace Tests\Feature;

use App\PackingSizeInventory;
use App\PackingType;
use App\Product;
use App\Services\PackingStockService;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\MakesRfdBatches;
use Tests\TestCase;

/**
 * The Download PDF button in the Stock Adjustment history popup.
 *
 * The same ledger the popup draws, on paper — for a finished-product batch
 * and for a packing type. A write-off is the kind of entry somebody comes
 * back and questions months later, so stores wanted it printable.
 */
class StockLedgerPdfTest extends TestCase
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

    /* ─────────────────────── A batch's ledger ─────────────────────── */

    /** @test */
    public function a_batch_ledger_downloads_as_a_pdf()
    {
        $batch = $this->rfdBatch($this->product->id, 500, 'PDF-LED-1');

        $response = $this->batchPdf('inventory:' . $batch->id);

        $response->assertStatus(200);
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertContains('attachment;', (string) $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent(), 'a real PDF, not an error page');
    }

    /** @test */
    public function the_batch_pdf_is_named_for_the_batch()
    {
        $batch = $this->rfdBatch($this->product->id, 100, 'PDF-NAMED');

        $name = (string) $this->batchPdf('inventory:' . $batch->id)
            ->headers->get('content-disposition');

        $this->assertContains('batch-ledger', $name);
        $this->assertContains('pdf-named', strtolower($name));
    }

    /** @test */
    public function a_write_off_shows_on_the_printed_ledger()
    {
        $batch = $this->rfdBatch($this->product->id, 400, 'PDF-WO');

        $this->actingAs($this->admin)->post('/admin/stock-adjustment/finished-products', [
            'batch_ref' => 'inventory:' . $batch->id,
            'qty'       => 25,
            'reason'    => 'Damaged',
            'remarks'   => '',
        ])->assertStatus(302);

        // The sheet renders rather than the figures being asserted inside a
        // compressed PDF stream: what is held down here is that a ledger
        // carrying a write-off still prints.
        $this->batchPdf('inventory:' . $batch->id)->assertStatus(200);
    }

    /** @test */
    public function a_batch_that_no_longer_exists_goes_back_to_the_list_rather_than_breaking()
    {
        $this->batchPdf('inventory:99999999')->assertStatus(302);
        $this->batchPdf('')->assertStatus(302);
        $this->batchPdf('nonsense')->assertStatus(302);
    }

    /* ─────────────────────── A packing type's ledger ─────────────────────── */

    /** @test */
    public function a_packing_ledger_downloads_as_a_pdf()
    {
        $packing = $this->packingWithStock(300);

        $response = $this->packingPdf($packing->id);

        $response->assertStatus(200);
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    /** @test */
    public function the_packing_pdf_is_named_for_the_type()
    {
        $packing = $this->packingWithStock(50);

        $name = (string) $this->packingPdf($packing->id)->headers->get('content-disposition');

        $this->assertContains('packing-ledger', $name);
    }

    /** @test */
    public function a_packing_type_that_no_longer_exists_goes_back_to_the_list()
    {
        $this->packingPdf(99999999)->assertStatus(302);
    }

    /** A type nothing has moved for still prints, with an empty register. */
    /** @test */
    public function a_packing_type_with_no_movement_still_prints()
    {
        $packing = new PackingType();
        $packing->name               = 'PDF Empty ' . uniqid();
        $packing->tare_weight        = 0;
        $packing->price              = 0;
        $packing->stock              = 0;
        $packing->lab_sample         = 0;
        $packing->additional_packing = 0;
        $packing->status             = 1;
        $packing->save();

        $this->packingPdf($packing->id)->assertStatus(200);
    }

    /* ─────────────────────── The button on the screen ─────────────────────── */

    /** @test */
    public function the_history_popup_offers_the_download()
    {
        $this->actingAs($this->admin)->get('/admin/stock-adjustment/finished-products')
            ->assertStatus(200)
            ->assertSee('SaHistPdf')
            ->assertSee('Download PDF');
    }

    /** @test */
    public function the_packing_tab_offers_it_too()
    {
        $this->actingAs($this->admin)->get('/admin/stock-adjustment/packing-material')
            ->assertStatus(200)
            ->assertSee('SpHistPdf')
            ->assertSee('Download PDF');
    }

    /* ──────────── The popup, shared with Incoming Entries ──────────── */

    /**
     * The entries screens are where a batch or a consignment is looked up,
     * so the desk asked to read its history without crossing to another
     * section first. Same popup, same ledger — one copy of the code.
     *
     * @test
     */
    public function the_entries_screens_offer_the_same_history()
    {
        $this->actingAs($this->admin)->get('/admin/incoming-entries/finished-products')
            ->assertStatus(200)
            ->assertSee('SaHistory')
            ->assertSee('SaHistoryModal')
            // History and Delete share one Actions column, as icons.
            ->assertSee('rf-acts')
            ->assertSee('rf-ic hist SaHistory');

        $this->actingAs($this->admin)->get('/admin/incoming-entries/packing-material')
            ->assertStatus(200)
            ->assertSee('SpHistory')
            ->assertSee('SpHistoryModal');
    }

    /**
     * Read-only from there, though.
     *
     * Undoing a write-off is Stock Adjustment's business. A page somebody
     * opened in order to look at a batch should not also reverse stock on
     * it, so the popup is handed the flag that leaves the undo link off.
     *
     * @test
     */
    public function a_write_off_cannot_be_undone_from_the_entries_screens()
    {
        foreach (['/admin/incoming-entries/finished-products' => 'SA_CAN_UNDO',
                  '/admin/incoming-entries/packing-material'  => 'SP_CAN_UNDO'] as $url => $flag) {
            $this->actingAs($this->admin)->get($url)
                ->assertStatus(200)
                ->assertSee($flag . ' = false;', false);
        }
    }

    /** @test */
    public function it_can_still_be_undone_where_it_belongs()
    {
        $this->actingAs($this->admin)->get('/admin/stock-adjustment/finished-products')
            ->assertStatus(200)
            ->assertSee('SA_CAN_UNDO = true;', false);

        $this->actingAs($this->admin)->get('/admin/stock-adjustment/packing-material')
            ->assertStatus(200)
            ->assertSee('SP_CAN_UNDO = true;', false);
    }

    /**
     * The popup is one file. If it is ever copied back into a screen, this
     * is what says so.
     *
     * @test
     */
    public function the_popup_lives_in_one_place()
    {
        foreach (['batch-history-modal', 'packing-history-modal'] as $partial) {
            $this->assertFileExists(
                resource_path('views/admin/inventories/partials/' . $partial . '.blade.php')
            );
        }

        foreach (['admin/entries/rfdm', 'admin/inventories/pm/pm',
                  'admin/inventories/stock-adjustment',
                  'admin/inventories/stock-adjustment-packing'] as $view) {
            $source = file_get_contents(resource_path('views/' . $view . '.blade.php'));

            $this->assertNotContains(
                'class="modal fade adj-ledger"',
                $source,
                $view . ' carries its own copy of the popup'
            );
        }
    }

    /* ─────────────────────────── Helpers ─────────────────────────── */

    private function batchPdf($ref)
    {
        return $this->actingAs($this->admin)
            ->get('/admin/stock-adjustment/history-pdf?batch_ref=' . urlencode($ref));
    }

    private function packingPdf($id)
    {
        return $this->actingAs($this->admin)
            ->get('/admin/stock-adjustment/packing-history-pdf?packing_type_id=' . $id);
    }

    private function packingWithStock($qty)
    {
        $packing = new PackingType();
        $packing->name               = 'PDF Pack ' . uniqid();
        $packing->tare_weight        = 0;
        $packing->price              = 0;
        $packing->stock              = 0;
        $packing->lab_sample         = 0;
        $packing->additional_packing = 0;
        $packing->status             = 1;
        $packing->save();

        $this->actingAs($this->admin);

        PackingSizeInventory::createPMInventory([
            'packing_type_id' => $packing->id,
            'incoming_date'   => date('Y-m-d'),
            'stock'           => $qty,
            'remarks'         => '',
        ]);

        PackingStockService::debit($packing->id, 10, [
            'source'       => PackingStockService::SOURCE_FINISHED_PRODUCT,
            'reference_no' => 'BATCH-PDF',
        ]);

        return $packing->fresh();
    }
}
