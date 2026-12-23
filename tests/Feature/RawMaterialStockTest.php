<?php

namespace Tests\Feature;

use App\RawMaterial;
use App\RawMaterialInventory;
use App\RawMaterialStockLedger;
use App\Services\RawMaterialAdjustmentService;
use App\Services\RawMaterialStockService;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * The raw material ledger, and the screens that read it.
 *
 * The thing worth pinning down is the one that was wrong before: the
 * stock figure used to move with nothing written down beside it. Every
 * test here checks the balance and the ledger line together, because a
 * balance that moves without a line is exactly the bug this module was
 * built to end.
 */
class RawMaterialStockTest extends TestCase
{
    use DatabaseTransactions;

    private function admin()
    {
        return User::where('type', 'admin')->first();
    }

    private function material($stock = 0)
    {
        $material = new RawMaterial;
        $material->name          = 'TEST RM ' . uniqid();
        $material->coding        = 'TRM' . rand(1000, 9999);
        $material->price         = 100;
        $material->shelf_life    = 12;
        $material->opening_stock = 0;
        $material->current_stock = $stock;
        $material->status        = 1;
        $material->save();

        return $material;
    }

    private function batch(RawMaterial $material, $qty = 500)
    {
        $batch = new RawMaterialInventory;
        $batch->raw_material_id   = $material->id;
        $batch->incoming_date     = date('Y-m-d');
        $batch->serial_no         = 'RM-T' . rand(10000, 99999);
        $batch->batch_no          = 'BN-RM-T' . rand(10000, 99999);
        $batch->supplier_batch_no = 'SUP-' . rand(10000, 99999);
        $batch->stock             = $qty;
        $batch->remaining_stock   = $qty;
        $batch->status            = 'Incoming Material';
        $batch->added_by          = $this->admin()->id;
        $batch->save();

        return $batch;
    }

    /* ─────────────── The service ─────────────── */

    public function testCreditMovesTheBalanceAndWritesALine()
    {
        $material = $this->material(0);
        $batch    = $this->batch($material, 500);

        $line = RawMaterialStockService::credit($material->id, 500, [
            'source'    => RawMaterialStockService::SOURCE_INCOMING,
            'batch'     => $batch,
            'reference' => $batch,
        ]);

        $this->assertEquals(500, RawMaterial::find($material->id)->current_stock);
        $this->assertEquals('credit', $line->entry_type);
        $this->assertEquals(0, $line->stock_before);
        $this->assertEquals(500, $line->stock_after);
        $this->assertEquals($batch->id, $line->raw_material_inventory_id);
        $this->assertEquals($batch->supplier_batch_no, $line->batch_no);
    }

    public function testDebitTakesStockOut()
    {
        $material = $this->material(500);

        $line = RawMaterialStockService::debit($material->id, 120, [
            'source' => RawMaterialStockService::SOURCE_PRODUCTION,
        ]);

        $this->assertEquals(380, RawMaterial::find($material->id)->current_stock);
        $this->assertEquals(380, $line->stock_after);
    }

    public function testDebitRefusesToGoBelowZero()
    {
        $material = $this->material(10);

        $this->expectException(\Exception::class);

        RawMaterialStockService::debit($material->id, 50, [
            'source' => RawMaterialStockService::SOURCE_PRODUCTION,
        ]);
    }

    public function testNothingMovesWhenADebitIsRefused()
    {
        $material = $this->material(10);

        try {
            RawMaterialStockService::debit($material->id, 50, []);
        } catch (\Exception $e) {
            // Expected — what matters is that the balance did not move.
        }

        $this->assertEquals(10, RawMaterial::find($material->id)->current_stock);
        $this->assertEquals(0, RawMaterialStockLedger::forMaterial($material->id)->count());
    }

    public function testAZeroOrNegativeQtyIsRefused()
    {
        $material = $this->material(100);

        foreach ([0, -5] as $qty) {
            try {
                RawMaterialStockService::credit($material->id, $qty, []);
                $this->fail('A qty of ' . $qty . ' should not have been accepted.');
            } catch (\Exception $e) {
                $this->assertContains('greater than zero', $e->getMessage());
            }
        }
    }

    /**
     * Direction matters: material going out to production and the same
     * material coming back read differently, even though they share a
     * source.
     */
    public function testDescribeReadsByDirection()
    {
        $this->assertEquals(
            'Issued to production',
            RawMaterialStockService::describe('debit', RawMaterialStockService::SOURCE_PRODUCTION)
        );
        $this->assertEquals(
            'Returned from production',
            RawMaterialStockService::describe('credit', RawMaterialStockService::SOURCE_PRODUCTION)
        );
    }

    /* ─────────────── Entries ─────────────── */

    public function testAnIncomingEntryCreditsTheLedger()
    {
        $material = $this->material(0);

        $this->actingAs($this->admin());

        $id = RawMaterialInventory::createRMInventory([
            'raw_material_id'   => $material->id,
            'stock'             => 250,
            'supplier_batch_no' => 'SUP-' . rand(10000, 99999),
            'remarks'           => 'test entry',
            'incoming_date'     => date('Y-m-d'),
        ]);

        $this->assertEquals(250, RawMaterial::find($material->id)->current_stock);

        $line = RawMaterialStockLedger::forMaterial($material->id)->credits()->first();

        $this->assertNotNull($line, 'An incoming entry has to write a ledger line.');
        $this->assertEquals($id, $line->raw_material_inventory_id);
        $this->assertEquals(250, $line->qty);
    }

    public function testDeletingAnEntryTakesItsStockBackOut()
    {
        $material = $this->material(0);

        $this->actingAs($this->admin());

        $id = RawMaterialInventory::createRMInventory([
            'raw_material_id'   => $material->id,
            'stock'             => 300,
            'supplier_batch_no' => 'SUP-' . rand(10000, 99999),
            'remarks'           => '',
            'incoming_date'     => date('Y-m-d'),
        ]);

        $this->assertEquals(300, RawMaterial::find($material->id)->current_stock);

        $this->get('/admin/delete-rm-entry/' . $id);

        $this->assertEquals(0, RawMaterial::find($material->id)->current_stock);
        $this->assertNull(RawMaterialInventory::find($id));
        // Both lines stay on the book: the entry, and the line undoing it.
        $this->assertEquals(2, RawMaterialStockLedger::forMaterial($material->id)->count());
    }

    /** A batch that has been drawn from cannot have its receipt deleted. */
    public function testDeletingARawMaterialEntryIsRefusedOnceDrawnFrom()
    {
        $material = $this->material(0);

        $this->actingAs($this->admin());

        $id = RawMaterialInventory::createRMInventory([
            'raw_material_id'   => $material->id,
            'stock'             => 300,
            'supplier_batch_no' => 'SUP-' . rand(10000, 99999),
            'remarks'           => '',
            'incoming_date'     => date('Y-m-d'),
        ]);

        app(RawMaterialAdjustmentService::class)->reduce($id, [
            'qty'     => 50,
            'reason'  => 'Damaged',
            'remarks' => '',
        ]);

        $this->get('/admin/delete-rm-entry/' . $id);

        $this->assertNotNull(RawMaterialInventory::find($id), 'The entry should still be there.');
        $this->assertEquals(250, RawMaterial::find($material->id)->current_stock);
    }

    /* ─────────────── Write-offs ─────────────── */

    public function testWritingOffMovesBothTheBatchAndTheMaterial()
    {
        $material = $this->material(500);
        $batch    = $this->batch($material, 500);

        $this->actingAs($this->admin());

        app(RawMaterialAdjustmentService::class)->reduce($batch->id, [
            'qty'     => 75,
            'reason'  => 'Damaged',
            'remarks' => 'drum leaked',
        ]);

        $this->assertEquals(425, RawMaterial::find($material->id)->current_stock);
        $this->assertEquals(425, RawMaterialInventory::find($batch->id)->remaining_stock);
    }

    public function testWritingOffMoreThanTheBatchHoldsIsRefused()
    {
        $material = $this->material(500);
        $batch    = $this->batch($material, 100);

        $this->actingAs($this->admin());

        $this->expectException(ValidationException::class);

        app(RawMaterialAdjustmentService::class)->reduce($batch->id, [
            'qty'    => 150,
            'reason' => 'Damaged',
        ]);
    }

    public function testOtherInsistsOnARemark()
    {
        $material = $this->material(500);
        $batch    = $this->batch($material, 500);

        $this->actingAs($this->admin());

        $this->expectException(ValidationException::class);

        app(RawMaterialAdjustmentService::class)->reduce($batch->id, [
            'qty'     => 10,
            'reason'  => 'Other',
            'remarks' => '',
        ]);
    }

    public function testAWriteOffCanBeUndoneOnce()
    {
        $material = $this->material(500);
        $batch    = $this->batch($material, 500);

        $this->actingAs($this->admin());

        $line = app(RawMaterialAdjustmentService::class)->reduce($batch->id, [
            'qty'    => 60,
            'reason' => 'Damaged',
        ]);

        app(RawMaterialAdjustmentService::class)->undo($line->id);

        $this->assertEquals(500, RawMaterial::find($material->id)->current_stock);
        $this->assertEquals(500, RawMaterialInventory::find($batch->id)->remaining_stock);

        // Twice would create stock out of nothing.
        $this->expectException(ValidationException::class);
        app(RawMaterialAdjustmentService::class)->undo($line->id);
    }

    /** The popup's balance is the batch's own, not the whole material's. */
    public function testHistoryRunsTheBatchBalanceNotTheMaterialBalance()
    {
        $material = $this->material(0);
        $other    = $this->batch($material, 1000);
        RawMaterialStockService::credit($material->id, 1000, ['batch' => $other]);

        $batch = $this->batch($material, 200);
        RawMaterialStockService::credit($material->id, 200, [
            'source' => RawMaterialStockService::SOURCE_INCOMING,
            'batch'  => $batch,
        ]);

        $rows = app(RawMaterialAdjustmentService::class)->history($batch);

        $this->assertCount(1, $rows);
        // 200, not the 1,200 the material holds.
        $this->assertEquals(200, $rows[0]['balance']);
    }

    /* ─────────────── The screens ─────────────── */

    public function testTheThreeScreensOpen()
    {
        $this->actingAs($this->admin());

        foreach ([
            '/admin/incoming-entries/raw-material',
            '/admin/current-stock/raw-material',
            '/admin/movement-analysis/raw-material',
            '/admin/stock-adjustment/raw-material',
        ] as $url) {
            $this->get($url)->assertStatus(200);
        }
    }

    /** The old address still works, so saved links do not break. */
    public function testTheOldEntryUrlRedirects()
    {
        $this->actingAs($this->admin());

        $this->get('/admin/entry/rm')
             ->assertRedirect('/admin/incoming-entries/raw-material');
    }

    public function testMovementAnalysisReadsTheLedger()
    {
        $material = $this->material(0);
        $batch    = $this->batch($material, 400);

        $this->actingAs($this->admin());

        RawMaterialStockService::credit($material->id, 400, [
            'source' => RawMaterialStockService::SOURCE_INCOMING,
            'batch'  => $batch,
        ]);
        RawMaterialStockService::debit($material->id, 150, [
            'source' => RawMaterialStockService::SOURCE_PRODUCTION,
            'batch'  => $batch,
        ]);

        $report = app(\App\Services\RawMaterialMovementAnalysisService::class)
            ->generate($material->id, date('Y-m-d'), date('Y-m-d'));

        $this->assertEquals(400, $report['total_in']);
        $this->assertEquals(150, $report['total_out']);
        $this->assertEquals(250, $report['closing']);
        $this->assertTrue($report['tallies']);
    }

    public function testCurrentStockListsTheBatchesUnderTheMaterial()
    {
        $material = $this->material(500);
        $batch    = $this->batch($material, 500);

        $report = app(\App\Services\RawMaterialCurrentStockService::class)->generate($material->id);

        $this->assertCount(1, $report['materials']);
        $this->assertEquals(500, $report['materials'][0]['stock']);
        $this->assertCount(1, $report['materials'][0]['batches']);
        $this->assertEquals(0.0, $report['materials'][0]['unbatched']);
    }

    /** Stock no batch accounts for is carried, not quietly dropped. */
    public function testCurrentStockCarriesUnbatchedStock()
    {
        $material = $this->material(800);
        $this->batch($material, 500);

        $report = app(\App\Services\RawMaterialCurrentStockService::class)->generate($material->id);

        $this->assertEquals(300.0, $report['materials'][0]['unbatched']);
    }

    /* ─────────────── The form ─────────────── */

    public function testRawMaterialIsOfferedInTheTypeDropdown()
    {
        $this->actingAs($this->admin());

        $this->get('/admin/add-incoming-material')
             ->assertStatus(200)
             ->assertSee('Raw Material');
    }

    /**
     * COA and the internal QC report are asked for; packing details and
     * Allowed For are not — raw material does not carry either.
     */
    public function testTheRawMaterialFormAsksForDocumentsButNotPacking()
    {
        $this->actingAs($this->admin());

        // The form fetches this block by ajax, so the request has to carry
        // the header Request::ajax() looks for — the action answers
        // nothing at all otherwise.
        $html = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
                     ->post('/admin/append-material-details', ['type' => 'RM'])
                     ->json('view');

        $this->assertContains('name="coa"', $html);
        $this->assertContains('name="qc_report"', $html);
        $this->assertNotContains('name="final_packing_type"', $html);
        $this->assertNotContains('name="used_in_sample"', $html);
    }
}
