<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Indexes for the order → dispatch flow.
 *
 * Every table in this module had indexes on its foreign keys and on nothing
 * else, so each screen read the whole table: EXPLAIN reported type=ALL with
 * possible_keys=NULL for the D.O. Ready, Bill Ready, Dispatched Material and
 * "next D.O. number" queries alike, over 12k sale_invoices and 16k lines.
 *
 * Every index below is here because a query in app/Http/Controllers/Admin or
 * in App\SaleInvoice actually filters, groups or orders by those columns.
 * Nothing is added on spec.
 *
 * Two things deliberately left out:
 *
 *   sale_invoices.lr_no — Dispatched Material filters it as `lr_no != ''`,
 *   which matches 59% of the table. An index is not used for a predicate
 *   that loose, and the screen's real lookup goes through dealer_invoice_no,
 *   which is indexed below.
 *
 *   purchase_order_items.created_at is indexed for the ORDER BY only. The
 *   date filter beside it is a whereDate(), which wraps the column in
 *   DATE() and cannot use an index whatever we add here.
 */
class AddIndexesToOrderDispatchTables extends Migration
{
    /**
     * Index name => [table, columns, why].
     *
     * Named explicitly rather than letting Laravel generate names, because a
     * generated name for a two-column index is long enough to be awkward to
     * drop by hand later.
     */
    private function indexes()
    {
        return [
            /* ── sale_invoices: 12k rows, read by all four flow screens ── */

            // The stage marker. dealer_invoice_no = '' is 22 rows out of
            // 12,098 — Finalize D.O. and D.O. Ready both hang off it. The
            // same column is looked up by value for billinvoices(),
            // dispatchedMaterials() and the duplicate-invoice check, and
            // grouped by on two screens.
            'si_dealer_invoice_no_idx' => ['sale_invoices', ['dealer_invoice_no']],

            // doinvoices() runs once per row drawn on D.O. Ready, so a full
            // scan here was a full scan per D.O. on the page.
            'si_do_ref_no_idx' => ['sale_invoices', ['do_ref_no']],

            // generateDoNumbers() asks for the highest do_number in the
            // financial year every time a D.O. is raised: a scan plus a
            // filesort became a single index lookup.
            'si_fy_do_number_idx' => ['sale_invoices', ['do_financial_year', 'do_number']],

            // Bill Ready orders by it, and the dealer / customer invoice
            // APIs select a date range of it.
            'si_sale_invoice_date_idx' => ['sale_invoices', ['sale_invoice_date']],

            // Bill Ready: transport_name = '' then grouped by
            // dealer_invoice_no. In this order the index answers the filter
            // and hands the grouping its rows already in order, so the
            // temporary table and filesort both go.
            'si_transport_dealer_inv_idx' => ['sale_invoices', ['transport_name', 'dealer_invoice_no']],

            /* ── sale_invoice_items: 16k rows ── */

            // The batch filter on Dispatched Material. 5,255 distinct values,
            // so a named batch narrows to a handful of lines.
            'sii_batch_no_idx' => ['sale_invoice_items', ['batch_no']],

            /* ── purchase_orders ── */

            // Every orders screen starts by collecting PO ids for an action,
            // and most then filter by status. Small here, thousands of rows
            // in production.
            'po_action_status_idx' => ['purchase_orders', ['action', 'po_status']],

            // The PO No. filter on the orders lists.
            'po_ref_no_string_idx' => ['purchase_orders', ['po_ref_no_string']],

            // The customer's own PO number, filtered on the orders lists.
            'po_customer_po_no_idx' => ['purchase_orders', ['customer_purchase_order_no']],

            /* ── purchase_order_items ── */

            // PO Dispatch Planning pages through these oldest-first.
            'poi_created_at_idx' => ['purchase_order_items', ['created_at']],

            // The Urgent / On Hold filter.
            'poi_item_action_idx' => ['purchase_order_items', ['item_action']],

            /* ── product_inventories ── */

            // The live duplicate-batch check on Add Incoming Material counts
            // rows by this as the desk types, and the RFD entry list filters
            // on it.
            'pi_supplier_batch_no_idx' => ['product_inventories', ['supplier_batch_no']],

            // ProductBatchSource::batchesFor() asks for a set of products'
            // RFD batches. product_id leads because that is the IN() list;
            // the existing single-column index on it stays, since other
            // queries use product_id on its own.
            'pi_product_type_idx' => ['product_inventories', ['product_id', 'type']],
        ];
    }

    public function up()
    {
        foreach ($this->indexes() as $name => $spec) {
            list($table, $columns) = $spec;

            if (!Schema::hasTable($table) || $this->hasIndex($table, $name)) {
                continue;
            }

            // Every column has to exist — these are old tables and a column
            // could have been dropped on an installation we do not know.
            foreach ($columns as $column) {
                if (!Schema::hasColumn($table, $column)) {
                    continue 2;
                }
            }

            Schema::table($table, function (Blueprint $blueprint) use ($columns, $name) {
                $blueprint->index($columns, $name);
            });
        }
    }

    public function down()
    {
        foreach ($this->indexes() as $name => $spec) {
            list($table, $columns) = $spec;

            if (!Schema::hasTable($table) || !$this->hasIndex($table, $name)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($name) {
                $blueprint->dropIndex($name);
            });
        }
    }

    /** Re-runnable: an index already there is left alone rather than retried. */
    private function hasIndex($table, $name)
    {
        return count(DB::select(
            'SHOW INDEX FROM `' . $table . '` WHERE Key_name = ?',
            [$name]
        )) > 0;
    }
}
