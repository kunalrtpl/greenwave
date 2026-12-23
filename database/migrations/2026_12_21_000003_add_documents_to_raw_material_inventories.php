<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * COA and the internal QC report, on a raw material batch.
 *
 * A finished-product batch already carries both. Raw material is the side
 * where the supplier's certificate actually matters most — it is the only
 * evidence of what arrived — and until now there was nowhere to put it,
 * so it lived in somebody's mail.
 *
 * Both nullable: material is often received before its paperwork catches
 * up, and holding the entry back for a document would leave the stock
 * uncounted.
 */
class AddDocumentsToRawMaterialInventories extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('raw_material_inventories')) {
            return;
        }

        Schema::table('raw_material_inventories', function (Blueprint $table) {
            if (!Schema::hasColumn('raw_material_inventories', 'coa')) {
                $table->string('coa')->nullable()->after('remarks');
            }

            if (!Schema::hasColumn('raw_material_inventories', 'qc_report')) {
                $table->string('qc_report')->nullable()->after('coa');
            }
        });
    }

    public function down()
    {
        if (!Schema::hasTable('raw_material_inventories')) {
            return;
        }

        Schema::table('raw_material_inventories', function (Blueprint $table) {
            foreach (['coa', 'qc_report'] as $column) {
                if (Schema::hasColumn('raw_material_inventories', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
}
