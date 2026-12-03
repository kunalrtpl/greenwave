<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\ProductInventory;
use App\Services\BatchAdjustmentService;
use App\Services\ProductBatchService;
use Illuminate\Http\Request;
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

        $batches = $batches->orderBy('product_inventories.id', 'DESC')->paginate(25);

        $title   = "Stock Adjustment";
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
            'url'     => url('/admin/stock-adjustment'),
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
