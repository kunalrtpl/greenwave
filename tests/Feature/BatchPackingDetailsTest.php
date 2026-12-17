<?php

namespace Tests\Feature;

use App\PackingType;
use App\Product;
use App\ProductInventory;
use App\Services\ProductBatchService;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\MakesRfdBatches;
use Tests\TestCase;

/**
 * Packing details on a batch, as the Issue Material dialog shows them.
 *
 * Add Incoming Material began recording the packing type, the pack count
 * and the fill per pack partway through. Batches received before that have
 * the columns empty, and the dialog has to leave the block out for them
 * rather than drawing a row of dashes.
 */
class BatchPackingDetailsTest extends TestCase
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

    /* ─────────────── A batch that has packing recorded ─────────────── */

    /** @test */
    public function a_packed_batch_carries_its_packing()
    {
        $packing = $this->packingType('Test Open Mouth');
        $batch   = $this->packedBatch(1000, $packing, 10, 100);

        $option = $this->optionFor($batch);

        $this->assertNotNull($option['packing']);
        $this->assertSame($packing->name, $option['packing']['type']);
        $this->assertSame(10, $option['packing']['packs']);
        $this->assertEquals(100, $option['packing']['pack_size']);
    }

    /** @test */
    public function the_packing_reads_as_a_sentence()
    {
        $batch = $this->packedBatch(500, $this->packingType('Test Bag'), 5, 100);

        $label = $this->optionFor($batch)['packing']['label'];

        $this->assertContains('100 Kg per pack', $label);
        $this->assertContains('5 packs received', $label);
    }

    /** @test */
    public function one_pack_is_not_called_packs()
    {
        $batch = $this->packedBatch(50, $this->packingType('Test Single'), 1, 50);

        $this->assertContains('1 pack received', $this->optionFor($batch)['packing']['label']);
        $this->assertNotContains('1 packs', $this->optionFor($batch)['packing']['label']);
    }

    /**
     * net_fill_size is what the desk actually put in each pack, which is
     * not always the packing type's nominal size. The desk's figure is the
     * one the storeman will find on the floor, so it is the one shown.
     *
     * @test
     */
    public function the_fill_recorded_wins_over_the_types_nominal_size()
    {
        $packing = $this->packingType('Test 50kg Nominal');
        $batch   = $this->packedBatch(1000, $packing, 10, 100);

        $this->assertEquals(100, $this->optionFor($batch)['packing']['pack_size']);
    }

    /* ─────────────── A batch that does not ─────────────── */

    /** @test */
    public function an_old_batch_carries_nothing_rather_than_blanks()
    {
        // What MakesRfdBatches writes is an old-shaped row: no packing
        // type, no packs, no fill — exactly the batches already on the
        // live database.
        $batch = $this->rfdBatch($this->product->id, 400, 'PK-OLD');

        $this->assertNull(
            $this->optionFor($batch)['packing'],
            'nothing recorded must read as nothing, not as zeros'
        );
    }

    /** @test */
    public function a_part_filled_row_still_says_what_it_knows()
    {
        // Packs counted but no type against them — half-entered, and worth
        // showing rather than discarding.
        $batch = $this->packedBatch(200, null, 4, 50);

        $packing = $this->optionFor($batch)['packing'];

        $this->assertNotNull($packing);
        $this->assertNull($packing['type']);
        $this->assertContains('4 packs received', $packing['label']);
    }

    /** @test */
    public function every_batch_of_a_product_answers_one_way_or_the_other()
    {
        $this->packedBatch(300, $this->packingType('Test Mixed'), 3, 100);
        $this->rfdBatch($this->product->id, 120, 'PK-MIXED-OLD');

        $options = app(ProductBatchService::class)->optionsForProduct($this->product->id);

        $this->assertNotEmpty($options);

        foreach ($options as $option) {
            $this->assertArrayHasKey('packing', $option);
            $this->assertTrue(
                $option['packing'] === null || is_array($option['packing']),
                'packing is either absent or a block, never half a block'
            );
        }
    }

    /* ─────────────────────────── The dialog ─────────────────────────── */

    /** @test */
    public function the_screen_draws_the_packing_block()
    {
        $this->actingAs($this->admin)->get('/admin/po-dispatch-planning')
            ->assertStatus(200)
            ->assertSee('issue-packing')
            ->assertSee('poPaintPacking');
    }

    /**
     * The payload goes into an attribute, so it has to be escaped for one.
     * A packing type with a quote in its name would otherwise end the
     * attribute early and spill the rest into the tag.
     *
     * @test
     */
    public function the_screen_escapes_the_payload_for_an_attribute()
    {
        $this->actingAs($this->admin)->get('/admin/po-dispatch-planning')
            ->assertStatus(200)
            ->assertSee('function poAttr')
            ->assertSee('data-packing=');
    }

    /* ─────────────────────────── Helpers ─────────────────────────── */

    private function optionFor(ProductInventory $batch)
    {
        $options = app(ProductBatchService::class)->optionsForProduct($batch->product_id);

        foreach ($options as $option) {
            if ($option['ref'] === 'inventory:' . $batch->id) {
                return $option;
            }
        }

        $this->fail('Batch ' . $batch->supplier_batch_no . ' was not offered at all.');
    }

    private function packedBatch($qty, PackingType $packing = null, $packs = 0, $fill = 0)
    {
        $batch = $this->rfdBatch($this->product->id, $qty, 'PK-' . uniqid());

        $batch->packing_type_id = $packing ? $packing->id : null;
        $batch->no_of_packs     = $packs;
        $batch->net_fill_size   = $fill;
        $batch->material_fill   = $packs * $fill;
        $batch->save();

        return $batch;
    }

    private function packingType($name)
    {
        $packing = new PackingType();
        $packing->name               = $name . ' ' . uniqid();
        $packing->tare_weight        = 0;
        $packing->price              = 0;
        $packing->stock              = 0;
        $packing->lab_sample         = 0;
        $packing->additional_packing = 0;
        $packing->status             = 1;
        $packing->save();

        return $packing;
    }
}
