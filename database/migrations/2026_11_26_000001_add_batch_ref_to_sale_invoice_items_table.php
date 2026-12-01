<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

/**
 * Which batch a D.O. line blocked its material from.
 *
 * batch_no was already here, but only as the number the desk typed: it names
 * nothing the system can give stock back to. batch_ref is the addressable
 * "<source>:<id>" reference, so undoing a line at D.O. Ready can put the qty
 * back into the very batch it was blocked from.
 *
 * Nullable on purpose. Lines written before this — and anything saved by the
 * older screens that still type the number in — simply have no reference, and
 * undo gives their qty back to the product without touching any batch.
 */
class AddBatchRefToSaleInvoiceItemsTable extends Migration
{
    public function up()
    {
        Schema::table('sale_invoice_items', function (Blueprint $table) {
            if (!Schema::hasColumn('sale_invoice_items', 'batch_ref')) {
                $table->string('batch_ref')->nullable()->after('batch_no');
                $table->index('batch_ref', 'sii_batch_ref_idx');
            }
        });
    }

    public function down()
    {
        Schema::table('sale_invoice_items', function (Blueprint $table) {
            if (Schema::hasColumn('sale_invoice_items', 'batch_ref')) {
                $table->dropIndex('sii_batch_ref_idx');
                $table->dropColumn('batch_ref');
            }
        });
    }
}
