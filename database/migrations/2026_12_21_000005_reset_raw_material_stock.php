<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Raw material starts again from zero.
 *
 * The figures on raw_materials.current_stock were never written down
 * anywhere. They had been moved by the production job card module, by
 * hand, and by entries that recorded nothing beside them, so there is no
 * way to say what any of them means or to check one against the floor.
 *
 * Every screen that reads them from here on — Current Stock Position,
 * Movement Analysis, Stock Adjustment — is only as good as what it starts
 * from, and carrying a figure nobody can explain into a ledger would put
 * a number on paper that the ledger cannot stand behind. So the slate is
 * wiped and stores counts the material back in through Add Incoming
 * Material, which now writes a line every time.
 *
 * WHAT THIS DELETES, and it cannot be undone:
 *   - every row in raw_material_inventories, and the history, checklists
 *     and media hanging off them
 *   - every line in raw_material_stock_ledgers
 *   - the job card rows that point at those batches — requirements and
 *     issue logs — which would otherwise be left pointing at nothing
 *   - current_stock and opening_stock on every raw material, set to 0
 *
 * The raw materials themselves are kept. It is their stock that is
 * untrustworthy, not the fact that they exist, and deleting them would
 * take the recipes and purchase orders that name them with it.
 */
class ResetRawMaterialStock extends Migration
{
    public function up()
    {
        DB::transaction(function () {

            $batchIds = DB::table('raw_material_inventories')->pluck('id')->all();

            if (!empty($batchIds)) {
                /*
                 | The job card module's own rows, cleared here rather than
                 | in that module — nothing in it is being changed, but a
                 | requirement pointing at a batch that no longer exists is
                 | worse than no requirement at all. The job cards
                 | themselves are untouched; only their link to these
                 | batches goes.
                 */
                $this->clear('batch_sheet_requirements', 'raw_material_inventory_id', $batchIds);
                $this->clear('batch_sheet_material_logs', 'raw_material_inventory_id', $batchIds);

                // Everything hanging off a batch, before the batch itself.
                $this->clear('raw_material_inventory_histories', 'raw_material_inventory_id', $batchIds);
                $this->clear('raw_material_inventory_checklists', 'raw_material_inventory_id', $batchIds);
                $this->clear('raw_material_inventory_media', 'raw_material_inventory_id', $batchIds);

                DB::table('raw_material_inventories')->whereIn('id', $batchIds)->delete();
            }

            // The ledger goes with them: it describes movements of stock
            // that no longer exists, and a ledger opening on a balance it
            // cannot account for is not a record of anything.
            if (DB::getSchemaBuilder()->hasTable('raw_material_stock_ledgers')) {
                DB::table('raw_material_stock_ledgers')->delete();
            }

            DB::table('raw_materials')->update([
                'current_stock' => 0,
                'opening_stock' => 0,
                'updated_at'    => now(),
            ]);
        });
    }

    /**
     * There is no way back. The rows are gone and the figures they came
     * from were never recorded anywhere else — that is the whole reason
     * this migration exists. Restore from a backup if it has to be
     * undone.
     */
    public function down()
    {
        // Deliberately empty.
    }

    /** Delete by a column, only if that table and column are there. */
    private function clear($table, $column, array $ids)
    {
        $schema = DB::getSchemaBuilder();

        if (!$schema->hasTable($table) || !$schema->hasColumn($table, $column)) {
            return;
        }

        DB::table($table)->whereIn($column, $ids)->delete();
    }
}
