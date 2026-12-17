<?php

namespace Tests\Feature;

use App\Product;
use App\ProductStock;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\MakesRfdBatches;
use Tests\TestCase;

/**
 * Products Management → Product Current Stock.
 *
 * What is on the floor as on today, product by product, with the batches
 * making each total up underneath it.
 *
 * The thing worth holding down here is the relationship between the two
 * figures: the product's own total is what the sheet reports, the batches
 * are where it is sitting, and where they disagree the sheet says so
 * instead of printing a total that does not break down.
 */
class ProductCurrentStockTest extends TestCase
{
    use DatabaseTransactions;
    use MakesRfdBatches;

    /** @var \App\User */
    private $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::where('type', 'admin')->where('status', 1)->firstOrFail();
    }

    /* ─────────────────────── What the sheet says ─────────────────────── */

    /** @test */
    public function a_product_is_reported_at_the_figure_it_holds()
    {
        $product = $this->quietProduct();
        $this->receive($product->id, 250, 'PCS-A');

        $row = $this->rowFor($product->id);

        $this->assertEquals(250, $row['stock']);
    }

    /** @test */
    public function every_batch_holding_stock_is_listed_under_it()
    {
        $product = $this->quietProduct();
        $this->receive($product->id, 100, 'PCS-B1');
        $this->receive($product->id, 400, 'PCS-B2');

        $row = $this->rowFor($product->id);

        $this->assertCount(2, $row['batches']);
        $this->assertEquals(
            ['PCS-B1', 'PCS-B2'],
            array_column($row['batches'], 'batch_no')
        );
        $this->assertEquals([100.0, 400.0], array_column($row['batches'], 'qty'));
    }

    /** @test */
    public function the_batches_add_up_to_the_product_total()
    {
        $product = $this->quietProduct();
        $this->receive($product->id, 300, 'PCS-C1');
        $this->receive($product->id, 175, 'PCS-C2');

        $row = $this->rowFor($product->id);

        $this->assertEquals($row['stock'], array_sum(array_column($row['batches'], 'qty')));
        $this->assertEquals(0.0, $row['unbatched'], 'nothing should be left over');
    }

    /** @test */
    public function an_emptied_batch_drops_off_the_sheet()
    {
        $product = $this->quietProduct();
        $full    = $this->receive($product->id, 200, 'PCS-LEFT');
        $empty   = $this->receive($product->id, 150, 'PCS-GONE');

        // Emptied the way stock actually leaves a batch.
        $empty->remaining_stock = 0;
        $empty->save();

        $numbers = array_column($this->rowFor($product->id)['batches'], 'batch_no');

        $this->assertContains('PCS-LEFT', $numbers);
        $this->assertNotContains('PCS-GONE', $numbers);
    }

    /**
     * Stock entered as an opening balance never had a batch. Rather than
     * print a total that does not break down, the sheet carries the
     * difference on its own line.
     *
     * @test
     */
    public function stock_no_batch_accounts_for_is_shown_rather_than_hidden()
    {
        $product = $this->quietProduct();
        $this->receive($product->id, 100, 'PCS-D');

        // 60 Kg the product holds that no batch is behind — an opening
        // balance, written the way the application writes one.
        \App\Services\ProductStockService::credit($product->id, 60, [
            'source'       => \App\Services\ProductStockService::SOURCE_OPENING,
            'reference_no' => 'PCS-OPENING',
        ]);

        $row = $this->rowFor($product->id);

        $this->assertEquals(160, $row['stock']);
        $this->assertEquals(100, $row['held']);
        $this->assertEquals(60, $row['unbatched']);
    }

    /** @test */
    public function a_batch_carries_where_it_came_from()
    {
        $product = $this->quietProduct();
        $this->receive($product->id, 90, 'PCS-E');

        $batch = $this->rowFor($product->id)['batches'][0];

        $this->assertSame('INW', $batch['tag'], 'the client\'s own shorthand for incoming');
        $this->assertSame('inventory', $batch['source']);
        $this->assertNotEmpty($batch['source_name']);
    }

    /* ─────────────────────── All products vs one ─────────────────────── */

    /** @test */
    public function all_products_leaves_out_what_is_holding_nothing()
    {
        $holding = $this->quietProduct();
        $this->receive($holding->id, 70, 'PCS-F');

        $empty = $this->quietProduct();

        $ids = array_column($this->report(null)['products'], 'id');

        $this->assertContains($holding->id, $ids);
        $this->assertNotContains($empty->id, $ids, 'a product with no stock is not current stock');
    }

    /**
     * Asked about one product, "none" is a legitimate answer and the sheet
     * gives it rather than coming back empty.
     *
     * @test
     */
    public function one_product_is_reported_even_when_it_holds_nothing()
    {
        $product = $this->quietProduct();

        $report = $this->report($product->id);

        $this->assertCount(1, $report['products']);
        $this->assertEquals(0, $report['products'][0]['stock']);
        $this->assertTrue($report['single']);
    }

    /** @test */
    public function the_total_is_the_sum_of_the_lines()
    {
        $report = $this->report(null);

        $this->assertEquals(
            round(array_sum(array_column($report['products'], 'stock')), 3),
            $report['total']
        );
    }

    /** @test */
    public function the_batch_count_is_the_batches_on_the_sheet()
    {
        $report = $this->report(null);

        $counted = 0;

        foreach ($report['products'] as $row) {
            $counted += count($row['batches']);
        }

        $this->assertEquals($counted, $report['batch_count']);
    }

    /** @test */
    public function the_sheet_agrees_with_the_stock_table()
    {
        $report = $this->report(null);

        foreach ($report['products'] as $row) {
            $held = ProductStock::where('product_id', $row['id'])->value('total_stock');

            $this->assertEquals(
                round((float) $held, 3),
                $row['stock'],
                $row['name'] . ' is reported at a figure the stock table does not hold'
            );
        }
    }

    /* ─────────────────────────── The screen ─────────────────────────── */

    /**
     * "What have we got right now" is the whole question this page answers,
     * and for all products is the answer most often wanted — so the sheet
     * is already there on arrival rather than behind a button.
     *
     * @test
     */
    public function the_screen_opens_on_every_product_without_being_asked()
    {
        $product = $this->quietProduct();
        $this->receive($product->id, 77, 'PCS-OPEN');

        $this->actingAs($this->admin)->get('/admin/current-stock/finished-products')
            ->assertStatus(200)
            ->assertSee('All Products')
            ->assertSee('Selected Product')
            ->assertSee('Stock On Floor')
            ->assertSee($product->product_name);
    }

    /** @test */
    public function the_screen_draws_all_products()
    {
        $product = $this->quietProduct();
        $this->receive($product->id, 123, 'PCS-SCREEN');

        $this->actingAs($this->admin)->get('/admin/current-stock/finished-products?scope=all')
            ->assertStatus(200)
            ->assertSee('Stock On Floor')
            ->assertSee($product->product_name)
            ->assertSee('PCS-SCREEN');
    }

    /** @test */
    public function the_screen_draws_one_product()
    {
        $wanted = $this->quietProduct();
        $this->receive($wanted->id, 55, 'PCS-WANTED');

        $other = $this->quietProduct();
        $this->receive($other->id, 55, 'PCS-OTHER');

        $response = $this->actingAs($this->admin)
            ->get('/admin/current-stock/finished-products?scope=product&product_id=' . $wanted->id);

        $response->assertStatus(200)->assertSee('PCS-WANTED');
        $this->assertNotContains('PCS-OTHER', $response->getContent());
    }

    /**
     * Choosing "Selected Product" and leaving the box empty is a question
     * the screen answers, not a silent fall back to the whole list.
     *
     * @test
     */
    public function selected_product_with_nothing_selected_is_refused()
    {
        $this->actingAs($this->admin)->get('/admin/current-stock/finished-products?scope=product')
            ->assertStatus(200)
            ->assertSee('Choose a product')
            ->assertDontSee('Stock On Floor');
    }

    /** @test */
    public function a_product_that_does_not_exist_is_refused()
    {
        $this->actingAs($this->admin)
            ->get('/admin/current-stock/finished-products?scope=product&product_id=99999999')
            ->assertStatus(200)
            ->assertSee('no longer exists');
    }

    /* ─────────────────────────── The PDF ─────────────────────────── */

    /** @test */
    public function the_sheet_downloads_as_a_pdf()
    {
        $response = $this->actingAs($this->admin)->get('/admin/current-stock/finished-products/pdf?scope=all');

        $response->assertStatus(200);
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertContains('attachment;', (string) $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    /** @test */
    public function the_pdf_is_named_for_what_it_covers()
    {
        $all = (string) $this->actingAs($this->admin)
            ->get('/admin/current-stock/finished-products/pdf?scope=all')
            ->headers->get('content-disposition');

        $this->assertContains('all-products', $all);
        $this->assertContains(date('Ymd'), $all);

        $product = Product::whereNotNull('product_code')->where('product_code', '!=', '')->firstOrFail();

        $one = (string) $this->actingAs($this->admin)
            ->get('/admin/current-stock/finished-products/pdf?scope=product&product_id=' . $product->id)
            ->headers->get('content-disposition');

        $this->assertContains(strtolower(str_slug($product->product_code)), strtolower($one));
    }

    /** @test */
    public function the_pdf_route_turns_a_bad_request_away()
    {
        $this->actingAs($this->admin)->get('/admin/current-stock/finished-products/pdf?scope=product')
            ->assertStatus(302);
    }

    /** @test */
    public function the_menu_carries_the_page()
    {
        $this->assertDatabaseHas('modules', [
            'view_route'    => 'admin/current-stock/finished-products',
            'session_value' => 'productCurrentStock',
            'status'        => 1,
        ]);
    }

    /* ─────────────────────────── Helpers ─────────────────────────── */

    private function report($productId)
    {
        $this->actingAs($this->admin);

        return app(\App\Services\CurrentStockService::class)->generate($productId);
    }

    private function rowFor($productId)
    {
        $report = $this->report($productId);

        $this->assertCount(1, $report['products']);

        return $report['products'][0];
    }

    /**
     * A batch of this product, received the way the screen receives one.
     *
     * MakesRfdBatches writes the batch row and nothing else, which is all
     * most dispatch tests need. This report reads the product's own stock
     * figure as well, so the credit Add Incoming Material writes has to
     * happen here too — otherwise the test would be asserting against a
     * state the application never produces.
     */
    private function receive($productId, $qty, $batchNo)
    {
        $batch = $this->rfdBatch($productId, $qty, $batchNo);

        \App\Services\ProductStockService::credit($productId, $qty, [
            'source'       => \App\Services\ProductStockService::SOURCE_INCOMING_MATERIAL,
            'batch_ref'    => $this->batchRef($batch),
            'reference_no' => $batchNo,
        ]);

        return $batch;
    }

    /**
     * A product nothing has touched, so a test can set its stock and know
     * the figure came from this test and not from the dev database.
     */
    private function quietProduct()
    {
        static $used = [];

        $product = Product::whereNotIn('id', $used)
            ->whereNotIn('id', function ($q) {
                $q->select('product_id')->from('product_stocks')->where('total_stock', '>', 0);
            })
            ->whereNotIn('id', function ($q) {
                $q->select('product_id')->from('product_inventories')->where('remaining_stock', '>', 0);
            })
            ->firstOrFail();

        $used[] = $product->id;

        return $product;
    }

    /* ──────────── Reading the sheet ──────────── */

    /**
     * Each batch offers a way into its own ledger.
     *
     * @test
     */
    public function each_batch_offers_its_own_history()
    {
        $product = $this->quietProduct();
        $batch   = $this->receive($product->id, 250, 'PCS-HIST');

        $row = $this->rowFor($product->id);

        $this->assertSame('inventory:' . $batch->id, $row['batches'][0]['ref']);

        $this->actingAs($this->admin)->get('/admin/current-stock/finished-products')
            ->assertStatus(200)
            ->assertSee('pcs-hist SaHistory')
            ->assertSee('data-ref="inventory:' . $batch->id . '"', false)
            ->assertSee('SaHistoryModal');
    }

    /**
     * The batch strip has a column of its own.
     *
     * Under the product name it had the full width of the sheet to
     * stretch across, so a batch number sat at one end of the line and
     * its quantity at the other. The column is what keeps them together.
     *
     * @test
     */
    public function the_batches_have_a_column_of_their_own()
    {
        $this->receive($this->quietProduct()->id, 250, 'PCS-COL');

        $this->actingAs($this->admin)->get('/admin/current-stock/finished-products')
            ->assertStatus(200)
            ->assertSee('<th width="32%">Held Against</th>', false);
    }
}
