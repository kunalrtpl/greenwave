<?php

namespace App\Services;

use App\Product;
use App\ProductStock;
use Carbon\Carbon;

/**
 * Reports → Product Current Stock (Finished Product), as on today.
 *
 * What is on the floor right now, product by product, with the batches it
 * is sitting in underneath each one. The stores desk kept this by hand: a
 * product, its total, and beneath it the batch numbers that make the total
 * up, each marked with where the batch came from.
 *
 * Two different figures meet here and the difference matters:
 *
 *   - product_stocks.total_stock is what the product holds. Every screen
 *     that takes stock out writes to it, so it is the figure to trust.
 *   - The batches come from ProductBatchService, which knows every book a
 *     batch can come from — RFD today, production when job cards come off
 *     hold — and they do not always add up to the total. Stock entered as
 *     an opening balance never had a batch, and nor did anything received
 *     before the batch ledger existed.
 *
 * Rather than print one figure and quietly drop the other, the sheet shows
 * the total, lists the batches, and carries whatever is left over on its
 * own line. A storeman who cannot find 50 Kg on the floor is better served
 * by "50 Kg not held against any batch" than by a total that does not break
 * down.
 */
class CurrentStockService
{
    /** @var ProductBatchService */
    private $batches;

    public function __construct(ProductBatchService $batches)
    {
        $this->batches = $batches;
    }

    /**
     * The sheet.
     *
     * @param  int|null $productId one product, or null for all of them
     * @return array
     */
    public function generate($productId = null)
    {
        $products = $this->products($productId);
        $batches  = $products->isEmpty()
            ? []
            : $this->batches->optionsFor($products->pluck('id')->all());

        $stocks = $products->isEmpty()
            ? collect()
            : ProductStock::whereIn('product_id', $products->pluck('id')->all())
                ->get()
                ->keyBy('product_id');

        $rows = [];

        foreach ($products as $product) {
            $row = $this->row(
                $product,
                isset($stocks[$product->id]) ? (float) $stocks[$product->id]->total_stock : 0.0,
                isset($batches[$product->id]) ? $batches[$product->id] : []
            );

            // Asked for one product, it is shown whatever it holds — the
            // answer to "how much of this is left" can legitimately be
            // none. Asked for all of them, a product holding nothing is
            // not current stock and only lengthens the sheet.
            if ($productId || $row['stock'] > 0) {
                $rows[] = $row;
            }
        }

        return [
            'single'       => $productId ? true : false,
            'products'     => $rows,
            'total'        => round(array_sum(array_column($rows, 'stock')), 3),
            'batch_count'  => array_sum(array_map(function ($r) { return count($r['batches']); }, $rows)),
            'as_on'        => Carbon::now(),
            'generated_at' => Carbon::now(),
            'generated_by' => auth()->check() ? auth()->user()->name : 'System',
        ];
    }

    /* ─────────────────────────── Internals ─────────────────────────── */

    /**
     * The products to report on, in the order they read on the sheet.
     *
     * A product that was switched off can still be holding stock, and
     * leaving it out would make the sheet disagree with the floor. So
     * status is not filtered on here.
     */
    private function products($productId)
    {
        $query = Product::select('id', 'product_name', 'product_code');

        if ($productId) {
            $query->where('id', $productId);
        }

        return $query->orderBy('product_name', 'ASC')->get();
    }

    /** One product's line, and the batch lines under it. */
    private function row(Product $product, $stock, array $options)
    {
        $stock   = round($stock, 3);
        $batches = [];
        $held    = 0.0;

        foreach ($options as $option) {
            $qty = round((float) $option['remaining_qty'], 3);

            if ($qty <= 0) {
                continue;
            }

            $held += $qty;

            $batches[] = [
                // Carried so the sheet can offer a way into this batch's
                // own ledger; the figures themselves do not need it.
                'ref'         => $option['ref'],
                'batch_no'    => $option['batch_no'] ?: '—',
                'qty'         => $qty,
                'received_on' => $option['received_on'],
                'source'      => $option['source'],
                'source_name' => $option['source_label'],
                'tag'         => $this->tag($option['source']),
            ];
        }

        $held      = round($held, 3);
        $unbatched = round($stock - $held, 3);

        return [
            'id'        => $product->id,
            'name'      => $product->product_name,
            'code'      => $product->product_code,
            'stock'     => $stock,
            'batches'   => $batches,
            'held'      => $held,
            // Positive: stock the product holds that no batch accounts for.
            // Negative: batches holding more than the product does, which
            // should not happen and is worth seeing rather than hiding.
            'unbatched' => abs($unbatched) < 0.001 ? 0.0 : $unbatched,
        ];
    }

    /**
     * The short mark against a batch — the client's own (Inw) and (Pro).
     *
     * Known sources are spelled the way the sheet was drawn. Anything else
     * falls back to its own key so a source added later still reads as
     * something rather than as a blank.
     */
    private function tag($sourceKey)
    {
        $tags = [
            'inventory'  => 'INW',
            'production' => 'PRO',
        ];

        return isset($tags[$sourceKey])
            ? $tags[$sourceKey]
            : strtoupper(substr($sourceKey, 0, 3));
    }
}
