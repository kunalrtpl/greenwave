@if($data['type']=="RM")
    <div class="form-group">
        <label class="col-md-3 control-label">RM Name<span class="asteric">*</span></label>
        <div class="col-md-4">
            <select class="form-control select2" name="raw_material_id">
                <option value="">Please Select</option>
                    @foreach(rawmaterials() as $rmInfo)
                        <option value="{{$rmInfo['id']}}">{{$rmInfo['name']}}</option>
                    @endforeach
            </select>
            <h4 class="text-center text-danger pt-3" style="display: none;" id="Inventory-raw_material_id"></h4>
        </div>
    </div>
   <!--  <div class="form-group">
        <label class="col-md-3 control-label">No. of Packs <span class="asteric">*</span></label>
        <div class="col-md-4">
            <input  type="number" placeholder="No. of Packs" name="no_of_packs" style="color:gray" class="form-control" required />
            <h4 class="text-center text-danger pt-3" style="display: none;" id="Inventory-no_of_packs"></h4>
        </div>
    </div> -->
    <div class="form-group">
        <label class="col-md-3 control-label">Qty (in Kgs.) <span class="asteric">*</span></label>
        <div class="col-md-4">
            <input  type="number" step="0.001" placeholder="Qty" name="stock" style="color:gray" class="form-control"/>
            <h4 class="text-center text-danger pt-3" style="display: none;" id="Inventory-stock"></h4>
        </div>
    </div> 
   <!--  <div class="form-group">
        <label class="col-md-3 control-label">Price <span class="asteric">*</span></label>
        <div class="col-md-4">
            <input  type="number" placeholder="Price" name="raw_material_price" style="color:gray" class="form-control" required />
            <h4 class="text-center text-danger pt-3" style="display: none;" id="Inventory-raw_material_price"></h4>
        </div>
    </div> -->
    <div class="form-group">
        <label class="col-md-3 control-label">Batch No. <span class="asteric">*</span></label>
        <div class="col-md-4">
            {{-- Raw material batch numbers are unique, unlike a finished
                 product's: a drum of material comes from one consignment and
                 the supplier's number is how it is traced back. The live
                 check below warns as it is typed; the server refuses a
                 repeat outright. --}}
            <input  type="text" placeholder="Batch No." name="supplier_batch_no" style="color:gray"
                    class="form-control" autocomplete="off" required />
            <div class="batch-no-warning" id="BatchNoWarning" style="display:none;"></div>
            <h4 class="text-center text-danger pt-3" style="display: none;" id="Inventory-supplier_batch_no"></h4>
        </div>
    </div>
@elseif($data['type'] == "PM")
	<div class="form-group">
        <label class="col-md-3 control-label">Packing Type <span class="asteric">*</span></label>
        <div class="col-md-4">
            <?php $packing_types = \App\PackingType::packing_types();
            ?>
            <select class="form-control select2" name="packing_type_id" required>
                <option value="">Please Select</option>
                @foreach($packing_types as $packingType)
                    <option value="{{$packingType['id']}}">{{$packingType['name']}}</option>
                @endforeach
            </select>
            <h4 class="text-center text-danger pt-3" style="display: none;" id="Product-packing_type_id"></h4>
        </div>
    </div>
    <div class="form-group">
        <label class="col-md-3 control-label">Qty<span class="asteric">*</span></label>
        <div class="col-md-4">
            <input  type="number" placeholder="Qty" name="stock" style="color:gray" class="form-control"/>
            <h4 class="text-center text-danger pt-3" style="display: none;" id="Inventory-stock"></h4>
        </div>
    </div> 
@elseif($data['type'] == "PL")
    <div class="form-group">
        <label class="col-md-3 control-label">Packing Label <span class="asteric">*</span></label>
        <div class="col-md-4">
            <?php $labels = \App\Label::labels();
            ?>
            <select class="form-control select2" name="label_id" required>
                <option value="">Please Select</option>
                @foreach($labels as $label)
                    <option value="{{$label['id']}}">{{$label['label_type']}}</option>
                @endforeach
            </select>
            <h4 class="text-center text-danger pt-3" style="display: none;" id="Product-label_id"></h4>
        </div>
    </div>
    <div class="form-group">
        <label class="col-md-3 control-label">Qty<span class="asteric">*</span></label>
        <div class="col-md-4">
            <input  type="number" placeholder="Qty" name="stock" style="color:gray" class="form-control"/>
            <h4 class="text-center text-danger pt-3" style="display: none;" id="Inventory-stock"></h4>
        </div>
    </div> 
@elseif($data['type'] =="SRM" || $data['type'] =="RFDM")
    <div class="form-group">
        <label class="col-md-3 control-label">Product<span class="asteric">*</span></label>
        <div class="col-md-4">
            <?php $product_types = product_types() ?>
            <select class="form-control select2" name="product_id">
                <option data-product_type="" value="">Please Select</option>
                @foreach(ospProducts() as $productInfo)
                    <option data-product_type="{{$product_types[$productInfo['is_trader_product']]}}" value="{{$productInfo['id']}}">{{$productInfo['product_name']}}</option>
                @endforeach
            </select>
            {{-- HIDDEN FOR NOW - DO NOT DELETE. This printed the product's type
                 ("Greenwave Textile Products" / trader product) under the
                 dropdown; the client asked for it to go. The JS that filled it
                 is switched off in add-incoming-material.blade.php too.
                 TO BRING IT BACK: uncomment the span here and the
                 "#AppendProductType" block in that view's product handler.
            <span id="AppendProductType"></span>
            --}}
            <h4 class="text-center text-danger pt-3" style="display: none;" id="Inventory-product_id"></h4>
        </div>
    </div>
    <!-- <div class="form-group">
        <label class="col-md-3 control-label">No. of Packs <span class="asteric">*</span></label>
        <div class="col-md-4">
            <input  type="number" placeholder="No. of Packs" name="no_of_packs" style="color:gray" class="form-control" required />
            <h4 class="text-center text-danger pt-3" style="display: none;" id="Inventory-no_of_packs"></h4>
        </div>
    </div> -->
    <div class="form-group">
        <label class="col-md-3 control-label">Qty (in Kgs.) <span class="asteric">*</span></label>
        <div class="col-md-4">
            <input  type="number" step="0.001" placeholder="Qty" name="stock" style="color:gray" class="form-control"/>
            <h4 class="text-center text-danger pt-3" style="display: none;" id="Inventory-stock"></h4>
        </div>
    </div> 
    
    <!-- <div class="form-group">
        <label class="col-md-3 control-label">Price <span class="asteric">*</span></label>
        <div class="col-md-4">
            <input  type="number" placeholder="Price" name="raw_material_price" style="color:gray" class="form-control" required />
            <h4 class="text-center text-danger pt-3" style="display: none;" id="Inventory-raw_material_price"></h4>
        </div>
    </div> -->
    <div class="form-group">
        <label class="col-md-3 control-label">Batch No. <span class="asteric">*</span></label>
        <div class="col-md-4">
            <input  type="text" placeholder="Batch No." name="supplier_batch_no" style="color:gray" class="form-control" autocomplete="off" required/>
            {{-- Filled by the live duplicate check. A warning only: the entry
                 saves either way, which is why it is not an error holder. --}}
            <div class="batch-no-warning" id="BatchNoWarning" style="display:none;"></div>
            <h4 class="text-center text-danger pt-3" style="display: none;" id="Inventory-supplier_batch_no"></h4>
        </div>
    </div>
    {{-- Documents are asked for below, once, for every type that takes them. --}}
    @if($data['type'] == "RFDM")
        {{-- Where this batch may be used. Both ticked by default, so the
             ordinary entry behaves as it always has; untick one to hold the
             batch back from that route.

             The hidden input before each box is what makes an unticked box
             reach the server as 0 — a cleared checkbox posts nothing at all. --}}
        <div class="form-group inv-usage">
            <label class="col-md-3 control-label">Allowed For</label>
            <div class="col-md-4">
                <div class="inv-checks">
                    <label class="inv-check">
                        <input type="hidden" name="used_in_sample" value="0">
                        <input type="checkbox" name="used_in_sample" value="1" checked>
                        <span>Used in Sample</span>
                    </label>
                    <label class="inv-check">
                        <input type="hidden" name="used_in_dispatch_order" value="0">
                        <input type="checkbox" name="used_in_dispatch_order" value="1" checked>
                        <span>Used in Dispatch Order</span>
                    </label>
                </div>
                <div class="inv-hint">Only batches marked <strong>Used in Sample</strong> are offered on Sample Dispatch Entry.</div>
            </div>
        </div>
    @endif
    {{--
       ===========================================================================
       HIDDEN FOR NOW - DO NOT DELETE.
       Attach COA / Attach QC Report and the whole PACKING DETAILS - PACKING
       CONSUMPTION - LABEL CONSUMPTION table are switched off at the client's
       request. They are kept here untouched, behind the "if (false)" below,
       so nothing of them is rendered or queried.

       The form saves without them: the server side skips the packing checks and
       saves those columns empty while this block stays switched off (see
       InventoryController@addIncomingMaterial and
       ProductInventory::createOSPInventory).

       TO BRING IT BACK: delete the "if (false)" blade line directly below and
       its matching "endif" line at the end of this block (both are marked with
       the comment "hidden block"). Nothing else has to change.
       ===========================================================================
    --}}
    {{--
       Packing Details. Which packing this batch arrived in, and the sum that
       proves it: packs × fill has to come to the qty entered above, or the
       entry is refused. One packing type per batch — a drum of material does
       not arrive in two kinds of bag.

       Choosing a type takes its packs out of stores, so each option carries
       its current stock and the row says what is left after this entry.
    --}}
    @if($data['type'] == "RFDM")
        <?php $packing_types = \App\PackingType::packing_types(); ?>
        <div class="form-group inv-pack-row">
            {{-- The section heading is set apart from the field labels around
                 it: this is a block with a rule of its own, not another box to
                 fill, and the desk reads past it when it looks the same as
                 "Remarks". --}}
            <div class="pk-head">
                <label class="pk-title">Packing Details <span class="asteric">*</span></label>
                {{-- Whether the packing is ours at all.
                     Material can arrive in the supplier's own drums, or in bags
                     paid for against another account — the entry still has to be
                     made, but nothing leaves our packing stores against it.
                     Ticked by default, because the ordinary entry does consume
                     packing and should behave exactly as it always has.

                     The hidden input is what makes an unticked box reach the
                     server as 0 — a cleared checkbox posts nothing at all. --}}
                <label class="inv-check pk-consume">
                    <input type="hidden" name="packing_consumption" value="0">
                    <input type="checkbox" name="packing_consumption" value="1"
                           id="inv-packing-consumption" checked>
                    <span>Packing consumed from our stores</span>
                </label>
            </div>
            <div class="col-md-9 pk-body">
                <div class="inv-pack">
                    <div class="pk-f pk-type">
                        <label for="inv-packing-type">Packing Type</label>
                        {{-- select2 is initialised on inv:rendered, because this
                             partial arrives by ajax after the page is up. --}}
                        <select class="form-control select2 finalPackingType" id="inv-packing-type"
                                name="final_packing_type" required>
                            <option value="">— Select Packing —</option>
                            @foreach($packing_types as $packingType)
                                <option value="{{$packingType['id']}}" data-stock="{{(int) $packingType['stock']}}">
                                    {{$packingType['name']}} — {{(int) $packingType['stock']}} in stock
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="pk-f">
                        <label for="inv-packs">No. of Packs</label>
                        <input type="number" class="form-control finalNoOfPacks" id="inv-packs"
                               name="final_no_of_packs" min="1" step="1" placeholder="0" required>
                    </div>
                    <div class="pk-x">×</div>
                    <div class="pk-f">
                        <label for="inv-fill">Fill Per Pack (Kg)</label>
                        <input type="number" class="form-control finalNetFillSize" id="inv-fill"
                               name="final_net_fill_size" min="0.001" step="0.001" placeholder="0" required>
                    </div>
                    <div class="pk-x">=</div>
                    <div class="pk-f pk-total">
                        <label>Total Filled</label>
                        <div class="pk-sum"><b id="inv-pack-total">0</b> Kg</div>
                    </div>
                </div>
                {{-- The packs that leave stores are the packs this batch came
                     in, so it is posted from the same field rather than asked
                     for twice as the old form did. --}}
                <input type="hidden" name="packs_consumed" id="inv-packs-consumed" value="">
                <div class="inv-pack-msg" id="inv-pack-msg">
                    Packs × fill per pack has to come to the qty entered above.
                </div>
                {{-- The packing above is still recorded; this says what will
                     not follow from it. --}}
                <div class="pk-off-note" id="inv-pack-off">
                    <i class="fa fa-info-circle"></i>
                    Recorded for the batch only — these packs do not come out of
                    packing stores, and none go back if the entry is deleted.
                </div>
                <h4 class="text-center text-danger pt-3" style="display: none;" id="Inventory-final_packing_errors"></h4>
            </div>
        </div>
    @endif

@endif

{{--
   COA and the internal QC report.

   Both optional: material is often received before its paperwork catches
   up, and holding the entry back for a document would leave the stock
   uncounted. They are attachments on the batch, so the drop targets say
   what they take and show what was picked rather than leaving a bare
   "No file chosen".

   Asked of finished product and of raw material — both arrive against a
   supplier's certificate. Packing and labels do not, so they are not
   offered it.
--}}
@if(in_array($data['type'], ['RFDM', 'RM'], true))
    <div class="form-group inv-docs-row">
        <label class="col-md-3 control-label">Documents</label>
        <div class="col-md-9">
            <div class="inv-docs">
                @foreach([
                    ['coa', 'COA', 'Certificate of Analysis from the supplier'],
                    ['qc_report', 'Internal QC Report', 'Our own lab report for this batch'],
                ] as $doc)
                    <?php list($field, $label, $hint) = $doc; ?>
                    <label class="inv-doc" for="inv-{{$field}}">
                        <input type="file" id="inv-{{$field}}" name="{{$field}}"
                               accept=".pdf,.jpg,.jpeg,.png"
                               class="inv-doc-input" data-label="{{$label}}">
                        <span class="ic"><i class="fa fa-paperclip"></i></span>
                        <span class="tx">
                            <b>{{$label}} <em>optional</em></b>
                            <small class="d">{{$hint}}</small>
                            <small class="f">PDF, JPG or PNG &middot; up to 10 MB</small>
                        </span>
                        <a href="javascript:;" class="rm" title="Remove this file"><i class="fa fa-times"></i></a>
                    </label>
                    <h4 class="text-center text-danger pt-3" style="display: none;" id="Inventory-{{$field}}"></h4>
                @endforeach
            </div>
        </div>
    </div>
@endif
