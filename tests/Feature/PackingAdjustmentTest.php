<?php

namespace Tests\Feature;

use App\PackingStockLedger;
use App\PackingType;
use App\Services\PackingAdjustmentService;
use App\Services\PackingStockService;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The packing tab of Stock Adjustment — stores writing bags down.
 *
 * The packing-material twin of StockAdjustmentTest, and the same two things
 * are held down: a write-off can never take more than stores hold and never
 * puts stock in, and a mistake can be taken back without either line
 * leaving the ledger.
 *
 * The one difference worth a test of its own is that packing has no
 * batches, so the history is everything that has moved for a type rather
 * than the life of one consignment.
 */
class PackingAdjustmentTest extends TestCase
{
    use DatabaseTransactions;

    /** @var \App\User */
    private $admin;

    /** @var \App\PackingType */
    private $packing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin   = User::where('type', 'admin')->where('status', 1)->firstOrFail();
        $this->packing = $this->packingType(100);
    }

    /* ─────────────────────────── Writing down ─────────────────────────── */

    /** @test */
    public function a_write_off_takes_the_packs_out_of_stores()
    {
        $this->writeOff(30)->assertStatus(302);

        $this->assertSame(70, $this->stock());
    }

    /** @test */
    public function a_write_off_is_recorded_in_the_ledger()
    {
        $this->writeOff(12, 'Damaged', 'Pallet dropped in the yard')->assertStatus(302);

        $line = $this->ledger()->last();

        $this->assertSame(PackingStockLedger::ENTRY_DEBIT, $line->entry_type);
        $this->assertSame(12, $line->qty);
        $this->assertSame(100, $line->stock_before);
        $this->assertSame(88, $line->stock_after);
        $this->assertSame(PackingStockService::SOURCE_ADJUSTMENT, $line->source);
        $this->assertSame('Damaged — Pallet dropped in the yard', $line->notes);
        $this->assertSame($this->admin->name, $line->created_by_name);
    }

    /** The headline rule: 100 in stores cannot be written down by 101. */
    /** @test */
    public function more_than_stores_hold_is_refused()
    {
        $this->writeOff(101)->assertStatus(302);

        $this->assertSame(100, $this->stock(), 'nothing came off');
        $this->assertCount(0, $this->ledger(), 'and nothing was logged as if it had');
    }

    /** @test */
    public function the_cap_follows_what_is_left()
    {
        $this->writeOff(60)->assertStatus(302);
        $this->assertSame(40, $this->stock());

        // 50 was fine against the opening 100; against the 40 left it is not.
        $this->writeOff(50)->assertStatus(302);
        $this->assertSame(40, $this->stock(), 'still 40 — the second one was refused');

        $this->writeOff(40)->assertStatus(302);
        $this->assertSame(0, $this->stock(), 'emptying it exactly is allowed');
    }

    /** @test */
    public function stock_cannot_be_put_in_from_here()
    {
        foreach ([-10, 0] as $qty) {
            $this->writeOff($qty)->assertStatus(302);
        }

        $this->assertSame(100, $this->stock());
        $this->assertCount(0, $this->ledger());
    }

    /** @test */
    public function a_reason_is_required_and_has_to_be_one_of_the_listed_ones()
    {
        $this->writeOff(5, '')->assertStatus(302);
        $this->writeOff(5, 'Whatever I like')->assertStatus(302);

        $this->assertSame(100, $this->stock());
    }

    /** @test */
    public function other_needs_a_remark()
    {
        $this->writeOff(5, 'Other', '')->assertStatus(302);
        $this->assertSame(100, $this->stock());

        $this->writeOff(5, 'Other', 'Chewed by rats in the loft')->assertStatus(302);
        $this->assertSame(95, $this->stock());
    }

    /* ─────────────────────────── Undoing ─────────────────────────── */

    /** @test */
    public function a_write_off_can_be_undone_and_the_packs_come_back()
    {
        $this->writeOff(30)->assertStatus(302);
        $this->assertSame(70, $this->stock());

        $this->undo($this->lastWriteOff())->assertStatus(200)->assertJson(['status' => true]);

        $this->assertSame(100, $this->stock());
    }

    /** Both lines stay: the mistake and the correction. */
    /** @test */
    public function undoing_leaves_the_write_off_on_the_record()
    {
        $this->writeOff(20)->assertStatus(302);
        $debit = $this->lastWriteOff();

        $this->undo($debit)->assertStatus(200);

        $lines = $this->ledger();

        $this->assertCount(2, $lines, 'nothing is deleted');
        $this->assertSame(PackingStockLedger::ENTRY_DEBIT, $lines->first()->entry_type);
        $this->assertSame(PackingStockLedger::ENTRY_CREDIT, $lines->last()->entry_type);
        $this->assertSame('reversal:' . $debit, $lines->last()->reference_no,
            'and the reversal names the line it took back');
    }

    /** @test */
    public function the_same_write_off_cannot_be_undone_twice()
    {
        $this->writeOff(25)->assertStatus(302);
        $debit = $this->lastWriteOff();

        $this->undo($debit)->assertStatus(200);
        $this->undo($debit)->assertStatus(422);

        $this->assertSame(100, $this->stock(), 'the packs came back once, not twice');
    }

    /** @test */
    public function one_of_several_write_offs_can_be_undone_on_its_own()
    {
        $this->writeOff(10, 'Damaged')->assertStatus(302);
        $first = $this->lastWriteOff();

        $this->writeOff(15, 'Leaked')->assertStatus(302);
        $second = $this->lastWriteOff();

        $this->assertSame(75, $this->stock());

        $this->undo($first)->assertStatus(200);
        $this->assertSame(85, $this->stock(), 'only the first came back');

        $this->undo($second)->assertStatus(200);
        $this->assertSame(100, $this->stock());
    }

    /** @test */
    public function only_a_real_write_off_can_be_undone()
    {
        // A receipt's credit is not a write-off, so it is not undoable.
        $credit = PackingStockService::credit($this->packing->id, 5, [
            'source' => PackingStockService::SOURCE_PACKING_RECEIPT,
        ]);

        $this->undo($credit->id)->assertStatus(422);
        $this->undo(99999999)->assertStatus(422);

        $this->assertSame(105, $this->stock());
    }

    /* ─────────────────────────── The history ─────────────────────────── */

    /**
     * What the client asked to see: packing came in, a batch used some,
     * stores wrote some off — and the running balance lands on what stores
     * actually hold.
     *
     * @test
     */
    public function the_history_shows_every_movement_and_balances()
    {
        PackingStockService::credit($this->packing->id, 50, [
            'source' => PackingStockService::SOURCE_PACKING_RECEIPT,
        ]);

        PackingStockService::debit($this->packing->id, 20, [
            'source'       => PackingStockService::SOURCE_FINISHED_PRODUCT,
            'reference_no' => 'BATCH-9',
        ]);

        $this->writeOff(5, 'Damaged')->assertStatus(302);

        $rows = $this->history();
        $what = array_column($rows, 'what');

        $this->assertContains('Received into stores', $what);
        $this->assertContains('Used on a finished product entry', $what);
        $this->assertContains('Written off by stores', $what);

        $last = end($rows);

        $this->assertSame(125, $last['balance'], '100 opening, +50, −20, −5');
        $this->assertSame($this->stock(), $last['balance'],
            'and the history agrees with the stock figure');
    }

    /** The batch that took the packs is named, so they can be traced. */
    /** @test */
    public function the_history_names_the_batch_that_used_the_packs()
    {
        PackingStockService::debit($this->packing->id, 20, [
            'source'       => PackingStockService::SOURCE_FINISHED_PRODUCT,
            'reference_no' => 'BATCH-1004',
        ]);

        $used = null;

        foreach ($this->history() as $row) {
            if ($row['what'] === 'Used on a finished product entry') { $used = $row; }
        }

        $this->assertNotNull($used);
        $this->assertContains('BATCH-1004', $used['note']);
        $this->assertSame(20, $used['out']);
    }

    /** @test */
    public function the_history_offers_undo_only_on_write_offs_that_still_stand()
    {
        $this->writeOff(10)->assertStatus(302);
        $this->writeOff(10)->assertStatus(302);
        $this->undo($this->lastWriteOff())->assertStatus(200);

        $offered = 0;
        $undone  = 0;

        foreach ($this->history() as $row) {
            if (!empty($row['undo_id'])) { $offered++; }
            if (!empty($row['undone']))  { $undone++; }
        }

        $this->assertSame(1, $offered, 'the one still standing');
        $this->assertSame(1, $undone, 'and the one already taken back');
    }

    /* ─────────────────────────── The screen ─────────────────────────── */

    /** @test */
    public function the_packing_tab_opens_on_types_that_hold_something()
    {
        $empty = $this->packingType(0);

        $this->actingAs($this->admin)->get('/admin/stock-adjustment/packing-material')
            ->assertStatus(200)
            ->assertSee($this->packing->name)
            ->assertDontSee($empty->name);

        $this->actingAs($this->admin)->get('/admin/stock-adjustment/packing-material?show=all')
            ->assertStatus(200)
            ->assertSee($empty->name);
    }

    /** @test */
    public function the_batch_tab_is_still_the_default()
    {
        $this->actingAs($this->admin)->get('/admin/stock-adjustment/finished-products')
            ->assertStatus(200)
            ->assertSee('Batches In Stores');
    }

    /* ─────────────────────────── Helpers ─────────────────────────── */

    private function packingType($stock)
    {
        $type = new PackingType();
        $type->name               = 'Adj Test Pack ' . uniqid();
        $type->tare_weight        = 0;
        $type->price              = 0;
        $type->stock              = $stock;
        $type->lab_sample         = 0;
        $type->additional_packing = 0;
        $type->status             = 1;
        $type->save();

        return $type;
    }

    private function writeOff($qty, $reason = 'Damaged', $remarks = '')
    {
        return $this->actingAs($this->admin)->post('/admin/stock-adjustment/packing', [
            'packing_type_id' => $this->packing->id,
            'qty'             => $qty,
            'reason'          => $reason,
            'remarks'         => $remarks,
        ]);
    }

    private function undo($ledgerId)
    {
        return $this->actingAs($this->admin)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/stock-adjustment/packing-undo', ['ledger_id' => $ledgerId]);
    }

    private function history()
    {
        return app(PackingAdjustmentService::class)->history($this->packing->fresh());
    }

    private function lastWriteOff()
    {
        return PackingStockLedger::where('packing_type_id', $this->packing->id)
            ->where('source', PackingStockService::SOURCE_ADJUSTMENT)
            ->where('entry_type', PackingStockLedger::ENTRY_DEBIT)
            ->orderBy('id', 'DESC')
            ->value('id');
    }

    private function stock()
    {
        return (int) PackingType::where('id', $this->packing->id)->value('stock');
    }

    private function ledger()
    {
        return PackingStockLedger::where('packing_type_id', $this->packing->id)
            ->where('source', PackingStockService::SOURCE_ADJUSTMENT)
            ->orderBy('id')->get();
    }
}
