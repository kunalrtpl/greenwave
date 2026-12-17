<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clears packing stock: the balances, the receipts behind them, and the
 * ledger.
 *
 * The figures in that column were never really used: nothing counted
 * packing in or out in earnest, so they are leftovers rather than a
 * balance anybody trusts. Everything will be entered again through Add
 * Incoming Material now that packing is accounted for properly.
 *
 * packing_size_inventories goes with them — those rows are the receipts
 * that produced the balances, and they were test entries too. The ledger
 * goes as well, in the same step and for the same reason: the whole point
 * of packing_stock_ledgers is that the balance can be explained line by
 * line, and leaving a handful of lines behind a balance that was reset to
 * zero would break that on the first day.
 *
 * All three start empty together, so from here on stock always equals the
 * sum of the ledger, and every line has a receipt or an entry behind it.
 *
 * One way. down() restores nothing, because there is nothing worth
 * restoring — the old numbers carry no meaning.
 */
class ResetPackingTypeStock extends Migration
{
    public function up()
    {
        if (Schema::hasTable('packing_stock_ledgers')) {
            DB::table('packing_stock_ledgers')->truncate();
        }

        // The receipts that produced those balances — test entries, all of
        // them. Truncated rather than deleted so the ids start again too.
        if (Schema::hasTable('packing_size_inventories')) {
            DB::table('packing_size_inventories')->truncate();
        }

        if (Schema::hasTable('packing_types')) {
            DB::table('packing_types')->update(['stock' => 0]);
        }
    }

    public function down()
    {
        // Deliberately empty: the figures this cleared were leftovers, and
        // putting arbitrary numbers back would be worse than leaving zero.
    }
}
