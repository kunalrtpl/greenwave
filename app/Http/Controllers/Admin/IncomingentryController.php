<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\User;
use App\Notification;
use App\RawMaterialInventory;
use App\RawMaterialInventoryHistory;
use App\Services\RawMaterialStockService;
use App\PackingSizeInventory;
use App\ProductInventory;
use App\PackingLabelInventory;
use App\ProductInventoryHistory;
use App\BatchSheet;
use Illuminate\Support\Facades\View;
use Validator;
use Auth;
use DB;
use Session;
use Redirect;
use PDF;
class IncomingentryController extends Controller
{
    //
    /**
     | Raw Material (Incoming Entries).
     |
     | The register of raw material batches in stores. Rebuilt as a plain
     | paginated Laravel list, like its finished-product neighbour: the old
     | screen built every row as a string of HTML inside a DataTables ajax
     | handler, which is why nothing on it could be styled or tested.
     |
     | Lives at /admin/incoming-entries/raw-material. /admin/entry/rm still
     | redirects here.
     */
    public function rawMaterialsEntry(Request $Request){
        Session::put('active','rm-inventory-entry');

        $data = array(
            'name'     => $Request->input('name'),
            'batch_no' => $Request->input('batch_no'),
            'status'   => $Request->input('status'),
            'show'     => $Request->input('show'),
        );

        $batches = RawMaterialInventory::with('addedby')
            ->join('raw_materials','raw_materials.id','=','raw_material_inventories.raw_material_id')
            ->select(
                'raw_material_inventories.*',
                'raw_materials.name',
                'raw_materials.price as rm_price',
                'raw_materials.coding',
                'raw_materials.shelf_life'
            );

        if(Auth::user()->type != "admin"){
            $batches = $batches->where('raw_material_inventories.added_by', Auth::user()->id);
        }

        if(!empty($data['name'])){
            $batches = $batches->where(function($query) use ($data){
                $query->where('raw_materials.name','like','%'.$data['name'].'%')
                      ->orWhere('raw_materials.coding','like','%'.$data['name'].'%')
                      ->orWhere('raw_material_inventories.serial_no','like','%'.$data['name'].'%');
            });
        }

        if(!empty($data['batch_no'])){
            $batches = $batches->where(function($query) use ($data){
                $query->where('raw_material_inventories.supplier_batch_no','like','%'.$data['batch_no'].'%')
                      ->orWhere('raw_material_inventories.batch_no','like','%'.$data['batch_no'].'%');
            });
        }

        if(!empty($data['status'])){
            $batches = $batches->where('raw_material_inventories.status', $data['status']);
        }

        // Opens on the batches that still hold something, with the spent
        // ones one click away — their history is still worth reading.
        if($data['show'] !== 'all'){
            $batches = $batches->where('raw_material_inventories.remaining_stock','>',0);
        }

        /*
         | Ordered by the date the Received column shows — the day the
         | material arrived — newest first. incoming_date is routinely
         | backdated, so ordering by id made the dates on screen jump
         | about. The id breaks ties.
         */
        $batches = $batches
            ->orderBy('raw_material_inventories.incoming_date','DESC')
            ->orderBy('raw_material_inventories.id','DESC')
            ->paginate(25);

        $filtered = !empty($data['name']) || !empty($data['batch_no'])
                 || !empty($data['status']) || $data['show'] === 'all';

        $statuses = materialStatus();
        $title    = "Raw Material (Incoming Entries)";

        return View::make('admin.entries.rm')
            ->with(compact('title','batches','data','filtered','statuses'));
    }

    /**
     | Delete a raw material entry, and take its stock back out.
     |
     | The row used to be deleted on its own, leaving the stock it had
     | added sitting in raw_materials.current_stock with nothing behind
     | it. Both now move together, in one transaction, with the service
     | writing the line that explains the reversal — so the ledger shows
     | the entry and its deletion rather than silently losing both.
     */
    public function deleteRmEntry($id){
        $batch = RawMaterialInventory::find($id);

        if(!$batch){
            return redirect()->back()->with('flash_message_error','That entry no longer exists.');
        }

        // Only while nothing has been drawn from it. Once production or a
        // write-off has taken material out, deleting the receipt would
        // leave those withdrawals standing on stock that never arrived.
        if(round((float) $batch->remaining_stock, 3) !== round((float) $batch->stock, 3)){
            return redirect()->back()->with(
                'flash_message_error',
                'This batch has already been drawn from, so the entry cannot be deleted. '
                . 'Write the remaining stock off instead.'
            );
        }

        try {
            DB::transaction(function() use ($batch){
                RawMaterialStockService::debit($batch->raw_material_id, $batch->stock, [
                    'source'    => RawMaterialStockService::SOURCE_INCOMING,
                    'batch'     => $batch,
                    'reference' => $batch,
                    'reason'    => 'entry deleted',
                ]);

                RawMaterialInventoryHistory::where('raw_material_inventory_id', $batch->id)->delete();
                $batch->delete();
            });
        } catch (\Exception $e) {
            return redirect()->back()->with('flash_message_error', $e->getMessage());
        }

        return redirect()->back()->with('flash_message_success','Entry deleted, and its stock taken back out.');
    }
        
    public function srmProductsEntry(Request $Request){
        Session::put('active','inventory-srm-entry'); 
        if($Request->ajax()){
            $conditions = array();
            $data = $Request->input();
            $querys = ProductInventory::with('addedby')->join('products','products.id','=','product_inventories.product_id')->select('product_inventories.*','products.product_name','products.product_price','products.product_code')->where('type','SRM');
            if(Auth::user()->type=="employee"){
                $querys = $querys->wherein('product_inventories.added_by',Auth::user()->id);
            }
            if(!empty($data['serial_no'])){
                $querys = $querys->where('product_inventories.serial_no',$data['serial_no']);
            }
            if(!empty($data['name'])){
                $querys = $querys->where('products.product_name','like','%'.$data['name'].'%');
            }
            if(!empty($data['status'])){
                $querys = $querys->where('product_inventories.status','like','%'.$data['status'].'%');
            }
            $iDisplayLength = intval($_REQUEST['length']);
            $iDisplayStart = intval($_REQUEST['start']);
            $iDisplayLength = $iDisplayLength < 0 ? $iTotalRecords : $iDisplayLength; 
            $iTotalRecords = $querys->where($conditions)->count();
            $querys =  $querys->where($conditions)
                        ->skip($iDisplayStart)->take($iDisplayLength)
                        ->OrderBy('product_inventories.id','DESC')
                        ->get();
            $sEcho = intval($_REQUEST['draw']);
            $records = array();
            $records["data"] = array(); 
            $end = $iDisplayStart + $iDisplayLength;
            $end = $end > $iTotalRecords ? $iTotalRecords : $end;
            $i=$iDisplayStart;
            $querys=json_decode( json_encode($querys), true);
            foreach($querys as $ospProduct){ 
                $deletBtn = '';
                if($ospProduct['status'] == "Incoming Material"){
                    $deletBtn = '<br><a title="Delete" class="btn btn-sm red margin-top-10" href="'.url('/admin/delete-osp-entry/'.$ospProduct['id']).'"> <i class="fa fa-times"></i>
                        </a>';
                }
                $actionValues = $ospProduct['status'].$deletBtn;
                $num = ++$i;
                $records["data"][] = array(  
                    date('d F Y',strtotime($ospProduct['created_at'])), 
                    $ospProduct['serial_no'],    
                    $ospProduct['product_name'],      
                    $ospProduct['stock'],
                    $ospProduct['supplier_batch_no'],
                    $ospProduct['remarks'],
                    $ospProduct['addedby']['name'],
                    $actionValues
                );
            }
            $records["draw"] = $sEcho;
            $records["recordsTotal"] = $iTotalRecords;
            $records["recordsFiltered"] = $iTotalRecords;
            return response()->json($records);
        }
        $title = "Sale Return Material Entries";
        return View::make('admin.entries.srm')->with(compact('title'));
    }

    public function rfdmProductsEntry(Request $Request){
        Session::put('active','inventory-rfdm-entry'); 
        if($Request->ajax()){
            $conditions = array();
            $data = $Request->input();
            $querys = ProductInventory::with('addedby')->join('products','products.id','=','product_inventories.product_id')->select('product_inventories.*','products.product_name','products.product_price','products.product_code')->where('type','RFDM');
            if(Auth::user()->type=="employee"){
                $querys = $querys->wherein('product_inventories.added_by',Auth::user()->id);
            }
            if(!empty($data['serial_no'])){
                $querys = $querys->where('product_inventories.serial_no',$data['serial_no']);
            }
            if(!empty($data['name'])){
                $querys = $querys->where('products.product_name','like','%'.$data['name'].'%');
            }
            if(!empty($data['status'])){
                $querys = $querys->where('product_inventories.status','like','%'.$data['status'].'%');
            }
            if(!empty($data['batch_no'])){
                $querys = $querys->where('product_inventories.supplier_batch_no','like','%'.$data['batch_no'].'%');
            }
            // Which list a batch is on. Useful the other way round too: the
            // quickest way to find why a batch is missing from a dropdown is
            // to list the ones held back from it.
            if(!empty($data['allowed_for'])){
                $map = array(
                    'sample'      => array('used_in_sample', 1),
                    'no_sample'   => array('used_in_sample', 0),
                    'dispatch'    => array('used_in_dispatch_order', 1),
                    'no_dispatch' => array('used_in_dispatch_order', 0),
                );

                if(isset($map[$data['allowed_for']])){
                    $querys = $querys->where('product_inventories.'.$map[$data['allowed_for']][0], $map[$data['allowed_for']][1]);
                }
            }
            $iDisplayLength = intval($_REQUEST['length']);
            $iDisplayStart = intval($_REQUEST['start']);
            $iDisplayLength = $iDisplayLength < 0 ? $iTotalRecords : $iDisplayLength; 
            $iTotalRecords = $querys->where($conditions)->count();
            $querys =  $querys->where($conditions)
                        ->skip($iDisplayStart)->take($iDisplayLength)
                        ->OrderBy('product_inventories.id','DESC')
                        ->get();
            $sEcho = intval($_REQUEST['draw']);
            $records = array();
            $records["data"] = array(); 
            $end = $iDisplayStart + $iDisplayLength;
            $end = $end > $iTotalRecords ? $iTotalRecords : $end;
            $i=$iDisplayStart;
            $querys=json_decode( json_encode($querys), true);
            foreach($querys as $ospProduct){
                $deletBtn = '';
                if($ospProduct['status'] == "Incoming Material"){
                    $deletBtn = '<br><a title="Delete" class="btn btn-sm red margin-top-10" href="'.url('/admin/delete-osp-entry/'.$ospProduct['id']).'"> <i class="fa fa-times"></i>
                        </a>';
                }
                $num = ++$i;

                $received = (float) $ospProduct['stock'];
                $left     = (float) $ospProduct['remaining_stock'];
                $pct      = $received > 0 ? max(0, min(100, round(($left / $received) * 100))) : 0;

                $qtyCell = '<div class="rf-qty'.($left <= 0 ? ' spent' : '').'">'.ProductInventory::qty($left).' <span class="rf-unit">Kg</span></div>'
                    . '<div class="rf-bar"><i style="width:'.$pct.'%"></i></div>'
                    . '<div class="rf-sub">of '.ProductInventory::qty($received).' Kg received</div>';

                /*
                 | Allowed For, changeable from the list.
                 |
                 | Each pill posts to /admin/inventory/batch-usage and flips
                 | one flag. Deliberately not behind a confirmation: the flag
                 | only decides whether the batch is offered on a dropdown
                 | from now on, and anything already dispatched out of it
                 | keeps resolving either way.
                 */
                $pill = function ($field, $label, $on) use ($ospProduct) {
                    return '<a href="javascript:;" class="rf-pill'.($on ? ' on' : '').'"'
                        . ' data-id="'.$ospProduct['id'].'"'
                        . ' data-field="'.$field.'"'
                        . ' data-next="'.($on ? 0 : 1).'"'
                        . ' title="'.($on ? 'Click to hold this batch back' : 'Click to allow this batch').'">'
                        . '<i class="fa '.($on ? 'fa-check' : 'fa-ban').'"></i> '.$label.'</a>';
                };

                $allowedCell = '<div class="rf-pills">'
                    . $pill('used_in_sample', 'Sample', !empty($ospProduct['used_in_sample']))
                    . $pill('used_in_dispatch_order', 'Dispatch Order', !empty($ospProduct['used_in_dispatch_order']))
                    . '</div>';

                $records["data"][] = array(
                    '<div class="rf-date">'.date('d M Y',strtotime($ospProduct['created_at'])).'</div>'
                        . '<div class="rf-sub">'.date('h:i A',strtotime($ospProduct['created_at'])).'</div>',
                    '<div class="rf-name">'.e($ospProduct['product_name']).'</div>'
                        . '<div class="rf-sub">'.e($ospProduct['product_code']).'</div>',
                    $qtyCell,
                    '<span class="rf-batch">'.e($ospProduct['supplier_batch_no']).'</span>',
                    $allowedCell,
                    trim((string) $ospProduct['remarks']) !== ''
                        ? '<div class="rf-remark">'.e($ospProduct['remarks']).'</div>'
                        : '<span class="rf-sub">&mdash;</span>',
                    '<div class="rf-sub strong">'.e(isset($ospProduct['addedby']['name']) ? $ospProduct['addedby']['name'] : 'System').'</div>'
                );
            }
            $records["draw"] = $sEcho;
            $records["recordsTotal"] = $iTotalRecords;
            $records["recordsFiltered"] = $iTotalRecords;
            return response()->json($records);
        }
        /*
         | The screen itself is a plain paginated Laravel table now, not a
         | DataTable: its filters are free to sit in a proper bar above the
         | list instead of being squeezed into a row of the thead, which is
         | the only place the DataTable plugin can bind them from.
         |
         | The $Request->ajax() branch above is left exactly as it was. It no
         | longer feeds this screen, but it is the shape every other entry
         | list in this controller still uses and is the thing to copy from
         | if one of them is converted next.
         */
        $data = array(
            'name'        => $Request->input('name'),
            'batch_no'    => $Request->input('batch_no'),
            'allowed_for' => $Request->input('allowed_for'),
        );

        // packingType comes along so the list can show what each batch
        // arrived in without a query per row.
        $batches = ProductInventory::with('addedby', 'packingType')
            ->join('products', 'products.id', '=', 'product_inventories.product_id')
            ->select('product_inventories.*', 'products.product_name', 'products.product_code')
            ->where('product_inventories.type', ProductInventory::TYPE_RFD);

        if (Auth::user()->type == "employee") {
            $batches = $batches->where('product_inventories.added_by', Auth::user()->id);
        }

        if (!empty($data['name'])) {
            $batches = $batches->where(function ($query) use ($data) {
                $query->where('products.product_name', 'like', '%' . $data['name'] . '%')
                      ->orWhere('products.product_code', 'like', '%' . $data['name'] . '%');
            });
        }

        if (!empty($data['batch_no'])) {
            $batches = $batches->where('product_inventories.supplier_batch_no', 'like', '%' . $data['batch_no'] . '%');
        }

        // Which list a batch is on. Useful the other way round too: the
        // quickest way to find why a batch is missing from a dropdown is to
        // list the ones held back from it.
        $usage = array(
            'sample'      => array('used_in_sample', 1),
            'no_sample'   => array('used_in_sample', 0),
            'dispatch'    => array('used_in_dispatch_order', 1),
            'no_dispatch' => array('used_in_dispatch_order', 0),
        );

        if (!empty($data['allowed_for']) && isset($usage[$data['allowed_for']])) {
            $batches = $batches->where(
                'product_inventories.' . $usage[$data['allowed_for']][0],
                $usage[$data['allowed_for']][1]
            );
        }

        /*
         | Ordered by the date the Received column shows — the day the
         | material arrived — newest first. incoming_date is routinely
         | backdated, so ordering by id made the dates on screen jump about.
         | The id breaks ties, so batches received the same day still read
         | newest-entered first.
         */
        $batches = $batches
            ->orderBy('product_inventories.incoming_date', 'DESC')
            ->orderBy('product_inventories.id', 'DESC')
            ->paginate(25);

        // Why each batch on this page may not be deleted, keyed by id, asked
        // for the whole page at once rather than per row.
        $blocked = app(\App\Services\BatchEntryService::class)->blockedReasons($batches);

        $title = "Finished Products (Incoming Entries)";

        return View::make('admin.entries.rfdm')->with(compact('title', 'batches', 'data', 'blocked'));
    }

    /**
     * Flip one "Allowed For" flag on an RFD batch, from the entry list.
     *
     * Only the two usage flags can be set, and only on RFD rows, so this
     * cannot be used to edit anything else about a batch.
     *
     * Turning a flag off hides the batch from that screen's dropdown from now
     * on. It never breaks what has already gone out: a reference to it still
     * resolves, because ProductBatchSource::find() and lock() do not filter.
     */
    public function updateBatchUsage(Request $request){
        $field = $request->input('field');

        if(!in_array($field, array('used_in_sample', 'used_in_dispatch_order'), true)){
            return response()->json(['status'=>false,'message'=>'That is not a flag this screen can change.'],422);
        }

        $batch = ProductInventory::where('id',$request->input('id'))
            ->where('type', ProductInventory::TYPE_RFD)
            ->first();

        if(!$batch){
            return response()->json(['status'=>false,'message'=>'That batch no longer exists.'],404);
        }

        $value = $request->input('value') ? 1 : 0;

        $batch->{$field} = $value;
        $batch->save();

        \Log::info('[batch-usage] '.$field.' set to '.$value.' on batch '.$batch->supplier_batch_no, [
            'product_inventory_id' => $batch->id,
            'product_id'           => $batch->product_id,
            'by'                   => Auth::check() ? Auth::user()->id : null,
        ]);

        return response()->json([
            'status'  => true,
            'value'   => $value,
            'message' => 'Batch '.$batch->supplier_batch_no.' is '.($value ? 'now offered for' : 'held back from')
                         .' '.($field === 'used_in_sample' ? 'samples' : 'dispatch orders').'.',
        ]);
    }

    /**
     * Delete a batch that was received by mistake.
     *
     * Receiving a batch credits stock and writes a ledger line, so deleting
     * one has to take all of that back — and only while nothing has used the
     * batch. App\Services\BatchEntryService owns both the test and the
     * reversal, and re-checks under a lock, so a stale page cannot delete a
     * batch that was dispatched from a minute ago.
     *
     * The row used to be removed with a bare delete(), which left the stock
     * it had credited behind and orphaned anything pointing at it.
     */
    /**
     * Attach or replace a batch's COA / internal QC report.
     *
     * Paperwork routinely turns up after the material does, so the entry is
     * never held back for it — it is added here instead, and replacing one
     * is the same operation as adding the first.
     *
     * The file the batch had is deleted once the new one is in place, so the
     * folder does not fill up with copies nothing points at.
     */
    public function updateBatchDocument(Request $request){
        $field = $request->input('field');

        if(!in_array($field, array('coa', 'qc_report'), true)){
            return Redirect::back()->with('flash_message_error','That is not a document this screen can change.');
        }

        $batch = ProductInventory::where('id',$request->input('id'))
            ->where('type', ProductInventory::TYPE_RFD)
            ->first();

        if(!$batch){
            return Redirect::back()->with('flash_message_error','That batch no longer exists.');
        }

        $validator = Validator::make($request->all(), [
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], [
            'file.required' => 'Choose a file to attach.',
            'file.mimes'    => 'It has to be a PDF, JPG or PNG.',
            'file.max'      => 'It is over the 10 MB limit.',
        ]);

        if($validator->fails()){
            return Redirect::back()->with('flash_message_error', $validator->errors()->first());
        }

        $file     = $request->file('file');
        $previous = $batch->{$field};
        $name     = $field.'-'.uniqid().date('h-i-s').'.'.$file->getClientOriginalExtension();

        // public_path, not a relative 'InventoryMedias/': a relative target
        // resolves against the working directory, which is public/ under a
        // web server but the project root under artisan and in tests — the
        // file then lands outside the docroot and its link 404s.
        $file->move(public_path('InventoryMedias'), $name);

        $batch->{$field} = $name;
        $batch->save();

        if($previous && $previous !== $name && file_exists(public_path('InventoryMedias/'.$previous))){
            @unlink(public_path('InventoryMedias/'.$previous));
        }

        \Log::info('[batch-doc] '.$field.($previous ? ' replaced' : ' attached').' on batch '.$batch->supplier_batch_no, [
            'product_inventory_id' => $batch->id,
            'file'                 => $name,
            'replaced'             => $previous,
            'by'                   => Auth::check() ? Auth::user()->id : null,
        ]);

        return Redirect::back()->with('flash_message_success',
            ($field === 'coa' ? 'COA' : 'QC report').' '.($previous ? 'replaced' : 'attached')
            .' for batch '.$batch->supplier_batch_no.'.');
    }

    public function deleteOspEntry($id){
        $batch = ProductInventory::where('id',$id)->first();

        if(!$batch){
            return Redirect::back()->with('flash_message_error','That batch has already been deleted.');
        }

        $batchNo = $batch->supplier_batch_no;
        $reason  = app(\App\Services\BatchEntryService::class)->delete($batch);

        if($reason !== null){
            return Redirect::back()->with('flash_message_error',$reason);
        }

        return Redirect::back()->with('flash_message_success',
            'Batch '.$batchNo.' has been deleted and its stock taken back out.');
    }

    public function labelsEntry(Request $Request){
        Session::put('active','labels-entry'); 
        if($Request->ajax()){
            $conditions = array();
            $data = $Request->input();
            $querys = PackingLabelInventory::with('addedby')->join('labels','labels.id','=','packing_label_inventories.label_id')->select('packing_label_inventories.*','labels.label_type');
            /*if(!empty($data['name'])){
                $querys = $querys->where('raw_materials.name','like','%'.$data['name'].'%');
            }
            if(!empty($data['status'])){
                $querys = $querys->where('raw_material_inventories.status','like','%'.$data['status'].'%');
            }*/
            $iDisplayLength = intval($_REQUEST['length']);
            $iDisplayStart = intval($_REQUEST['start']);
            $iDisplayLength = $iDisplayLength < 0 ? $iTotalRecords : $iDisplayLength; 
            $iTotalRecords = $querys->where($conditions)->count();
            $querys =  $querys->where($conditions)
                        ->skip($iDisplayStart)->take($iDisplayLength)
                        ->OrderBy('packing_label_inventories.id','DESC')
                        ->get();
            $sEcho = intval($_REQUEST['draw']);
            $records = array();
            $records["data"] = array(); 
            $end = $iDisplayStart + $iDisplayLength;
            $end = $end > $iTotalRecords ? $iTotalRecords : $end;
            $i=$iDisplayStart;
            $querys=json_decode( json_encode($querys), true);
            foreach($querys as $packingsizeInv){ 
                $actionValues ='';
                $num = ++$i;
                $records["data"][] = array(  
                    $num,    
                    $packingsizeInv['label_type'],
                    $packingsizeInv['stock'],
                    $packingsizeInv['remarks'],
                    $packingsizeInv['addedby']['name'],
                    $actionValues
                );
            }
            $records["draw"] = $sEcho;
            $records["recordsTotal"] = $iTotalRecords;
            $records["recordsFiltered"] = $iTotalRecords;
            return response()->json($records);
        }
        $title = "Incoming Packing Materials";
        return View::make('admin.entries.packing_labels')->with(compact('title'));
    }

    public function ihpProductsEntry(Request $Request){
        Session::put('active','ihp-entry'); 
        if($Request->ajax()){
            $conditions = array();
            $data = $Request->input();
            $querys = BatchSheet::with('addedby')->join('products','products.id','=','batch_sheets.product_id')->select('batch_sheets.*','products.product_name');
            if(Auth::user()->type=="employee"){
                $querys = $querys->where('batch_sheets.created_by',Auth::user()->id);
            }
            if(!empty($data['product_name'])){
                $querys = $querys->where('products.product_name','like','%'.$data['product_name'].'%');
            }
            if(!empty($data['status'])){
                $querys = $querys->where('batch_sheets.status',$data['status']);
            }
            $iDisplayLength = intval($_REQUEST['length']);
            $iDisplayStart = intval($_REQUEST['start']);
            $iDisplayLength = $iDisplayLength < 0 ? $iTotalRecords : $iDisplayLength; 
            $iTotalRecords = $querys->where($conditions)->count();
            $querys =  $querys->where($conditions)
                        ->skip($iDisplayStart)->take($iDisplayLength)
                        ->OrderBy('batch_sheets.id','DESC')
                        ->get();
            $sEcho = intval($_REQUEST['draw']);
            $records = array();
            $records["data"] = array(); 
            $end = $iDisplayStart + $iDisplayLength;
            $end = $end > $iTotalRecords ? $iTotalRecords : $end;
            $i=$iDisplayStart;
            $querys=json_decode( json_encode($querys), true);
            foreach($querys as $batchSheet){
            	$actionValues = "";
                $num = ++$i;
                $records["data"][] = array(  
                    date('d F Y h:i:a',strtotime($batchSheet['created_at'])), 
                    $batchSheet['batch_no_str'],  
                    $batchSheet['product_name'],    
                    $batchSheet['no_of_packing_required'],
                    $batchSheet['batch_size'],
                    $batchSheet['remarks'],
                    $batchSheet['status'],
                    $batchSheet['addedby']['name'],
                    $actionValues
                );
            }
            $records["draw"] = $sEcho;
            $records["recordsTotal"] = $iTotalRecords;
            $records["recordsFiltered"] = $iTotalRecords;
            return response()->json($records);
        }
        $title = "Batch Sheets";
        return View::make('admin.entries.ihp')->with(compact('title'));
    }
}
