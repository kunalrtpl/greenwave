<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\ProductInventory;
use App\Services\BatchAdjustmentService;
use App\Services\PackingAdjustmentService;
use App\Services\ProductBatchService;
use App\Services\RawMaterialAdjustmentService;
use App\Services\RawMaterialStockService;
use App\PackingType;
use App\RawMaterial;
use App\RawMaterialInventory;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Mpdf\Mpdf;
use Illuminate\Validation\ValidationException;
use Redirect;
use Session;

/**
 * Stock Adjustment — stores writing a batch down.
 *
 * The batches here are the ones Add Incoming Material created, and the only
 * thing this screen does to them is take stock out: a drum that leaked, a lot
 * that expired, a count that was wrong. Putting stock in is Add Incoming
 * Material's job, so there is no way to do it from here.
 *
 * Every movement a batch has ever had — received, sampled out, blocked for a
 * D.O., written down — is readable per batch, which is the thing stores
 * actually need when a figure looks wrong.
 *
 * Batches are posted and looked up by reference, not by a product_inventories
 * id, and the work is done through App\Services\ProductBatchService. RFD
 * material is the only source today; production job cards will make batches
 * too, and when they do only the listing below needs to learn about them.
 */
class StockAdjustmentController extends Controller
{
    public function index(Request $request)
    {
        Session::put('active', 'stockAdjustment');

        // ?tab=packing still works, for any link already saved or bookmarked
        // before the packing tab got a route of its own.
        if ($request->input('tab') === 'packing') {
            return $this->packing($request);
        }

        $data = [
            'name'     => $request->input('name'),
            'batch_no' => $request->input('batch_no'),
            'show'     => $request->input('show'),
        ];

        /*
         | The one place in this screen that still names a table. RFD material
         | is the only book batches come out of today; when production job
         | cards start making them, this becomes a union of the two and
         | everything below — write-off, history, the ledger — already works,
         | because those go through the batch reference.
         */
        $batches = ProductInventory::with('addedby')
            ->join('products', 'products.id', '=', 'product_inventories.product_id')
            ->select('product_inventories.*', 'products.product_name', 'products.product_code')
            ->where('product_inventories.type', ProductInventory::TYPE_RFD);

        if (!empty($data['name'])) {
            $batches = $batches->where(function ($query) use ($data) {
                $query->where('products.product_name', 'like', '%' . $data['name'] . '%')
                      ->orWhere('products.product_code', 'like', '%' . $data['name'] . '%');
            });
        }

        if (!empty($data['batch_no'])) {
            $batches = $batches->where('product_inventories.supplier_batch_no', 'like', '%' . $data['batch_no'] . '%');
        }

        // An empty batch cannot be written down any further, so the screen
        // opens on the ones that can be — with the rest one click away,
        // because their history is still worth reading.
        if ($data['show'] !== 'all') {
            $batches = $batches->where('product_inventories.remaining_stock', '>', 0);
        }

        /*
         | Ordered by the date the Received column shows, not by the order
         | the entries were typed in. incoming_date is routinely backdated —
         | a batch received on the 25th is often entered on the 2nd — so
         | sorting by id made the dates on screen jump about. The id breaks
         | ties, so several batches received the same day still read
         | newest-entered first.
         */
        $batches = $batches
            ->orderBy('product_inventories.incoming_date', 'DESC')
            ->orderBy('product_inventories.id', 'DESC')
            ->paginate(25);

        $title   = "Finished Products (Stock Adjustment)";
        $reasons = BatchAdjustmentService::reasons();

        return view('admin.inventories.stock-adjustment')
            ->with(compact('title', 'batches', 'data', 'reasons'));
    }

    /** Take a qty off one batch. */
    public function store(Request $request)
    {
        $ref = (string) $request->input('batch_ref');

        try {
            app(BatchAdjustmentService::class)->reduce($ref, $request->all());
        } catch (ValidationException $e) {
            return Redirect::back()->with('flash_message_error', $this->firstError($e));
        }

        $batch = $this->batch($ref);

        return Redirect::back()->with(
            'flash_message_success',
            ProductInventory::qty($request->input('qty')) . ' Kg written off batch '
                . ($batch ? $batch->batchNo : '') . '.'
                . ($batch ? ' ' . ProductInventory::qty($batch->remainingQty) . ' Kg left.' : '')
        );
    }

    /**
     * One batch's whole story, for the panel on the listing.
     *
     * Returned as JSON so the row opens it in place instead of sending the
     * desk to another screen and back.
     */
    public function history(Request $request)
    {
        $batch = $this->batch((string) $request->input('batch_ref'));

        if (!$batch) {
            return response()->json(['status' => false, 'message' => 'That batch no longer exists.'], 404);
        }

        $rows = app(BatchAdjustmentService::class)->history($batch);

        return response()->json([
            'status'    => true,
            'batch_no'  => $batch->batchNo,
            'product'   => optional(\App\Product::find($batch->productId))->product_name,
            // The opening line is what the batch came into existence with,
            // whichever book it came from.
            'received'  => $rows ? $rows[0]['in'] : 0,
            'remaining' => $batch->remainingQty,
            'source'    => $batch->source->label(),
            'rows'      => $rows,
        ]);
    }

    /**
     * Take a write-off back.
     *
     * The qty goes into the batch it came off and the ledger keeps both
     * lines — the mistake and the correction — because a stock book that can
     * be edited after the fact records nothing.
     */
    public function undo(Request $request)
    {
        try {
            $result = app(BatchAdjustmentService::class)->undo($request->input('ledger_id'));
        } catch (ValidationException $e) {
            return response()->json(['status' => false, 'message' => $this->firstError($e)], 422);
        }

        $message = ProductInventory::qty($result['qty']) . ' Kg has gone back into batch '
            . $result['batch_no'] . '.';

        // The screen reloads after this, so the result is flashed for the
        // page that is about to be drawn.
        Session::flash('flash_message_success', $message);

        return response()->json([
            'status'  => true,
            'message' => $message,
            'url'     => url('/admin/stock-adjustment/finished-products'),
        ]);
    }

    /* ═══════════════════ Packing material ═══════════════════ */

    /**
     * The packing tab: every packing type and what stores hold of it.
     *
     * Packing has no batches — a bag is a bag — so this lists the types
     * themselves rather than consignments, and the history is the ledger of
     * everything that has moved for that type.
     *
     * It has a route and a menu entry of its own rather than living behind
     * a query string, because the sidebar matches the current route's uri
     * and the role screen grants access per route: on ?tab=packing both
     * menu entries would light up and neither could be granted separately.
     */
    public function packing(Request $request)
    {
        Session::put('active', 'packingStockAdjustment');

        return $this->packingIndex($request);
    }

    private function packingIndex(Request $request)
    {
        $data = [
            'name' => $request->input('name'),
            'show' => $request->input('show'),
            'tab'  => 'packing',
        ];

        $packings = PackingType::where('status', 1);

        if (!empty($data['name'])) {
            $packings = $packings->where('name', 'like', '%' . $data['name'] . '%');
        }

        if ($data['show'] !== 'all') {
            $packings = $packings->where('stock', '>', 0);
        }

        $packings = $packings->orderBy('name')->paginate(25);

        $title   = "Packing Material (Stock Adjustment)";
        $reasons = BatchAdjustmentService::reasons();

        return view('admin.inventories.stock-adjustment-packing')
            ->with(compact('title', 'packings', 'data', 'reasons'));
    }

    /** Take a qty of packing out of stores. */
    public function storePacking(Request $request)
    {
        try {
            app(PackingAdjustmentService::class)->reduce($request->input('packing_type_id'), $request->all());
        } catch (ValidationException $e) {
            return Redirect::back()->with('flash_message_error', $this->firstError($e));
        }

        $packing = PackingType::find($request->input('packing_type_id'));

        return Redirect::back()->with(
            'flash_message_success',
            (int) $request->input('qty') . ' × ' . ($packing ? $packing->name : 'packing')
                . ' written off. ' . ($packing ? (int) $packing->stock . ' left.' : '')
        );
    }

    /** Everything that has moved for one packing type. */
    public function packingHistory(Request $request)
    {
        $packing = PackingType::find($request->input('packing_type_id'));

        if (!$packing) {
            return response()->json(['status' => false, 'message' => 'That packing type no longer exists.'], 404);
        }

        return response()->json([
            'status'    => true,
            'name'      => $packing->name,
            'remaining' => (int) $packing->stock,
            'rows'      => app(PackingAdjustmentService::class)->history($packing),
        ]);
    }

    /* ═══════════════════ The ledger as a PDF ═══════════════════ */

    /**
     * A batch's ledger, printed.
     *
     * The same sheet the History popup draws. Stores asked for it on paper
     * because a write-off is the kind of entry somebody comes back and
     * questions months later, and "here is the batch from the day it
     * arrived" settles it in one page.
     */
    public function historyPdf(Request $request)
    {
        $batch = $this->batch((string) $request->input('batch_ref'));

        if (!$batch) {
            return Redirect::to('admin/stock-adjustment/finished-products')
                ->with('flash_message_error', 'That batch no longer exists.');
        }

        $rows = app(BatchAdjustmentService::class)->history($batch);

        return $this->ledgerPdf([
            'kind'      => 'Batch Ledger',
            'title'     => optional(\App\Product::find($batch->productId))->product_name ?: 'Product',
            'subtitle'  => 'Batch ' . $batch->batchNo . ' · ' . $batch->source->label(),
            'unit'      => 'Kg',
            'decimals'  => 3,
            'remaining' => (float) $batch->remainingQty,
            'rows'      => $rows,
            'file'      => 'batch-ledger-' . str_slug($batch->batchNo),
        ]);
    }

    /** The same, for a packing type. */
    public function packingHistoryPdf(Request $request)
    {
        $packing = PackingType::find($request->input('packing_type_id'));

        if (!$packing) {
            return Redirect::to('admin/stock-adjustment/packing-material')
                ->with('flash_message_error', 'That packing type no longer exists.');
        }

        return $this->ledgerPdf([
            'kind'      => 'Packing Ledger',
            'title'     => $packing->name,
            'subtitle'  => 'Packing material · no batches',
            'unit'      => 'packs',
            'decimals'  => 0,
            'remaining' => (float) $packing->stock,
            'rows'      => app(PackingAdjustmentService::class)->history($packing),
            'file'      => 'packing-ledger-' . str_slug($packing->name),
        ]);
    }

    /**
     * Render one of those two into a PDF.
     *
     * Both sheets are the same shape — an opening line, movements, a
     * closing balance and a tally — so they share a view and differ only
     * in what a quantity is called and how many decimals it carries.
     */
    private function ledgerPdf(array $sheet)
    {
        $this->needMemory(256);

        $totalIn  = 0;
        $totalOut = 0;

        foreach ($sheet['rows'] as $row) {
            $totalIn  += (float) $row['in'];
            $totalOut += (float) $row['out'];
        }

        $sheet['total_in']  = round($totalIn, 3);
        $sheet['total_out'] = round($totalOut, 3);

        // In less Out has to land on what the batch holds today. When it
        // does not, something moved stock without writing a line, and the
        // sheet says so rather than printing a total it cannot stand behind.
        $sheet['tallies'] = abs(($sheet['total_in'] - $sheet['total_out']) - $sheet['remaining']) < 0.001;
        $sheet['drift']   = round(($sheet['total_in'] - $sheet['total_out']) - $sheet['remaining'], 3);

        $sheet['generated_at'] = Carbon::now();
        $sheet['generated_by'] = auth()->check() ? auth()->user()->name : 'System';

        $html = view('reports.stock_ledger_pdf', compact('sheet'))->render();

        $mpdf = new Mpdf([
            'mode'              => 'utf-8',
            'format'            => 'A4',
            'orientation'       => 'P',
            'margin_top'        => 12,
            'margin_bottom'     => 14,
            'margin_left'       => 10,
            'margin_right'      => 10,
            'default_font'      => 'dejavusans',
            'default_font_size' => 9,
            'tempDir'           => storage_path('app/mpdf-temp'),
        ]);

        $mpdf->SetTitle($sheet['kind']);
        $mpdf->SetAuthor('Greenwave');

        $mpdf->SetHTMLFooter(
            '<table width="100%" style="border-top:0.6px solid #d9e2dd; font-size:6.5px; color:#9aa8a1;">
                <tr>
                    <td style="font-weight:bold; color:#53655c;">Greenwave &bull; ' . e($sheet['kind']) . '</td>
                    <td align="center">Confidential &mdash; Internal Use Only</td>
                    <td align="right">Page {PAGENO} of {nbpg}</td>
                </tr>
            </table>'
        );

        $mpdf->WriteHTML($html);

        $name = $sheet['file'] . '-' . Carbon::now()->format('Ymd') . '.pdf';

        return response($mpdf->Output($name, 'S'), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

    /** Take a packing write-off back. */
    public function undoPacking(Request $request)
    {
        try {
            $result = app(PackingAdjustmentService::class)->undo($request->input('ledger_id'));
        } catch (ValidationException $e) {
            return response()->json(['status' => false, 'message' => $this->firstError($e)], 422);
        }

        $message = $result['qty'] . ' × ' . $result['name'] . ' has gone back into stores.';

        Session::flash('flash_message_success', $message);

        return response()->json([
            'status'  => true,
            'message' => $message,
            'url'     => url('/admin/stock-adjustment?tab=packing'),
        ]);
    }

    /* ═══════════════════ Raw material ═══════════════════ */

    /**
     * The raw-material tab.
     *
     * Reads like the finished-product one rather than the packing one,
     * because raw material is held in batches: a consignment arrives with
     * its own supplier batch number, and a write-off comes off that drum,
     * not off a pool.
     */
    public function rawMaterial(Request $request)
    {
        Session::put('active', 'rawMaterialStockAdjustment');

        $data = [
            'name'     => $request->input('name'),
            'batch_no' => $request->input('batch_no'),
            'show'     => $request->input('show'),
            'tab'      => 'raw-material',
        ];

        $batches = RawMaterialInventory::with('addedby')
            ->join('raw_materials', 'raw_materials.id', '=', 'raw_material_inventories.raw_material_id')
            ->select('raw_material_inventories.*', 'raw_materials.name AS material_name', 'raw_materials.coding');

        if (!empty($data['name'])) {
            $batches = $batches->where(function ($query) use ($data) {
                $query->where('raw_materials.name', 'like', '%' . $data['name'] . '%')
                      ->orWhere('raw_materials.coding', 'like', '%' . $data['name'] . '%');
            });
        }

        if (!empty($data['batch_no'])) {
            $batches = $batches->where(function ($query) use ($data) {
                $query->where('raw_material_inventories.supplier_batch_no', 'like', '%' . $data['batch_no'] . '%')
                      ->orWhere('raw_material_inventories.batch_no', 'like', '%' . $data['batch_no'] . '%');
            });
        }

        // An empty batch cannot be written down any further, so the screen
        // opens on the ones that can be — with the rest one click away,
        // because their history is still worth reading.
        if ($data['show'] !== 'all') {
            $batches = $batches->where('raw_material_inventories.remaining_stock', '>', 0);
        }

        // By the date the Received column shows, not the order the entries
        // were typed: incoming_date is routinely backdated.
        $batches = $batches
            ->orderBy('raw_material_inventories.incoming_date', 'DESC')
            ->orderBy('raw_material_inventories.id', 'DESC')
            ->paginate(25);

        $title   = "Raw Material (Stock Adjustment)";
        $reasons = BatchAdjustmentService::reasons();

        return view('admin.inventories.stock-adjustment-raw-material')
            ->with(compact('title', 'batches', 'data', 'reasons'));
    }

    /** Take a qty off one raw material batch. */
    public function storeRawMaterial(Request $request)
    {
        try {
            app(RawMaterialAdjustmentService::class)
                ->reduce($request->input('batch_id'), $request->all());
        } catch (ValidationException $e) {
            return Redirect::back()->with('flash_message_error', $this->firstError($e));
        }

        $batch    = RawMaterialInventory::find($request->input('batch_id'));
        $material = $batch ? RawMaterial::find($batch->raw_material_id) : null;

        return Redirect::back()->with(
            'flash_message_success',
            RawMaterialStockService::qty($request->input('qty')) . ' Kg of '
                . ($material ? $material->name : 'raw material') . ' written off. '
                . ($batch ? RawMaterialStockService::qty($batch->remaining_stock) . ' Kg left in this batch.' : '')
        );
    }

    /** Everything that has moved for one raw material batch. */
    public function rawMaterialHistory(Request $request)
    {
        $batch = RawMaterialInventory::find($request->input('batch_id'));

        if (!$batch) {
            return response()->json(['status' => false, 'message' => 'That batch no longer exists.'], 404);
        }

        $material = RawMaterial::find($batch->raw_material_id);

        return response()->json([
            'status'    => true,
            'name'      => $material ? $material->name : 'Raw Material',
            'batch_no'  => $batch->supplier_batch_no ?: $batch->batch_no,
            'remaining' => RawMaterialStockService::qty($batch->remaining_stock),
            'rows'      => app(RawMaterialAdjustmentService::class)->history($batch),
        ]);
    }

    /** The same, printed. */
    public function rawMaterialHistoryPdf(Request $request)
    {
        $batch = RawMaterialInventory::find($request->input('batch_id'));

        if (!$batch) {
            return Redirect::to('admin/stock-adjustment/raw-material')
                ->with('flash_message_error', 'That batch no longer exists.');
        }

        $material = RawMaterial::find($batch->raw_material_id);
        $batchNo  = $batch->supplier_batch_no ?: $batch->batch_no;

        return $this->ledgerPdf([
            'kind'      => 'Raw Material Ledger',
            'title'     => $material ? $material->name : 'Raw Material',
            'subtitle'  => 'Batch ' . $batchNo . ' · Received into stores',
            'unit'      => 'Kg',
            'decimals'  => 3,
            'remaining' => (float) $batch->remaining_stock,
            'rows'      => app(RawMaterialAdjustmentService::class)->history($batch),
            'file'      => 'raw-material-ledger-' . str_slug($batchNo),
        ]);
    }

    /** Take a raw material write-off back. */
    public function undoRawMaterial(Request $request)
    {
        try {
            $result = app(RawMaterialAdjustmentService::class)->undo($request->input('ledger_id'));
        } catch (ValidationException $e) {
            return response()->json(['status' => false, 'message' => $this->firstError($e)], 422);
        }

        $message = RawMaterialStockService::qty($result['qty']) . ' Kg of ' . $result['name']
            . ($result['batch'] ? ' (Batch ' . $result['batch'] . ')' : '')
            . ' has gone back into stores.';

        Session::flash('flash_message_success', $message);

        return response()->json([
            'status'  => true,
            'message' => $message,
            'url'     => url('/admin/stock-adjustment/raw-material'),
        ]);
    }

    /** One batch by reference, from whichever source owns it. */
    private function batch($ref)
    {
        return $ref ? array_get(app(ProductBatchService::class)->find([$ref]), $ref) : null;
    }

    /** The first message out of a validation failure, for a flash. */
    private function firstError(ValidationException $e)
    {
        foreach ($e->errors() as $messages) {
            foreach ((array) $messages as $message) {
                return $message;
            }
        }

        return 'That could not be saved.';
    }
}
