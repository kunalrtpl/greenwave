<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

/**
 * Every movement of packing material, the way product_stock_ledgers records
 * every movement of finished product.
 *
 * packing_types.stock has always been a running total with nothing behind
 * it: it went up when packing was received and down when a finished-product
 * entry consumed some, and if the figure ever looked wrong there was no way
 * to find out why. This is that record — one line per movement, saying how
 * much, which way, what caused it, and who did it.
 *
 * Packing material has no batches. A bag is a bag: there is nothing to trace
 * back to a drum, so there is no batch reference here and none is wanted.
 * The reference columns point at whatever document caused the movement — a
 * packing receipt, the finished-product entry that used the bags, or nothing
 * at all for a stores adjustment.
 */
class CreatePackingStockLedgersTable extends Migration
{
    public function up()
    {
        if (Schema::hasTable('packing_stock_ledgers')) {
            return;
        }

        Schema::create('packing_stock_ledgers', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->unsignedBigInteger('packing_type_id')->index();

            // credit = packing came in, debit = packing went out.
            $table->string('entry_type', 10);
            $table->integer('qty');

            // The balance either side of this line, so a row can be read on
            // its own without replaying everything before it.
            $table->integer('stock_before')->default(0);
            $table->integer('stock_after')->default(0);

            // What caused it: packing_receipt, finished_product, adjustment.
            $table->string('source', 50)->nullable();
            $table->string('source_label', 100)->nullable();

            // The document behind it, when there is one.
            $table->string('reference_type', 100)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_no', 100)->nullable();

            $table->text('remarks')->nullable();
            $table->text('notes')->nullable();

            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('created_by_name', 191)->nullable();

            $table->timestamps();

            $table->index(['reference_type', 'reference_id'], 'psl_pack_reference_index');
            $table->index('source', 'psl_pack_source_index');
        });
    }

    public function down()
    {
        Schema::dropIfExists('packing_stock_ledgers');
    }
}
