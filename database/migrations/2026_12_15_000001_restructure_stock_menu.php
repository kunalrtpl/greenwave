<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Four sections, each asked of finished product or of packing material.
 *
 *   Incoming Entries         → Finished Products · Packing Material
 *   Current Stock Position   → Finished Products · Packing Material
 *   Movement Analysis        → Finished Products · Packing Material
 *   Stock Adjustment         → Finished Products · Packing Material
 *
 * Until now the same four questions were scattered: stock adjustment under
 * Working Section, current stock under Products Management, movement
 * analysis under a Reports section of its own. Someone asking "how much
 * packing have we got" had to know which of three places to look.
 *
 * Each page moves to exactly one spot, and its route moves with it —
 * <section>/<material>, so a URL says where in the menu it came from.
 * Nothing is deployed, so the earlier migrations that created these rows
 * are rewritten rather than patched; this one is what a fresh database
 * ends up with either way.
 *
 * Incoming Entries keeps its other four children — Raw Material, Labels,
 * Sale Return, IHP — below the two new ones. They are entries too; they
 * just have no packing/finished pair.
 *
 * Re-runnable: every row is matched on view_route and updated, not doubled.
 */
class RestructureStockMenu extends Migration
{
    /**
     * The four sections, in the order they are to read.
     *
     * Each child is [name, route, session value, sort order]. The session
     * value is not a free choice: the controller behind the page already
     * calls Session::put('active', ...) with one, and that is how the
     * sidebar knows to light the entry. Invent a new value here and the
     * page opens with nothing highlighted.
     */
    private function sections()
    {
        return [
            [
                'name'  => 'Incoming Entries',
                'icon'  => 'fa fa-sign-in',
                'order' => 15,
                'children' => [
                    ['Finished Products', 'admin/incoming-entries/finished-products', 'inventory-rfdm-entry', 1],
                    ['Packing Material',  'admin/incoming-entries/packing-material',  'inventory-pm',         2],
                ],
            ],
            [
                'name'  => 'Current Stock Position',
                'icon'  => 'fa fa-cubes',
                'order' => 16,
                'children' => [
                    ['Finished Products', 'admin/current-stock/finished-products', 'productCurrentStock', 1],
                    ['Packing Material',  'admin/current-stock/packing-material',  'packingCurrentStock',  2],
                ],
            ],
            [
                'name'  => 'Movement Analysis',
                'icon'  => 'fa fa-bar-chart',
                'order' => 17,
                'children' => [
                    ['Finished Products', 'admin/movement-analysis/finished-products', 'movementAnalysis',        1],
                    ['Packing Material',  'admin/movement-analysis/packing-material',  'packingMovementAnalysis', 2],
                ],
            ],
            [
                'name'  => 'Stock Adjustment',
                'icon'  => 'fa fa-sliders',
                'order' => 18,
                'children' => [
                    ['Finished Products', 'admin/stock-adjustment/finished-products', 'stockAdjustment',        1],
                    ['Packing Material',  'admin/stock-adjustment/packing-material',  'packingStockAdjustment', 2],
                ],
            ],
        ];
    }

    /**
     * Rows that used to carry these pages, by the route they answered on.
     *
     * Matched on the old route so the row is moved rather than replaced —
     * which keeps its id, and with it every user_roles grant already made
     * against it. Re-granting access to eight pages by hand is exactly the
     * kind of job a restructure should not create.
     */
    private function moves()
    {
        return [
            'admin/entry/rfdm'                => 'admin/incoming-entries/finished-products',
            'admin/inventory/pm'              => 'admin/incoming-entries/packing-material',
            'admin/product-current-stock'     => 'admin/current-stock/finished-products',
            'admin/movement-analysis'         => 'admin/movement-analysis/finished-products',
            'admin/stock-adjustment'          => 'admin/stock-adjustment/finished-products',
            'admin/packing-stock-adjustment'  => 'admin/stock-adjustment/packing-material',
        ];
    }

    public function up()
    {
        if (!Schema::hasTable('modules')) {
            return;
        }

        // Old route → new route, before anything is looked up by the new one.
        foreach ($this->moves() as $from => $to) {
            DB::table('modules')->where('view_route', $from)->update([
                'view_route' => $to,
                'updated_at' => now(),
            ]);
        }

        /*
         | Incoming Entries keeps Raw Material, Labels, Sale Return and IHP,
         | below the pair rather than interleaved with it. They sort from 1
         | today, which would tie them with Finished Products, so they are
         | pushed past the two that now lead the section.
         */
        $incoming = DB::table('modules')
            ->where('name', 'Incoming Entries')->where('parent_id', 'ROOT')->first();

        if ($incoming) {
            foreach (['admin/entry/rm' => 3, 'admin/entry/labels' => 4,
                      'admin/entry/srm' => 5, 'admin/entry/ihp' => 6] as $route => $order) {
                DB::table('modules')->where('view_route', $route)
                    ->where('parent_id', (string) $incoming->id)
                    ->update(['sortorder' => $order, 'updated_at' => now()]);
            }
        }

        // Enquiries moves down to make room for the three new sections.
        DB::table('modules')->where('parent_id', 'ROOT')
            ->where('name', 'Enquiries Management')
            ->update(['sortorder' => 19, 'updated_at' => now()]);

        foreach ($this->sections() as $section) {
            $parentId = $this->section($section);
            $values   = [];

            foreach ($section['children'] as $child) {
                list($name, $route, $value, $order) = $child;

                $values[] = $value;

                $row = [
                    'name'           => $name,
                    'parent_id'      => $parentId,
                    'view_route'     => $route,
                    'edit_route'     => '',
                    'delete_route'   => '',
                    // Children of a section render without icons.
                    'icon'           => '',
                    'session_value'  => $value,
                    'status'         => 1,
                    'sortorder'      => $order,
                    'shown_in_roles' => 1,
                    'table_name'     => '',
                    'updated_at'     => now(),
                ];

                $existing = DB::table('modules')->where('view_route', $route)->first();

                if ($existing) {
                    DB::table('modules')->where('id', $existing->id)->update($row);
                } else {
                    DB::table('modules')->insert($row + ['created_at' => now()]);
                }
            }

            $this->listUnder($parentId, $values);
        }

        $this->tidyEmptiedSections();
    }

    /**
     * One section heading, created or corrected.
     *
     * Incoming Entries already exists and keeps its id and its other
     * children; the rest are made here.
     */
    private function section(array $section)
    {
        $parent = DB::table('modules')
            ->where('name', $section['name'])
            ->where('parent_id', 'ROOT')
            ->first();

        if ($parent) {
            DB::table('modules')->where('id', $parent->id)->update([
                'icon'       => $section['icon'],
                'sortorder'  => $section['order'],
                'status'     => 1,
                'updated_at' => now(),
            ]);

            return $parent->id;
        }

        return DB::table('modules')->insertGetId([
            'name'           => $section['name'],
            'parent_id'      => 'ROOT',
            'view_route'     => '',
            'edit_route'     => '',
            'delete_route'   => '',
            'icon'           => $section['icon'],
            'session_value'  => '',
            'status'         => 1,
            'sortorder'      => $section['order'],
            'shown_in_roles' => 1,
            'table_name'     => '',
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);
    }

    /**
     * A heading's session_value is the comma-separated list of its
     * children's — it is how the sidebar knows to open the section on the
     * page it leads to.
     *
     * Rebuilt from the children actually under it rather than appended to,
     * so a page that moved out of a section stops opening it.
     */
    private function listUnder($parentId, array $wanted)
    {
        $values = DB::table('modules')
            ->where('parent_id', (string) $parentId)
            ->where('status', 1)
            ->orderBy('sortorder')
            ->pluck('session_value')
            ->filter()
            ->all();

        foreach ($wanted as $value) {
            if (!in_array($value, $values, true)) {
                $values[] = $value;
            }
        }

        DB::table('modules')->where('id', $parentId)->update([
            'session_value' => implode(',', array_unique($values)),
            'updated_at'    => now(),
        ]);
    }

    /**
     * Headings the move emptied, and headings that kept a page they no
     * longer own.
     *
     * Reports held nothing but Movement Analysis, so it goes. Products
     * Management and Working Section keep their other pages and only lose
     * the session values of the ones that left.
     */
    private function tidyEmptiedSections()
    {
        foreach (['Products Management', 'Working Section'] as $name) {
            $parent = DB::table('modules')->where('name', $name)->where('parent_id', 'ROOT')->first();

            if ($parent) {
                $this->listUnder($parent->id, []);
            }
        }

        $reports = DB::table('modules')->where('name', 'Reports')->where('parent_id', 'ROOT')->first();

        if ($reports && !DB::table('modules')->where('parent_id', (string) $reports->id)->exists()) {
            if (Schema::hasTable('user_roles')) {
                DB::table('user_roles')->where('module_id', $reports->id)->delete();
            }

            DB::table('modules')->where('id', $reports->id)->delete();
        }
    }

    /**
     * Back to where the pages were.
     *
     * The two packing pages built for this structure have nowhere to go
     * back to, so they are removed along with their grants. Everything else
     * returns to the section it came from, keeping its id.
     */
    public function down()
    {
        if (!Schema::hasTable('modules')) {
            return;
        }

        $parents = [];

        foreach (['Products Management', 'Working Section', 'Incoming Entries'] as $name) {
            $row = DB::table('modules')->where('name', $name)->where('parent_id', 'ROOT')->first();
            $parents[$name] = $row ? $row->id : null;
        }

        $home = [
            'admin/incoming-entries/finished-products' => ['admin/entry/rfdm', $parents['Incoming Entries'], 'Ready for Dispatch Material', 5],
            'admin/incoming-entries/packing-material'  => ['admin/inventory/pm', $parents['Incoming Entries'], 'Packing Materials', 2],
            'admin/current-stock/finished-products'    => ['admin/product-current-stock', $parents['Products Management'], 'Product Current Stock', 17],
            'admin/stock-adjustment/finished-products' => ['admin/stock-adjustment', $parents['Working Section'], 'Stock Adjustment', 6],
            'admin/stock-adjustment/packing-material'  => ['admin/packing-stock-adjustment', $parents['Working Section'], 'Packing Stock Adjustment', 7],
        ];

        foreach ($home as $current => $back) {
            list($route, $parentId, $name, $order) = $back;

            if (!$parentId) {
                continue;
            }

            DB::table('modules')->where('view_route', $current)->update([
                'view_route' => $route,
                'parent_id'  => $parentId,
                'name'       => $name,
                'sortorder'  => $order,
                'updated_at' => now(),
            ]);
        }

        // Movement Analysis goes back under a Reports heading of its own.
        $reports = DB::table('modules')->where('name', 'Reports')->where('parent_id', 'ROOT')->first();

        $reportsId = $reports ? $reports->id : DB::table('modules')->insertGetId([
            'name'           => 'Reports',
            'parent_id'      => 'ROOT',
            'view_route'     => '',
            'edit_route'     => '',
            'delete_route'   => '',
            'icon'           => 'fa fa-bar-chart',
            'session_value'  => 'movementAnalysis',
            'status'         => 1,
            'sortorder'      => 17,
            'shown_in_roles' => 1,
            'table_name'     => '',
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        DB::table('modules')->where('view_route', 'admin/movement-analysis/finished-products')->update([
            'view_route' => 'admin/movement-analysis',
            'parent_id'  => $reportsId,
            'name'       => 'Movement Analysis',
            'sortorder'  => 1,
            'updated_at' => now(),
        ]);

        // The pages that only exist in the new structure.
        foreach (['admin/current-stock/packing-material', 'admin/movement-analysis/packing-material'] as $route) {
            $row = DB::table('modules')->where('view_route', $route)->first();

            if (!$row) {
                continue;
            }

            if (Schema::hasTable('user_roles')) {
                DB::table('user_roles')->where('module_id', $row->id)->delete();
            }

            DB::table('modules')->where('id', $row->id)->delete();
        }

        // The headings this migration created, now empty.
        foreach (['Current Stock Position', 'Movement Analysis', 'Stock Adjustment'] as $name) {
            $row = DB::table('modules')->where('name', $name)->where('parent_id', 'ROOT')->first();

            if ($row && !DB::table('modules')->where('parent_id', (string) $row->id)->exists()) {
                if (Schema::hasTable('user_roles')) {
                    DB::table('user_roles')->where('module_id', $row->id)->delete();
                }

                DB::table('modules')->where('id', $row->id)->delete();
            }
        }

        foreach (['Products Management', 'Working Section', 'Incoming Entries', 'Reports'] as $name) {
            $row = DB::table('modules')->where('name', $name)->where('parent_id', 'ROOT')->first();

            if ($row) {
                $this->listUnder($row->id, []);
            }
        }

        DB::table('modules')->where('parent_id', 'ROOT')
            ->where('name', 'Enquiries Management')
            ->update(['sortorder' => 16, 'updated_at' => now()]);
    }
}
