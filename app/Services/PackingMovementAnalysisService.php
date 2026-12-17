<?php

namespace App\Services;

use App\PackingStockLedger;
use App\PackingType;
use Carbon\Carbon;

/**
 * Movement Analysis → Packing Material.
 *
 * The packing-material half of the pair whose other half is
 * App\Services\MovementAnalysisService: one packing type, one date range,
 * and every movement in between.
 *
 * This side is the simpler of the two. packing_stock_ledgers already
 * carries stock_after on every line, so the running balance is read rather
 * than recomputed, and the opening figure is whatever the last line before
 * the range left behind. Finished product needs its balance worked out
 * because its ledger is split across buckets; packing has one pool.
 */
class PackingMovementAnalysisService
{
    /**
     * @param  int    $packingTypeId
     * @param  string $from Y-m-d
     * @param  string $to   Y-m-d
     * @return array
     */
    public function generate($packingTypeId, $from, $to)
    {
        $packing = PackingType::find($packingTypeId);
        $from    = Carbon::parse($from)->startOfDay();
        $to      = Carbon::parse($to)->endOfDay();

        $lines = PackingStockLedger::where('packing_type_id', $packingTypeId)
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('id', 'ASC')
            ->get();

        $opening = $this->balanceBefore($packingTypeId, $from);
        $events  = [];
        $in      = 0;
        $out     = 0;

        foreach ($lines as $line) {
            $isIn = $line->entry_type === PackingStockLedger::ENTRY_CREDIT;

            $in  += $isIn ? (int) $line->qty : 0;
            $out += $isIn ? 0 : (int) $line->qty;

            $events[] = [
                'id'      => $line->id,
                'date'    => Carbon::parse($line->created_at),
                'what'    => PackingStockService::describe($line->entry_type, $line->source),
                'ref'     => $line->reference_no,
                'note'    => $line->notes,
                'by'      => $line->created_by_name,
                'in'      => $isIn ? (int) $line->qty : 0,
                'out'     => $isIn ? 0 : (int) $line->qty,
                // Read, not recomputed: the ledger wrote it under the lock
                // that moved the stock, so it is the authority on what the
                // shelf held the moment after this line.
                'balance' => (int) $line->stock_after,
            ];
        }

        $closing = $events ? end($events)['balance'] : $opening;

        return [
            'packing'      => $packing,
            'from'         => $from,
            'to'           => $to->copy()->startOfDay(),
            'opening'      => $opening,
            'events'       => $events,
            'closing'      => $closing,
            'total_in'     => $in,
            'total_out'    => $out,
            // The run has to come out where the ledger says it does.
            'tallies'      => ($opening + $in - $out) === $closing,
            'held'         => $packing ? (int) $packing->stock : 0,
            'generated_at' => Carbon::now(),
            'generated_by' => auth()->check() ? auth()->user()->name : 'System',
        ];
    }

    /* ─────────────────────────── Internals ─────────────────────────── */

    /**
     * What the shelf held the moment the range opened.
     *
     * The last line before it already recorded that figure, so it is read
     * off rather than summed — a sum would have to start from a zero this
     * ledger never promises, since a type can be given an opening balance.
     */
    private function balanceBefore($packingTypeId, Carbon $from)
    {
        $last = PackingStockLedger::where('packing_type_id', $packingTypeId)
            ->where('created_at', '<', $from)
            ->orderBy('id', 'DESC')
            ->first();

        return $last ? (int) $last->stock_after : 0;
    }

}
