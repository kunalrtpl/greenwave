<?php

namespace App\Services\BatchSources;

use App\Contracts\ProductBatchSource;
use App\ProductInventory;
use App\Support\ProductBatch;

/**
 * RFD batches received through Add Incoming Material — product_inventories
 * rows of type RFDM that still have remaining_stock.
 *
 * Add Incoming Material records what each batch may be used for, and every
 * row says so through ProductBatch::allows(). batchesFor() hands over
 * everything with stock left and lets App\Services\ProductBatchService drop
 * what the asking screen may not use, so the same batch can be offered on one
 * screen and withheld on another without this class knowing either of them.
 *
 * find() and lock() never filter at all: a batch already dispatched has to
 * stay resolvable by its reference, or unticking it would break the history
 * and the stock that came out of it.
 */
class ProductInventoryBatchSource implements ProductBatchSource
{
    public function key()
    {
        return 'inventory';
    }

    public function label()
    {
        return 'Incoming Material (RFD)';
    }

    public function batchesFor(array $productIds)
    {
        if (!$productIds) {
            return [];
        }

        return ProductInventory::rfd()->withStock()
            // Loaded up front: a product with twenty batches would
            // otherwise ask for the packing type twenty times.
            ->with('packingType')
            ->whereIn('product_id', $productIds)
            // Oldest first, so the oldest batch empties before a newer one opens.
            ->orderBy('incoming_date', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->groupBy('product_id')
            ->map(function ($rows) {
                return $rows->map(function ($row) {
                    return $this->wrap($row);
                })->values()->all();
            })
            ->toArray();
    }

    public function find(array $ids)
    {
        return $this->rows(ProductInventory::whereIn('id', $ids), $ids);
    }

    public function lock(array $ids)
    {
        return $this->rows(ProductInventory::whereIn('id', $ids)->lockForUpdate(), $ids);
    }

    private function rows($query, array $ids)
    {
        if (!$ids) {
            return [];
        }

        $batches = [];

        foreach ($query->with('packingType')->get() as $row) {
            // Only RFD material is dispatchable; anything else is not a batch
            // this source owns, and is left out so it reads as "not found".
            if ($row->type === ProductInventory::TYPE_RFD) {
                $batches[$row->id] = $this->wrap($row);
            }
        }

        return $batches;
    }

    public function consume($model, $qty)
    {
        $model->remaining_stock = round((float) $model->remaining_stock - $qty, 3);
        $model->save();
    }

    private function wrap(ProductInventory $row)
    {
        return new ProductBatch($this, $row, [
            'id'            => $row->id,
            'product_id'    => $row->product_id,
            'batch_no'      => $row->supplier_batch_no,
            'remaining_qty' => $row->remaining_stock,
            'received_on'   => $row->incoming_date ? date('d M Y', strtotime($row->incoming_date)) : null,
            'allowed_for'   => [
                'sample'         => (bool) $row->used_in_sample,
                'dispatch_order' => (bool) $row->used_in_dispatch_order,
            ],
            'packing'       => $this->packing($row),
        ]);
    }

    /**
     * How this batch is packed, or null when the row does not say.
     *
     * Add Incoming Material began recording the packing type, the pack
     * count and the fill per pack partway through; every batch received
     * before that has the columns empty or zero. Those return null, so a
     * screen leaves the packing block out altogether rather than drawing
     * "— packs of — Kg" against an old batch.
     *
     * net_fill_size is what was actually put in each pack, which is not
     * always the packing type's nominal size — a 50 kg bag filled to 100
     * is unusual but it is what the desk entered, and the desk's figure is
     * the one the storeman will find on the floor.
     */
    private function packing(ProductInventory $row)
    {
        $type  = $row->packing_type_id ? optional($row->packingType)->name : null;
        $packs = (int) $row->no_of_packs;
        $size  = round((float) $row->net_fill_size, 3);

        if (!$type && $packs <= 0 && $size <= 0) {
            return null;
        }

        $parts = [];

        if ($size > 0) {
            $parts[] = ProductInventory::qty($size) . ' Kg per pack';
        }

        if ($packs > 0) {
            $parts[] = $packs . ' ' . ($packs === 1 ? 'pack' : 'packs') . ' received';
        }

        return [
            'type'      => $type,
            'packs'     => $packs ?: null,
            'pack_size' => $size ?: null,
            'label'     => implode(' · ', $parts),
        ];
    }
}
