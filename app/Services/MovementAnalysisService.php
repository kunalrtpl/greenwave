<?php

namespace App\Services;

use App\Product;
use App\ProductStockLedger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Movement Analysis — one product's stock story over a date range.
 *
 * The register the stores desk used to keep by hand: what was on the floor
 * on the first day, every movement after it batch by batch, and what is
 * left on the last.
 *
 * It is built from product_stock_ledgers rather than from the entry tables
 * because the ledger is the one place every movement lands. Reading the
 * entry tables one by one would mean a list that quietly disagrees with
 * stock the day a new kind of movement is added; built this way the
 * closing figure is opening plus ins minus outs by construction, and a
 * movement nobody thought of here still appears, labelled by its source.
 *
 * Production is in the ledger's vocabulary already even though job cards
 * are on hold — the day they are switched on, those batches appear here
 * with no change to this class.
 */
class MovementAnalysisService
{
    /**
     * How each kind of ledger line reads on the report.
     *
     * The movement's own date is rarely the day the row was written:
     * incoming entries are routinely backdated, and a dispatch is dated by
     * the lorry, not by the typing. `date` names the column that holds the
     * real one, resolved per source below.
     */
    const SOURCES = [
        ProductStockService::SOURCE_INCOMING_MATERIAL => 'Incoming',
        ProductStockService::SOURCE_PRODUCTION        => 'Production',
        ProductStockService::SOURCE_DISPATCH_ORDER    => 'Sale',
        ProductStockService::SOURCE_SAMPLE_DISPATCH   => 'Sample Dispatch',
        ProductStockService::SOURCE_ADJUSTMENT        => 'Stock Write Off',
        ProductStockService::SOURCE_OPENING           => 'Opening Balance',
    ];

    /**
     * The whole report.
     *
     * @param  int    $productId
     * @param  string $from  Y-m-d
     * @param  string $to    Y-m-d
     * @return array
     */
    public function generate($productId, $from, $to)
    {
        $from = Carbon::parse($from)->startOfDay();
        $to   = Carbon::parse($to)->endOfDay();

        $product = Product::find($productId);

        $lines = $this->lines($productId);

        // What was on the floor the moment the range opened, batch by batch.
        $opening = $this->balanceBefore($lines, $from);

        $within = $lines->filter(function ($line) use ($from, $to) {
            return $line->moved_at >= $from && $line->moved_at <= $to;
        })->values();

        $events  = $this->events($within);
        $balance = $opening['total'];
        $totalIn = 0;
        $totalOut = 0;

        foreach ($events as $i => $event) {
            $balance += $event['in'] - $event['out'];

            $events[$i]['balance'] = $balance;

            $totalIn  += $event['in'];
            $totalOut += $event['out'];
        }

        // Closing is opening plus what came in less what went out, so the
        // sheet always adds up; the batch split comes from replaying the
        // same lines onto the opening split.
        $closing = $this->closing($opening, $within);

        return [
            'product'  => $product,
            'from'     => $from->copy()->startOfDay(),
            'to'       => $to->copy()->startOfDay(),
            'opening'  => $opening,
            'events'   => $events,
            'closing'  => $closing,
            'refs'     => $this->batchRefs($product->id),
            'total_in' => $totalIn,
            'total_out' => $totalOut,
            'generated_at' => Carbon::now(),
            'generated_by' => auth()->check() ? auth()->user()->name : 'System',
        ];
    }

    /* ─────────────────────── Reading the ledger ─────────────────────── */

    /**
     * Every ledger line for this product, each carrying the date the
     * movement actually happened and who it was with.
     *
     * One query per kind of reference rather than per line: a year of a
     * busy product is thousands of lines, and this screen is asked for a
     * year at a time.
     */
    private function lines($productId)
    {
        $lines = ProductStockLedger::where('product_id', $productId)
            ->orderBy('id')
            ->get();

        if ($lines->isEmpty()) {
            return $lines;
        }

        $dates   = $this->movementDates($lines);
        $parties = $this->parties($lines);

        foreach ($lines as $line) {
            $key = $line->reference_type . '#' . $line->reference_id;

            $line->moved_at = isset($dates[$key])
                ? Carbon::parse($dates[$key])->startOfDay()
                : Carbon::parse($line->created_at)->startOfDay();

            $line->party = isset($parties[$key]) ? $parties[$key] : null;

            // What the breakdown underneath an event groups by. A sale is one
            // event however many batches it drew on, so its lines group by
            // the invoice rather than by the line.
            $line->event_key = isset($parties[$key . '|group'])
                ? $parties[$key . '|group']
                : $key;
        }

        return $lines;
    }

    /**
     * The real date of each movement, keyed by reference.
     *
     * Falls back to the ledger's own created_at for anything not resolved
     * here — an adjustment is dated by when it was made, and so is a
     * movement from a source this method has not learned about yet.
     */
    private function movementDates($lines)
    {
        $dates = [];

        $ids = $this->idsFor($lines, \App\ProductInventory::class);

        if ($ids) {
            foreach (DB::table('product_inventories')->whereIn('id', $ids)
                        ->whereNotNull('incoming_date')
                        ->pluck('incoming_date', 'id') as $id => $date) {
                $dates[\App\ProductInventory::class . '#' . $id] = $date;
            }
        }

        $ids = $this->idsFor($lines, \App\SaleInvoiceItem::class);

        if ($ids) {
            // Dated by the lorry: dispatch_date, then the invoice date.
            $rows = DB::table('sale_invoice_items as sii')
                ->join('sale_invoices as si', 'si.id', '=', 'sii.sale_invoice_id')
                ->whereIn('sii.id', $ids)
                ->select('sii.id', 'si.dispatch_date', 'si.sale_invoice_date')
                ->get();

            foreach ($rows as $row) {
                $date = !empty($row->dispatch_date) && $row->dispatch_date != '0000-00-00'
                    ? $row->dispatch_date
                    : $row->sale_invoice_date;

                if (!empty($date) && $date != '0000-00-00') {
                    $dates[\App\SaleInvoiceItem::class . '#' . $row->id] = $date;
                }
            }
        }

        $ids = $this->idsFor($lines, \App\SamplingDispatch::class);

        if ($ids) {
            foreach (DB::table('sampling_dispatches')->whereIn('id', $ids)
                        ->pluck('dispatch_date', 'id') as $id => $date) {
                $dates[\App\SamplingDispatch::class . '#' . $id] = $date;
            }
        }

        return $dates;
    }

    /**
     * Who each movement was with, and what groups its lines into one event.
     *
     * A sale of two batches is one line on the sheet with the batches
     * underneath, exactly as the desk wrote it by hand, so the lines of one
     * invoice share an event key.
     */
    private function parties($lines)
    {
        $parties = [];

        $ids = $this->idsFor($lines, \App\SaleInvoiceItem::class);

        if ($ids) {
            $rows = DB::table('sale_invoice_items as sii')
                ->join('sale_invoices as si', 'si.id', '=', 'sii.sale_invoice_id')
                ->leftJoin('dealers as d', 'd.id', '=', 'si.dealer_id')
                ->leftJoin('customers as c', 'c.id', '=', 'si.customer_id')
                ->whereIn('sii.id', $ids)
                ->select(
                    'sii.id',
                    'si.id as invoice_id',
                    'si.dealer_invoice_no',
                    'd.business_name as dealer_name',
                    'c.name as customer_name'
                )
                ->get();

            foreach ($rows as $row) {
                $key = \App\SaleInvoiceItem::class . '#' . $row->id;

                $parties[$key] = $row->dealer_name ?: ($row->customer_name ?: null);

                // Grouped by the invoice, not the line.
                $parties[$key . '|group'] = 'invoice#' . $row->invoice_id;
            }
        }

        $ids = $this->idsFor($lines, \App\SamplingDispatch::class);

        if ($ids) {
            $rows = DB::table('sampling_dispatches as sd')
                ->leftJoin('dealers as d', 'd.id', '=', 'sd.dispatch_dealer_id')
                ->leftJoin('customers as c', 'c.id', '=', 'sd.dispatch_customer_id')
                ->leftJoin('users as u', 'u.id', '=', 'sd.dispatch_user_id')
                ->whereIn('sd.id', $ids)
                ->select('sd.id', 'd.business_name as dealer_name', 'c.name as customer_name', 'u.name as user_name')
                ->get();

            foreach ($rows as $row) {
                $parties[\App\SamplingDispatch::class . '#' . $row->id] =
                    $row->dealer_name ?: ($row->customer_name ?: $row->user_name);
            }
        }

        return $parties;
    }

    private function idsFor($lines, $type)
    {
        return $lines->where('reference_type', $type)
            ->pluck('reference_id')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /* ─────────────────────── Shaping the sheet ─────────────────────── */

    /** What each batch held before the range opened. */
    private function balanceBefore($lines, Carbon $from)
    {
        $batches = [];

        foreach ($lines as $line) {
            if ($line->moved_at >= $from) {
                continue;
            }

            $batch = $this->batchName($line);
            $qty   = (float) $line->qty * ($line->entry_type === ProductStockLedger::ENTRY_CREDIT ? 1 : -1);

            $batches[$batch] = (isset($batches[$batch]) ? $batches[$batch] : 0) + $qty;
        }

        return $this->summarise($batches);
    }

    /** The same, replayed forward to the end of the range. */
    private function closing(array $opening, $within)
    {
        $batches = $opening['raw'];

        foreach ($within as $line) {
            $batch = $this->batchName($line);
            $qty   = (float) $line->qty * ($line->entry_type === ProductStockLedger::ENTRY_CREDIT ? 1 : -1);

            $batches[$batch] = (isset($batches[$batch]) ? $batches[$batch] : 0) + $qty;
        }

        return $this->summarise($batches);
    }

    /**
     * A batch list for the sheet.
     *
     * Batches that net to nothing are dropped: a batch received and fully
     * sold inside the range is not part of either balance, and listing it
     * at zero would only make the column longer.
     */
    private function summarise(array $batches)
    {
        $kept  = [];
        $total = 0;

        foreach ($batches as $batch => $qty) {
            $qty = round($qty, 3);

            if (abs($qty) < 0.0005) {
                continue;
            }

            $kept[$batch] = $qty;
            $total       += $qty;
        }

        ksort($kept, SORT_NATURAL);

        return ['batches' => $kept, 'total' => round($total, 3), 'raw' => $batches];
    }

    /**
     * The movements, grouped the way the desk writes them: one row per
     * event, the batches it touched listed underneath.
     */
    private function events($within)
    {
        $grouped = [];

        foreach ($within as $line) {
            $key = $line->moved_at->toDateString() . '|' . $line->source . '|'
                   . $line->entry_type . '|' . $line->event_key;

            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'date'     => $line->moved_at->copy(),
                    'source'   => $line->source,
                    'what'     => $this->label($line),
                    'party'    => $line->party,
                    'ref'      => $line->reference_no,
                    'note'     => $this->note($line),
                    'by'       => $line->created_by_name,
                    'batches'  => [],
                    'in'       => 0,
                    'out'      => 0,
                    'balance'  => 0,
                    'sort'     => $line->id,
                ];
            }

            $batch = $this->batchName($line);
            $qty   = round((float) $line->qty, 3);

            $grouped[$key]['batches'][$batch] =
                (isset($grouped[$key]['batches'][$batch]) ? $grouped[$key]['batches'][$batch] : 0) + $qty;

            if ($line->entry_type === ProductStockLedger::ENTRY_CREDIT) {
                $grouped[$key]['in'] += $qty;
            } else {
                $grouped[$key]['out'] += $qty;
            }
        }

        $events = array_values($grouped);

        // By the day it happened, and within a day by the order it was
        // written down — two movements on one date still read in sequence.
        usort($events, function ($a, $b) {
            $byDate = $a['date']->timestamp <=> $b['date']->timestamp;

            return $byDate !== 0 ? $byDate : ($a['sort'] <=> $b['sort']);
        });

        foreach ($events as $i => $event) {
            $events[$i]['in']  = round($event['in'], 3);
            $events[$i]['out'] = round($event['out'], 3);
        }

        return $events;
    }

    /**
     * What the row calls itself.
     *
     * The source alone is not always enough: a credit against the dispatch
     * source is a dispatch put back, and a credit against adjustment is a
     * write-off taken back. Saying "Sale" on a row that added stock would
     * read as a mistake in the sheet.
     */
    private function label($line)
    {
        $isCredit = $line->entry_type === ProductStockLedger::ENTRY_CREDIT;
        $base     = isset(self::SOURCES[$line->source]) ? self::SOURCES[$line->source] : null;

        if (!$base) {
            // A source added later and not taught to this report yet. Better
            // a plain reading of its name than a row with no label at all.
            $base = $line->source_label ?: ucwords(str_replace('_', ' ', (string) $line->source));
        }

        switch ($line->source) {
            case ProductStockService::SOURCE_INCOMING_MATERIAL:
                return $isCredit ? 'Incoming' : 'Incoming Entry Deleted';

            case ProductStockService::SOURCE_DISPATCH_ORDER:
                return $isCredit ? 'Sale Undone' : 'Sale';

            case ProductStockService::SOURCE_SAMPLE_DISPATCH:
                return $isCredit ? 'Sample Dispatch Undone' : 'Sample Dispatch';

            case ProductStockService::SOURCE_ADJUSTMENT:
                return $isCredit ? 'Write Off Reversed' : 'Stock Write Off';
        }

        return $base;
    }

    /**
     * The one thing beside the row that the row does not already say.
     *
     * The ledger writes itself a full sentence — "Credited 1000 Kg to
     * Incoming Stock · via Add Incoming Material · Batch 105986 · by
     * Hemant Bedre" — which is right for a ledger and wrong here: the
     * quantity is in its column, the batch is in the breakdown underneath,
     * and the name is on its own line. Repeating all three buries the part
     * that matters.
     *
     * So only a write-off carries a note, and it is the reason: the thing
     * the desk wrote in brackets by hand. Everything else identifies
     * itself by its reference instead.
     */
    private function note($line)
    {
        if ($line->source !== ProductStockService::SOURCE_ADJUSTMENT) {
            return null;
        }

        foreach ([$line->notes, $line->remarks] as $text) {
            if (!empty(trim((string) $text))) {
                return trim($text);
            }
        }

        return null;
    }

    /**
     * Batch number → the ref the history popup is addressed by.
     *
     * The ledger records a batch by its number alone, which is all the
     * report itself needs. Opening that batch's own history needs the row
     * it came from, so the numbers are resolved back to inventory ids once
     * per report rather than per line.
     *
     * Only this product's batches are looked at, so a number another
     * product happens to share cannot be picked up by mistake. Where a
     * product carries the same number twice, the newest row wins — it is
     * the one the desk means by that number today.
     *
     * @param  int $productId
     * @return array batch number => "inventory:<id>"
     */
    private function batchRefs($productId)
    {
        $rows = \App\ProductInventory::where('product_id', $productId)
            ->whereNotNull('supplier_batch_no')
            ->where('supplier_batch_no', '!=', '')
            ->orderBy('id')
            ->pluck('id', 'supplier_batch_no');

        $refs = [];

        foreach ($rows as $batchNo => $id) {
            $refs[(string) $batchNo] = 'inventory:' . $id;
        }

        return $refs;
    }

    /** Lines written before batches were named still need a column to sit in. */
    private function batchName($line)
    {
        $batch = trim((string) $line->batch_no);

        return $batch !== '' ? $batch : 'No batch';
    }
}
