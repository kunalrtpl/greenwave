<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Raw material joins the three stock screens, and its entries screen gets
 * the address its neighbours already use.
 *
 * Current Stock Position, Movement Analysis and Stock Adjustment each hold
 * Finished Products and Packing Material. Raw material was the gap: its
 * stock moved with nothing written down and no screen to read it on. Each
 * section gains a third child, sorted last so the two that exist keep
 * their places.
 *
 * The entries screen is a rename, not a new row — the id stays, so every
 * grant in user_roles against it survives. Only the address changes:
 * admin/entry/rm was the odd one out beside
 * admin/incoming-entries/finished-products and .../packing-material.
 */
class AddRawMaterialStockModules extends Migration
{
    /** The old address for the raw material entries screen. */
    const ENTRY_WAS = 'admin/entry/rm';
    const ENTRY_NOW = 'admin/incoming-entries/raw-material';

    /** parent route => [name, route, session_value, sortorder] */
    private function children()
    {
        return [
            'admin/current-stock/packing-material' => [
                'Raw Material', 'admin/current-stock/raw-material', 'rawMaterialCurrentStock', 3,
            ],
            'admin/movement-analysis/packing-material' => [
                'Raw Material', 'admin/movement-analysis/raw-material', 'rawMaterialMovementAnalysis', 3,
            ],
            'admin/stock-adjustment/packing-material' => [
                'Raw Material', 'admin/stock-adjustment/raw-material', 'rawMaterialStockAdjustment', 3,
            ],
        ];
    }

    public function up()
    {
        DB::table('modules')
            ->where('view_route', self::ENTRY_WAS)
            ->update(['view_route' => self::ENTRY_NOW, 'updated_at' => now()]);

        foreach ($this->children() as $siblingRoute => $child) {
            list($name, $route, $session, $sortorder) = $child;

            // Found through a sibling rather than by a hard-coded parent id,
            // because those differ between this database and the client's.
            $sibling = DB::table('modules')->where('view_route', $siblingRoute)->first();

            if (!$sibling) {
                continue;
            }

            $exists = DB::table('modules')->where('view_route', $route)->exists();

            if (!$exists) {
                DB::table('modules')->insert([
                    'name'           => $name,
                    'parent_id'      => $sibling->parent_id,
                    'view_route'     => $route,
                    'edit_route'     => '',
                    'delete_route'   => '',
                    'icon'           => '',
                    'session_value'  => $session,
                    'status'         => 1,
                    'sortorder'      => $sortorder,
                    'shown_in_roles' => 1,
                    'table_name'     => '',
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ]);
            }

            $this->resyncParent($sibling->parent_id);
        }
    }

    public function down()
    {
        DB::table('modules')
            ->where('view_route', self::ENTRY_NOW)
            ->update(['view_route' => self::ENTRY_WAS, 'updated_at' => now()]);

        foreach ($this->children() as $siblingRoute => $child) {
            $route   = $child[1];
            $sibling = DB::table('modules')->where('view_route', $siblingRoute)->first();

            DB::table('modules')->where('view_route', $route)->delete();

            if ($sibling) {
                $this->resyncParent($sibling->parent_id);
            }
        }
    }

    /**
     * A parent's session_value is the CSV of its children's, and the
     * sidebar opens the right section off it. Rebuilt rather than appended
     * to, so it cannot drift out of step with the children themselves.
     */
    private function resyncParent($parentId)
    {
        if (!$parentId) {
            return;
        }

        $values = DB::table('modules')
            ->where('parent_id', $parentId)
            ->orderBy('sortorder')
            ->pluck('session_value')
            ->filter()
            ->implode(',');

        DB::table('modules')->where('id', $parentId)
            ->update(['session_value' => $values, 'updated_at' => now()]);
    }
}
