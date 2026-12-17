<?php

namespace Tests\Feature;

use App\Product;
use App\ProductStockLedger;
use App\Services\MovementAnalysisService;
use App\Services\ProductStockService;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesRfdBatches;
use Tests\TestCase;

/**
 * Reports → Movement Analysis.
 *
 * The register the stores desk kept by hand: opening stock batch by batch,
 * every movement after it, and what is left.
 *
 * The thing held down hardest is that the sheet adds up — opening plus
 * what came in less what went out is the closing figure, and the closing
 * figure is the stock. A report of stock that disagrees with stock is
 * worse than no report.
 */
class MovementAnalysisTest extends TestCase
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

        $this->admin = User::where('type', 'admin')->where('status', 1)->firstOrFail();

        // A product with no history of its own, so the arithmetic below is
        // this test's and not the dev database's.
        $this->product = $this->quietProduct();
    }

    /* ─────────────────────────── The arithmetic ─────────────────────────── */

    /** @test */
    public function the_sheet_adds_up()
    {
        $this->credit(1000, 'B1', '2026-06-10');
        $this->credit(500, 'B2', '2026-06-15');
        $this->debit(300, 'B1', '2026-06-20');

        $r = $this->report('2026-06-01', '2026-06-30');

        $this->assertSame(0.0, (float) $r['opening']['total']);
        $this->assertSame(1500.0, (float) $r['total_in']);
        $this->assertSame(300.0, (float) $r['total_out']);
        $this->assertSame(1200.0, (float) $r['closing']['total'],
            'opening + in − out');
    }

    /** What happened before the range is the opening figure, not a row. */
    /** @test */
    public function movement_before_the_range_becomes_the_opening_stock()
    {
        $this->credit(800, 'B1', '2026-05-02');
        $this->credit(200, 'B2', '2026-05-03');
        $this->credit(100, 'B3', '2026-06-10');

        $r = $this->report('2026-06-01', '2026-06-30');

        $this->assertSame(1000.0, (float) $r['opening']['total']);
        $this->assertSame(['B1' => 800.0, 'B2' => 200.0], $this->floats($r['opening']['batches']));
        $this->assertCount(1, $r['events'], 'only June shows as a movement');
        $this->assertSame(1100.0, (float) $r['closing']['total']);
    }

    /** @test */
    public function movement_after_the_range_is_left_out_entirely()
    {
        $this->credit(500, 'B1', '2026-06-10');
        $this->credit(900, 'B2', '2026-07-05');

        $r = $this->report('2026-06-01', '2026-06-30');

        $this->assertCount(1, $r['events']);
        $this->assertSame(500.0, (float) $r['closing']['total'], 'July is not in June');
    }

    /** @test */
    public function the_closing_figure_agrees_with_the_stock_on_hand()
    {
        $this->credit(1000, 'B1', '2026-06-10');
        $this->debit(250, 'B1', '2026-06-20');

        $r = $this->report('2026-01-01', '2030-12-31');

        $onHand = (float) DB::table('product_stocks')
            ->where('product_id', $this->product->id)->sum('total_stock');

        $this->assertSame($onHand, (float) $r['closing']['total']);
    }

    /** A batch received and fully sold inside the range is in neither balance. */
    /** @test */
    public function a_batch_that_came_and_went_is_not_left_sitting_at_zero()
    {
        $this->credit(400, 'GONE', '2026-06-05');
        $this->debit(400, 'GONE', '2026-06-25');
        $this->credit(100, 'STAYS', '2026-06-26');

        $r = $this->report('2026-06-01', '2026-06-30');

        $this->assertArrayNotHasKey('GONE', $r['closing']['batches']);
        $this->assertArrayHasKey('STAYS', $r['closing']['batches']);
        $this->assertSame(100.0, (float) $r['closing']['total']);
    }

    /* ─────────────────────── How a row reads ─────────────────────── */

    /** @test */
    public function the_running_balance_is_carried_down_the_sheet()
    {
        $this->credit(1000, 'B1', '2026-06-10');
        $this->credit(500, 'B2', '2026-06-12');
        $this->debit(300, 'B1', '2026-06-14');

        $balances = array_column($this->report('2026-06-01', '2026-06-30')['events'], 'balance');

        $this->assertSame([1000.0, 1500.0, 1200.0], array_map('floatval', $balances));
    }

    /** @test */
    public function the_rows_are_in_the_order_the_movements_happened()
    {
        // Entered out of order, as a backdated entry always is.
        $this->credit(100, 'LATE', '2026-06-28');
        $this->credit(200, 'EARLY', '2026-06-02');

        $dates = array_map(function ($e) {
            return $e['date']->toDateString();
        }, $this->report('2026-06-01', '2026-06-30')['events']);

        $this->assertSame(['2026-06-02', '2026-06-28'], $dates);
    }

    /** @test */
    public function each_kind_of_movement_says_what_it_is()
    {
        $this->credit(1000, 'B1', '2026-06-10');
        $this->debit(100, 'B1', '2026-06-11', ProductStockService::SOURCE_DISPATCH_ORDER);
        $this->debit(50, 'B1', '2026-06-12', ProductStockService::SOURCE_ADJUSTMENT, 'Expired');
        $this->debit(20, 'B1', '2026-06-13', ProductStockService::SOURCE_SAMPLE_DISPATCH);

        $what = array_column($this->report('2026-06-01', '2026-06-30')['events'], 'what');

        $this->assertSame(['Incoming', 'Sale', 'Stock Write Off', 'Sample Dispatch'], $what);
    }

    /**
     * A credit against the sale source is a dispatch put back, not a sale.
     * Labelling it "Sale" on a row that added stock reads as an error.
     *
     * @test
     */
    public function a_movement_put_back_says_so()
    {
        $this->credit(500, 'B1', '2026-06-10');
        $this->debit(100, 'B1', '2026-06-11', ProductStockService::SOURCE_DISPATCH_ORDER);
        $this->credit(100, 'B1', '2026-06-12', ProductStockService::SOURCE_DISPATCH_ORDER);
        $this->credit(30, 'B1', '2026-06-13', ProductStockService::SOURCE_ADJUSTMENT);

        $what = array_column($this->report('2026-06-01', '2026-06-30')['events'], 'what');

        $this->assertContains('Sale Undone', $what);
        $this->assertContains('Write Off Reversed', $what);
    }

    /** The reason is the one note worth carrying; the rest is already on the row. */
    /** @test */
    public function a_write_off_carries_its_reason_and_an_incoming_entry_carries_no_note()
    {
        $this->credit(500, 'B1', '2026-06-10');
        $this->debit(50, 'B1', '2026-06-12', ProductStockService::SOURCE_ADJUSTMENT, 'Expired — left in the sun');

        $events = $this->report('2026-06-01', '2026-06-30')['events'];

        $this->assertNull($events[0]['note'], 'the incoming row repeats nothing');
        $this->assertSame('Expired — left in the sun', $events[1]['note']);
    }

    /** @test */
    public function the_batches_of_one_movement_are_listed_under_it()
    {
        $this->credit(1000, 'B1', '2026-06-01');
        $this->credit(1000, 'B2', '2026-06-01');

        $event = $this->report('2026-06-01', '2026-06-30')['events'][0];

        $this->assertArrayHasKey('B1', $event['batches']);
    }

    /* ─────────────────────────── Edges ─────────────────────────── */

    /** @test */
    public function a_range_with_nothing_in_it_still_reports_the_balances()
    {
        $this->credit(700, 'B1', '2026-05-10');

        $r = $this->report('2026-06-01', '2026-06-30');

        $this->assertCount(0, $r['events']);
        $this->assertSame(700.0, (float) $r['opening']['total']);
        $this->assertSame(700.0, (float) $r['closing']['total'], 'unchanged, and said so');
    }

    /** @test */
    public function a_product_that_has_never_moved_reports_zeroes_rather_than_breaking()
    {
        $r = $this->report('2026-06-01', '2026-06-30');

        $this->assertSame(0.0, (float) $r['opening']['total']);
        $this->assertSame(0.0, (float) $r['closing']['total']);
        $this->assertCount(0, $r['events']);
    }

    /** A movement on the first or last day is inside the range, not outside. */
    /** @test */
    public function the_range_takes_in_both_its_end_days()
    {
        $this->credit(100, 'FIRST', '2026-06-01');
        $this->credit(200, 'LAST', '2026-06-30');

        $this->assertCount(2, $this->report('2026-06-01', '2026-06-30')['events']);
    }

    /* ─────────────────────────── The screen ─────────────────────────── */

    /** @test */
    public function the_screen_opens_on_the_form_with_nothing_chosen()
    {
        $this->actingAs($this->admin)->get('/admin/movement-analysis/finished-products')
            ->assertStatus(200)
            ->assertSee('Movement Analysis')
            ->assertSee('Choose a product and a date range');
    }

    /** @test */
    public function the_screen_draws_the_report_once_a_product_is_chosen()
    {
        $this->credit(1000, 'SCREEN-B1', '2026-06-10');

        $this->actingAs($this->admin)
            ->get($this->url('/admin/movement-analysis/finished-products', '2026-06-01', '2026-06-30'))
            ->assertStatus(200)
            ->assertSee('Opening Stock')
            ->assertSee('Closing Stock')
            ->assertSee('SCREEN-B1');
    }

    /** @test */
    public function a_range_the_wrong_way_round_is_refused_in_plain_words()
    {
        $this->actingAs($this->admin)
            ->get($this->url('/admin/movement-analysis/finished-products', '2026-06-30', '2026-06-01'))
            ->assertStatus(200)
            ->assertSee('The From date is after the To date.')
            ->assertDontSee('Closing Stock');
    }

    /**
     * Nothing has moved tomorrow. A range reaching past today only adds
     * empty days and makes the closing figure read like a forecast, so
     * the screen pulls both ends back — in the date boxes and for a URL
     * typed by hand.
     *
     * @test
     */
    public function the_screen_will_not_report_past_today()
    {
        $this->credit(400, 'TODAY-B1', now()->subDays(2)->toDateString());

        $future = now()->addMonths(6)->toDateString();
        $today  = now()->toDateString();

        $html = $this->actingAs($this->admin)
            ->get($this->url('/admin/movement-analysis/finished-products', now()->startOfMonth()->toDateString(), $future))
            ->assertStatus(200)
            ->getContent();

        $this->assertContains('value="' . $today . '"', $html,
            'the To box came back holding today, not the future date asked for');
        $this->assertNotContains('value="' . $future . '"', $html);
    }

    /** @test */
    public function the_date_boxes_do_not_offer_tomorrow()
    {
        $html = $this->actingAs($this->admin)->get('/admin/movement-analysis/finished-products')->getContent();

        $this->assertSame(2, substr_count($html, 'max="' . now()->toDateString() . '"'),
            'both From and To stop at today');
    }

    /** @test */
    public function the_screen_opens_on_this_month_so_far()
    {
        $html = $this->actingAs($this->admin)->get('/admin/movement-analysis/finished-products')->getContent();

        $this->assertContains('value="' . now()->startOfMonth()->toDateString() . '"', $html, 'From');
        $this->assertContains('value="' . now()->toDateString() . '"', $html, 'To');
    }

    /* ─────────────────────────── The PDF ─────────────────────────── */

    /** @test */
    public function the_report_downloads_as_a_pdf()
    {
        $this->credit(1000, 'PDF-B1', '2026-06-10');
        $this->debit(250, 'PDF-B1', '2026-06-20', ProductStockService::SOURCE_DISPATCH_ORDER);

        $response = $this->actingAs($this->admin)
            ->get($this->url('/admin/movement-analysis/finished-products/pdf', '2026-06-01', '2026-06-30'));

        $response->assertStatus(200);
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertContains('attachment;', (string) $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent(), 'a real PDF, not an error page');
    }

    /** @test */
    public function the_pdf_is_named_for_the_product_and_the_range()
    {
        $this->credit(100, 'B1', '2026-06-10');

        $name = (string) $this->actingAs($this->admin)
            ->get($this->url('/admin/movement-analysis/finished-products/pdf', '2026-06-01', '2026-06-30'))
            ->headers->get('content-disposition');

        $this->assertContains('20260601', $name);
        $this->assertContains('20260630', $name);
    }

    /** @test */
    public function the_pdf_route_refuses_a_range_the_wrong_way_round_rather_than_rendering_one()
    {
        $this->actingAs($this->admin)
            ->get($this->url('/admin/movement-analysis/finished-products/pdf', '2026-06-30', '2026-06-01'))
            ->assertStatus(302);
    }

    /* ─────────────────────────── Helpers ─────────────────────────── */

    private function report($from, $to)
    {
        return app(MovementAnalysisService::class)->generate($this->product->id, $from, $to);
    }

    private function url($path, $from, $to)
    {
        return $path . '?' . http_build_query([
            'product_id' => $this->product->id,
            'from'       => $from,
            'to'         => $to,
        ]);
    }

    /** A product with no ledger history, so the sums here are this test's. */
    private function quietProduct()
    {
        $busy = ProductStockLedger::distinct()->pluck('product_id')->all();

        $product = Product::where('status', 1)
            ->when($busy, function ($q) use ($busy) {
                return $q->whereNotIn('id', $busy);
            })
            ->first();

        $this->assertNotNull($product, 'the dev database has a product with no movement');

        return $product;
    }

    private function credit($qty, $batch, $date, $source = null)
    {
        return $this->record(ProductStockLedger::ENTRY_CREDIT, $qty, $batch, $date,
            $source ?: ProductStockService::SOURCE_INCOMING_MATERIAL, null);
    }

    private function debit($qty, $batch, $date, $source = null, $notes = null)
    {
        return $this->record(ProductStockLedger::ENTRY_DEBIT, $qty, $batch, $date,
            $source ?: ProductStockService::SOURCE_DISPATCH_ORDER, $notes);
    }

    /**
     * A ledger line dated by hand.
     *
     * Written straight rather than through ProductStockService, because
     * these tests are about how a line reads on the sheet and on what date
     * it lands — the service's own behaviour is held down by
     * ProductStockLedgerTest.
     */
    private function record($entryType, $qty, $batch, $date, $source, $notes)
    {
        $before = (float) DB::table('product_stocks')
            ->where('product_id', $this->product->id)->sum('total_stock');

        $after = $entryType === ProductStockLedger::ENTRY_CREDIT
            ? $before + $qty
            : $before - $qty;

        DB::table('product_stocks')->updateOrInsert(
            ['product_id' => $this->product->id],
            ['total_stock' => $after, 'incoming_stock' => $after,
             'production_stock' => 0, 'updated_at' => now(), 'created_at' => now()]
        );

        $line = new ProductStockLedger();
        $line->product_id      = $this->product->id;
        $line->entry_type      = $entryType;
        $line->stock_type      = 'incoming';
        $line->qty             = $qty;
        $line->stock_before    = $before;
        $line->stock_after     = $after;
        $line->total_before    = $before;
        $line->total_after     = $after;
        $line->source          = $source;
        $line->batch_no        = $batch;
        $line->notes           = $notes;
        $line->created_by_name = $this->admin->name;
        $line->created_at      = $date . ' 10:00:00';
        $line->updated_at      = $date . ' 10:00:00';
        $line->save();

        return $line;
    }

    private function floats(array $batches)
    {
        return array_map('floatval', $batches);
    }

    /* ──────────── A way into each batch's own ledger ──────────── */

    /**
     * Every batch on the sheet carries a way into its own history.
     *
     * The ledger records a batch by number alone, which is all the sheet
     * itself needs. Opening that batch's history needs the row it came
     * from, so the numbers are resolved back to inventory ids. This is
     * what says that resolution still happens.
     *
     * @test
     */
    public function each_batch_offers_its_own_history()
    {
        $batch = $this->rfdBatch($this->product->id, 250, 'MA-HIST-1');
        $this->credit(250, 'MA-HIST-1', '2026-06-10');

        $report = $this->report('2026-06-01', '2026-06-30');

        $this->assertArrayHasKey('refs', $report);
        $this->assertSame('inventory:' . $batch->id, $report['refs']['MA-HIST-1']);
    }

    /** @test */
    public function the_sheet_draws_the_history_link()
    {
        $batch = $this->rfdBatch($this->product->id, 250, 'MA-HIST-2');
        $this->credit(250, 'MA-HIST-2', '2026-06-10');

        $this->actingAs($this->admin)
            ->get($this->url('/admin/movement-analysis/finished-products', '2026-06-01', '2026-06-30'))
            ->assertStatus(200)
            ->assertSee('ma-hist SaHistory')
            ->assertSee('data-ref="inventory:' . $batch->id . '"', false)
            ->assertSee('SaHistoryModal');
    }

    /**
     * Only this product's batches are resolved.
     *
     * A batch number is the supplier's, not ours, so two products can
     * carry the same one. Picking up the other product's row would open a
     * history belonging to stock that is not on this sheet at all.
     *
     * @test
     */
    public function a_number_another_product_shares_is_not_picked_up()
    {
        $mine = $this->rfdBatch($this->product->id, 100, 'SHARED-NO');
        $this->credit(100, 'SHARED-NO', '2026-06-10');

        $other  = Product::where('status', 1)->where('id', '!=', $this->product->id)->firstOrFail();
        $theirs = $this->rfdBatch($other->id, 50, 'SHARED-NO');

        $refs = $this->report('2026-06-01', '2026-06-30')['refs'];

        $this->assertSame('inventory:' . $mine->id, $refs['SHARED-NO']);
        $this->assertNotSame('inventory:' . $theirs->id, $refs['SHARED-NO']);
    }

    /** @test */
    public function a_line_with_no_batch_has_nothing_to_open()
    {
        $this->credit(100, '', '2026-06-10');

        $refs = $this->report('2026-06-01', '2026-06-30')['refs'];

        $this->assertArrayNotHasKey('No batch', $refs);
        $this->assertArrayNotHasKey('', $refs);
    }

    /**
     * The batches sit in a column of their own.
     *
     * They used to sit under the event in the Particulars cell, which was
     * wide enough for the longest event description and left the strip
     * stranded against the left of it. The column is what keeps that from
     * coming back.
     *
     * @test
     */
    public function the_batches_have_a_column_of_their_own()
    {
        $this->credit(100, 'MA-COL', '2026-06-10');

        $this->actingAs($this->admin)
            ->get($this->url('/admin/movement-analysis/finished-products', '2026-06-01', '2026-06-30'))
            ->assertStatus(200)
            ->assertSee('<th width="21%">Batches</th>', false);
    }
}
