<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Add Incoming Material moves to Incoming Entries.
 *
 * It sat under Working Section, which is where the floor's own jobs live
 * — batch sheets, job cards. But the page does not record work done; it
 * records a consignment arriving, and every other page that does lives
 * under Incoming Entries. Someone who has just taken delivery looks for
 * it there, and until now did not find it.
 *
 * It leads the section, because it is the one entry on it that writes
 * rather than reads: you add the material, then the two registers below
 * show what you added.
 *
 * The row is moved by route rather than deleted and remade, so it keeps
 * its id — and with it every user_roles grant already made against it.
 *
 * Re-runnable: moving a row already moved changes nothing.
 */
class MoveAddIncomingMaterialUnderIncomingEntries extends Migration
{
    /** The page being moved, by the route it answers on. */
    const ROUTE = 'admin/add-incoming-material';

    /** Where it goes, and where it came from. */
    const TO   = 'Incoming Entries';
    const FROM = 'Working Section';

    public function up()
    {
        if (!Schema::hasTable('modules')) {
            return;
        }

        $this->moveTo(self::TO, 0);
    }

    /**
     * Back under Working Section, at the foot of it.
     *
     * The original sort order is not recorded anywhere, and the section's
     * other entries start at 1, so it returns below them rather than
     * guessing at a position it may never have held.
     */
    public function down()
    {
        if (!Schema::hasTable('modules')) {
            return;
        }

        $this->moveTo(self::FROM, 9);
    }

    /**
     * Put the page under a section, and leave both sections' session
     * lists telling the truth about what they hold.
     *
     * @param  string $sectionName
     * @param  int    $sortorder
     * @return void
     */
    private function moveTo($sectionName, $sortorder)
    {
        $page = DB::table('modules')->where('view_route', self::ROUTE)->first();

        if (!$page) {
            return;
        }

        $section = $this->section($sectionName);

        if (!$section) {
            return;
        }

        $leaving = $page->parent_id;

        DB::table('modules')->where('id', $page->id)->update([
            'parent_id'  => (string) $section->id,
            'sortorder'  => $sortorder,
            // Children of a section render without icons.
            'icon'       => '',
            'updated_at' => now(),
        ]);

        $this->listUnder($section->id);

        // The section it left must stop opening on this page.
        if ($leaving !== (string) $section->id && is_numeric($leaving)) {
            $this->listUnder((int) $leaving);
        }
    }

    /**
     * A top-level section by name.
     *
     * @param  string $name
     * @return object|null
     */
    private function section($name)
    {
        return DB::table('modules')
            ->where('name', $name)
            ->where('parent_id', 'ROOT')
            ->first();
    }

    /**
     * A heading's session_value is the comma-separated list of its
     * children's — it is how the sidebar knows which section to open.
     *
     * Rebuilt from the children actually under it, so a page that moved
     * out stops opening the section it left. The column is varchar(191)
     * and the sidebar already falls back to reading the children, so a
     * list too long to fit is survivable rather than broken.
     *
     * @param  int $parentId
     * @return void
     */
    private function listUnder($parentId)
    {
        $values = DB::table('modules')
            ->where('parent_id', (string) $parentId)
            ->where('status', 1)
            ->orderBy('sortorder')
            ->pluck('session_value')
            ->filter()
            ->unique()
            ->all();

        DB::table('modules')->where('id', $parentId)->update([
            'session_value' => implode(',', $values),
            'updated_at'    => now(),
        ]);
    }
}
