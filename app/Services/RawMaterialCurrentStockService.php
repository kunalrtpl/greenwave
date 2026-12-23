<?php

namespace App\Services;

use App\RawMaterial;
use App\RawMaterialInventory;
use Carbon\Carbon;

/**
 * Current Stock Position → Raw Material, as on today.
 *
 * The raw-material member of the set whose others are
 * App\Services\CurrentStockService (finished product) and
 * App\Services\PackingCurrentStockService (packing). Same question, a
 * third book.
 *
 * Raw material is held in batches, like finished product and unlike
 * packing: a consignment arrives, gets a supplier batch number, and what
 * is left of it is what the drum holds. So the sheet reads the same way
 * as the finished-product one — a material, its total, and underneath it
 * the batches that make the total up.
 *
 * Two figures meet here and the difference matters:
 *
 *   - raw_materials.current_stock is what the material holds. Everything
 *     that moves stock writes to it through RawMaterialStockService, so
 *     it is the figure to trust.
 *   - The batches come from raw_material_inventories.remaining_stock, and
 *     they do not always add up to the total. Stock that was on the books
 *     before the ledger existed never had a batch, and nor does anything
 *     the job card module still moves on its own.
 *
 * Rather than print one figure and quietly drop the other, the sheet
 * shows the total, lists the batches, and carries whatever is left over
 * on its own line.
 */
class RawMaterialCurrentStockService
{
    /**
     * The sheet.
     *
     * @param  int|null $rawMaterialId one material, or null for all
     * @return array
     */
    public function generate($rawMaterialId = null)
    {
        $materials = $this->materials($rawMaterialId);

        $batches = $materials->isEmpty()
            ? collect()
            : $this->batches($materials->pluck('id')->all());

        $rows = [];

        foreach ($materials as $material) {
            $row = $this->row(
                $material,
                isset($batches[$material->id]) ? $batches[$material->id] : collect()
            );

            // Asked for one material, it is shown whatever it holds — the
            // answer to "how much of this is left" can legitimately be
            // none. Asked for all of them, a material holding nothing is
            // not current stock and only lengthens the sheet.
            if ($rawMaterialId || $row['stock'] > 0 || count($row['batches'])) {
                $rows[] = $row;
            }
        }

        return [
            'single'       => $rawMaterialId ? true : false,
            'materials'    => $rows,
            'total'        => round(array_sum(array_column($rows, 'stock')), 3),
            'batch_count'  => array_sum(array_map(function ($r) { return count($r['batches']); }, $rows)),
            'as_on'        => Carbon::now(),
            'generated_at' => Carbon::now(),
            'generated_by' => auth()->check() ? auth()->user()->name : 'System',
        ];
    }

    /* ─────────────────────────── Internals ─────────────────────────── */

    /**
     * The materials to report on, in the order they read on the sheet.
     *
     * A material that was switched off can still be holding stock, and
     * leaving it out would make the sheet disagree with the floor. So
     * status is not filtered on.
     */
    private function materials($rawMaterialId)
    {
        $query = RawMaterial::select('id', 'name', 'coding', 'current_stock');

        if ($rawMaterialId) {
            $query->where('id', $rawMaterialId);
        }

        return $query->orderBy('name', 'ASC')->get();
    }

    /** Every batch still holding something, in one query rather than per row. */
    private function batches(array $ids)
    {
        return RawMaterialInventory::select(
                'id', 'raw_material_id', 'batch_no', 'supplier_batch_no',
                'remaining_stock', 'stock', 'incoming_date', 'status'
            )
            ->whereIn('raw_material_id', $ids)
            ->where('remaining_stock', '>', 0)
            ->orderBy('incoming_date', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->groupBy('raw_material_id');
    }

    /** One material's line, and the batch lines under it. */
    private function row(RawMaterial $material, $batches)
    {
        $stock = round((float) $material->current_stock, 3);
        $rows  = [];
        $held  = 0.0;

        foreach ($batches as $batch) {
            $qty = round((float) $batch->remaining_stock, 3);

            if ($qty <= 0) {
                continue;
            }

            $held += $qty;

            $rows[] = [
                // Carried so the sheet can offer a way into this batch's
                // own ledger; the figures themselves do not need it.
                'ref'         => 'rawmaterial:' . $batch->id,
                'id'          => $batch->id,
                // The supplier's number is what the desk quotes; ours is
                // the fallback for material that arrived without one.
                'batch_no'    => $batch->supplier_batch_no ?: ($batch->batch_no ?: '—'),
                'our_no'      => $batch->batch_no,
                'qty'         => $qty,
                'received'    => round((float) $batch->stock, 3),
                'received_on' => $batch->incoming_date ? Carbon::parse($batch->incoming_date) : null,
                'status'      => $batch->status,
            ];
        }

        $held      = round($held, 3);
        $unbatched = round($stock - $held, 3);

        return [
            'id'        => $material->id,
            'name'      => $material->name,
            'code'      => $material->coding,
            'stock'     => $stock,
            'batches'   => $rows,
            'held'      => $held,
            // Positive: stock the material holds that no batch accounts
            // for. Negative: batches holding more than the material does,
            // which should not happen and is worth seeing rather than
            // hiding.
            'unbatched' => abs($unbatched) < 0.001 ? 0.0 : $unbatched,
        ];
    }
}
