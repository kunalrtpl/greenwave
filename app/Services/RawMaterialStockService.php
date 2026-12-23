<?php

namespace App\Services;

use App\RawMaterial;
use App\RawMaterialStockLedger;
use App\User;
use Auth;
use DB;
use Exception;
use Illuminate\Database\Eloquent\Model;

/**
 * The only way raw_materials.current_stock is allowed to change.
 *
 * Every call locks the material's row, moves the figure and writes a
 * credit / debit line in raw_material_stock_ledgers describing what
 * happened, which batch and which document it belongs to, and who did it.
 * Balance and ledger therefore cannot drift apart.
 *
 * Raw material has batches, so unlike packing every line can name one:
 *
 *   RawMaterialStockService::credit($rawMaterialId, 500, [
 *       'source'    => RawMaterialStockService::SOURCE_INCOMING,
 *       'batch'     => $rawMaterialInventory,
 *       'reference' => $rawMaterialInventory,
 *   ]);
 *
 * Production is listed as a source but nothing writes it yet — the job
 * card module still moves its own figures and was deliberately left
 * alone. The constant exists so that when it is wired up, what it writes
 * reads the same as everything else here.
 */
class RawMaterialStockService
{
    const SOURCE_INCOMING   = 'incoming_entry';
    const SOURCE_PRODUCTION = 'production';
    const SOURCE_ADJUSTMENT = 'adjustment';
    const SOURCE_OPENING    = 'opening_balance';

    /** Screen / action each source stands for, used in the auto remark. */
    public static function sources()
    {
        return [
            self::SOURCE_INCOMING   => 'Add Incoming Material',
            self::SOURCE_PRODUCTION => 'Used In Production',
            self::SOURCE_ADJUSTMENT => 'Raw Material Stock Adjustment',
            self::SOURCE_OPENING    => 'Opening Balance',
        ];
    }

    /** Material coming in. Returns the ledger line that was written. */
    public static function credit($rawMaterialId, $qty, array $options = [])
    {
        return self::record(RawMaterialStockLedger::ENTRY_CREDIT, $rawMaterialId, $qty, $options);
    }

    /** Material going out. Returns the ledger line that was written. */
    public static function debit($rawMaterialId, $qty, array $options = [])
    {
        return self::record(RawMaterialStockLedger::ENTRY_DEBIT, $rawMaterialId, $qty, $options);
    }

    /**
     * Reverses an earlier line — same qty, the other way round. Used when
     * a document that moved material is cancelled or corrected.
     */
    public static function reverse(RawMaterialStockLedger $line, array $options = [])
    {
        $opposite = $line->is_credit
            ? RawMaterialStockLedger::ENTRY_DEBIT
            : RawMaterialStockLedger::ENTRY_CREDIT;

        $options = array_merge([
            'source'                    => $line->source,
            'source_label'              => $line->source_label,
            'reference_type'            => $line->reference_type,
            'reference_id'              => $line->reference_id,
            'reference_no'              => $line->reference_no,
            'batch_no'                  => $line->batch_no,
            'raw_material_inventory_id' => $line->raw_material_inventory_id,
            'reason'                    => 'reversal of ledger #' . $line->id,
            'allow_negative'            => true,
        ], $options);

        return self::record($opposite, $line->raw_material_id, $line->qty, $options);
    }

    /**
     * What a ledger line means, in words — direction included.
     *
     * The source alone does not say: material going out to production and
     * the same material coming back when that job is cancelled share a
     * source, and reading both as "Used in production" makes the return
     * look like a second withdrawal.
     *
     * Every screen that shows this ledger asks here, so the history popup,
     * the printed ledger and Movement Analysis all say the same thing
     * about the same line.
     *
     * @param  string $entryType RawMaterialStockLedger::ENTRY_CREDIT|ENTRY_DEBIT
     * @param  string $source
     * @return string
     */
    public static function describe($entryType, $source)
    {
        $isOut = $entryType === RawMaterialStockLedger::ENTRY_DEBIT;

        $words = [
            self::SOURCE_INCOMING => [
                'Received into stores',
                'Entry deleted — stock taken back',
            ],
            self::SOURCE_PRODUCTION => [
                'Returned from production',
                'Issued to production',
            ],
            self::SOURCE_ADJUSTMENT => [
                'Write-off undone',
                'Written off by stores',
            ],
            self::SOURCE_OPENING => [
                'Opening balance',
                'Opening balance corrected',
            ],
        ];

        if (!isset($words[$source])) {
            $sources = self::sources();

            return isset($sources[$source])
                ? $sources[$source]
                : ucfirst(str_replace('_', ' ', (string) $source));
        }

        return $words[$source][$isOut ? 1 : 0];
    }

    /** What this material has in stores right now. */
    public static function balance($rawMaterialId)
    {
        return (float) RawMaterial::where('id', $rawMaterialId)->value('current_stock');
    }

    /**
     * Qty as the rest of the admin prints it — three places, trailing
     * zeros dropped, so 500.000 reads as 500.
     */
    public static function qty($qty)
    {
        return RawMaterialStockLedger::formatQty($qty);
    }

    private static function record($entryType, $rawMaterialId, $qty, array $options)
    {
        // Weighed, not counted: three places, as everywhere else in Kgs.
        $qty = round((float) $qty, 3);

        if (!$rawMaterialId) {
            throw new Exception('A raw material is required to move raw material stock.');
        }

        if ($qty <= 0) {
            throw new Exception('Raw material stock movement qty must be greater than zero.');
        }

        return DB::transaction(function () use ($entryType, $rawMaterialId, $qty, $options) {

            $material = RawMaterial::where('id', $rawMaterialId)->lockForUpdate()->first();

            if (!$material) {
                throw new Exception('That raw material no longer exists.');
            }

            $before   = round((float) $material->current_stock, 3);
            $isCredit = $entryType === RawMaterialStockLedger::ENTRY_CREDIT;
            $after    = round($isCredit ? $before + $qty : $before - $qty, 3);

            if (!$isCredit && $after < 0 && empty($options['allow_negative'])) {
                throw new Exception(
                    'Not enough ' . $material->name . ' in stores — '
                    . self::qty($before) . ' Kg in stock, ' . self::qty($qty) . ' Kg needed.'
                );
            }

            $material->current_stock = $after;
            $material->save();

            $user = self::resolveUser($options);

            return RawMaterialStockLedger::create([
                'raw_material_id'           => $rawMaterialId,
                'raw_material_inventory_id' => self::batchId($options),
                'entry_type'                => $entryType,
                'qty'                       => $qty,
                'stock_before'              => $before,
                'stock_after'               => $after,
                'source'                    => array_get($options, 'source'),
                'source_label'              => self::sourceLabel($options),
                'reference_type'            => self::referenceType($options),
                'reference_id'              => self::referenceId($options),
                'reference_no'              => array_get($options, 'reference_no'),
                'batch_no'                  => self::batchNo($options),
                'remarks'                   => self::remark($entryType, $qty, $material, $options, $user),
                'notes'                     => array_get($options, 'notes'),
                'created_by'                => $user ? $user->id : null,
                'created_by_name'           => $user ? $user->name : 'System',
            ]);
        });
    }

    /**
     * The auto remark: what moved, what caused it, which batch and
     * document it belongs to, and who did it — written once, here, so
     * every screen that moves raw material reads the same way.
     */
    private static function remark($entryType, $qty, RawMaterial $material, array $options, $user)
    {
        if (!empty($options['remarks'])) {
            return $options['remarks'];
        }

        $parts = [
            ($entryType === RawMaterialStockLedger::ENTRY_CREDIT ? 'Added ' : 'Used ')
                . self::qty($qty) . ' Kg of ' . $material->name,
        ];

        if ($label = self::sourceLabel($options)) {
            $parts[] = 'via ' . $label;
        }

        if ($batch = self::batchNo($options)) {
            $parts[] = 'Batch ' . $batch;
        }

        if ($ref = array_get($options, 'reference_no')) {
            $parts[] = 'Ref ' . $ref;
        }

        if ($reason = array_get($options, 'reason')) {
            $parts[] = $reason;
        }

        $parts[] = 'by ' . ($user ? $user->name : 'System');

        return implode(' · ', $parts);
    }

    private static function sourceLabel(array $options)
    {
        if (!empty($options['source_label'])) {
            return $options['source_label'];
        }

        $source = array_get($options, 'source');

        // Guarded: array_get() with a null key hands back the whole array,
        // and the label would then be pasted into the remark as "Array".
        return $source ? array_get(self::sources(), $source) : null;
    }

    /**
     * The batch this movement belongs to.
     *
     * Given either as a RawMaterialInventory under 'batch', or as the two
     * values directly — callers that only have the number, such as a
     * reversal rebuilt from an old line, do not have the row.
     */
    private static function batchId(array $options)
    {
        if (!empty($options['raw_material_inventory_id'])) {
            return $options['raw_material_inventory_id'];
        }

        $batch = array_get($options, 'batch');

        return $batch instanceof Model ? $batch->getKey() : null;
    }

    private static function batchNo(array $options)
    {
        if (!empty($options['batch_no'])) {
            return $options['batch_no'];
        }

        $batch = array_get($options, 'batch');

        if (!$batch instanceof Model) {
            return null;
        }

        // The supplier's own number is what the desk quotes; ours is the
        // fallback for material that arrived without one.
        return $batch->supplier_batch_no ?: $batch->batch_no;
    }

    private static function referenceType(array $options)
    {
        if (!empty($options['reference_type'])) {
            return $options['reference_type'];
        }

        $reference = array_get($options, 'reference');

        return $reference instanceof Model ? get_class($reference) : null;
    }

    private static function referenceId(array $options)
    {
        if (!empty($options['reference_id'])) {
            return $options['reference_id'];
        }

        $reference = array_get($options, 'reference');

        return $reference instanceof Model ? $reference->getKey() : null;
    }

    /** Whoever is signed in, or whoever the caller named (jobs, commands). */
    private static function resolveUser(array $options)
    {
        $user = array_get($options, 'user');

        if ($user instanceof User) {
            return $user;
        }

        if ($id = ($user ?: array_get($options, 'user_id'))) {
            return User::find($id);
        }

        return Auth::check() ? Auth::user() : null;
    }
}
