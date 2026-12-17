@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
<style>
/* ══════════════ PO Dispatch Planning ══════════════
   The listing keeps its Metronic DataTable — server-side paging, and the
   filter row has to stay inside the <table> because that is where the plugin
   binds it from. Everything below is a bridge from the markup the plugin
   generates onto the sampling design system, so this screen reads like the
   rest of the dispatch flow without changing how it works. */

/* The page ran in a narrow column with a lot of dead space either side; the
   table has seven columns and wants all the width there is. */
#poPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#poPage .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}

/* ── The table ── */
#poPage .table-container{margin:0}
#poPage .table-scrollable{border:1px solid var(--line);border-radius:var(--rs);overflow:auto;margin:0}
#poPage table#datatable_ajax{width:100%;margin:0;border:none;border-collapse:separate;border-spacing:0;background:#fff}
#poPage table#datatable_ajax>thead>tr.heading>th{
   background:#f4f6f5;font-size:11px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:11px 14px;border:none;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line);white-space:nowrap;vertical-align:middle}
#poPage table#datatable_ajax>thead>tr.heading>th:last-child{border-right:none}
#poPage table#datatable_ajax>thead>tr.filter>td{
   background:#fbfcfb;padding:9px 10px;border:none;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line2);vertical-align:top}
#poPage table#datatable_ajax>thead>tr.filter>td:last-child{border-right:none}
#poPage table#datatable_ajax>tbody>tr>td{
   padding:11px 14px;border:none;border-bottom:1px solid var(--line2);
   border-right:1px solid var(--line2);font-size:13px;vertical-align:middle;background:#fff}
#poPage table#datatable_ajax>tbody>tr>td:last-child{border-right:none}
#poPage table#datatable_ajax>tbody>tr:hover>td{background:var(--gsoft2)}
#poPage table#datatable_ajax>tbody>tr:last-child>td{border-bottom:none}

/* Filter inputs, as the design system draws them. */
#poPage .form-filter{height:32px;border:1.4px solid var(--line);border-radius:7px;padding:0 9px;
   font-size:12.5px;background:#fff;color:var(--ink);width:100%;box-shadow:none;transition:border-color .15s}
#poPage .form-filter:focus{outline:none;border-color:var(--g);box-shadow:0 0 0 3px var(--gsoft)}
#poPage .form-filter+.form-filter{margin-top:6px}
#poPage .po-filter-btns{display:flex;gap:6px;flex-wrap:nowrap}
#poPage .po-filter-btns .sdx-btn{height:32px;padding:0 10px;gap:6px;align-items:center;white-space:nowrap}

/* ── What a row says ──
   The pending qty leads because that is the number the desk acts on, with the
   ordered total under it, and the stock column answers "can I actually issue
   this?" before the dialog is opened. */
#poPage .po-ref{font-family:var(--mono);font-size:12.5px;font-weight:600;color:var(--ink)}
#poPage .po-name{font-weight:600;color:var(--ink);line-height:1.35}
#poPage .po-sub{font-size:11px;color:var(--muted);margin-top:2px}
#poPage .po-sub.po-warn{color:var(--red);font-weight:600}
#poPage .po-qty{font-family:var(--mono);font-size:15px;font-weight:700;color:var(--ink);line-height:1.2}
/* The figure answers "can I fill this line"; the icon beside the count
   answers "out of which batches" without opening the dialog. */
#poPage .po-tip-ico{margin-left:3px;color:var(--muted);cursor:help;font-size:12px;
   transition:color .15s}
#poPage .po-tip-ico:hover{color:var(--g)}
#poPage .po-qty.green{color:var(--gd)}
#poPage .po-qty.amber{color:var(--amber)}
#poPage .po-unit{font-size:10.5px;font-weight:600;color:var(--muted)}

/* ── DataTable's own furniture ── */
#poPage .dataTables_wrapper{padding:0}
#poPage .dataTables_wrapper .row{margin:0}
#poPage .dataTables_wrapper .row:first-child{margin-bottom:12px}
#poPage .dataTables_wrapper .row:last-child{margin-top:12px}
#poPage .dataTables_info,#poPage .dataTables_length,#poPage .dataTables_paginate{font-size:12.5px;color:var(--muted)}
#poPage .dataTables_length select{height:30px;border:1.4px solid var(--line);border-radius:7px;font-size:12.5px;padding:0 6px;background:#fff}
#poPage .pagination{margin:0}
#poPage .pagination>li>a,#poPage .pagination>li>span{border:1px solid var(--line);color:var(--ink2);font-size:12.5px;padding:5px 11px;margin-left:4px;border-radius:7px!important}
#poPage .pagination>li>a:hover{background:var(--gsoft);border-color:#cfe6d8;color:var(--gd)}
#poPage .pagination>.active>a,#poPage .pagination>.active>span,
#poPage .pagination>.active>a:hover,#poPage .pagination>.active>span:hover{background:var(--g);border-color:var(--g);color:#fff}
#poPage .dataTables_wrapper .table-group-actions{display:none}

@media(max-width:900px){
   #poPage{padding:16px}
   #poPage .sdx-head{flex-direction:column}
}

/* ── The batch breakdown on hover ──
   Built in JS and parented to <body>, not to the cell: the table sits in a
   scrollable box, and anything positioned inside it is clipped at the edge. */
#poTip{position:fixed;z-index:10060;display:none;min-width:150px;max-width:260px;
   background:#14241c;color:#fff;border-radius:9px;padding:9px 12px;font-size:12px;line-height:1.5;
   box-shadow:0 10px 30px rgba(20,36,28,.3)}
#poTip .h{font-size:10px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:#9fb3a8;margin-bottom:6px}
#poTip .r{display:flex;justify-content:space-between;gap:16px;
   font-family:'JetBrains Mono',Menlo,Consolas,monospace;font-size:12px}
#poTip .r+.r{margin-top:3px}
#poTip .r .q{color:#8fd6aa}

/* The Update dialog borrows the sampling design system. Only the few rules
   the Bootstrap modal shell needs to get out of its way live here. */
#PoDispatchModal .modal-dialog{width:560px;max-width:calc(100% - 20px)}
#PoDispatchModal .modal-content{border:none;border-radius:12px;overflow:hidden;box-shadow:0 18px 50px rgba(20,36,28,.18)}
#PoDispatchModal .modal-header{padding:16px 24px;border-bottom:1px solid #eef2f0}
#PoDispatchModal .modal-title{font-size:15px;font-weight:700;color:#14241c;margin:0}
#PoDispatchModal .modal-header .close{margin-top:2px;opacity:.45}
#PoDispatchModal .modal-body{padding:22px 24px}
#PoDispatchModal .modal-footer{padding:14px 22px;border-top:1px solid #eef2f0;background:#fff}
#PoDispatchModal .sdx-f{margin-bottom:16px}
#PoDispatchModal .sdx-f:last-child{margin-bottom:0}
#PoDispatchModal .sdx-two{display:grid;grid-template-columns:1fr 1fr;gap:16px 18px}
@media(max-width:520px){#PoDispatchModal .sdx-two{grid-template-columns:1fr}}
#PoDispatchModal .sdx-err{display:none}
#PoDispatchModal .issue-head{display:flex;align-items:baseline;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:7px}
#PoDispatchModal .issue-head>label{font-size:11.5px;font-weight:600;color:#3a4a42;text-transform:uppercase;letter-spacing:.3px;margin:0}
#PoDispatchModal .issue-pending{font-size:11.5px;color:#7b8a82}
#PoDispatchModal .issue-table{width:100%;border-collapse:separate;border-spacing:0;
   border:1px solid #e6ebe8;border-radius:8px;overflow:hidden;background:#fff}
#PoDispatchModal .issue-table th{background:#fbfcfb;font-size:10px;font-weight:700;letter-spacing:.4px;
   text-transform:uppercase;color:#7b8a82;padding:7px 10px;border-bottom:1px solid #e6ebe8;text-align:left}
#PoDispatchModal .issue-table td{padding:8px 10px;border-bottom:1px solid #eef2f0;vertical-align:top}
#PoDispatchModal .issue-table tr:last-child td{border-bottom:none}
#PoDispatchModal .issue-table .sdx-in{height:34px;font-size:13px;padding:0 9px}
#PoDispatchModal .issue-left{font-size:10.5px;color:#7b8a82;margin-top:4px}

/* ── What the batch is packed in ──
   Shown only when the batch has it. Sits under "Left in batch" as a quiet
   strip, not a field: it is something to glance at while deciding a
   quantity, not something to fill in. */
#PoDispatchModal .issue-packing:empty{display:none}
#PoDispatchModal .issue-packing{display:flex;flex-wrap:wrap;align-items:center;gap:6px;
   margin-top:6px;padding:6px 9px;border:1px solid #e6ebe8;border-left:3px solid #9ecdb2;
   border-radius:6px;background:#f7faf8}
#PoDispatchModal .issue-packing .pk-k{font-size:8.5px;font-weight:700;letter-spacing:.7px;
   text-transform:uppercase;color:#7b8a82}
#PoDispatchModal .issue-packing .pk-t{font-size:11.5px;font-weight:700;color:#14241c}
#PoDispatchModal .issue-packing .pk-l{font-size:10.5px;color:#55636d}
#PoDispatchModal .issue-packing .pk-n{font-size:10px;font-weight:700;letter-spacing:.3px;
   padding:2px 7px;border-radius:4px;background:#e8f3ec;color:#155e34;border:1px solid #cfe6d8}
/* A quantity that does not come out in whole packs means opening one —
   worth flagging at the hatch rather than discovering on the floor. */
#PoDispatchModal .issue-packing .pk-n.part{background:#fdf4e3;color:#8a6d1f;border-color:#ead9b0}
#PoDispatchModal .row-err{font-size:11.5px;color:#d14343;margin-top:4px;display:none}
#PoDispatchModal .issue-drop{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;
   border-radius:7px;background:#fdeceb;color:#d14343;border:1px solid #f3c9c6;text-decoration:none;font-size:12px}
#PoDispatchModal .issue-drop:hover{background:#d14343;color:#fff}
#PoDispatchModal .issue-drop.off{opacity:.3;pointer-events:none}
#PoDispatchModal #issue-add.off{opacity:.4;pointer-events:none}
#PoDispatchModal .issue-foot{display:flex;align-items:center;justify-content:space-between;gap:12px;
   flex-wrap:wrap;margin-top:10px}
#PoDispatchModal .issue-total{font-size:12.5px;color:#3a4a42}
#PoDispatchModal .issue-total strong{font-family:'JetBrains Mono',Menlo,Consolas,monospace;font-size:14px;color:#14241c}
#PoDispatchModal .issue-total.over strong{color:#d14343}
</style>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx" id="poPage">

            <div class="sdx-head">
                <div>
                    <h1>PO Dispatch Planning</h1>
                    <div class="sdx-meta">
                        Step 1 of 4 — block material against an approved order. Nothing ships yet:
                        the qty is held in the batch you pick and comes straight back if the D.O. is undone.
                    </div>
                </div>
                <div class="sdx-tools">
                    <a class="sdx-btn ghost sm" href="{{url('admin/finalize-do')}}">Finalize D.O.</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/do-ready')}}">D.O. Ready</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/bill-ready')}}">Bill Ready</a>
                </div>
            </div>

            @if(Session::has('flash_message_error'))
                <div class="sdx-note bad">{!! session('flash_message_error') !!}</div>
            @endif
            @if(Session::has('flash_message_success'))
                <div class="sdx-note ok">{!! session('flash_message_success') !!}</div>
            @endif
            @if(isset($_GET['s']))
                <div class="sdx-note ok">Record has been updated successfully.</div>
            @endif

            <div class="sdx-card">
                <div class="sdx-ch">
                    <div class="t"><span class="ix"><i class="fa fa-truck"></i></span>
                        Pending Order Lines
                        <small>approved orders with qty still to go out</small>
                    </div>
                    @if(isset($_GET['dealer_info']) || isset($_GET['product_name']))
                        <a class="sdx-btn ghost sm" href="{{url('/admin/po-dispatch-planning')}}">Clear filters</a>
                    @endif
                </div>
                <div class="sdx-cb">
                    {{--
                       The table keeps its DataTable markup exactly as it was:
                       Metronic binds the filter inputs and the search / reset
                       buttons from inside the <table> itself, so the filter
                       row has to stay in the thead. Only the styling and what
                       each cell says have changed.
                    --}}
                    <div class="table-container">
                        <table class="table table-striped table-bordered table-hover" id="datatable_ajax">
                            <thead>
                                <tr role="row" class="heading">
                                    <th width="13%">PO No.</th>
                                    <th width="8%">Type</th>
                                    <th width="17%">Dealer / Customer</th>
                                    <th width="20%">Product</th>
                                    <th width="14%">Pending Qty</th>
                                    <th width="13%">Batch Stock</th>
                                    <th width="15%">Action</th>
                                </tr>
                                <tr role="row" class="filter">
                                    <td>
                                        <input placeholder="PO No." type="text" class="form-control form-filter input-sm" name="po_no">
                                    </td>
                                    <td>
                                        <select class="form-control form-filter input-sm" name="user_type">
                                            <option value="">All</option>
                                            <option value="Dealer">Dealer</option>
                                            <option value="Customer">Customer</option>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" class="form-control form-filter input-sm" name="dealer_info" placeholder="Dealer" @if(isset($_GET['dealer_info'])) value="{{$_GET['dealer_info']}}" @endif>
                                        <input type="text" class="form-control form-filter input-sm" name="customer_info" placeholder="Customer" @if(isset($_GET['customer_info'])) value="{{$_GET['customer_info']}}" @endif>
                                    </td>
                                    <td>
                                        <input type="text" class="form-control form-filter input-sm" name="product_name" placeholder="Product name" @if(isset($_GET['product_name'])) value="{{$_GET['product_name']}}" @endif>
                                        <select class="form-control form-filter input-sm" name="urgent">
                                            <option value="">All lines</option>
                                            <option value="Urgent">Urgent only</option>
                                        </select>
                                    </td>
                                    <td></td>
                                    <td></td>
                                    <td>
                                        <div class="po-filter-btns">
                                            <button class="sdx-btn g sm filter-submit"><i class="fa fa-search"></i> Search</button>
                                            <button class="sdx-btn ghost sm filter-cancel"><i class="fa fa-refresh"></i></button>
                                        </div>
                                    </td>
                                </tr>
                            </thead>
                            <tbody>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>
<div id="poTip"></div>
<script type="text/javascript">
/* ══════════════ Batch breakdown on hover ══════════════
   The rows are drawn by the DataTable from JSON, so the panel is one element
   on <body> that follows whichever icon is hovered, rather than one per row.
   It lives outside the scrollable table so it is never clipped. */
$(document).on('mouseenter', '#poPage .po-tip-ico', function(){
    var batches;

    try { batches = JSON.parse($(this).attr('data-batches') || '[]'); }
    catch (e) { return; }

    if (!batches.length) { return; }

    var html = '<div class="h">In stock, by batch</div>';

    $.each(batches, function(_, b){
        html += '<div class="r"><span>' + $('<i>').text(b.no).html() + '</span>'
             +  '<span class="q">' + $('<i>').text(b.qty).html() + ' Kg</span></div>';
    });

    // Parented to <body> and positioned fixed, so the coordinates are plain
    // viewport ones. Anything else lands relative to whichever layout wrapper
    // happens to be positioned, which is how it drifted down the page.
    var $tip = $('#poTip').appendTo('body').html(html).show();
    var box  = this.getBoundingClientRect();
    var top  = box.bottom + 7;

    // Flip above when there is no room below, and keep it on screen.
    if (box.bottom + $tip.outerHeight() + 16 > window.innerHeight) {
        top = Math.max(8, box.top - $tip.outerHeight() - 7);
    }

    $tip.css({
        top:  top,
        left: Math.max(8, Math.min(box.left, window.innerWidth - $tip.outerWidth() - 12))
    });
});

$(document).on('mouseleave', '#poPage .po-tip-ico', function(){
    $('#poTip').hide();
});
</script>
<span id="DispatchQtyHTML">
    
</span>
<div class="modal fade sdx" id="PoDispatchModal" tabindex="-1" role="dialog" aria-labelledby="PoDispatchModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
                <h5 class="modal-title" id="PoDispatchModalLabel">Issue Material For Dispatch</h5>
            </div>
            <form id="UpdateProDispatchQty" action="javascript:;" method="post">@csrf
                <div class="modal-body">
                    <div class="sdx-two">
                        <div class="sdx-f">
                            <label>Dealer / Customer</label>
                            <div class="sdx-readonly proDispatchUserName"></div>
                        </div>
                        <div class="sdx-f">
                            <label>Product</label>
                            <div class="sdx-readonly proDispatchProdName"></div>
                        </div>
                    </div>
                    {{--
                       One issue may draw on several batches: stores rarely
                       have a whole order sitting in one drum, and making the
                       desk reopen this dialog per batch is the same work done
                       three times. Each row becomes its own D.O. line, so
                       every kilo stays attributable and each can be undone
                       on its own.
                    --}}
                    <div class="issue-head">
                        <label>Batches To Issue From <span class="rq">*</span></label>
                        <span class="issue-pending">Pending on this order line: <strong class="po-pending">—</strong> Kg</span>
                    </div>
                    <table class="issue-table">
                        <thead>
                            <tr>
                                <th>Batch</th>
                                <th width="110">Qty (Kg)</th>
                                <th width="38"></th>
                            </tr>
                        </thead>
                        <tbody id="issue-rows"></tbody>
                    </table>
                    <div class="issue-foot">
                        <a href="javascript:;" class="sdx-btn ghost sm" id="issue-add"><i class="fa fa-plus"></i> Add another batch</a>
                        <span class="issue-total">Issuing <strong id="issue-total">0</strong> Kg</span>
                    </div>
                    <div class="sdx-err" id="IssueStock-total_stock_error" style="margin-top:10px"></div>
                    <div class="sdx-note" id="issue-blocked-note" style="margin:16px 0 0">
                        Submitting locks this quantity in the chosen batch until the D.O. is billed. Need to revert? Undo on D.O. Ready releases it back immediately.
                    </div>
                </div>
                <input type="hidden" name="order_item_id">
                <input type="hidden" name="dealer_info">
                <input type="hidden" name="product_name">
                <div class="modal-footer">
                    <button type="button" class="sdx-btn ghost" data-dismiss="modal">Close</button>
                    <button type="submit" class="sdx-btn g" id="issue-submit">Issue Material</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script type="text/javascript">
/* ══════════════ Issue Material dialog ══════════════
   Batches are picked from what stores actually hold rather than typed, so the
   qty can be blocked against a real batch and handed straight back if the
   D.O. is undone later. The list comes from the server per order line and
   only holds batches ticked "Used in Dispatch Order" on Add Incoming
   Material. No batch in stock means this line cannot be issued.

   An issue may draw on several batches at once, one row each. The server
   checks every row again and refuses the whole request if any of them is
   off, so what is drawn here is never half saved. */

/* Batches for the line the dialog is open on, as the server last reported. */
var PO_BATCHES = [];
var PO_PENDING = 0;
var PO_ROW     = 0;      // only ever increases, so row ids stay unique

function poEsc(v){
    return $('<div>').text(v === null || v === undefined ? '' : v).html();
}

/**
 * The same, for a value going inside a double-quoted attribute.
 *
 * poEsc() leaves quotes alone — harmless in element text, but a JSON
 * payload written into an attribute with it would end the attribute at its
 * first quote and spill the rest into the tag.
 */
function poAttr(v){
    return poEsc(v).replace(/"/g, '&quot;');
}

/** Which batches are already spoken for, by the row that picked each. */
function poTaken(){
    var taken = {};

    $('.issue-row').each(function(){
        var v = $(this).find('.issue-batch').val();
        if (v) { taken[v] = true; }
    });

    return taken;
}

/**
 * The options for one row: every batch in stock, less the ones another row
 * has already taken. A batch can only be drawn from once per issue, so
 * offering it twice would only invite a mistake the server then refuses.
 *
 * @param mine  the ref this row currently holds, which stays in its own list
 * @param taken refs picked by any row, from poTaken()
 */
function poBatchOptions(mine, taken){
    if (!PO_BATCHES.length) {
        return '<option value="">No batch in stock for this product</option>';
    }

    taken = taken || {};

    var html  = '<option value="">— Select Batch —</option>';
    var shown = 0;

    $.each(PO_BATCHES, function(_, b){
        if (taken[b.ref] && b.ref !== mine) { return; }

        shown++;
        html += '<option value="' + poEsc(b.ref) + '" data-batch="' + poEsc(b.batch_no) + '"'
             +  ' data-left="' + b.remaining_qty + '"'
             /* Batches received before packing was recorded carry nothing
                here, and the row draws no packing block for them. */
             +  (b.packing ? ' data-packing="' + poAttr(JSON.stringify(b.packing)) + '"' : '')
             +  (b.ref === mine ? ' selected' : '') + '>'
             +  poEsc(b.label) + '</option>';
    });

    if (!shown) { return '<option value="">Every batch is already on this issue</option>'; }

    return html;
}

/**
 * The packing block under a chosen batch.
 *
 * Add Incoming Material began recording packing partway through, so a
 * batch received before that has nothing to show. Those draw no block at
 * all rather than a row of dashes — an empty field reads as missing data
 * on this batch, when in fact it was never captured for any batch of that
 * vintage.
 *
 * When the pack size is known the qty being issued is also put in packs,
 * because that is the question at the hatch: how many bags am I pulling,
 * and does the figure come out whole.
 */
function poPaintPacking($pack, raw, qty){
    if (!raw) { $pack.empty(); return; }

    var p;

    try { p = JSON.parse(raw); } catch (e) { $pack.empty(); return; }

    if (!p) { $pack.empty(); return; }

    var html = '<span class="pk-k">Packing</span>';

    if (p.type) { html += '<span class="pk-t">' + poEsc(p.type) + '</span>'; }
    if (p.label) { html += '<span class="pk-l">' + poEsc(p.label) + '</span>'; }

    qty = parseFloat(qty || 0);

    if (p.pack_size > 0 && qty > 0) {
        var packs = qty / p.pack_size;
        var whole = Math.abs(packs - Math.round(packs)) < 0.001;

        html += '<span class="pk-n' + (whole ? '' : ' part') + '">'
             +    (whole ? Math.round(packs) : packs.toFixed(2))
             +    ' pack' + (whole && Math.round(packs) === 1 ? '' : 's')
             +    (whole ? '' : ' — not a whole pack')
             +  '</span>';
    }

    $pack.html(html);
}

/**
 * Rebuilds every row's list so a batch disappears from the others the moment
 * it is picked, and comes back the moment that row is removed or changed.
 */
function poSyncOptions(){
    var taken = poTaken();

    $('.issue-row').each(function(){
        var $sel = $(this).find('.issue-batch');
        var mine = $sel.val();

        $sel.html(poBatchOptions(mine, taken));
    });

    // Nothing left to add once every batch is on the issue.
    $('#issue-add').toggleClass('off',
        ISSUING || !PO_BATCHES.length || $('.issue-row').length >= PO_BATCHES.length);
}

/** One batch + qty row. */
function poAddRow(){
    var i = PO_ROW++;

    $('#issue-rows').append(
        '<tr class="issue-row" data-i="' + i + '">'
      +   '<td>'
      +     '<select class="sdx-in issue-batch">' + poBatchOptions(null, poTaken()) + '</select>'
      +     '<div class="issue-left"></div>'
      +     '<div class="issue-packing"></div>'
      +     '<div class="row-err"></div>'
      +   '</td>'
      +   '<td><input type="number" class="sdx-in issue-qty" min="1" step="1" placeholder="0"></td>'
      +   '<td><a href="javascript:;" class="issue-drop" title="Remove this batch"><i class="fa fa-times"></i></a></td>'
      + '</tr>'
    );

    poRecheck();
}

/**
 * What each batch has left once the other rows have taken their share, and
 * whether the whole issue still fits inside what the order needs.
 */
function poRecheck(){
    poSyncOptions();

    var claimed = {};
    var total   = 0;

    // First pass: what every row is asking of each batch.
    $('.issue-row').each(function(){
        var ref = $(this).find('.issue-batch').val();
        var qty = parseFloat($(this).find('.issue-qty').val());

        if (ref && !isNaN(qty) && qty > 0) {
            claimed[ref] = (claimed[ref] || 0) + qty;
            total += qty;
        }
    });

    // Second pass: tell each row where it stands.
    $('.issue-row').each(function(){
        var $row  = $(this);
        var $sel  = $row.find('.issue-batch');
        var $opt  = $sel.find('option:selected');
        var $qty  = $row.find('.issue-qty');
        var $left = $row.find('.issue-left');
        var $pack = $row.find('.issue-packing');
        var $err  = $row.find('.row-err');
        var ref   = $sel.val();
        var left  = ref ? parseFloat($opt.data('left')) : NaN;
        var asked = claimed[ref] || 0;

        $err.hide();
        $sel.removeClass('has-err');
        $qty.removeClass('has-err');

        if (!ref || isNaN(left)) {
            $left.text('');
            $pack.empty();
            return;
        }

        poPaintPacking($pack, $opt.attr('data-packing'), $qty.val());

        $left.text('Left in batch: ' + left + ' Kg'
            + (asked > parseFloat($qty.val() || 0) ? ' · ' + asked + ' Kg asked of it on this issue' : ''));

        if (asked > left) {
            $sel.addClass('has-err');
            $qty.addClass('has-err');
            $err.text('Batch ' + ($opt.data('batch') || '') + ' has only ' + left + ' Kg left.').show();
        }
    });

    $('#issue-total').text(total);
    $('#issue-rows').closest('.modal-body').find('.issue-total')
        .toggleClass('over', PO_PENDING > 0 && total > PO_PENDING);

    $('#IssueStock-total_stock_error').hide();

    if (PO_PENDING > 0 && total > PO_PENDING) {
        $('#IssueStock-total_stock_error')
            .text('That is ' + (total - PO_PENDING) + ' Kg more than this order line still needs (' + PO_PENDING + ' Kg).')
            .show();
    }

    // The last remaining row cannot be removed — an issue needs one batch.
    $('.issue-drop').toggleClass('off', $('.issue-row').length < 2);

    $('#issue-submit').prop('disabled', ISSUING || !PO_BATCHES.length);
}

$(document).on('change', '.issue-batch', poRecheck);
$(document).on('input', '.issue-qty', poRecheck);
$(document).on('click', '#issue-add', function(){
    if ($(this).hasClass('off')) { return; }
    poAddRow();
});
$(document).on('click', '.issue-drop', function(){
    if ($('.issue-row').length > 1) { $(this).closest('.issue-row').remove(); poRecheck(); }
});

$(document).on('click','.openDispatchItemModal',function(){
    var orderitemid = $(this).data('orderitemid');
    var dealer_info = $('[name="dealer_info"]').val();
    var product_name = $('[name="product_name"]').val();
    var proname = $(this).data('productname');
    var username = $(this).data('username');
    $('.proDispatchProdName').text(proname);
    $('.proDispatchUserName').text(username);
    $('[name=order_item_id]').val(orderitemid);
    $('[name=dealer_info]').val(dealer_info);
    $('[name=product_name]').val(product_name);

    // Clear whatever the last line left behind before the new one loads.
    $('#PoDispatchModal .sdx-err').hide();
    $('#issue-rows').empty();
    issueLock(false);
    $('#issue-submit').prop('disabled', true);
    PO_BATCHES = [];
    PO_PENDING = 0;
    poAddRow();

    $('#PoDispatchModal').modal('show');

    $.get('/admin/po-dispatch-batches', { order_item_id: orderitemid }, function(res){
        PO_BATCHES = (res && res.batches) ? res.batches : [];
        PO_PENDING = (res && res.pending_qty) ? res.pending_qty : 0;
        $('.po-pending').text(PO_PENDING);
        poRecheck();
    }).fail(function(){
        PO_BATCHES = [];
        $('.issue-batch').html('<option value="">Batches could not be loaded</option>');
        $('#issue-add').addClass('off');
    });
})
</script>
<script type="text/javascript">
    $(document).on('click','.getProductBatches',function(){
        $('.loadingDiv').show();
        var orderitemid = $(this).data('orderitemid');
        var dealer_info = $('[name="dealer_info"]').val();
        var product_name = $('[name="product_name"]').val();
        $.ajax({
            data : {orderitemid:orderitemid,dealer_info:dealer_info,product_name:product_name},
            url  : '/admin/get-product-batches',
            type : 'POST',
            success:function(resp){
                $('#DispatchQtyHTML').html(resp.view);
                $('#ProductBatchModal').modal('show');
                $('.loadingDiv').hide();
            },
            error:function(){

            }
        })
    })
</script>
<script type="text/javascript">
    $(document).on('submit','#UpdateProductDispatchQty',function(e){
        $('.loadingDiv').show();
        e.preventDefault();
        var formdata = $("#UpdateProductDispatchQty").serialize();
        $.ajax({
            url: '/admin/update-product-dispatch-qty',
            type:'POST',
            data: formdata,
            success: function(data) {
                $('.loadingDiv').hide();
                if(!data.status){
                    $.each(data.errors, function (i, error) {
                        $('#BatchSheetErr-'+i).addClass('error-triggered');
                        $('#BatchSheetErr-'+i).attr('style', '');
                        $('#BatchSheetErr-'+i).html(error);
                        setTimeout(function () {
                            $('#BatchSheetErr-'+i).css({
                                'display': 'none'
                            });
                        $('#BatchSheetErr-'+i).removeClass('error-triggered');
                        }, 5000);
                    });
                    $('html,body').animate({
                        scrollTop: $('.error-triggered').first().stop().offset().top - 200
                    }, 1000);
                }else{
                    window.location.href= data.url;
                }
            }
        });
    });
</script>

<script type="text/javascript">
    /* The server is the one that decides: it locks the batch, checks what is
       left and refuses the whole thing if anything is off, so nothing is half
       saved. Its messages are shown against the field they belong to.

       Submitting twice would not be caught there, though — the second request
       is a perfectly valid second issue against the same line, and the desk
       ends up with two D.O.s for one job. So one request at a time, guarded
       by a flag on the submit itself rather than only by a disabled button:
       pressing Enter in the qty box submits the form whatever state the
       button is in. */
    var ISSUING = false;

    function issueLock(on){
        ISSUING = on;
        $('#issue-submit').prop('disabled', on).text(on ? 'Issuing…' : 'Issue Material');
        $('#PoDispatchModal .issue-batch, #PoDispatchModal .issue-qty').prop('disabled', on);
        $('#issue-add').toggleClass('off', on || !PO_BATCHES.length
            || $('.issue-row').length >= PO_BATCHES.length);
    }

    $(document).on('submit','#UpdateProDispatchQty',function(e){
        e.preventDefault();

        // A second click, a double click, or Enter while the first is in
        // flight: all of them land here and all of them stop here.
        if (ISSUING) { return false; }

        // Every row that names a batch. Blank rows the desk added and left
        // alone are simply not part of the issue.
        var lines = [];

        $('.issue-row').each(function(){
            var ref = $(this).find('.issue-batch').val();
            var qty = $(this).find('.issue-qty').val();

            if (ref || qty) { lines.push({ batch_ref: ref, qty: qty }); }
        });

        if (!lines.length) {
            $('#IssueStock-total_stock_error').text('Add at least one batch to issue from.').show();
            return false;
        }

        $('#PoDispatchModal .sdx-err, #PoDispatchModal .row-err').hide();
        $('#PoDispatchModal .issue-batch, #PoDispatchModal .issue-qty').removeClass('has-err');
        issueLock(true);
        $('.loadingDiv').show();

        $.ajax({
            url: '/admin/update-pro-dispatch-qty',
            type:'POST',
            // jQuery skips disabled inputs, and the lock disables them, so the
            // data is taken from the values the lock froze.
            data: {
                _token:        $('#UpdateProDispatchQty [name=_token]').val(),
                order_item_id: $('#UpdateProDispatchQty [name=order_item_id]').val(),
                dealer_info:   $('#UpdateProDispatchQty [name=dealer_info]').val(),
                product_name:  $('#UpdateProDispatchQty [name=product_name]').val(),
                lines:         lines
            },
            success: function(data) {
                $('.loadingDiv').hide();

                if(!data.status){
                    // Refused and nothing saved, so the desk may correct it
                    // and try again.
                    issueLock(false);

                    $.each(data.errors, function (key, error) {
                        // line_N belongs to the Nth row that was posted;
                        // anything else is about the issue as a whole.
                        var m = /^line_(\d+)$/.exec(key);

                        if (m) {
                            var $row = $('.issue-row').eq(parseInt(m[1], 10));
                            $row.find('.row-err').text(error).show();
                            $row.find('.issue-batch, .issue-qty').addClass('has-err');
                        } else {
                            $('#IssueStock-' + key).text(error).show();
                        }
                    });
                }else{
                    // Saved. The lock stays on deliberately — the page is
                    // already leaving, and nothing more may be sent from it.
                    window.location.href = data.url;
                }
            },
            error: function() {
                $('.loadingDiv').hide();
                issueLock(false);
                $('#IssueStock-total_stock_error').text('That could not be saved. Please try again.').show();
            }
        });
    });
</script>

<!-- <script type="text/javascript">
    window.history.pushState("", "", "/admin/po-dispatch-planning");
</script> -->
@stop


