<?php

namespace Tests\Feature;

use App\PackingSizeInventory;
use App\PackingStockLedger;
use App\PackingType;
use App\Services\PackingReceiptService;
use App\Services\PackingStockService;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Deleting a consignment on Incoming Packing Materials.
 *
 * The same offer Ready For Dispatch Material makes: a receipt typed in by
 * mistake can be taken back out while nothing has used it, and once
 * something has, it stays.
 *
 * Packing has no batches, so "nothing has used it" is a question about the
 * pool: a consignment can go only while nothing at all has left its type
 * since it arrived. Then the packs it brought in are provably still there.
 */
class PackingReceiptDeleteTest extends TestCase
{
    use DatabaseTransactions;

    /** @var \App\User */
    private $admin;

    /** @var \App\PackingType */
    private $packing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::where('type', 'admin')->where('status', 1)->firstOrFail();

        $this->packing = new PackingType();
        $this->packing->name               = 'Del Test Pack ' . uniqid();
        $this->packing->tare_weight        = 0;
        $this->packing->price              = 0;
        $this->packing->stock              = 0;
        $this->packing->lab_sample         = 0;
        $this->packing->additional_packing = 0;
        $this->packing->status             = 1;
        $this->packing->save();
    }

    /* ─────────────────────── While nothing has moved ─────────────────────── */

    /** @test */
    public function an_untouched_consignment_can_be_deleted()
    {
        $receipt = $this->receive(500);

        $this->assertNull($this->service()->blockedReason($receipt));

        $this->deleteReceipt($receipt)->assertStatus(302);

        $this->assertNull(PackingSizeInventory::find($receipt->id), 'the row is gone');
        $this->assertSame(0, $this->stock(), 'and the packs went with it');
    }

    /** @test */
    public function deleting_reverses_the_ledger_rather_than_erasing_it()
    {
        $receipt = $this->receive(500);

        $this->deleteReceipt($receipt)->assertStatus(302);

        $lines = $this->ledger();

        $this->assertCount(2, $lines, 'the receipt and its withdrawal both stand');
        $this->assertSame(PackingStockLedger::ENTRY_CREDIT, $lines->first()->entry_type);
        $this->assertSame(PackingStockLedger::ENTRY_DEBIT, $lines->last()->entry_type);
        $this->assertSame(500, $lines->last()->qty);
        $this->assertSame(0, $lines->last()->stock_after);
    }

    /** One consignment going does not disturb another. */
    /** @test */
    public function the_other_consignments_of_the_type_are_left_alone()
    {
        $first  = $this->receive(300);
        $second = $this->receive(200);

        $this->assertSame(500, $this->stock());

        // The later one is removable; nothing has gone out since it arrived.
        $this->deleteReceipt($second)->assertStatus(302);

        $this->assertSame(300, $this->stock());
        $this->assertNotNull(PackingSizeInventory::find($first->id));
    }

    /** More arriving takes nothing away, so it cannot block a delete. */
    /** @test */
    public function a_later_consignment_does_not_block_an_earlier_one()
    {
        $first = $this->receive(300);
        $this->receive(200);

        $this->assertNull($this->service()->blockedReason($first->fresh()));

        $this->deleteReceipt($first)->assertStatus(302);

        $this->assertSame(200, $this->stock());
    }

    /* ─────────────────────── Once something has gone ─────────────────────── */

    /** @test */
    public function a_consignment_cannot_go_once_packs_have_left_the_type()
    {
        $receipt = $this->receive(500);

        PackingStockService::debit($this->packing->id, 20, [
            'source'       => PackingStockService::SOURCE_FINISHED_PRODUCT,
            'reference_no' => 'BATCH-77',
        ]);

        $why = $this->service()->blockedReason($receipt->fresh());

        $this->assertNotNull($why);
        $this->assertContains('20 packs have gone out', $why);

        $this->deleteReceipt($receipt)->assertStatus(302);

        $this->assertNotNull(PackingSizeInventory::find($receipt->id), 'still there');
        $this->assertSame(480, $this->stock(), 'and nothing moved');
    }

    /** A write-off is something leaving too. */
    /** @test */
    public function a_write_off_blocks_it_as_well()
    {
        $receipt = $this->receive(500);

        $this->actingAs($this->admin)->post('/admin/stock-adjustment/packing', [
            'packing_type_id' => $this->packing->id,
            'qty'             => 5,
            'reason'          => 'Damaged',
            'remarks'         => '',
        ])->assertStatus(302);

        $this->assertNotNull($this->service()->blockedReason($receipt->fresh()));
        $this->assertSame(495, $this->stock());
    }

    /**
     * What went out before this consignment arrived is not its problem —
     * every pack it brought in is still on the floor.
     *
     * @test
     */
    public function what_left_before_it_arrived_does_not_block_it()
    {
        $this->receive(100);

        PackingStockService::debit($this->packing->id, 40, [
            'source'       => PackingStockService::SOURCE_FINISHED_PRODUCT,
            'reference_no' => 'BATCH-EARLIER',
        ]);

        $later = $this->receive(200);

        $this->assertNull($this->service()->blockedReason($later->fresh()));

        $this->deleteReceipt($later)->assertStatus(302);

        $this->assertSame(60, $this->stock(), '100 in, 40 out, 200 in, 200 back out');
    }

    /** @test */
    public function the_server_refuses_even_when_the_button_was_drawn_before_the_packs_left()
    {
        $receipt = $this->receive(500);

        // The page was drawn here — nothing had moved yet, so it offered Delete.
        $this->assertNull($this->service()->blockedReason($receipt->fresh()));

        // Production took some while the page sat open.
        PackingStockService::debit($this->packing->id, 50, [
            'source' => PackingStockService::SOURCE_FINISHED_PRODUCT,
        ]);

        $this->deleteReceipt($receipt)->assertStatus(302);

        $this->assertNotNull(PackingSizeInventory::find($receipt->id));
        $this->assertSame(450, $this->stock());
    }

    /* ─────────────────────────── The screen ─────────────────────────── */

    /** @test */
    public function the_register_offers_delete_only_where_it_is_allowed()
    {
        $free = $this->receive(300);

        $held = $this->otherType();
        $this->receive(200, $held);
        PackingStockService::debit($held->id, 10, [
            'source' => PackingStockService::SOURCE_FINISHED_PRODUCT,
        ]);

        $blocked = $this->service()->blockedReasons(
            PackingSizeInventory::whereIn('packing_type_id', [$this->packing->id, $held->id])->get()
        );

        $this->assertArrayNotHasKey($free->id, $blocked, 'the untouched one is offered');
        $this->assertCount(1, $blocked, 'and the one that has been drawn on is not');
    }

    /** The bulk answer has to agree with the per-row one, row for row. */
    /** @test */
    public function the_bulk_check_matches_the_single_one()
    {
        $a = $this->receive(300);

        $held = $this->otherType();
        $b    = $this->receive(200, $held);
        PackingStockService::debit($held->id, 10, [
            'source' => PackingStockService::SOURCE_FINISHED_PRODUCT,
        ]);

        $rows    = PackingSizeInventory::whereIn('id', [$a->id, $b->id])->get();
        $blocked = $this->service()->blockedReasons($rows);

        foreach ($rows as $row) {
            $this->assertSame(
                $this->service()->blockedReason($row),
                isset($blocked[$row->id]) ? $blocked[$row->id] : null,
                'receipt ' . $row->id
            );
        }
    }

    /** @test */
    public function the_register_draws_the_consignment_and_its_delete_button()
    {
        $this->receive(300);

        $this->actingAs($this->admin)->get('/admin/incoming-entries/packing-material?name=' . urlencode($this->packing->name))
            ->assertStatus(200)
            ->assertSee($this->packing->name)
            ->assertSee('PmDelete');
    }

    /** @test */
    public function deleting_something_that_is_already_gone_says_so_rather_than_breaking()
    {
        $receipt = $this->receive(100);
        $id      = $receipt->id;

        $this->deleteReceipt($receipt)->assertStatus(302);

        $this->actingAs($this->admin)->post('/admin/incoming-entries/packing-material/delete/' . $id)
            ->assertStatus(302);

        $this->assertSame(0, $this->stock(), 'the packs came out once, not twice');
    }

    /* ─────────────────────────── Helpers ─────────────────────────── */

    private function service()
    {
        return app(PackingReceiptService::class);
    }

    private function otherType()
    {
        $type = new PackingType();
        $type->name               = 'Del Test Other ' . uniqid();
        $type->tare_weight        = 0;
        $type->price              = 0;
        $type->stock              = 0;
        $type->lab_sample         = 0;
        $type->additional_packing = 0;
        $type->status             = 1;
        $type->save();

        return $type;
    }

    /** A consignment entered the way Add Incoming Material enters one. */
    private function receive($qty, PackingType $type = null)
    {
        $type = $type ?: $this->packing;

        $this->actingAs($this->admin);

        PackingSizeInventory::createPMInventory([
            'packing_type_id' => $type->id,
            'incoming_date'   => date('Y-m-d'),
            'stock'           => $qty,
            'remarks'         => '',
        ]);

        return PackingSizeInventory::where('packing_type_id', $type->id)
            ->orderBy('id', 'DESC')->firstOrFail();
    }

    private function deleteReceipt(PackingSizeInventory $receipt)
    {
        return $this->actingAs($this->admin)->post('/admin/incoming-entries/packing-material/delete/' . $receipt->id);
    }

    private function stock()
    {
        return (int) PackingType::where('id', $this->packing->id)->value('stock');
    }

    private function ledger()
    {
        return PackingStockLedger::where('packing_type_id', $this->packing->id)
            ->orderBy('id')->get();
    }
}
