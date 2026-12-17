<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Product Current Stock, as it was first filed under Products Management.
 *
 * Superseded by 2026_12_15_000001_restructure_stock_menu, which puts this
 * page under Current Stock Position and gives it its final route. Nothing was
 * deployed between the two, so rather than add a row here and move it
 * three migrations later, this one does nothing and the restructure is the
 * single place the menu is described.
 *
 * It is kept rather than deleted so a database that already ran it stays
 * consistent with the migrations table.
 */
class AddProductCurrentStockModule extends Migration
{
    public function up()
    {
        // See 2026_12_15_000001_restructure_stock_menu.
    }

    public function down()
    {
        // Nothing was done, so there is nothing to undo.
    }
}
