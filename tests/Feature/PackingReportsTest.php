<?php

namespace Tests\Feature;

use App\PackingSizeInventory;
use App\PackingType;
use App\Services\PackingCurrentStockService;
use App\Services\PackingMovementAnalysisService;
use App\Services\PackingStockService;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The packing-material halves of Current Stock Position and Movement
 * Analysis, and the menu structure the four sections hang off.
 *
 * Packing is pooled rather than held in batches, so these two read their
 * figures off packing_stock_ledgers. The thing worth holding down is that
 * what the sheet reports and what the shelf column holds stay the same
 * number — and that where they do not, the sheet says so.
 */
class PackingReportsTest extends TestCase
{
    use DatabaseTransactions;

    /** @var \App\User */
    private $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::where('type', 'admin')->where('status', 1)->firstOrFail();
        $this->actingAs($this->admin);
    }

    /* ────────────────── Current Stock Position ────────────────── */

    /** @test */
    public function a_type_is_reported_at_the_packs_it_holds()
    {
        $packing = $this->received(400);

        $row = $this->stockRow($packing->id);

        $this->assertSame(400, $row['stock']);
        $this->assertSame(400, $row['in']);
        $this->assertSame(0, $row['out']);
    }

    /** @test */
    public function what_went_out_is_counted_separately_from_what_came_in()
    {
        $packing = $this->received(500);
        $this->used($packing, 120);

        $row = $this->stockRow($packing->id);

        $this->assertSame(380, $row['stock']);
        $this->assertSame(500, $row['in']);
        $this->assertSame(120, $row['out']);
        $this->assertTrue($row['tallies']);
    }

    /**
     * The column and the ledger have to be the same number. A column moved
     * without a line written is exactly the kind of drift this sheet is
     * read to catch, so it is shown rather than smoothed over.
     *
     * @test
     */
    public function a_column_moved_behind_the_ledgers_back_is_reported_as_off()
    {
        $packing = $this->received(200);

        PackingType::where('id', $packing->id)->increment('stock', 30);

        $row = $this->stockRow($packing->id);

        $this->assertFalse($row['tallies']);
        $this->assertSame(200, $row['ledger'], 'what the ledger accounts for');
        $this->assertSame(230, $row['stock'], 'what the shelf column claims');
    }

    /** @test */
    public function all_packing_leaves_out_types_nothing_has_ever_touched()
    {
        $holding = $this->received(60);
        $never   = $this->packingType();

        $ids = array_column($this->report(null)['types'], 'id');

        $this->assertContains($holding->id, $ids);
        $this->assertNotContains($never->id, $ids);
    }

    /**
     * A type that has been emptied still appears: its movement is the
     * reason the shelf is bare, and leaving it out hides that.
     *
     * @test
     */
    public function a_type_emptied_down_to_nothing_still_appears()
    {
        $packing = $this->received(100);
        $this->used($packing, 100);

        $ids = array_column($this->report(null)['types'], 'id');

        $this->assertContains($packing->id, $ids);
        $this->assertSame(0, $this->stockRow($packing->id)['stock']);
    }

    /** @test */
    public function one_type_is_reported_even_when_it_holds_nothing()
    {
        $packing = $this->packingType();

        $report = $this->report($packing->id);

        $this->assertCount(1, $report['types']);
        $this->assertSame(0, $report['types'][0]['stock']);
        $this->assertTrue($report['single']);
    }

    /** @test */
    public function the_total_is_the_sum_of_the_lines()
    {
        $report = $this->report(null);

        $this->assertSame(
            array_sum(array_column($report['types'], 'stock')),
            $report['total']
        );
    }

    /** @test */
    public function the_sheet_agrees_with_the_shelf_column()
    {
        foreach ($this->report(null)['types'] as $row) {
            $this->assertSame(
                (int) PackingType::where('id', $row['id'])->value('stock'),
                $row['stock'],
                $row['name'] . ' is reported at a figure the column does not hold'
            );
        }
    }

    /* ────────────────── Movement Analysis ────────────────── */

    /** @test */
    public function the_movement_sheet_adds_up()
    {
        $packing = $this->received(300);
        $this->used($packing, 50);

        $report = $this->movement($packing->id, '2000-01-01', date('Y-m-d'));

        $this->assertSame(300, $report['total_in']);
        $this->assertSame(50, $report['total_out']);
        $this->assertSame(250, $report['closing']);
        $this->assertTrue($report['tallies']);
    }

    /** @test */
    public function movement_before_the_range_becomes_the_opening_figure()
    {
        $packing = $this->received(500);

        // Backdated so it sits before the range rather than inside it.
        DB::table('packing_stock_ledgers')
            ->where('packing_type_id', $packing->id)
            ->update(['created_at' => '2020-01-15 09:00:00']);

        $report = $this->movement($packing->id, '2021-01-01', date('Y-m-d'));

        $this->assertSame(500, $report['opening'], 'carried in, not listed');
        $this->assertCount(0, $report['events']);
        $this->assertSame(500, $report['closing']);
    }

    /** @test */
    public function movement_after_the_range_is_left_out()
    {
        $packing = $this->received(250);

        $report = $this->movement($packing->id, '2020-01-01', '2020-12-31');

        $this->assertSame(0, $report['opening']);
        $this->assertCount(0, $report['events']);
    }

    /** @test */
    public function the_balance_is_read_off_the_ledger_not_recomputed()
    {
        $packing = $this->received(1000);
        $this->used($packing, 400);

        $report = $this->movement($packing->id, '2000-01-01', date('Y-m-d'));

        $balances = array_column($report['events'], 'balance');

        $this->assertSame([1000, 600], $balances);
        $this->assertSame(
            (int) PackingType::where('id', $packing->id)->value('stock'),
            $report['closing']
        );
    }

    /** @test */
    public function every_movement_is_labelled_in_words()
    {
        $packing = $this->received(120);
        $this->used($packing, 20);

        foreach ($this->movement($packing->id, '2000-01-01', date('Y-m-d'))['events'] as $event) {
            $this->assertNotEmpty($event['what']);
            $this->assertNotRegExp('/_/', $event['what'], 'a source key, not a label');
        }
    }

    /* ────────────────────────── The screens ────────────────────────── */

    /** @test */
    public function the_packing_stock_screen_opens_on_everything()
    {
        $packing = $this->received(90);

        $this->get('/admin/current-stock/packing-material')
            ->assertStatus(200)
            ->assertSee('Packs On Shelf')
            ->assertSee($packing->name);
    }

    /** @test */
    public function the_packing_stock_screen_draws_one_type()
    {
        $wanted = $this->received(40);
        $other  = $this->received(40);

        $this->get('/admin/current-stock/packing-material?scope=packing&packing_type_id=' . $wanted->id)
            ->assertStatus(200)
            ->assertSee($wanted->name)
            ->assertSee('Selected type');

        /* The sheet is what has to be narrowed, not the page: every type is
           in the dropdown whichever one is chosen, so looking for the other
           name anywhere in the HTML would only ever find that. */
        $ids = array_column($this->report($wanted->id)['types'], 'id');

        $this->assertSame([$wanted->id], $ids);
        $this->assertNotContains($other->id, $ids);
    }

    /** @test */
    public function a_type_with_nothing_chosen_is_refused()
    {
        $this->get('/admin/current-stock/packing-material?scope=packing')
            ->assertStatus(200)
            ->assertSee('Choose a packing type');
    }

    /** @test */
    public function the_packing_movement_screen_opens_blank_then_draws()
    {
        $packing = $this->received(70);

        $this->get('/admin/movement-analysis/packing-material')
            ->assertStatus(200)
            ->assertDontSee('Movement Register');

        $this->get('/admin/movement-analysis/packing-material?packing_type_id=' . $packing->id)
            ->assertStatus(200)
            ->assertSee($packing->name)
            ->assertSee('Opening Stock');
    }

    /** @test */
    public function the_packing_movement_screen_refuses_a_backwards_range()
    {
        $packing = $this->received(10);

        $this->get('/admin/movement-analysis/packing-material?packing_type_id=' . $packing->id
                . '&from=' . date('Y-m-d') . '&to=2020-01-01')
            ->assertStatus(200)
            ->assertSee('From date is after the To date');
    }

    /** @test */
    public function neither_date_box_offers_tomorrow()
    {
        $this->get('/admin/movement-analysis/packing-material')
            ->assertStatus(200)
            ->assertSee('max="' . date('Y-m-d') . '"', false);
    }

    /* ────────────────────────── The PDFs ────────────────────────── */

    /** @test */
    public function the_packing_stock_sheet_downloads_as_a_pdf()
    {
        $response = $this->get('/admin/current-stock/packing-material/pdf?scope=all');

        $response->assertStatus(200);
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertContains('attachment;', (string) $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    /** @test */
    public function the_packing_movement_sheet_downloads_as_a_pdf()
    {
        $packing = $this->received(30);

        $response = $this->get('/admin/movement-analysis/packing-material/pdf?packing_type_id=' . $packing->id);

        $response->assertStatus(200);
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertContains(date('Ymd'), (string) $response->headers->get('content-disposition'));
    }

    /** @test */
    public function a_pdf_route_turns_a_bad_request_away()
    {
        $this->get('/admin/current-stock/packing-material/pdf?scope=packing')->assertStatus(302);
        $this->get('/admin/movement-analysis/packing-material/pdf')->assertStatus(302);
    }

    /* ────────────────────────── The menu ────────────────────────── */

    /**
     * Four sections, each asked of finished product or of packing material,
     * in the order the client set them out.
     *
     * @test
     */
    public function the_four_sections_each_carry_both_halves_in_order()
    {
        $expected = [
            'Incoming Entries' => [
                'admin/incoming-entries/finished-products',
                'admin/incoming-entries/packing-material',
            ],
            'Current Stock Position' => [
                'admin/current-stock/finished-products',
                'admin/current-stock/packing-material',
            ],
            'Movement Analysis' => [
                'admin/movement-analysis/finished-products',
                'admin/movement-analysis/packing-material',
            ],
            'Stock Adjustment' => [
                'admin/stock-adjustment/finished-products',
                'admin/stock-adjustment/packing-material',
            ],
        ];

        $order = [];

        foreach ($expected as $name => $routes) {
            $section = DB::table('modules')->where('name', $name)->where('parent_id', 'ROOT')->first();

            $this->assertNotNull($section, $name . ' is not a section');

            $order[$name] = (int) $section->sortorder;

            foreach ($routes as $i => $route) {
                $child = DB::table('modules')->where('view_route', $route)->first();

                $this->assertNotNull($child, $route . ' has no menu row');
                $this->assertEquals($section->id, $child->parent_id, $route . ' is not under ' . $name);
                $this->assertSame($i === 0 ? 'Finished Products' : 'Packing Material', $child->name);
                $this->assertEquals($i + 1, $child->sortorder, $route . ' is out of order');
                $this->assertEquals(1, $child->shown_in_roles, $route . ' cannot be granted');
            }
        }

        $this->assertSame(array_values($order), array_values(array_unique($order)), 'two sections tie');
        $this->assertEquals(array_values($order), array_values(array_sort($order)) , 'sections are out of order');
    }

    /**
     * The sidebar lights an entry by matching Session::get('active') against
     * the value on its row, so a row carrying a value no controller sets
     * would render a page with nothing highlighted.
     *
     * @test
     */
    public function every_entry_carries_the_value_its_page_marks_active()
    {
        $pages = [
            'admin/incoming-entries/finished-products' => 'inventory-rfdm-entry',
            'admin/incoming-entries/packing-material'  => 'inventory-pm',
            'admin/current-stock/finished-products'    => 'productCurrentStock',
            'admin/current-stock/packing-material'     => 'packingCurrentStock',
            'admin/movement-analysis/finished-products'=> 'movementAnalysis',
            'admin/movement-analysis/packing-material' => 'packingMovementAnalysis',
            'admin/stock-adjustment/finished-products' => 'stockAdjustment',
            'admin/stock-adjustment/packing-material'  => 'packingStockAdjustment',
        ];

        foreach ($pages as $route => $value) {
            $child = DB::table('modules')->where('view_route', $route)->first();

            $this->assertSame($value, $child->session_value, $route);

            // And the section heading lists it, or it opens closed.
            $parent = DB::table('modules')->where('id', $child->parent_id)->first();

            $this->assertContains(
                $value,
                explode(',', (string) $parent->session_value),
                $parent->name . ' does not open on ' . $route
            );
        }
    }

    /** @test */
    public function each_page_sits_in_the_menu_exactly_once()
    {
        $routes = [
            'admin/incoming-entries/finished-products',
            'admin/incoming-entries/packing-material',
            'admin/current-stock/finished-products',
            'admin/current-stock/packing-material',
            'admin/movement-analysis/finished-products',
            'admin/movement-analysis/packing-material',
            'admin/stock-adjustment/finished-products',
            'admin/stock-adjustment/packing-material',
        ];

        foreach ($routes as $route) {
            $this->assertSame(1, DB::table('modules')->where('view_route', $route)->count(), $route);
        }

        // And the addresses they used to answer on are gone from the menu.
        foreach (['admin/entry/rfdm', 'admin/inventory/pm', 'admin/product-current-stock',
                  'admin/movement-analysis', 'admin/stock-adjustment',
                  'admin/packing-stock-adjustment'] as $old) {
            $this->assertSame(0, DB::table('modules')->where('view_route', $old)->count(), $old . ' lingers');
        }
    }

    /** @test */
    public function the_old_addresses_still_lead_somewhere()
    {
        $moved = [
            '/admin/entry/rfdm'               => '/admin/incoming-entries/finished-products',
            '/admin/inventory/pm'             => '/admin/incoming-entries/packing-material',
            '/admin/product-current-stock'    => '/admin/current-stock/finished-products',
            '/admin/movement-analysis'        => '/admin/movement-analysis/finished-products',
            '/admin/stock-adjustment'         => '/admin/stock-adjustment/finished-products',
            '/admin/packing-stock-adjustment' => '/admin/stock-adjustment/packing-material',
        ];

        foreach ($moved as $from => $to) {
            $this->get($from)->assertRedirect($to);
        }
    }

    /* ─────────────────────────── Helpers ─────────────────────────── */

    private function report($packingTypeId)
    {
        return app(PackingCurrentStockService::class)->generate($packingTypeId);
    }

    private function movement($packingTypeId, $from, $to)
    {
        return app(PackingMovementAnalysisService::class)->generate($packingTypeId, $from, $to);
    }

    private function stockRow($packingTypeId)
    {
        $report = $this->report($packingTypeId);

        $this->assertCount(1, $report['types']);

        return $report['types'][0];
    }

    /** A packing type with packs received the way the screen receives them. */
    private function received($packs)
    {
        $packing = $this->packingType();

        PackingSizeInventory::createPMInventory([
            'packing_type_id' => $packing->id,
            'incoming_date'   => date('Y-m-d'),
            'stock'           => $packs,
            'remarks'         => '',
        ]);

        return $packing->fresh();
    }

    /** Packs going out on a finished-product entry. */
    private function used(PackingType $packing, $packs)
    {
        PackingStockService::debit($packing->id, $packs, [
            'source'       => PackingStockService::SOURCE_FINISHED_PRODUCT,
            'reference_no' => 'PR-' . uniqid(),
        ]);
    }

    private function packingType()
    {
        $packing = new PackingType();
        $packing->name               = 'PR Type ' . uniqid();
        $packing->tare_weight        = 0;
        $packing->price              = 0;
        $packing->stock              = 0;
        $packing->lab_sample         = 0;
        $packing->additional_packing = 0;
        $packing->status             = 1;
        $packing->save();

        return $packing;
    }

    /* ──────────── Reading the sheet ──────────── */

    /**
     * Movement sits in columns, not in a list under the type's name.
     *
     * As a list each label sat against the left of a wide cell with its
     * figure pushed to the right edge, and the eye had to cross the gap
     * once per line. The client said as much. The columns are what keeps
     * that from coming back.
     *
     * @test
     */
    public function movement_reads_in_columns()
    {
        $this->received(40);

        $this->get('/admin/current-stock/packing-material')
            ->assertStatus(200)
            ->assertSee('<th width="13%" class="num">Received</th>', false)
            ->assertSee('<th width="13%" class="num">Used</th>', false)
            ->assertSee('<th width="15%" class="num">Last Moved</th>', false);
    }

    /** @test */
    public function the_totals_row_carries_the_movement_columns_too()
    {
        $this->received(40);
        $this->received(60);

        $html = $this->get('/admin/current-stock/packing-material')
            ->assertStatus(200)
            ->getContent();

        // Six headings, so six cells in the row that totals them.
        $this->assertSame(6, substr_count($html, '<th width='), 'the register has six columns');
    }

    /**
     * The tick on the ledger-check tile is markup, not text.
     *
     * Printed through an escaping tag it came out on the sheet as its own
     * HTML entity.
     *
     * @test
     */
    public function the_printed_ledger_check_shows_a_tick_not_an_entity()
    {
        $this->received(40);

        $pdf = (string) $this->get('/admin/current-stock/packing-material/pdf')
            ->assertStatus(200)
            ->getContent();

        $this->assertNotContains('&#10003;', $pdf);
    }
}
