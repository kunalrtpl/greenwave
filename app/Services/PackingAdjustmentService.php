<?php

namespace App\Services;

use App\PackingStockLedger;
use App\PackingType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Stores writing packing material down — bags torn, a count that was wrong.
 *
 * The packing-material twin of App\Services\BatchAdjustmentService, and it
 * works the same way: only ever takes stock out, because putting it in is
 * what Add Incoming Material is for; the ledger is the record; and a
 * write-off can be taken back without either line leaving the book.
 *
 * The one real difference is that packing has no batches. A bag is a bag, so
 * there is nothing to name and nothing to trace back to — the history is
 * simply everything that has moved for that packing type.
 *
 * Grep the daily log for "[packing-adjust]".
 */
class PackingAdjustmentService
{
    /** Everything this service writes to the log is tagged with this. */
    const LOG_TAG = '[packing-adjust]';

    /**
     * What a reversal's reference_no starts with, followed by the id of the
     * write-off it took back — "reversal:412". Several write-offs can sit
     * against one packing type, so a reversal has to say which one it undid.
     */
    const REVERSAL_OF = 'reversal:';

    /** Takes a qty of packing out of stores. */
    public function reduce($packingTypeId, array $data)
    {
        return DB::transaction(function () use ($packingTypeId, $data) {

            $packing = PackingType::where('id', $packingTypeId)->lockForUpdate()->first();

            if (!$packing) {
                $this->refuse('packing', 'That packing type no longer exists.', $data);
            }

            $qty  = $this->qty(array_get($data, 'qty'), $packing, $data);
            $used = BatchAdjustmentService::reasons();

            $reason  = trim((string) array_get($data, 'reason'));
            $remarks = trim((string) array_get($data, 'remarks'));

            if ($reason === '' || !array_key_exists($reason, $used)) {
                $this->refuse('reason', 'Choose why this packing is being written off.', $data);
            }

            if ($reason === 'Other' && $remarks === '') {
                $this->refuse('remarks', 'Say what the reason is.', $data);
            }

            $line = PackingStockService::debit($packing->id, $qty, [
                'source' => PackingStockService::SOURCE_ADJUSTMENT,
                'reason' => $reason,
                'notes'  => $reason . ($remarks !== '' ? ' — ' . $remarks : ''),
            ]);

            Log::info(self::LOG_TAG . ' ' . $qty . ' × ' . $packing->name
                . ' written off — ' . $reason, [
                    'packing_type_id' => $packing->id,
                    'qty'             => $qty,
                    'left'            => $line->stock_after,
                    'remarks'         => $remarks,
                    'by'              => \Auth::check() ? \Auth::user()->id : null,
                ]);

            return $line;
        });
    }

    /**
     * Takes a write-off back — the packs return to stores.
     *
     * Nothing is deleted: the ledger keeps the mistake and the line that
     * corrected it, because a stock book that can be edited after the fact
     * is not a record of anything.
     */
    public function undo($ledgerId)
    {
        return DB::transaction(function () use ($ledgerId) {

            $line = PackingStockLedger::where('id', $ledgerId)
                ->where('source', PackingStockService::SOURCE_ADJUSTMENT)
                ->where('entry_type', PackingStockLedger::ENTRY_DEBIT)
                ->lockForUpdate()
                ->first();

            if (!$line) {
                $this->refuse('undo', 'That write-off no longer exists.');
            }

            $already = PackingStockLedger::where('packing_type_id', $line->packing_type_id)
                ->where('entry_type', PackingStockLedger::ENTRY_CREDIT)
                ->where('reference_no', self::REVERSAL_OF . $line->id)
                ->exists();

            if ($already) {
                $this->refuse('undo', 'That write-off has already been undone.');
            }

            $packing = PackingType::find($line->packing_type_id);

            PackingStockService::credit($line->packing_type_id, $line->qty, [
                'source'       => PackingStockService::SOURCE_ADJUSTMENT,
                'reference_no' => self::REVERSAL_OF . $line->id,
                'reason'       => 'Write-off undone',
                'notes'        => $line->notes,
            ]);

            Log::info(self::LOG_TAG . ' write-off #' . $line->id . ' undone, '
                . $line->qty . ' × ' . ($packing ? $packing->name : '?') . ' back in stores', [
                    'ledger_id'       => $line->id,
                    'packing_type_id' => $line->packing_type_id,
                    'qty'             => $line->qty,
                    'by'              => \Auth::check() ? \Auth::user()->id : null,
                ]);

            return ['qty' => (int) $line->qty, 'name' => $packing ? $packing->name : 'packing'];
        });
    }

    /**
     * Everything that has moved for one packing type, oldest first, with a
     * running balance. The last line is what stores hold today.
     */
    public function history(PackingType $packing)
    {
        $lines = PackingStockLedger::where('packing_type_id', $packing->id)
            ->orderBy('id')->get();

        // Which write-offs have already been taken back, so the screen can
        // offer Undo once and only once.
        $undone = [];

        foreach ($lines as $line) {
            if ($line->entry_type === PackingStockLedger::ENTRY_CREDIT
                && preg_match('/^' . self::REVERSAL_OF . '(\d+)$/', (string) $line->reference_no, $m)) {
                $undone[(int) $m[1]] = true;
            }
        }

        $rows = [];

        foreach ($lines as $line) {
            $isOut  = $line->entry_type === PackingStockLedger::ENTRY_DEBIT;
            $isAdj  = $line->source === PackingStockService::SOURCE_ADJUSTMENT;

            $rows[] = [
                'on'   => substr((string) $line->created_at, 0, 10),
                // Asked of the service rather than mapped here, so a line
                // reads the same in the popup, on the printed ledger and in
                // Movement Analysis.
                'what' => PackingStockService::describe($line->entry_type, $line->source),
                'kind' => $isAdj && $isOut ? 'adjust' : ($isOut ? 'out' : 'in'),
                'who'  => $line->created_by_name,
                'in'   => $isOut ? 0 : (int) $line->qty,
                'out'  => $isOut ? (int) $line->qty : 0,
                // The batch the packs went out with, when that is what moved them.
                'note' => $line->source === PackingStockService::SOURCE_FINISHED_PRODUCT
                    ? trim(($line->reference_no ? 'Batch ' . $line->reference_no : '')
                        . ($line->notes ? ' · ' . $line->notes : ''))
                    : $line->notes,
                'balance' => (int) $line->stock_after,
                'undo_id' => ($isAdj && $isOut && empty($undone[$line->id])) ? $line->id : null,
                'undone'  => $isAdj && $isOut && !empty($undone[$line->id]),
            ];
        }

        return $rows;
    }

    /* ─────────────────────────── Internals ─────────────────────────── */

    /**
     * The qty, in whole packs, checked against what stores hold.
     *
     * Only ever positive: this screen writes stock down, and a negative here
     * would be a way to create packing without a receipt behind it.
     */
    private function qty($value, PackingType $packing, array $data)
    {
        if (!is_numeric($value)) {
            $this->refuse('qty', 'Enter the number of packs to write off.', $data);
        }

        $qty  = (int) round($value);
        $have = (int) $packing->stock;

        if ($qty <= 0) {
            $this->refuse('qty', 'The qty has to be more than zero. This screen only takes stock out.', $data);
        }

        if ($qty > $have) {
            $this->refuse('qty', 'Only ' . $have . ' × ' . $packing->name . ' in stores.', $data);
        }

        return $qty;
    }

    private function refuse($key, $message, array $context = [])
    {
        Log::warning(self::LOG_TAG . ' refused, nothing moved: ' . $message, $context);

        throw ValidationException::withMessages([$key => $message]);
    }
}
