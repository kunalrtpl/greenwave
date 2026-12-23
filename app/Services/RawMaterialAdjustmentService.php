<?php

namespace App\Services;

use App\RawMaterial;
use App\RawMaterialInventory;
use App\RawMaterialStockLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Stores writing raw material down — a drum leaked, material expired, a
 * count that was wrong.
 *
 * The raw-material twin of App\Services\BatchAdjustmentService, and it
 * works the same way: only ever takes stock out, because putting it in is
 * what Add Incoming Material is for; the ledger is the record; and a
 * write-off can be taken back without either line leaving the book.
 *
 * Raw material is held in batches, so a write-off names one. Two figures
 * move together and must not come apart — the batch's remaining_stock and
 * the material's current_stock — so both happen under one lock here, with
 * the service writing the ledger line that explains them.
 *
 * Grep the daily log for "[rm-adjust]".
 */
class RawMaterialAdjustmentService
{
    /** Everything this service writes to the log is tagged with this. */
    const LOG_TAG = '[rm-adjust]';

    /**
     * What a reversal's reference_no starts with, followed by the id of
     * the write-off it took back — "reversal:412". Several write-offs can
     * sit against one batch, so a reversal has to say which one it undid.
     */
    const REVERSAL_OF = 'reversal:';

    /** Takes a qty of raw material out of stores, against one batch. */
    public function reduce($batchId, array $data)
    {
        return DB::transaction(function () use ($batchId, $data) {

            $batch = RawMaterialInventory::where('id', $batchId)->lockForUpdate()->first();

            if (!$batch) {
                $this->refuse('batch', 'That batch no longer exists.', $data);
            }

            $material = RawMaterial::find($batch->raw_material_id);

            if (!$material) {
                $this->refuse('batch', 'The raw material behind that batch no longer exists.', $data);
            }

            $qty  = $this->qty(array_get($data, 'qty'), $batch, $material, $data);
            $used = BatchAdjustmentService::reasons();

            $reason  = trim((string) array_get($data, 'reason'));
            $remarks = trim((string) array_get($data, 'remarks'));

            if ($reason === '' || !array_key_exists($reason, $used)) {
                $this->refuse('reason', 'Choose why this material is being written off.', $data);
            }

            if ($reason === 'Other' && $remarks === '') {
                $this->refuse('remarks', 'Say what the reason is.', $data);
            }

            /*
             | The batch and the material move together.
             |
             | The batch column is set here, under the same lock; the
             | material column is moved by the service, which writes the
             | line. Splitting them across two transactions is how a sheet
             | ends up disagreeing with the shelf.
             */
            $batch->remaining_stock = round((float) $batch->remaining_stock - $qty, 3);
            $batch->save();

            $line = RawMaterialStockService::debit($material->id, $qty, [
                'source' => RawMaterialStockService::SOURCE_ADJUSTMENT,
                'batch'  => $batch,
                'reason' => $reason,
                'notes'  => $reason . ($remarks !== '' ? ' — ' . $remarks : ''),
            ]);

            Log::info(self::LOG_TAG . ' ' . RawMaterialStockService::qty($qty) . ' Kg of '
                . $material->name . ' written off — ' . $reason, [
                    'raw_material_id'           => $material->id,
                    'raw_material_inventory_id' => $batch->id,
                    'qty'                       => $qty,
                    'left_in_batch'             => $batch->remaining_stock,
                    'left'                      => $line->stock_after,
                    'remarks'                   => $remarks,
                    'by'                        => \Auth::check() ? \Auth::user()->id : null,
                ]);

            return $line;
        });
    }

    /**
     * Takes a write-off back — the material returns to the batch it came
     * off and to stores.
     *
     * Nothing is deleted: the ledger keeps the mistake and the line that
     * corrected it, because a stock book that can be edited after the
     * fact is not a record of anything.
     */
    public function undo($ledgerId)
    {
        return DB::transaction(function () use ($ledgerId) {

            $line = RawMaterialStockLedger::where('id', $ledgerId)
                ->where('source', RawMaterialStockService::SOURCE_ADJUSTMENT)
                ->where('entry_type', RawMaterialStockLedger::ENTRY_DEBIT)
                ->lockForUpdate()
                ->first();

            if (!$line) {
                $this->refuse('undo', 'That write-off no longer exists.');
            }

            $already = RawMaterialStockLedger::where('raw_material_id', $line->raw_material_id)
                ->where('entry_type', RawMaterialStockLedger::ENTRY_CREDIT)
                ->where('reference_no', self::REVERSAL_OF . $line->id)
                ->exists();

            if ($already) {
                $this->refuse('undo', 'That write-off has already been undone.');
            }

            $material = RawMaterial::find($line->raw_material_id);

            // Back onto the batch it came off, where there still is one.
            if ($line->raw_material_inventory_id) {
                $batch = RawMaterialInventory::where('id', $line->raw_material_inventory_id)
                    ->lockForUpdate()->first();

                if ($batch) {
                    $batch->remaining_stock = round((float) $batch->remaining_stock + (float) $line->qty, 3);
                    $batch->save();
                }
            }

            RawMaterialStockService::credit($line->raw_material_id, $line->qty, [
                'source'                    => RawMaterialStockService::SOURCE_ADJUSTMENT,
                'raw_material_inventory_id' => $line->raw_material_inventory_id,
                'batch_no'                  => $line->batch_no,
                'reference_no'              => self::REVERSAL_OF . $line->id,
                'reason'                    => 'Write-off undone',
                'notes'                     => $line->notes,
            ]);

            Log::info(self::LOG_TAG . ' write-off #' . $line->id . ' undone, '
                . RawMaterialStockService::qty($line->qty) . ' Kg of '
                . ($material ? $material->name : '?') . ' back in stores', [
                    'ledger_id'       => $line->id,
                    'raw_material_id' => $line->raw_material_id,
                    'qty'             => $line->qty,
                    'by'              => \Auth::check() ? \Auth::user()->id : null,
                ]);

            return [
                'qty'   => round((float) $line->qty, 3),
                'name'  => $material ? $material->name : 'raw material',
                'batch' => $line->batch_no,
            ];
        });
    }

    /**
     * Everything that has moved for one batch, oldest first, with a
     * running balance. The last line is what the batch holds today.
     *
     * @param  \App\RawMaterialInventory $batch
     * @return array
     */
    public function history(RawMaterialInventory $batch)
    {
        $lines = RawMaterialStockLedger::where('raw_material_inventory_id', $batch->id)
            ->orderBy('id')->get();

        // Which write-offs have already been taken back, so the screen can
        // offer Undo once and only once.
        $undone = [];

        foreach ($lines as $line) {
            if ($line->entry_type === RawMaterialStockLedger::ENTRY_CREDIT
                && preg_match('/^' . self::REVERSAL_OF . '(\d+)$/', (string) $line->reference_no, $m)) {
                $undone[(int) $m[1]] = true;
            }
        }

        $rows    = [];
        $running = 0.0;

        foreach ($lines as $line) {
            $isOut = $line->entry_type === RawMaterialStockLedger::ENTRY_DEBIT;
            $isAdj = $line->source === RawMaterialStockService::SOURCE_ADJUSTMENT;
            $qty   = round((float) $line->qty, 3);

            /*
             | The balance shown is the batch's, not the material's.
             |
             | stock_after on the line is what all stores held, across
             | every batch of that material — right for Movement Analysis,
             | wrong for a popup that opened on one batch. So it is run up
             | from this batch's own lines.
             */
            $running = round($running + ($isOut ? -$qty : $qty), 3);

            $rows[] = [
                'on'   => substr((string) $line->created_at, 0, 10),
                // Asked of the service rather than mapped here, so a line
                // reads the same in the popup, on the printed ledger and
                // in Movement Analysis.
                'what' => RawMaterialStockService::describe($line->entry_type, $line->source),
                'kind' => $isAdj && $isOut ? 'adjust' : ($isOut ? 'out' : 'in'),
                'who'  => $line->created_by_name,
                'in'   => $isOut ? 0.0 : $qty,
                'out'  => $isOut ? $qty : 0.0,
                'note' => $line->notes,
                'balance' => $running,
                'undo_id' => ($isAdj && $isOut && empty($undone[$line->id])) ? $line->id : null,
                'undone'  => $isAdj && $isOut && !empty($undone[$line->id]),
            ];
        }

        return $rows;
    }

    /* ─────────────────────────── Internals ─────────────────────────── */

    /**
     * The qty, checked against what the batch holds.
     *
     * Only ever positive: this screen writes stock down, and a negative
     * here would be a way to create material without a receipt behind it.
     *
     * Checked against the batch rather than the material: the material
     * may hold plenty across other batches, but this drum is what is
     * being written off and it cannot give more than it has.
     */
    private function qty($value, RawMaterialInventory $batch, RawMaterial $material, array $data)
    {
        if (!is_numeric($value)) {
            $this->refuse('qty', 'Enter the qty to write off.', $data);
        }

        $qty  = round((float) $value, 3);
        $have = round((float) $batch->remaining_stock, 3);

        if ($qty <= 0) {
            $this->refuse('qty', 'The qty has to be more than zero. This screen only takes stock out.', $data);
        }

        if ($qty > $have) {
            $this->refuse('qty', 'Only ' . RawMaterialStockService::qty($have)
                . ' Kg of ' . $material->name . ' is left in this batch.', $data);
        }

        return $qty;
    }

    private function refuse($key, $message, array $context = [])
    {
        Log::warning(self::LOG_TAG . ' refused, nothing moved: ' . $message, $context);

        throw ValidationException::withMessages([$key => $message]);
    }
}
