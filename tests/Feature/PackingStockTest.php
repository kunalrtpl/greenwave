<?php

namespace Tests\Feature;

use App\PackingSizeInventory;
use App\PackingStockLedger;
use App\PackingType;
use App\Product;
use App\ProductInventory;
use App\Services\PackingStockService;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Packing material: its stock, its ledger, and the finished-product entry
 * that uses it up.
 *
 * packing_types.stock used to be a running total with nothing behind it. The
 * thing held down here is that it only ever moves through
 * App\Services\PackingStockService, so every change has a line saying what
 * caused it, and that a finished-product entry only saves when its packing
 * actually accounts for the qty entered.
 */
class PackingStockTest extends TestCase
{
    use DatabaseTransactions;

    /** @var \App\User */
    private $admin;

    /** @var \App\Product */
    private $product;

    /** @var \App\PackingType */
    private $packing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin   = User::where('type', 'admin')->where('status', 1)->firstOrFail();
        $this->product = Product::where('status', 1)->firstOrFail();
        $this->packing = $this->packingType(500);
    }

    /* ─────────────────── Packing coming in ─────────────────── */

    /** @test */
    public function receiving_packing_material_adds_to_its_stock_and_the_ledger()
    {
        $before = $this->stock();

        $this->submit([
            'type'            => 'PM',
            'packing_type_id' => $this->packing->id,
            'stock'           => 120,
        ])->assertJson(['status' => true]);

        $this->assertSame($before + 120, $this->stock());

        $line = $this->ledger()->last();

        $this->assertSame(PackingStockLedger::ENTRY_CREDIT, $line->entry_type);
        $this->assertSame(120, $line->qty);
        $this->assertSame($before, $line->stock_before);
        $this->assertSame($before + 120, $line->stock_after);
        $this->assertSame(PackingStockService::SOURCE_PACKING_RECEIPT, $line->source);
        $this->assertSame(PackingSizeInventory::class, $line->reference_type);
    }

    /* ─────────────── Packing going out with a batch ─────────────── */

    /**
     * The whole point of the section: 1000 Kg in 20 packs of 50 Kg. It adds
     * up, so the entry saves and 20 packs leave stores.
     *
     * @test
     */
    public function a_finished_product_entry_takes_its_packs_out_of_stores()
    {
        $before = $this->stock();

        $this->submit($this->rfd(1000, 20, 50))->assertJson(['status' => true]);

        $this->assertSame($before - 20, $this->stock());

        $line = $this->ledger()->last();

        $this->assertSame(PackingStockLedger::ENTRY_DEBIT, $line->entry_type);
        $this->assertSame(20, $line->qty);
        $this->assertSame(PackingStockService::SOURCE_FINISHED_PRODUCT, $line->source);
        $this->assertSame(ProductInventory::class, $line->reference_type);
        $this->assertContains('1000 Kg in 20 packs of 50 Kg', $line->notes);
    }

    /** @test */
    public function the_batch_records_which_packing_it_came_in()
    {
        $this->submit($this->rfd(1000, 20, 50, 'PK-RECORDED'))->assertJson(['status' => true]);

        $batch = ProductInventory::where('supplier_batch_no', 'PK-RECORDED')->firstOrFail();

        $this->assertEquals($this->packing->id, $batch->packing_type_id);
        $this->assertEquals(20, $batch->no_of_packs);
        $this->assertEquals(50, $batch->net_fill_size);
        $this->assertEquals(1000, $batch->material_fill);
        $this->assertEquals(20, $batch->packs_consumed);
    }

    /** @test */
    public function the_packs_have_to_account_for_the_qty()
    {
        $before = $this->stock();

        // 20 × 50 is 1000, not the 900 claimed.
        $res = $this->submit($this->rfd(900, 20, 50));

        $res->assertJson(['status' => false]);
        $this->assertContains('comes to 1000', $res->json('errors.final_packing_errors'));

        $this->assertSame($before, $this->stock(), 'no packing moved');
        $this->assertSame(0, ProductInventory::where('supplier_batch_no', 'PK-TEST')->count(),
            'and no batch was created');
    }

    /** @test */
    public function more_packs_than_stores_hold_is_refused()
    {
        $small  = $this->packingType(5);
        $before = (int) PackingType::where('id', $small->id)->value('stock');

        // array_merge, not +: the union operator keeps the left-hand value
        // for a key both sides have, so the override would be ignored.
        $res = $this->submit(array_merge($this->rfd(1000, 20, 50), ['final_packing_type' => $small->id]));

        $res->assertJson(['status' => false]);
        $this->assertContains('Only 5', $res->json('errors.final_packing_errors'));
        $this->assertSame($before, (int) PackingType::where('id', $small->id)->value('stock'));
    }

    /** @test */
    public function the_packing_section_is_required_on_a_finished_product_entry()
    {
        $payload = $this->rfd(1000, 20, 50);

        unset($payload['final_packing_type'], $payload['final_no_of_packs'],
              $payload['final_net_fill_size'], $payload['packs_consumed']);

        // Packing is mandatory on a finished-product entry: it is how the
        // entry says what the material is actually in.
        $res = $this->submit($payload);

        $res->assertJson(['status' => false]);
        $this->assertContains('Choose the packing', $res->json('errors.final_packing_errors'));

        $this->assertSame(0, ProductInventory::where('supplier_batch_no', 'PK-TEST')->count());
    }

    /* ─────────────────────── The ledger itself ─────────────────────── */

    /** @test */
    public function the_ledger_adds_up_to_the_stock_figure()
    {
        $this->submit(['type' => 'PM', 'packing_type_id' => $this->packing->id, 'stock' => 60])
            ->assertJson(['status' => true]);

        $this->submit($this->rfd(1000, 20, 50))->assertJson(['status' => true]);

        $fromLedger = 0;

        foreach ($this->ledger() as $line) {
            $fromLedger += $line->signed_qty;
        }

        // The type opened at 500 before any of this.
        $this->assertSame(500 + 60 - 20, $this->stock());
        $this->assertSame($this->stock() - 500, $fromLedger, 'every move since has a line');
    }

    /** @test */
    public function stock_cannot_go_below_zero_by_accident()
    {
        $small = $this->packingType(3);

        $this->expectException(\Exception::class);

        PackingStockService::debit($small->id, 10, [
            'source' => PackingStockService::SOURCE_ADJUSTMENT,
        ]);
    }

    /** @test */
    public function a_movement_can_be_reversed()
    {
        $line = PackingStockService::debit($this->packing->id, 40, [
            'source' => PackingStockService::SOURCE_ADJUSTMENT,
        ]);

        $this->assertSame(460, $this->stock());

        PackingStockService::reverse($line);

        $this->assertSame(500, $this->stock());
        $this->assertSame(PackingStockLedger::ENTRY_CREDIT, $this->ledger()->last()->entry_type);
    }

    /* ─────────────────────────── Helpers ─────────────────────────── */

    /** A packing type of its own, so tests never fight over one. */
    private function packingType($stock)
    {
        $type = new PackingType();
        $type->name               = 'Test Pack ' . uniqid();
        $type->tare_weight        = 0;
        $type->price              = 0;
        $type->stock              = $stock;
        $type->lab_sample         = 0;
        $type->additional_packing = 0;
        $type->status             = 1;
        $type->save();

        return $type;
    }

    /**
     * The finished-product payload the form posts.
     *
     * packing_consumption is set the way the form sends it: the box is
     * ticked by default, because the ordinary entry does take its packing
     * out of stores.
     */
    private function rfd($qty, $packs, $fill, $batchNo = 'PK-TEST')
    {
        return [
            'incoming_date'       => date('Y-m-d'),
            'type'                => 'RFDM',
            'product_id'          => $this->product->id,
            'stock'               => $qty,
            'supplier_batch_no'   => $batchNo,
            'remarks'             => 'Packing test',
            'packing_consumption' => 1,
            'final_packing_type'  => $this->packing->id,
            'final_no_of_packs'   => $packs,
            'final_net_fill_size' => $fill,
            'packs_consumed'      => $packs,
        ];
    }

    /**
     * The form posts by ajax, so the header goes with this request only.
     *
     * Passed as an argument rather than through withHeaders(), which adds
     * to the defaults every later request in the test also carries — a
     * plain GET afterwards then looks like ajax to the controller and
     * takes a branch the browser never would.
     */
    private function submit(array $payload)
    {
        return $this->actingAs($this->admin)->post(
            '/admin/add-incoming-material',
            $payload + ['incoming_date' => date('Y-m-d'), 'remarks' => ''],
            ['X-Requested-With' => 'XMLHttpRequest']
        );
    }

    /* ─────────── When the packing is not ours ─────────── */

    /**
     * Material does not always arrive in packing this factory owns.
     *
     * It can come in the supplier's own drums, or in bags paid for
     * against another account. What it arrived in is still worth
     * recording — the batch says so on every screen that shows it — but
     * nothing should leave our packing stores against it.
     *
     * @test
     */
    public function an_entry_that_consumes_no_packing_takes_nothing_out_of_stores()
    {
        $before = $this->stock();
        $lines  = $this->ledger()->count();

        $this->submit($this->notOurs(500, 5, 100, 'PK-NOT-OURS'))
            ->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSame($before, $this->stock(), 'stores untouched');
        $this->assertCount($lines, $this->ledger(), 'no line written');
    }

    /**
     * The packing is still recorded against the batch.
     *
     * The box says who the packs belonged to, not whether they are worth
     * writing down — a storeman looking at the batch still needs to know
     * what the material is sitting in.
     *
     * @test
     */
    public function the_packing_is_still_recorded_against_the_batch()
    {
        $this->submit($this->notOurs(500, 5, 100, 'PK-STILL-REC'))->assertStatus(200);

        $batch = ProductInventory::where('supplier_batch_no', 'PK-STILL-REC')->firstOrFail();

        $this->assertSame(0, (int) $batch->packing_consumption);
        $this->assertSame($this->packing->id, (int) $batch->packing_type_id);
        $this->assertSame(5.0, (float) $batch->no_of_packs);
        $this->assertSame(100.0, (float) $batch->net_fill_size);
    }

    /**
     * And it is accepted when stores hold nothing at all.
     *
     * The stock check exists to stop packs being taken out that are not
     * there. Where no packs are coming out it has nothing to say, and
     * letting it refuse would mean a delivery that really arrived could
     * not be recorded.
     *
     * @test
     */
    public function an_empty_store_does_not_block_an_entry_that_consumes_no_packing()
    {
        PackingType::where('id', $this->packing->id)->update(['stock' => 0]);

        $this->submit($this->notOurs(500, 5, 100, 'PK-EMPTY-STORE'))
            ->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSame(0, $this->stock());
    }

    /** The same entry with the box ticked is still refused. */
    /** @test */
    public function an_empty_store_still_blocks_an_entry_that_does_consume_packing()
    {
        PackingType::where('id', $this->packing->id)->update(['stock' => 0]);

        $this->submit($this->rfd(500, 5, 100, 'PK-BLOCKED'))
            ->assertStatus(200)
            ->assertJson(['status' => false]);
    }

    /**
     * The sum still has to prove the qty.
     *
     * Packs x fill is about the material, not about stores, so clearing
     * the box does not excuse an entry whose packing does not add up.
     *
     * @test
     */
    public function the_sum_is_still_checked_when_no_packing_is_consumed()
    {
        $this->submit($this->notOurs(500, 3, 100, 'PK-BAD-SUM'))
            ->assertStatus(200)
            ->assertJson(['status' => false]);
    }

    /** @test */
    public function the_packing_section_is_still_required_when_no_packing_is_consumed()
    {
        $this->submit([
            'incoming_date'       => date('Y-m-d'),
            'type'                => 'RFDM',
            'product_id'          => $this->product->id,
            'stock'               => 500,
            'supplier_batch_no'   => 'PK-NO-SECTION',
            'remarks'             => '',
            'packing_consumption' => 0,
        ])->assertStatus(200)->assertJson(['status' => false]);
    }

    /** @test */
    public function an_entry_that_does_consume_packing_says_so_on_the_batch()
    {
        $this->submit($this->rfd(500, 5, 100, 'PK-SAYS-SO'))->assertStatus(200);

        $batch = ProductInventory::where('supplier_batch_no', 'PK-SAYS-SO')->firstOrFail();

        $this->assertSame(1, (int) $batch->packing_consumption);
        $this->assertSame($this->packing->id, (int) $batch->packing_type_id);
    }

    /* ─────────── On the entry list ─────────── */

    /**
     * The list says what each batch arrived in.
     *
     * @test
     */
    public function the_entry_list_shows_the_packing()
    {
        $this->submit($this->rfd(500, 5, 100, 'PK-LIST-OURS'))->assertStatus(200);

        $this->actingAs($this->admin)->get('/admin/incoming-entries/finished-products')
            ->assertStatus(200)
            ->assertSee('PK-LIST-OURS')
            ->assertSee($this->packing->name)
            ->assertSee('5 ×', false);
    }

    /**
     * And marks the batches whose packing was never ours.
     *
     * Said out loud only in that case: it is the unusual one, and a badge
     * on every row would stop meaning anything.
     *
     * @test
     */
    public function the_entry_list_marks_packing_that_was_not_ours()
    {
        $this->submit($this->notOurs(500, 5, 100, 'PK-LIST-THEIRS'))->assertStatus(200);

        $html = $this->actingAs($this->admin)
            ->get('/admin/incoming-entries/finished-products')
            ->assertStatus(200)
            ->assertSee('not ours')
            ->getContent();

        /* The badge belongs to this batch's row, not merely to the page:
           the dev database holds other entries, and a count over the whole
           sheet would pass on somebody else's row. */
        $this->assertContains('not ours', $this->rowFor($html, 'PK-LIST-THEIRS'));
    }

    /**
     * A batch with no packing recorded draws no block at all.
     *
     * Most of this table predates the packing section being switched back
     * on. An empty strip against those rows would read as "no packing",
     * which is a different claim from "not recorded".
     *
     * @test
     */
    public function a_batch_with_no_packing_recorded_shows_nothing()
    {
        $batch = new ProductInventory();
        $batch->product_id        = $this->product->id;
        $batch->type              = 'RFDM';
        $batch->supplier_batch_no = 'PK-LIST-NONE';
        $batch->stock             = 100;
        $batch->incoming_date     = date('Y-m-d');
        $batch->save();

        $html = $this->actingAs($this->admin)
            ->get('/admin/incoming-entries/finished-products')
            ->assertStatus(200)
            ->assertSee('PK-LIST-NONE')
            ->getContent();

        $this->assertNotContains(
            'rf-pk',
            $this->rowFor($html, 'PK-LIST-NONE'),
            'no packing block against a batch that has none'
        );
    }

    /** One batch's row out of the sheet, by its number. */
    private function rowFor($html, $batchNo)
    {
        $at = strpos($html, $batchNo);

        $this->assertNotFalse($at, $batchNo . ' is not on the sheet');

        $start = strrpos(substr($html, 0, $at), '<tr');
        $end   = strpos($html, '</tr>', $at);

        return substr($html, $start, $end - $start);
    }

    /** The same payload, against packing that was never ours. */
    private function notOurs($qty, $packs, $fill, $batchNo)
    {
        return ['packing_consumption' => 0] + $this->rfd($qty, $packs, $fill, $batchNo);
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
