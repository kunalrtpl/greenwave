<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A ledger for raw material, as finished product and packing already have.
 *
 * raw_materials.current_stock has been moved by whatever happened to touch
 * it, with nothing written down beside it. A figure that looks wrong today
 * cannot be explained, and a figure that is wrong cannot be found. From
 * here on the column is moved only by App\Services\RawMaterialStockService,
 * which writes one of these lines every time.
 *
 * Raw material arrives in batches — raw_material_inventories rows, each
 * with its own supplier batch number — so unlike the packing ledger this
 * one carries the batch a movement belongs to. That is what lets a batch
 * be read back on its own, the way a finished-product batch can be.
 *
 * The balance itself is not kept here. It stays on raw_materials, so every
 * screen that already reads current_stock keeps working; this table is the
 * record of how it got there.
 */
class CreateRawMaterialStockLedgersTable extends Migration
{
    public function up()
    {
        if (Schema::hasTable('raw_material_stock_ledgers')) {
            return;
        }

        Schema::create('raw_material_stock_ledgers', function (Blueprint $table) {
            $table->increments('id');

            $table->integer('raw_material_id')->unsigned()->index();

            // Which batch moved. Null for a movement against the material as
            // a whole — an opening balance, or a correction nobody can pin
            // to one consignment.
            $table->integer('raw_material_inventory_id')->unsigned()->nullable()->index();

            $table->enum('entry_type', ['credit', 'debit']);

            // Kgs, to three places: raw material is weighed, not counted.
            $table->decimal('qty', 15, 3);
            $table->decimal('stock_before', 15, 3)->default(0);
            $table->decimal('stock_after', 15, 3)->default(0);

            // What moved it, and the words to print for it.
            $table->string('source', 60)->nullable()->index();
            $table->string('source_label')->nullable();

            // The document it belongs to, so a line can be followed back.
            $table->string('reference_type')->nullable();
            $table->integer('reference_id')->unsigned()->nullable();
            $table->string('reference_no')->nullable();

            // Said as the desk wrote it, so a line reads without a join.
            $table->string('batch_no')->nullable()->index();

            $table->text('remarks')->nullable();
            $table->text('notes')->nullable();

            $table->integer('created_by')->unsigned()->nullable();
            $table->string('created_by_name')->nullable();

            $table->timestamps();

            // Every screen reads one material in date order.
            $table->index(['raw_material_id', 'created_at'], 'rmsl_material_date');
            $table->index(['reference_type', 'reference_id'], 'rmsl_reference');
        });
    }

    public function down()
    {
        Schema::dropIfExists('raw_material_stock_ledgers');
    }
}
