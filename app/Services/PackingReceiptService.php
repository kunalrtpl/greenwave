<?php

namespace App\Services;

use App\PackingSizeInventory;
use App\PackingStockLedger;
use App\PackingType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Deleting a consignment of packing material.
 *
 * The same offer as Ready For Dispatch Material: a receipt typed in by
 * mistake can be taken back out while nothing has used it, and once
 * something has, it stays.
 *
 * Packing is harder to judge than a batch, because it has no batches. An
 * RFD batch is a named thing, so "has anything used it" is a question with
 * an answer. Packing goes into a pool: once 500 bags of one type are in
 * stores and 50 leave, nothing records which consignment those 50 came
 * out of.
 *
 * So the rule here is about the pool rather than the consignment: a
 * receipt can be removed only while nothing at all has gone out of its
 * packing type since it arrived. Then the packs it brought in are provably
 * all still there, and taking them back out cannot leave the ledger
 * describing stock that has already been used. A later consignment of the
 * same type does not block it — more arriving takes nothing away.
 */
class PackingReceiptService
{
    const LOG_TAG = '[packing-receipt]';

    /**
     * Why this consignment cannot be deleted, or null when it can.
     *
     * @return string|null
     */
    public function blockedReason(PackingSizeInventory $receipt)
    {
        $qty = (int) $receipt->stock;

        $credit = $this->creditLine($receipt);

        if ($credit) {
            $out = $this->packsOutSince($receipt->packing_type_id, $credit->id);

            if ($out > 0) {
                return number_format($out) . ' ' . ($out == 1 ? 'pack has' : 'packs have')
                    . ' gone out of this packing type since this consignment arrived, so what it'
                    . ' brought in can no longer be told apart from the rest.';
            }
        }

        /*
         | The balance has to be able to give the packs back. With no debit
         | since the receipt this is only reachable when the figures were
         | moved outside the ledger, but it is the check that keeps a delete
         | from driving stores negative, so it is made either way.
         */
        $stock = (int) PackingType::where('id', $receipt->packing_type_id)->value('stock');

        if ($stock < $qty) {
            return 'Stores hold ' . number_format($stock) . ' ' . ($stock == 1 ? 'pack' : 'packs')
                . ' of this type, fewer than the ' . number_format($qty)
                . ' this consignment brought in.';
        }

        return null;
    }

    /**
     * The same answer for a whole page, in a fixed number of queries.
     *
     * The register runs this for every row it draws, so it must not be the
     * per-row version in a loop.
     *
     * @param  \Illuminate\Support\Collection|array $receipts
     * @return array  receipt id => reason, only for the ones that are blocked
     */
    public function blockedReasons($receipts)
    {
        $receipts = collect($receipts);

        if ($receipts->isEmpty()) {
            return [];
        }

        $ids   = $receipts->pluck('id')->all();
        $types = $receipts->pluck('packing_type_id')->filter()->unique()->values()->all();

        // Each receipt's own credit line.
        $credits = PackingStockLedger::where('reference_type', PackingSizeInventory::class)
            ->whereIn('reference_id', $ids)
            ->where('entry_type', PackingStockLedger::ENTRY_CREDIT)
            ->pluck('id', 'reference_id');

        // The last time anything left each type. A receipt is safe only when
        // its credit came after that.
        $lastOut = $types
            ? PackingStockLedger::whereIn('packing_type_id', $types)
                ->where('entry_type', PackingStockLedger::ENTRY_DEBIT)
                ->groupBy('packing_type_id')
                ->select('packing_type_id', DB::raw('MAX(id) as last_id'))
                ->pluck('last_id', 'packing_type_id')
            : collect();

        $stocks = $types
            ? PackingType::whereIn('id', $types)->pluck('stock', 'id')
            : collect();

        $blocked = [];

        foreach ($receipts as $receipt) {
            $qty      = (int) $receipt->stock;
            $creditId = $credits->get($receipt->id);
            $lastId   = $lastOut->get($receipt->packing_type_id);

            if ($creditId && $lastId && $lastId > $creditId) {
                $out = $this->packsOutSince($receipt->packing_type_id, $creditId);

                $blocked[$receipt->id] = number_format($out) . ' ' . ($out == 1 ? 'pack has' : 'packs have')
                    . ' gone out of this packing type since this consignment arrived, so what it'
                    . ' brought in can no longer be told apart from the rest.';

                continue;
            }

            $stock = (int) $stocks->get($receipt->packing_type_id, 0);

            if ($stock < $qty) {
                $blocked[$receipt->id] = 'Stores hold ' . number_format($stock) . ' '
                    . ($stock == 1 ? 'pack' : 'packs') . ' of this type, fewer than the '
                    . number_format($qty) . ' this consignment brought in.';
            }
        }

        return $blocked;
    }

    /**
     * Remove the consignment and take its packs back out of stores.
     *
     * @return string|null  null when it was deleted, otherwise why it was not
     */
    public function delete(PackingSizeInventory $receipt)
    {
        return DB::transaction(function () use ($receipt) {

            /*
             | Re-read under a lock. The button on the screen was drawn from a
             | check that is however many minutes old, and a production entry
             | may have taken packs out of this type since. The screen is a
             | convenience; this is the guard.
             */
            $locked = PackingSizeInventory::where('id', $receipt->id)->lockForUpdate()->first();

            if (!$locked) {
                return 'That consignment has already been deleted.';
            }

            $reason = $this->blockedReason($locked);

            if ($reason !== null) {
                Log::warning(self::LOG_TAG . ' delete refused: ' . $reason, [
                    'packing_size_inventory_id' => $locked->id,
                    'packing_type_id'           => $locked->packing_type_id,
                    'qty'                       => $locked->stock,
                ]);

                return $reason;
            }

            $credit = $this->creditLine($locked);

            if ($credit) {
                // A reversal line rather than a deleted one: the ledger is a
                // record of what happened, and a receipt that was entered and
                // withdrawn did happen.
                PackingStockService::reverse($credit, [
                    'reason'         => 'Consignment deleted',
                    'notes'          => 'Receipt of ' . number_format((int) $locked->stock)
                                        . ' packs removed from Incoming Packing Materials',
                    'allow_negative' => true,
                ]);
            } elseif ((int) $locked->stock > 0) {
                /*
                 | Entered before packing had a ledger. There is no line to
                 | reverse, so the balance is corrected directly — and that
                 | correction is itself written down, which is the whole point
                 | of the ledger.
                 */
                PackingStockService::debit($locked->packing_type_id, (int) $locked->stock, [
                    'source'         => PackingStockService::SOURCE_ADJUSTMENT,
                    'reference_no'   => 'receipt:' . $locked->id,
                    'notes'          => 'Consignment deleted — entered before the packing ledger existed',
                    'allow_negative' => true,
                ]);
            }

            Log::info(self::LOG_TAG . ' consignment deleted', [
                'packing_size_inventory_id' => $locked->id,
                'packing_type_id'           => $locked->packing_type_id,
                'qty'                       => $locked->stock,
                'by'                        => auth()->check() ? auth()->user()->name : 'system',
            ]);

            $locked->delete();

            return null;
        });
    }

    /* ─────────────────────────── Internals ─────────────────────────── */

    /** The ledger line this receipt wrote when it was entered. */
    private function creditLine(PackingSizeInventory $receipt)
    {
        return PackingStockLedger::where('reference_type', PackingSizeInventory::class)
            ->where('reference_id', $receipt->id)
            ->where('entry_type', PackingStockLedger::ENTRY_CREDIT)
            ->orderBy('id', 'DESC')
            ->first();
    }

    /** How many packs have left this type since the given ledger line. */
    private function packsOutSince($packingTypeId, $afterLedgerId)
    {
        return (int) PackingStockLedger::where('packing_type_id', $packingTypeId)
            ->where('entry_type', PackingStockLedger::ENTRY_DEBIT)
            ->where('id', '>', $afterLedgerId)
            ->sum('qty');
    }
}
