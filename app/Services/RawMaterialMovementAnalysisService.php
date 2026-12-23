<?php

namespace App\Services;

use App\RawMaterial;
use App\RawMaterialStockLedger;
use Carbon\Carbon;

/**
 * Movement Analysis → Raw Material.
 *
 * One material, one date range, and every movement in between: what was
 * in stores when the range opened, each line that moved it, and what is
 * left at the end.
 *
 * raw_material_stock_ledgers carries stock_after on every line, so the
 * running balance is read rather than recomputed — the ledger wrote it
 * under the lock that moved the stock, which makes it the authority on
 * what stores held the moment after that line.
 *
 * Unlike packing, raw material has batches, so every line can name the
 * one it belongs to and the sheet can offer a way into that batch's own
 * history.
 */
class RawMaterialMovementAnalysisService
{
    /**
     * @param  int    $rawMaterialId
     * @param  string $from Y-m-d
     * @param  string $to   Y-m-d
     * @return array
     */
    public function generate($rawMaterialId, $from, $to)
    {
        $material = RawMaterial::find($rawMaterialId);
        $from     = Carbon::parse($from)->startOfDay();
        $to       = Carbon::parse($to)->endOfDay();

        $lines = RawMaterialStockLedger::where('raw_material_id', $rawMaterialId)
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('id', 'ASC')
            ->get();

        $opening = $this->balanceBefore($rawMaterialId, $from);
        $events  = [];
        $in      = 0.0;
        $out     = 0.0;

        foreach ($lines as $line) {
            $isIn = $line->entry_type === RawMaterialStockLedger::ENTRY_CREDIT;
            $qty  = round((float) $line->qty, 3);

            $in  += $isIn ? $qty : 0;
            $out += $isIn ? 0 : $qty;

            $events[] = [
                'id'       => $line->id,
                'date'     => Carbon::parse($line->created_at),
                'what'     => RawMaterialStockService::describe($line->entry_type, $line->source),
                'batch'    => $line->batch_no,
                // Null when the line was written against the material as a
                // whole; the sheet then has nothing to open.
                'ref'      => $line->raw_material_inventory_id
                    ? 'rawmaterial:' . $line->raw_material_inventory_id
                    : null,
                'doc_ref'  => $line->reference_no,
                'note'     => $line->notes,
                'by'       => $line->created_by_name,
                'in'       => $isIn ? $qty : 0.0,
                'out'      => $isIn ? 0.0 : $qty,
                'balance'  => round((float) $line->stock_after, 3),
            ];
        }

        $in      = round($in, 3);
        $out     = round($out, 3);
        $closing = $events ? end($events)['balance'] : $opening;

        return [
            'material'     => $material,
            'from'         => $from,
            'to'           => $to->copy()->startOfDay(),
            'opening'      => $opening,
            'events'       => $events,
            'closing'      => $closing,
            'total_in'     => $in,
            'total_out'    => $out,
            // The run has to come out where the ledger says it does.
            'tallies'      => abs(($opening + $in - $out) - $closing) < 0.001,
            'held'         => $material ? round((float) $material->current_stock, 3) : 0.0,
            'generated_at' => Carbon::now(),
            'generated_by' => auth()->check() ? auth()->user()->name : 'System',
        ];
    }

    /* ─────────────────────────── Internals ─────────────────────────── */

    /**
     * What stores held the moment the range opened.
     *
     * The last line before it already recorded that figure, so it is read
     * off rather than summed — a sum would have to start from a zero this
     * ledger never promises, since a material can be given an opening
     * balance.
     */
    private function balanceBefore($rawMaterialId, Carbon $from)
    {
        $last = RawMaterialStockLedger::where('raw_material_id', $rawMaterialId)
            ->where('created_at', '<', $from)
            ->orderBy('id', 'DESC')
            ->first();

        return $last ? round((float) $last->stock_after, 3) : 0.0;
    }
}
