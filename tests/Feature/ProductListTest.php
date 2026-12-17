<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ProductsController;
use App\Product;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Products Management → Finished Products.
 *
 * The register of what this factory sells. It used to be a DataTable that
 * posted the whole list back on every keystroke and built its rows as HTML
 * strings inside the controller; it is now a plain paginated query, with
 * the filters in the URL.
 *
 * What these tests hold down is the part a rewrite like that can quietly
 * get wrong: that a filter actually narrows the list, that it survives a
 * page link, and that the three readiness pills still say the same thing
 * about a product as the old screen did.
 *
 * The dev database is live, so nothing here counts rows page-wide; each
 * test makes its own product and looks only at that.
 */
class ProductListTest extends TestCase
{
    use DatabaseTransactions;

    /** @var \App\User */
    private $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::where('type', 'admin')->where('status', 1)->firstOrFail();
    }

    /* ─────────────────────────── The list ─────────────────────────── */

    /**
     * The screen opens.
     *
     * @test
     */
    public function the_register_lists_products()
    {
        $product = $this->makeProduct(['product_name' => 'ZZ LIST OPENS']);

        $this->actingAs($this->admin)
            ->get('/admin/products?search=ZZ LIST OPENS')
            ->assertStatus(200)
            ->assertSee('ZZ LIST OPENS')
            ->assertSee('Product Register');
    }

    /**
     * It is paged, not fetched whole.
     *
     * 50 to a page is the point of the rewrite: the old screen asked for
     * every row it could and leaned on the browser to hide the rest.
     *
     * @test
     */
    public function the_register_is_paged()
    {
        $response = $this->actingAs($this->admin)->get('/admin/products');

        $products = $response->original->getData()['products'];

        $this->assertSame(50, $products->perPage());
        $this->assertLessThanOrEqual(50, $products->count());
        $this->assertGreaterThan(0, $products->total());
    }

    /**
     * The numbering runs on across pages.
     *
     * A list that starts again at 1 on page two cannot be read out over
     * the phone, which is what the S.No column is for.
     *
     * @test
     */
    public function the_numbering_carries_on_to_the_next_page()
    {
        $response = $this->actingAs($this->admin)->get('/admin/products?page=2');

        $products = $response->original->getData()['products'];

        $this->assertSame(51, $products->firstItem());
        $response->assertSee('51');
    }

    /* ─────────────────────────── Filters ─────────────────────────── */

    /**
     * One box searches name, code and HSN.
     *
     * Nobody at the desk knows which of the three they have been given.
     *
     * @test
     */
    public function one_box_finds_a_product_by_name_code_or_hsn()
    {
        $product = $this->makeProduct([
            'product_name' => 'ZZ SEARCHABLE ONE',
            'product_code' => 'ZZCODE1',
            'hsn_code'     => '99887766',
        ]);

        foreach (['ZZ SEARCHABLE ONE', 'ZZCODE1', '99887766'] as $term) {
            $found = $this->idsFor(['search' => $term]);

            $this->assertContains($product->id, $found, 'Searching "' . $term . '" did not find it.');
        }
    }

    /**
     * A search that matches nothing says so.
     *
     * @test
     */
    public function a_search_that_matches_nothing_says_so()
    {
        $this->actingAs($this->admin)
            ->get('/admin/products?search=ZZZ-NO-SUCH-PRODUCT-ZZZ')
            ->assertStatus(200)
            ->assertSee('No product matches these filters.');
    }

    /**
     * Inactive products are kept out when Active is asked for.
     *
     * @test
     */
    public function the_status_filter_narrows_the_list()
    {
        $off = $this->makeProduct(['product_name' => 'ZZ SWITCHED OFF', 'status' => 0]);
        $on  = $this->makeProduct(['product_name' => 'ZZ SWITCHED ON',  'status' => 1]);

        $active = $this->idsFor(['status' => 1, 'search' => 'ZZ SWITCHED']);

        $this->assertContains($on->id, $active);
        $this->assertNotContains($off->id, $active);

        $inactive = $this->idsFor(['status' => 0, 'search' => 'ZZ SWITCHED']);

        $this->assertContains($off->id, $inactive);
        $this->assertNotContains($on->id, $inactive);
    }

    /**
     * Availability is one question with three answers.
     *
     * "On sale" has to mean neither flag is set — not merely that the
     * product is not discontinued.
     *
     * @test
     */
    public function availability_tells_the_three_states_apart()
    {
        $onSale = $this->makeProduct(['product_name' => 'ZZ AVAIL SALE']);
        $out    = $this->makeProduct(['product_name' => 'ZZ AVAIL OUT',  'not_available' => 1]);
        $gone   = $this->makeProduct(['product_name' => 'ZZ AVAIL GONE', 'discontinued'  => 1]);

        $sale = $this->idsFor(['availability' => 'available', 'search' => 'ZZ AVAIL']);
        $this->assertContains($onSale->id, $sale);
        $this->assertNotContains($out->id, $sale);
        $this->assertNotContains($gone->id, $sale);

        $notAvailable = $this->idsFor(['availability' => 'not_available', 'search' => 'ZZ AVAIL']);
        $this->assertContains($out->id, $notAvailable);
        $this->assertNotContains($onSale->id, $notAvailable);

        $discontinued = $this->idsFor(['availability' => 'discontinued', 'search' => 'ZZ AVAIL']);
        $this->assertContains($gone->id, $discontinued);
        $this->assertNotContains($onSale->id, $discontinued);
    }

    /**
     * Two filters narrow together, not one after the other.
     *
     * @test
     */
    public function two_filters_both_apply()
    {
        $wanted = $this->makeProduct(['product_name' => 'ZZ BOTH YES', 'status' => 1]);
        $wrong  = $this->makeProduct(['product_name' => 'ZZ BOTH NO',  'status' => 0]);

        $found = $this->idsFor(['search' => 'ZZ BOTH', 'status' => 1]);

        $this->assertContains($wanted->id, $found);
        $this->assertNotContains($wrong->id, $found);
    }

    /**
     * A filter survives the page links.
     *
     * This is the one that a rewrite loses silently: page two drops the
     * filter and shows the whole list again, which reads as a filter that
     * did nothing rather than one that was forgotten.
     *
     * @test
     */
    public function a_filter_survives_a_page_link()
    {
        $html = $this->actingAs($this->admin)
            ->get('/admin/products?status=1&page=2')
            ->getContent();

        $this->assertContains('status=1', $html,
            'The pager dropped the filter, so page two would show everything.');
    }

    /**
     * The filters come back filled in.
     *
     * @test
     */
    public function the_filters_keep_what_was_asked_of_them()
    {
        $html = $this->actingAs($this->admin)
            ->get('/admin/products?search=ZZ+KEPT&status=0')
            ->getContent();

        $this->assertContains('value="ZZ KEPT"', $html);

        // The Inactive option comes back chosen. Matched loosely because
        // Blade leaves its own whitespace around the attribute.
        $this->assertRegExp('/<option value="0"[^>]*selected[^>]*>\s*Inactive/', $html,
            'The status the list was filtered by is not the one shown.');
    }

    /**
     * Clear is offered only when there is something to clear.
     *
     * @test
     */
    public function clear_is_offered_only_once_something_is_filtered()
    {
        $plain = $this->actingAs($this->admin)->get('/admin/products');
        $this->assertFalse($plain->original->getData()['filtered']);

        $filtered = $this->actingAs($this->admin)->get('/admin/products?search=ZZ');
        $this->assertTrue($filtered->original->getData()['filtered']);
        $this->assertContains('Clear', $filtered->getContent());
    }

    /* ─────────────────────── Readiness ─────────────────────── */

    /**
     * Readiness says what is still to be filled in, and says that it
     * thins the page rather than the list.
     *
     * @test
     */
    public function readiness_explains_that_it_thins_the_page()
    {
        $response = $this->actingAs($this->admin)->get('/admin/products?incomplete=1');

        $response->assertStatus(200)
            ->assertSee('thins each page');
    }

    /**
     * A product with nothing filled in is not ready.
     *
     * @test
     */
    public function a_product_with_nothing_filled_in_is_not_ready()
    {
        $product = $this->makeProduct([
            'product_name' => 'ZZ NOTHING FILLED',
            'status'       => 1,
            'packing_cost' => '',
            'moq'          => '',
        ]);

        $this->assertSame('red', ProductsController::costingState($product));
        $this->assertNull(ProductsController::dealerPrice($product));
    }

    /**
     * A switched-off product is grey, not red.
     *
     * Nothing is wanted of a product that is not being sold, so flagging
     * it as incomplete would be asking for work that need not be done.
     *
     * @test
     */
    public function a_switched_off_product_is_not_asked_for_anything()
    {
        $product = $this->makeProduct(['product_name' => 'ZZ OFF GREY', 'status' => 0]);

        $this->assertSame('grey', ProductsController::qcState($product));
        $this->assertSame('grey', ProductsController::costingState($product));
    }

    /**
     * A traded product is not asked for our own paperwork.
     *
     * It is somebody else's product: there is no MSDS or technical
     * literature of ours to attach to it.
     *
     * @test
     */
    public function a_traded_product_is_not_asked_for_our_own_paperwork()
    {
        $traded = $this->makeProduct([
            'product_name'          => 'ZZ TRADED',
            'status'                => 1,
            'is_trader_product'     => 1,
            'technical_literature'  => '',
            'msds'                  => '',
        ]);

        // Missing literature and MSDS must not be what fails it; only the
        // checklist, which every product needs.
        $ours = $this->makeProduct([
            'product_name'          => 'ZZ OURS',
            'status'                => 1,
            'is_trader_product'     => 0,
            'technical_literature'  => '',
            'msds'                  => '',
        ]);

        $this->assertSame('red', ProductsController::qcState($ours),
            'Our own product with no MSDS should not read as complete.');

        // And the traded one is red too — but for the checklist it really
        // does lack, not for our paperwork. Shown by the fact that giving
        // it the MSDS it is not asked for changes nothing.
        $this->assertSame('red', ProductsController::qcState($traded));

        $traded->msds = 'msds.pdf';
        $traded->technical_literature = 'tl.pdf';

        $this->assertSame('red', ProductsController::qcState($traded),
            'Our paperwork is not what a traded product is judged on.');
    }

    /**
     * The dealer price is read from where each kind of product keeps it.
     *
     * @test
     */
    public function the_dealer_price_is_read_from_the_right_place()
    {
        $traded = $this->makeProduct([
            'product_name'      => 'ZZ PRICED TRADED',
            'is_trader_product' => 1,
            'dealer_price'      => 250,
        ]);

        $this->assertSame(250.0, ProductsController::dealerPrice($traded));

        // Ours keeps it on the pricing row, not on the product.
        $ours = $this->makeProduct([
            'product_name'      => 'ZZ PRICED OURS',
            'is_trader_product' => 0,
            'dealer_price'      => 250,
        ]);

        $this->assertNull(ProductsController::dealerPrice($ours),
            'A price sitting on the product itself is not our product\'s price.');
    }

    /**
     * A product without a price says so rather than showing nothing.
     *
     * @test
     */
    public function a_product_without_a_price_says_pending()
    {
        $product = $this->makeProduct([
            'product_name'      => 'ZZ NO PRICE YET',
            'status'            => 1,
            'is_trader_product' => 1,
            'dealer_price'      => 0,
        ]);

        $row = $this->rowFor(
            $this->actingAs($this->admin)->get('/admin/products?search=ZZ NO PRICE YET')->getContent(),
            'ZZ NO PRICE YET'
        );

        $this->assertContains('Pending', $row);
    }

    /* ─────────────────────── What a row offers ─────────────────────── */

    /**
     * The two availability boxes still lock each other.
     *
     * A product cannot be both out of stock for now and gone for good,
     * and the screen has to make that impossible rather than merely
     * unlikely.
     *
     * @test
     */
    public function the_two_availability_boxes_lock_each_other()
    {
        $gone = $this->makeProduct(['product_name' => 'ZZ LOCKED GONE', 'discontinued' => 1]);

        $row = $this->rowFor(
            $this->actingAs($this->admin)->get('/admin/products?search=ZZ LOCKED GONE')->getContent(),
            'ZZ LOCKED GONE'
        );

        $this->assertContains('not_available_toggle', $row);
        $this->assertContains('disabled', $row,
            'Discontinued is set, so Not available should not be clickable.');
    }

    /**
     * The status switch keeps the markup its handler reads.
     *
     * One handler in admin-script.js drives every switch in the admin and
     * binds on these class names; a prettier switch here would be a
     * second way of doing the same thing.
     *
     * @test
     */
    public function the_status_switch_is_the_one_the_admin_already_has()
    {
        $product = $this->makeProduct(['product_name' => 'ZZ SWITCH MARKUP', 'status' => 1]);

        $row = $this->rowFor(
            $this->actingAs($this->admin)->get('/admin/products?search=ZZ SWITCH MARKUP')->getContent(),
            'ZZ SWITCH MARKUP'
        );

        $this->assertContains('toogle_switch', $row);
        $this->assertContains('bootstrap-switch-on', $row);
        $this->assertContains('rel="products"', $row);
        $this->assertContains('id="' . $product->id . '"', $row);
    }

    /**
     * A sampling product is not offered QC or costing.
     *
     * It is not a product yet, so there is nothing to cost.
     *
     * @test
     */
    public function a_sampling_product_is_offered_only_its_basics()
    {
        $product = $this->makeProduct([
            'product_name'        => 'ZZ STILL SAMPLING',
            'product_status_type' => 'sampling',
        ]);

        $row = $this->rowFor(
            $this->actingAs($this->admin)->get('/admin/products?search=ZZ STILL SAMPLING')->getContent(),
            'ZZ STILL SAMPLING'
        );

        $this->assertContains('>Basic<', $row);
        $this->assertNotContains('>QC<', $row);
        $this->assertNotContains('>Costing<', $row);
    }

    /**
     * The three pills still lead where they led.
     *
     * @test
     */
    public function the_pills_lead_to_the_same_screens_as_before()
    {
        $product = $this->makeProduct(['product_name' => 'ZZ PILL LINKS']);

        $row = $this->rowFor(
            $this->actingAs($this->admin)->get('/admin/products?search=ZZ PILL LINKS')->getContent(),
            'ZZ PILL LINKS'
        );

        $this->assertContains('/admin/add-edit-product/' . $product->id, $row);
        $this->assertContains('/admin/product-qc/' . $product->id, $row);
        $this->assertContains('/admin/product-costing/' . $product->id, $row);
    }

    /* ─────────────────── The screen is off DataTables ─────────────────── */

    /**
     * The rows are no longer built as strings in the controller.
     *
     * That is what the rewrite was for: the markup now lives beside the
     * page it belongs to, where it can be read.
     *
     * @test
     */
    public function the_controller_no_longer_writes_the_markup()
    {
        $php = file_get_contents(app_path('Http/Controllers/Admin/ProductsController.php'));

        $action = substr($php, strpos($php, 'public function products('));
        $action = substr($action, 0, strpos($action, 'public function qcState'));

        $this->assertNotContains('<div', $action);
        $this->assertNotContains('bootstrap-switch', $action);
        $this->assertNotContains('recordsTotal', $action,
            'The DataTables response is still being built.');
    }

    /**
     * And the page no longer asks for one.
     *
     * @test
     */
    public function the_page_no_longer_loads_a_datatable()
    {
        $html = file_get_contents(
            resource_path('views/admin/products/products.blade.php')
        );

        $this->assertNotContains('datatable_ajax', $html);
        $this->assertContains('pd-pager', $html);
    }

    /* ─────────────────────────── Helpers ─────────────────────────── */

    /**
     * The ids the list comes back with, for a given set of filters.
     *
     * Read off the paginator rather than the HTML, so the dev database's
     * own products cannot make a page-wide count say the wrong thing.
     *
     * @param  array $filters
     * @return array
     */
    private function idsFor(array $filters)
    {
        $response = $this->actingAs($this->admin)
            ->get('/admin/products?' . http_build_query($filters));

        $response->assertStatus(200);

        return $response->original->getData()['products']
            ->pluck('id')->all();
    }

    /**
     * One row of the sheet, by the product named in it.
     *
     * @param  string $html
     * @param  string $name
     * @return string
     */
    private function rowFor($html, $name)
    {
        // Look inside the table only: the filter box above it echoes the
        // search term back, so the first mention of the name on the page
        // is not in a row at all.
        $body = strpos($html, '<tbody>');
        $this->assertNotFalse($body, 'The sheet has no rows.');

        $at = strpos($html, $name, $body);
        $this->assertNotFalse($at, 'No row of the sheet mentions ' . $name . '.');

        $start = strrpos(substr($html, 0, $at), '<tr');
        $end   = strpos($html, '</tr>', $at);

        return substr($html, $start, $end - $start);
    }

    /**
     * A product of this test's own, so nothing here depends on what the
     * dev database happens to hold.
     *
     * Product is not mass-assignable, so it is built attribute by
     * attribute.
     *
     * @param  array $attributes
     * @return \App\Product
     */
    private function makeProduct(array $attributes = [])
    {
        $product = new Product();

        $product->product_name       = 'ZZ TEST PRODUCT';
        $product->product_code       = 'ZZT' . mt_rand(10000, 99999);
        $product->status             = 1;
        $product->is_trader_product  = 0;
        $product->not_available      = 0;
        $product->discontinued       = 0;

        foreach ($attributes as $key => $value) {
            $product->{$key} = $value;
        }

        $product->save();

        return $product->fresh();
    }
}
