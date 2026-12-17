<?php

namespace App\Services;

use App\PackingStockLedger;
use App\PackingType;
use Carbon\Carbon;

/**
 * Current Stock Position → Packing Material, as on today.
 *
 * The packing-material half of the pair whose other half is
 * App\Services\CurrentStockService. Same question, different book.
 *
 * One difference runs through the whole sheet. Finished product is held in
 * batches, so its stock breaks down into the drums it is sitting in.
 * Packing is pooled: a bag out of stores is any bag of that type, and no
 * consignment owns it. So there is nothing to indent underneath a packing
 * type the way batches sit under a product.
 *
 * What can honestly be said is how the figure was arrived at — everything
 * received against it, everything taken out — and that comes straight off
 * packing_stock_ledgers. A storeman checking a count wants to know what
 * moved, and that is the nearest true answer to "where is it sitting".
 */
class PackingCurrentStockService
{
    /**
     * The sheet.
     *
     * @param  int|null $packingTypeId one type, or null for all of them
     * @return array
     */
    public function generate($packingTypeId = null)
    {
        $types   = $this->types($packingTypeId);
        $moved   = $types->isEmpty() ? [] : $this->movement($types->pluck('id')->all());
        $rows    = [];

        foreach ($types as $type) {
            $stock = (int) $type->stock;
            $m     = isset($moved[$type->id]) ? $moved[$type->id] : null;

            $row = [
                'id'        => $type->id,
                'name'      => $type->name,
                'tare'      => round((float) $type->tare_weight, 3),
                'stock'     => $stock,
                'in'        => $m ? (int) $m->total_in : 0,
                'out'       => $m ? (int) $m->total_out : 0,
                'lines'     => $m ? (int) $m->line_count : 0,
                'last_move' => $m && $m->last_move ? Carbon::parse($m->last_move) : null,
            ];

            // In less Out has to land on what the column holds. Where it
            // does not, packing moved without a line being written — worth
            // seeing on the sheet rather than discovering later.
            $row['ledger']  = $row['in'] - $row['out'];
            $row['tallies'] = $row['lines'] === 0 || $row['ledger'] === $stock;

            // Asked about one type, it is shown whatever it holds — "none"
            // is a legitimate answer. Asked about all of them, a type
            // holding nothing and never used is not current stock.
            if ($packingTypeId || $stock > 0 || $row['lines'] > 0) {
                $rows[] = $row;
            }
        }

        return [
            'single'       => $packingTypeId ? true : false,
            'types'        => $rows,
            'total'        => array_sum(array_column($rows, 'stock')),
            'off'          => count(array_filter($rows, function ($r) { return !$r['tallies']; })),
            'as_on'        => Carbon::now(),
            'generated_at' => Carbon::now(),
            'generated_by' => auth()->check() ? auth()->user()->name : 'System',
        ];
    }

    /* ─────────────────────────── Internals ─────────────────────────── */

    /**
     * The types to report on.
     *
     * A type that was switched off can still be holding packs, and leaving
     * it out would make the sheet disagree with the shelf. So status is
     * not filtered on.
     */
    private function types($packingTypeId)
    {
        $query = PackingType::select('id', 'name', 'stock', 'tare_weight');

        if ($packingTypeId) {
            $query->where('id', $packingTypeId);
        }

        return $query->orderBy('name', 'ASC')->get();
    }

    /** What has moved against each type, in one query rather than per row. */
    private function movement(array $ids)
    {
        return PackingStockLedger::selectRaw(
                'packing_type_id,'
                . ' SUM(CASE WHEN entry_type = ? THEN qty ELSE 0 END) AS total_in,'
                . ' SUM(CASE WHEN entry_type = ? THEN qty ELSE 0 END) AS total_out,'
                // Not `lines`: MariaDB reserves it, and the query will not parse.
                . ' COUNT(*) AS line_count,'
                . ' MAX(created_at) AS last_move',
                [PackingStockLedger::ENTRY_CREDIT, PackingStockLedger::ENTRY_DEBIT]
            )
            ->whereIn('packing_type_id', $ids)
            ->groupBy('packing_type_id')
            ->get()
            ->keyBy('packing_type_id');
    }
}
