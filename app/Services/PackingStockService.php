<?php

namespace App\Services;

use App\PackingStockLedger;
use App\PackingType;
use App\User;
use Auth;
use DB;
use Exception;
use Illuminate\Database\Eloquent\Model;

/**
 * The only way packing_types.stock is allowed to change.
 *
 * Every call locks the packing type's row, moves the figure and writes a
 * credit / debit line in packing_stock_ledgers describing what happened,
 * which document it belongs to and who did it. Balance and ledger therefore
 * can never drift apart — before this, the stock column went up and down
 * with nothing behind it, so a figure that looked wrong could not be
 * explained.
 *
 * Packing material has no batches. A bag is a bag, so nothing here takes a
 * batch reference and the finished-product side records only which packing
 * type a batch came in.
 *
 *   PackingStockService::debit($packingTypeId, 20, [
 *       'source'    => PackingStockService::SOURCE_FINISHED_PRODUCT,
 *       'reference' => $productInventory,
 *       'notes'     => '1000 Kg in 20 packs of 50 Kg',
 *   ]);
 */
class PackingStockService
{
    const SOURCE_PACKING_RECEIPT  = 'packing_receipt';
    const SOURCE_FINISHED_PRODUCT = 'finished_product';
    const SOURCE_ADJUSTMENT       = 'adjustment';
    const SOURCE_OPENING          = 'opening_balance';

    /** Screen / action each source stands for, used in the auto remark. */
    public static function sources()
    {
        return [
            self::SOURCE_PACKING_RECEIPT  => 'Packing Material Received',
            self::SOURCE_FINISHED_PRODUCT => 'Used On A Finished Product Entry',
            self::SOURCE_ADJUSTMENT       => 'Packing Stock Adjustment',
            self::SOURCE_OPENING          => 'Opening Balance',
        ];
    }

    /** Packing coming in. Returns the ledger line that was written. */
    public static function credit($packingTypeId, $qty, array $options = [])
    {
        return self::record(PackingStockLedger::ENTRY_CREDIT, $packingTypeId, $qty, $options);
    }

    /** Packing going out. Returns the ledger line that was written. */
    public static function debit($packingTypeId, $qty, array $options = [])
    {
        return self::record(PackingStockLedger::ENTRY_DEBIT, $packingTypeId, $qty, $options);
    }

    /**
     * Reverses an earlier line — same qty, the other way round. Used when a
     * document that moved packing is cancelled or corrected.
     */
    public static function reverse(PackingStockLedger $line, array $options = [])
    {
        $opposite = $line->is_credit
            ? PackingStockLedger::ENTRY_DEBIT
            : PackingStockLedger::ENTRY_CREDIT;

        $options = array_merge([
            'source'         => $line->source,
            'source_label'   => $line->source_label,
            'reference_type' => $line->reference_type,
            'reference_id'   => $line->reference_id,
            'reference_no'   => $line->reference_no,
            'reason'         => 'reversal of ledger #' . $line->id,
            'allow_negative' => true,
        ], $options);

        return self::record($opposite, $line->packing_type_id, $line->qty, $options);
    }

    /**
     * What a ledger line means, in words — direction included.
     *
     * The source alone does not say: packs going out on a finished-product
     * entry and the same packs coming back when that entry is deleted
     * share a source, and reading both as "Used on a finished product
     * entry" makes the return look like a second withdrawal.
     *
     * Every screen that shows this ledger asks here, so the history popup,
     * the printed ledger and Movement Analysis all say the same thing
     * about the same line.
     *
     * @param  string $entryType PackingStockLedger::ENTRY_CREDIT|ENTRY_DEBIT
     * @param  string $source
     * @return string
     */
    public static function describe($entryType, $source)
    {
        $isOut = $entryType === PackingStockLedger::ENTRY_DEBIT;

        $words = [
            self::SOURCE_PACKING_RECEIPT => [
                'Received into stores',
                'Receipt deleted — packs taken back',
            ],
            self::SOURCE_FINISHED_PRODUCT => [
                'Packs returned — entry deleted',
                'Used on a finished product entry',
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

    /** What this packing type has in stores right now. */
    public static function balance($packingTypeId)
    {
        return (int) PackingType::where('id', $packingTypeId)->value('stock');
    }

    private static function record($entryType, $packingTypeId, $qty, array $options)
    {
        // Packs are whole things; half a bag is not a unit of anything.
        $qty = (int) round($qty);

        if (!$packingTypeId) {
            throw new Exception('A packing type is required to move packing stock.');
        }

        if ($qty <= 0) {
            throw new Exception('Packing stock movement qty must be greater than zero.');
        }

        return DB::transaction(function () use ($entryType, $packingTypeId, $qty, $options) {

            $packing = PackingType::where('id', $packingTypeId)->lockForUpdate()->first();

            if (!$packing) {
                throw new Exception('That packing type no longer exists.');
            }

            $before   = (int) $packing->stock;
            $isCredit = $entryType === PackingStockLedger::ENTRY_CREDIT;
            $after    = $isCredit ? $before + $qty : $before - $qty;

            if (!$isCredit && $after < 0 && empty($options['allow_negative'])) {
                throw new Exception(
                    'Not enough ' . $packing->name . ' in stores — '
                    . $before . ' in stock, ' . $qty . ' needed.'
                );
            }

            $packing->stock = $after;
            $packing->save();

            $user = self::resolveUser($options);

            return PackingStockLedger::create([
                'packing_type_id' => $packingTypeId,
                'entry_type'      => $entryType,
                'qty'             => $qty,
                'stock_before'    => $before,
                'stock_after'     => $after,
                'source'          => array_get($options, 'source'),
                'source_label'    => self::sourceLabel($options),
                'reference_type'  => self::referenceType($options),
                'reference_id'    => self::referenceId($options),
                'reference_no'    => array_get($options, 'reference_no'),
                'remarks'         => self::remark($entryType, $qty, $packing, $options, $user),
                'notes'           => array_get($options, 'notes'),
                'created_by'      => $user ? $user->id : null,
                'created_by_name' => $user ? $user->name : 'System',
            ]);
        });
    }

    /**
     * The auto remark: what moved, what caused it, which document it belongs
     * to and who did it — written once, here, so every screen that moves
     * packing reads the same way.
     */
    private static function remark($entryType, $qty, PackingType $packing, array $options, $user)
    {
        if (!empty($options['remarks'])) {
            return $options['remarks'];
        }

        $parts = [
            ($entryType === PackingStockLedger::ENTRY_CREDIT ? 'Added ' : 'Used ')
                . $qty . ' × ' . $packing->name,
        ];

        if ($label = self::sourceLabel($options)) {
            $parts[] = 'via ' . $label;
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

        return array_get(self::sources(), array_get($options, 'source'));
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
