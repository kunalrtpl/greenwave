<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether an incoming entry takes its packing out of stores.
 *
 * Material does not always arrive in packing this factory owns. It can
 * come in the supplier's own drums, or in bags already paid for against
 * another account, and in those cases the entry still has to be made but
 * nothing should leave the packing stores against it.
 *
 * Until now every RFD entry was assumed to consume packing, so the entry
 * was refused when stores did not hold enough. That refusal is right when
 * the packing really is coming out of stores and wrong when it is not —
 * which is what this flag settles.
 *
 * On the existing rows the flag is set to what actually happened rather
 * than to a flat default. An entry that took packs out of stores has a
 * debit standing against it in packing_stock_ledgers; writing it down as
 * "no packing consumed" would make the row contradict the ledger, and
 * deleting it would then leave those packs permanently out of stores.
 * Entries that never recorded packing — nearly all of them, since the
 * section was switched off for most of this table's life — come out
 * false, which is the state the desk expects to find them in.
 */
class AddPackingConsumptionToProductInventories extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('product_inventories', 'packing_consumption')) {
            return;
        }

        Schema::table('product_inventories', function (Blueprint $table) {
            $table->boolean('packing_consumption')
                ->default(0)
                ->after('packs_consumed');
        });

        // What the row already says about itself.
        DB::table('product_inventories')
            ->where('packs_consumed', '>', 0)
            ->whereNotNull('packing_type_id')
            ->update(['packing_consumption' => 1]);
    }

    public function down()
    {
        if (!Schema::hasColumn('product_inventories', 'packing_consumption')) {
            return;
        }

        Schema::table('product_inventories', function (Blueprint $table) {
            $table->dropColumn('packing_consumption');
        });
    }
}
