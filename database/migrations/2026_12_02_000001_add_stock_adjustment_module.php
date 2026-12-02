<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Stock Adjustment screen's menu entry, under Working Section.
 *
 * The sidebar and the role screen are both built from `modules`, so a screen
 * that is not in this table is invisible in both — it cannot be navigated to
 * and no employee can be given access to it. Adding the row here rather than
 * by hand means every installation gets it from `php artisan migrate`.
 *
 * Re-runnable: an existing row with the same route is updated, not doubled.
 */
class AddStockAdjustmentModule extends Migration
{
    /** Working Section — where the other stores and plant screens live. */
    const PARENT_ID  = 59;
    const VIEW_ROUTE = 'admin/stock-adjustment';

    public function up()
    {
        if (!Schema::hasTable('modules')) {
            return;
        }

        // Last in its section, so nothing already on screen moves.
        $sortorder = (int) DB::table('modules')
            ->where('parent_id', self::PARENT_ID)
            ->max('sortorder') + 1;

        $row = [
            'name'           => 'Stock Adjustment',
            'parent_id'      => self::PARENT_ID,
            'view_route'     => self::VIEW_ROUTE,
            'edit_route'     => '',
            'delete_route'   => '',
            'icon'           => '',
            // What Session::put('active', ...) sets, which is how the sidebar
            // knows to light this entry up.
            'session_value'  => 'stockAdjustment',
            'status'         => 1,
            'sortorder'      => $sortorder,
            'shown_in_roles' => 1,
            'table_name'     => '',
            'updated_at'     => now(),
        ];

        $existing = DB::table('modules')->where('view_route', self::VIEW_ROUTE)->first();

        if ($existing) {
            DB::table('modules')->where('id', $existing->id)->update($row);

            return;
        }

        DB::table('modules')->insert($row + ['created_at' => now()]);
    }

    public function down()
    {
        if (!Schema::hasTable('modules')) {
            return;
        }

        $module = DB::table('modules')->where('view_route', self::VIEW_ROUTE)->first();

        if (!$module) {
            return;
        }

        // The access rows granted against it go too, or they would be left
        // pointing at a module id that no longer exists.
        if (Schema::hasTable('user_roles')) {
            DB::table('user_roles')->where('module_id', $module->id)->delete();
        }

        DB::table('modules')->where('id', $module->id)->delete();
    }
}
