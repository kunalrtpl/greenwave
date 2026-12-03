@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
<style>
/* ══════════════ Stock Adjustment ══════════════
   Stores writing a batch down. The list is the batches Add Incoming Material
   created; the two things a row can do are take stock off it and show
   everything that has ever happened to it.

   Only ever takes stock out. Putting stock in is Add Incoming Material's
   job, and a screen that did both would make a stock figure into whatever
   somebody last typed. */

#saPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#saPage .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}
#saPage .sdx-cb{padding:0}
#saPage .sdx-cb.filters{padding:18px 22px}

#saPage .sa-filters{display:grid;grid-template-columns:1.3fr 1fr 1fr auto;gap:14px 16px;align-items:end}
#saPage .sa-filters .btns{display:flex;gap:8px}
@media(max-width:900px){#saPage .sa-filters{grid-template-columns:1fr}}

/* ── The table ── */
#saPage table.sa-table{width:100%;border-collapse:separate;border-spacing:0;margin:0}
#saPage table.sa-table>thead>tr>th{
   background:#f4f6f5;font-size:11px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:11px 16px;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line);text-align:left;white-space:nowrap}
#saPage table.sa-table>thead>tr>th:last-child{border-right:none}
#saPage table.sa-table>tbody>tr>td{
   padding:12px 16px;border-bottom:1px solid var(--line2);border-right:1px solid var(--line2);
   font-size:13px;vertical-align:middle;background:#fff}
#saPage table.sa-table>tbody>tr>td:last-child{border-right:none}
#saPage table.sa-table>tbody>tr:hover>td{background:var(--gsoft2)}
#saPage table.sa-table>tbody>tr:last-child>td{border-bottom:none}

#saPage .sa-date{font-weight:600;color:var(--ink);line-height:1.3;white-space:nowrap}
#saPage .sa-name{font-weight:600;color:var(--ink);line-height:1.35}
#saPage .sa-sub{font-size:11px;color:var(--muted);margin-top:2px}
#saPage .sa-batch{font-family:var(--mono);font-size:13px;font-weight:700;color:var(--ink)}
#saPage .sa-qty{font-family:var(--mono);font-size:15px;font-weight:700;color:var(--gd);line-height:1.2}
#saPage .sa-qty.spent{color:var(--muted)}
#saPage .sa-unit{font-size:10.5px;font-weight:600;color:var(--muted)}
#saPage .sa-bar{height:4px;border-radius:4px;background:var(--line);overflow:hidden;margin:6px 0 3px;max-width:120px}
#saPage .sa-bar>i{display:block;height:100%;background:var(--g)}
#saPage .sa-acts{display:flex;gap:7px;flex-wrap:wrap}
#saPage .sa-empty{padding:44px 24px;text-align:center;color:var(--muted);font-size:13px}

/* ── Pagination ── */
#saPage .sa-pager{padding:14px 22px;border-top:1px solid var(--line2);
   display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
#saPage .sa-pager .count{font-size:12.5px;color:var(--muted)}
#saPage .sa-pager .pagination{margin:0}
#saPage .sa-pager .pagination>li>a,#saPage .sa-pager .pagination>li>span{
   border:1px solid var(--line);color:var(--ink2);font-size:12.5px;padding:5px 11px;margin-left:4px;border-radius:7px!important}
#saPage .sa-pager .pagination>li>a:hover{background:var(--gsoft);border-color:#cfe6d8;color:var(--gd)}
#saPage .sa-pager .pagination>.active>a,#saPage .sa-pager .pagination>.active>span,
#saPage .sa-pager .pagination>.active>a:hover,#saPage .sa-pager .pagination>.active>span:hover{
   background:var(--g);border-color:var(--g);color:#fff}
#saPage .sa-pager .pagination>.disabled>span{color:#c3ccc7;background:#fafbfa}

/* ── Dialogs ── */
#SaWriteOffModal .modal-dialog{width:520px;max-width:calc(100% - 20px)}
#SaHistoryModal .modal-dialog{width:820px;max-width:calc(100% - 20px)}
#SaWriteOffModal .modal-content,#SaHistoryModal .modal-content{
   border:none;border-radius:12px;overflow:hidden;box-shadow:0 18px 50px rgba(20,36,28,.18)}
#SaWriteOffModal .modal-header,#SaHistoryModal .modal-header{padding:16px 22px;border-bottom:1px solid #eef2f0}
#SaWriteOffModal .modal-title,#SaHistoryModal .modal-title{font-size:15px;font-weight:700;color:#14241c;margin:0}
#SaWriteOffModal .modal-header .close,#SaHistoryModal .modal-header .close{margin-top:2px;opacity:.45}
#SaWriteOffModal .modal-body{padding:22px}
#SaHistoryModal .modal-body{padding:0;max-height:70vh;overflow:auto}
#SaWriteOffModal .modal-footer,#SaHistoryModal .modal-footer{padding:14px 22px;border-top:1px solid #eef2f0}
#SaWriteOffModal .sdx-f{margin-bottom:16px}
#SaWriteOffModal .sdx-f:last-child{margin-bottom:0}
#SaWriteOffModal .sdx-two{display:grid;grid-template-columns:1fr 1fr;gap:16px 18px}
@media(max-width:520px){#SaWriteOffModal .sdx-two{grid-template-columns:1fr}}

/* ── The history panel ──
   Drawn as a ledger, the way a balance sheet reads: one ruled row per
   movement, money columns right-aligned in a fixed-width face so the digits
   line up, a totals rule, and a closing balance under a double line. The
   closing figure is the batch's own remaining_stock — if the two ever
   disagree, something moved stock without recording it. */

#SaHistoryModal .sa-top{display:flex;align-items:baseline;gap:10px;flex-wrap:wrap;
   padding:14px 22px;background:#fbfcfb;border-bottom:1px solid #e6ebe8}
#SaHistoryModal .sa-top .p{font-size:14px;font-weight:700;color:#14241c}
#SaHistoryModal .sa-top .s{font-size:11.5px;color:#7b8a82}

#SaHistoryModal .sa-wrap{padding:18px 22px 22px}
#SaHistoryModal table.sa-led{width:100%;border-collapse:collapse;
   border:1.4px solid #cfd8d3;background:#fff;table-layout:fixed}
#SaHistoryModal table.sa-led th,
#SaHistoryModal table.sa-led td{border:1px solid #d9e0dc;padding:9px 12px;
   font-size:12.5px;color:#3a4a42;vertical-align:top}
#SaHistoryModal table.sa-led thead th{background:#eef2f0;font-size:10.5px;font-weight:700;
   letter-spacing:.5px;text-transform:uppercase;color:#55636d;text-align:left;
   border-bottom:1.4px solid #cfd8d3;white-space:nowrap}
#SaHistoryModal table.sa-led thead th.n{text-align:right}
#SaHistoryModal table.sa-led tbody tr:hover td{background:#f7faf8}

#SaHistoryModal table.sa-led .dt{white-space:nowrap;color:#14241c;font-weight:600}
#SaHistoryModal table.sa-led .pt{font-weight:600;color:#14241c;line-height:1.4}
#SaHistoryModal table.sa-led .pn{font-size:11px;color:#7b8a82;margin-top:3px;line-height:1.45}
#SaHistoryModal table.sa-led .n{text-align:right;white-space:nowrap;
   font-family:'JetBrains Mono',Menlo,Consolas,monospace}
#SaHistoryModal table.sa-led .n.pos{color:#1f7a44;font-weight:700}
#SaHistoryModal table.sa-led .n.neg{color:#d14343;font-weight:700}
#SaHistoryModal table.sa-led .n.bal{color:#14241c;font-weight:700;background:#fbfcfb}
#SaHistoryModal table.sa-led .nil{color:#c3ccc7}

/* The two rules an accounts sheet closes on.
   Named sa-close, not close: Bootstrap owns .close for the dismiss button in
   a modal header and floats it right, which collapsed this row to 9px. */
#SaHistoryModal table.sa-led tr.tot td{background:#eef2f0;font-weight:700;color:#14241c;
   border-top:1.4px solid #cfd8d3}
#SaHistoryModal table.sa-led tr.sa-close td{background:#f1f8f3;font-weight:700;color:#155e34;
   border-top:3px double #1f7a44;font-size:13px}
#SaHistoryModal table.sa-led tr.sa-close td.n{font-family:'JetBrains Mono',Menlo,Consolas,monospace;
   font-size:15px}

#SaHistoryModal .sa-foot{display:flex;align-items:center;justify-content:space-between;gap:12px;
   flex-wrap:wrap;margin-top:10px;font-size:11px;color:#7b8a82}
#SaHistoryModal .sa-tally{color:#1f7a44;font-weight:600}
#SaHistoryModal .sa-tally.off{color:#d14343}
#SaHistoryModal .sa-none{padding:40px;text-align:center;color:#7b8a82;font-size:13px}

/* Undo sits in the particulars cell, on the write-off it would take back. */
#SaHistoryModal .sa-undo{display:inline-flex;align-items:center;gap:5px;margin-top:6px;
   padding:3px 9px;border-radius:6px;background:#fdeceb;color:#d14343;border:1px solid #f3c9c6;
   text-decoration:none;font-size:11px;font-weight:600;
   transition:background-color .15s,color .15s}
#SaHistoryModal .sa-undo:hover{background:#d14343;color:#fff;border-color:#d14343}
#SaHistoryModal .sa-undo.busy{opacity:.5;pointer-events:none}
#SaHistoryModal .sa-was{display:inline-block;margin-top:6px;padding:3px 9px;border-radius:6px;
   background:#eef2f0;color:#7b8a82;font-size:11px;font-weight:600}
#SaHistoryModal .sa-uerr{font-size:11px;color:#d14343;margin-top:5px;font-weight:600}

/* The confirm step. Drawn inside the row rather than as a second modal:
   Bootstrap stacks backdrops badly, and asking right where the action is
   keeps the line being undone in view while the question is answered. */
#SaHistoryModal .sa-ask{margin-top:8px;border:1.4px solid #f3c9c6;background:#fdeceb;
   border-radius:8px;padding:10px 12px}
#SaHistoryModal .sa-ask .q{font-size:12px;font-weight:700;color:#b93636;line-height:1.45}
#SaHistoryModal .sa-ask .d{font-size:11px;color:#8a5f5c;margin-top:3px;line-height:1.45}
#SaHistoryModal .sa-ask .b{display:flex;gap:7px;margin-top:9px}
#SaHistoryModal .sa-ask .b a{display:inline-flex;align-items:center;gap:5px;padding:5px 11px;
   border-radius:6px;font-size:11.5px;font-weight:600;text-decoration:none;cursor:pointer}
#SaHistoryModal .sa-ask .b .yes{background:#d14343;color:#fff;border:1px solid #d14343}
#SaHistoryModal .sa-ask .b .yes:hover{background:#b93636}
#SaHistoryModal .sa-ask .b .no{background:#fff;color:#55636d;border:1px solid #e6ebe8}
#SaHistoryModal .sa-ask .b .no:hover{border-color:#c6d2cc;color:#14241c}
#SaHistoryModal .sa-ask.busy{opacity:.55;pointer-events:none}
#SaHistoryModal tr.gone .pt,#SaHistoryModal tr.gone .n{text-decoration:line-through;opacity:.55}

@media(max-width:900px){
   #saPage{padding:16px}
   #saPage .sdx-head{flex-direction:column}
}
</style>
<?php $filtered = !empty($data['name']) || !empty($data['batch_no']); ?>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx" id="saPage">

            <div class="sdx-head">
                <div>
                    <h1>Stock Adjustment</h1>
                    <div class="sdx-meta">
                        Write a batch down when material is damaged, leaked, expired or miscounted.
                        This screen only takes stock <strong>out</strong> — stock comes in through Add Incoming Material.
                    </div>
                </div>
                <div class="sdx-tools">
                    <a class="sdx-btn ghost sm" href="{{url('admin/add-incoming-material')}}">Add Incoming Material</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/entry/rfdm')}}">RFD Material</a>
                </div>
            </div>

            @if(Session::has('flash_message_error'))
                <div class="sdx-note bad">{!! session('flash_message_error') !!}</div>
            @endif
            @if(Session::has('flash_message_success'))
                <div class="sdx-note ok">{!! session('flash_message_success') !!}</div>
            @endif

            <div class="sdx-card">
                <div class="sdx-cb filters">
                    <form method="get" action="{{url('admin/stock-adjustment')}}">
                        <div class="sa-filters">
                            <div class="sdx-f">
                                <label for="f-name">Product</label>
                                <input type="text" class="sdx-in" id="f-name" name="name"
                                       placeholder="Search by name or code"
                                       value="{{ isset($data['name']) ? $data['name'] : '' }}">
                            </div>
                            <div class="sdx-f">
                                <label for="f-batch">Batch No.</label>
                                <input type="text" class="sdx-in" id="f-batch" name="batch_no"
                                       placeholder="Search by batch no."
                                       value="{{ isset($data['batch_no']) ? $data['batch_no'] : '' }}">
                            </div>
                            <div class="sdx-f">
                                <label for="f-show">Show</label>
                                <select name="show" id="f-show" class="sdx-in">
                                    <option value="">Batches with stock left</option>
                                    <option value="all" @if($data['show'] === 'all') selected @endif>All batches</option>
                                </select>
                            </div>
                            <div class="sdx-f">
                                <label>&nbsp;</label>
                                <div class="btns">
                                    <button type="submit" class="sdx-btn g"><i class="fa fa-search"></i> Filter</button>
                                    @if($filtered || $data['show'] === 'all')
                                        <a class="sdx-btn ghost" href="{{url('admin/stock-adjustment')}}">Clear</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="sdx-card">
                <div class="sdx-ch">
                    <div class="t"><span class="ix"><i class="fa fa-sliders"></i></span>
                        Batches In Stores
                        <small>newest first · History shows everything that has happened to a batch</small>
                    </div>
                    <span class="sdx-chip {{ $filtered ? 'warn' : 'mute' }}">
                        {{ $batches->total() }} {{ $batches->total() == 1 ? 'batch' : 'batches' }}{{ $filtered ? ' matched' : '' }}
                    </span>
                </div>
                <div class="sdx-cb">
                    <table class="sa-table">
                        <thead>
                            <tr>
                                <th width="11%">Received</th>
                                <th width="24%">Product</th>
                                <th width="14%">Batch No.</th>
                                <th width="16%">Left In Batch</th>
                                <th width="16%">Added By</th>
                                <th width="19%">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($batches as $batch)
                                <?php
                                    $received = (float) $batch->stock;
                                    $left     = (float) $batch->remaining_stock;
                                    $pct      = $received > 0 ? max(0, min(100, round(($left / $received) * 100))) : 0;
                                ?>
                                <tr>
                                    <td>
                                        <div class="sa-date">{{date('d M Y', strtotime($batch->incoming_date ?: $batch->created_at))}}</div>
                                        <div class="sa-sub">{{date('h:i A', strtotime($batch->created_at))}}</div>
                                    </td>
                                    <td>
                                        <div class="sa-name">{{$batch->product_name}}</div>
                                        <div class="sa-sub">{{$batch->product_code}}</div>
                                    </td>
                                    <td><span class="sa-batch">{{$batch->supplier_batch_no}}</span></td>
                                    <td>
                                        <div class="sa-qty {{ $left <= 0 ? 'spent' : '' }}">
                                            {{\App\ProductInventory::qty($left)}} <span class="sa-unit">Kg</span>
                                        </div>
                                        <div class="sa-bar"><i style="width:{{$pct}}%"></i></div>
                                        <div class="sa-sub">of {{\App\ProductInventory::qty($received)}} Kg received</div>
                                    </td>
                                    <td><div class="sa-sub" style="margin:0;font-weight:600;color:var(--ink2);font-size:12px">{{ $batch->addedby ? $batch->addedby->name : 'System' }}</div></td>
                                    <td>
                                        <div class="sa-acts">
                                            @if($left > 0)
                                                <a href="javascript:;" class="sdx-btn g sm SaWriteOff"
                                                   data-ref="inventory:{{$batch->id}}"
                                                   data-batch="{{$batch->supplier_batch_no}}"
                                                   data-product="{{$batch->product_name}}"
                                                   data-left="{{\App\ProductInventory::qty($left)}}">Write Off</a>
                                            @endif
                                            <a href="javascript:;" class="sdx-btn ghost sm SaHistory"
                                               data-ref="inventory:{{$batch->id}}"><i class="fa fa-history"></i> History</a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    @if(!count($batches))
                        <div class="sa-empty">
                            @if($filtered)
                                No batch matches this filter.
                                <a href="{{url('admin/stock-adjustment')}}">Clear it</a> to see everything.
                            @else
                                No RFD material is in stores.
                                <a href="{{url('admin/add-incoming-material')}}">Receive a batch</a> first.
                            @endif
                        </div>
                    @endif
                </div>
                @if($batches->lastPage() > 1)
                    <div class="sa-pager">
                        <span class="count">Showing {{$batches->firstItem()}}–{{$batches->lastItem()}} of {{$batches->total()}}</span>
                        {{$batches->appends(array_except($data, ['page']))->links()}}
                    </div>
                @endif
            </div>

        </div>
    </div>
</div>

<div class="modal fade sdx" id="SaWriteOffModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
                <h5 class="modal-title">Write Off From Batch <span id="SaBatchNo"></span></h5>
            </div>
            <form method="post" action="{{url('admin/stock-adjustment')}}" id="SaWriteOffForm">@csrf
                {{-- The batch is posted by reference, never by a table id, so a
                     production batch works here the day that source exists. --}}
                <input type="hidden" name="batch_ref" value="">
                <div class="modal-body">
                    <div class="sdx-two">
                        <div class="sdx-f">
                            <label>Product</label>
                            <div class="sdx-readonly" id="SaProduct"></div>
                        </div>
                        <div class="sdx-f">
                            <label>Left In Batch</label>
                            <div class="sdx-readonly"><strong id="SaLeft">0</strong> Kg</div>
                        </div>
                    </div>
                    <div class="sdx-two">
                        <div class="sdx-f">
                            <label for="sa-qty">Qty To Write Off (Kg) <span class="rq">*</span></label>
                            <input type="number" name="qty" class="sdx-in" id="sa-qty" min="0.001" step="0.001" placeholder="0" required>
                            <div class="sdx-hint" id="sa-qty-hint">This qty leaves the batch for good.</div>
                        </div>
                        <div class="sdx-f">
                            <label for="sa-date">Date <span class="rq">*</span></label>
                            <input type="date" name="adjustment_date" class="sdx-in" id="sa-date"
                                   value="{{date('Y-m-d')}}" required>
                        </div>
                    </div>
                    <div class="sdx-f">
                        <label for="sa-reason">Reason <span class="rq">*</span></label>
                        <select name="reason" class="sdx-in" id="sa-reason" required>
                            <option value="">— Select Reason —</option>
                            @foreach($reasons as $value => $label)
                                <option value="{{$value}}">{{$label}}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sdx-f">
                        <label for="sa-remarks">Remarks</label>
                        <textarea name="remarks" class="sdx-in" id="sa-remarks" rows="2"
                                  placeholder="What happened — required when the reason is Other"></textarea>
                    </div>
                    <div class="sdx-note" style="margin:16px 0 0">
                        Stock only comes out here. It is recorded against this batch in the stock ledger
                        with the reason and your name, and shows up under History.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="sdx-btn ghost" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="sdx-btn g" id="SaWriteOffSubmit">Write It Off</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="SaHistoryModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
                <h5 class="modal-title">Batch History — <span id="SaHistBatch"></span></h5>
            </div>
            <div class="modal-body" id="SaHistBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script type="text/javascript">
/* ══════════════ Write off ══════════════
   The dialog caps the qty at what the batch holds, but the server re-reads
   the batch under a lock before it writes anything down — the figure here is
   however many minutes old and a dispatch may have taken stock out since. */
var SA_SAVING = false;

$(document).on('click', '#saPage .SaWriteOff', function(){
    var $b = $(this);

    SA_SAVING = false;
    $('#SaWriteOffForm [name=batch_ref]').val($b.data('ref'));
    $('#SaBatchNo').text($b.data('batch'));
    $('#SaProduct').text($b.data('product'));
    $('#SaLeft').text($b.data('left'));
    $('#sa-qty').val('').attr('max', $b.data('left'));
    $('#sa-reason').val('');
    $('#sa-remarks').val('');
    $('#SaWriteOffSubmit').prop('disabled', false).text('Write It Off');
    $('#SaWriteOffModal').modal('show');
});

/* Remarks are what the reason does not say, so Other insists on them. */
$(document).on('change', '#sa-reason', function(){
    var other = $(this).val() === 'Other';

    $('#sa-remarks').prop('required', other)
        .attr('placeholder', other ? 'Say what the reason is' : 'Optional');
});

$(document).on('input', '#sa-qty', function(){
    var left = parseFloat($('#SaLeft').text());
    var qty  = parseFloat($(this).val());

    $(this).toggleClass('has-err', !isNaN(qty) && qty > left);
    $('#sa-qty-hint').html(!isNaN(qty) && qty > left
        ? '<span style="color:#d14343">Only ' + left + ' Kg is left in this batch.</span>'
        : 'This qty leaves the batch for good.');
});

/* Writing stock off cannot be undone from here, so it goes exactly once. */
$(document).on('submit', '#SaWriteOffForm', function(){
    if (SA_SAVING) { return false; }

    SA_SAVING = true;
    $('#SaWriteOffSubmit').prop('disabled', true).text('Saving…');
    $('.loadingDiv').show();

    return true;
});

/* ══════════════ History ══════════════
   Everything that has happened to one batch, oldest first, with a running
   balance so the last line is what it holds today. */
function saEsc(v){
    return $('<div>').text(v === null || v === undefined ? '' : v).html();
}

/** "2026-11-17" reads as "17 Nov 2026"; anything else is left alone. */
function saDate(v){
    var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(v || '');

    if (!m) { return saEsc(v); }

    var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

    return parseInt(m[3], 10) + ' ' + months[parseInt(m[2], 10) - 1] + ' ' + m[1];
}

$(document).on('click', '#saPage .SaHistory', function(){
    var ref = $(this).data('ref');

    $('#SaHistBatch').text('');
    $('#SaHistBody').html('<div style="padding:40px;text-align:center;color:#7b8a82;font-size:13px">Loading…</div>');
    $('#SaHistoryModal').modal('show');

    $.get('/admin/stock-adjustment/history', { batch_ref: ref }, function(res){
        $('#SaHistBatch').text(res.batch_no);

        var html = '<div class="sa-top">'
                 +   '<span class="p">' + saEsc(res.product) + '</span>'
                 +   '<span class="s">Batch ' + saEsc(res.batch_no)
                 +     ' &middot; ' + saEsc(res.source) + '</span>'
                 + '</div>';

        if (!res.rows.length) {
            $('#SaHistBody').html(html + '<div class="sa-none">Nothing recorded yet.</div>');
            return;
        }

        var totalIn = 0, totalOut = 0;

        html += '<div class="sa-wrap"><table class="sa-led">'
             +    '<thead><tr>'
             +      '<th width="16%">Date</th>'
             +      '<th>Particulars</th>'
             +      '<th class="n" width="15%">In (Kg)</th>'
             +      '<th class="n" width="15%">Out (Kg)</th>'
             +      '<th class="n" width="17%">Balance (Kg)</th>'
             +    '</tr></thead><tbody>';

        $.each(res.rows, function(_, r){
            totalIn  += r['in'];
            totalOut += r.out;

            // Whatever else is worth knowing about this line, under it.
            var notes = [];
            if (r.note) { notes.push(saEsc(r.note)); }
            if (r.who)  { notes.push('by ' + saEsc(r.who)); }

            /* A write-off can be taken back while nothing has taken it
               back yet; once it has, the row is struck through so both the
               mistake and the correction stay readable. */
            var tail = '';

            if (r.undo_id) {
                tail = '<a href="javascript:;" class="sa-undo" data-ledger="' + r.undo_id + '"'
                     + ' data-qty="' + r.out + '"><i class="fa fa-undo"></i> Undo this write-off</a>';
            } else if (r.undone) {
                tail = '<span class="sa-was">Undone</span>';
            }

            html += '<tr' + (r.undone ? ' class="gone"' : '') + '>'
                 +    '<td class="dt">' + saDate(r.on) + '</td>'
                 +    '<td><div class="pt">' + saEsc(r.what) + '</div>'
                 +        (notes.length ? '<div class="pn">' + notes.join(' &middot; ') + '</div>' : '')
                 +        tail
                 +    '</td>'
                 +    '<td class="n pos">' + (r['in'] > 0 ? r['in'].toFixed(3) : '<span class="nil">&mdash;</span>') + '</td>'
                 +    '<td class="n neg">' + (r.out > 0 ? r.out.toFixed(3) : '<span class="nil">&mdash;</span>') + '</td>'
                 +    '<td class="n bal">' + r.balance.toFixed(3) + '</td>'
                 +  '</tr>';
        });

        totalIn  = Math.round(totalIn * 1000) / 1000;
        totalOut = Math.round(totalOut * 1000) / 1000;

        html += '<tr class="tot">'
             +    '<td></td><td>Total</td>'
             +    '<td class="n">' + totalIn.toFixed(3) + '</td>'
             +    '<td class="n">' + totalOut.toFixed(3) + '</td>'
             +    '<td class="n"></td>'
             +  '</tr>'
             +  '<tr class="sa-close">'
             +    '<td></td><td colspan="3">Closing balance &mdash; still in stores</td>'
             +    '<td class="n">' + res.remaining.toFixed(3) + '</td>'
             +  '</tr>'
             +  '</tbody></table>';

        /* The ledger has to come out at the batch's own figure. If it does
           not, something moved stock without writing a line, and saying so
           here is better than quietly showing a wrong total. */
        var ledger = Math.round((totalIn - totalOut) * 1000) / 1000;
        var agrees = Math.abs(ledger - res.remaining) < 0.001;

        html += '<div class="sa-foot">'
             +    '<span>In less Out, against what the batch holds today.</span>'
             +    '<span class="sa-tally' + (agrees ? '' : ' off') + '">'
             +      (agrees ? '\u2713 Tallies' : '\u26A0 Off by ' + (ledger - res.remaining).toFixed(3) + ' Kg')
             +    '</span>'
             +  '</div></div>';

        $('#SaHistBody').html(html);
    }).fail(function(){
        $('#SaHistBody').html('<div style="padding:40px;text-align:center;color:#d14343;font-size:13px">'
            + 'That history could not be loaded.</div>');
    });
});

/* ══════════════ Undo a write-off ══════════════
   The qty goes back into the batch it came off. Both lines stay in the
   ledger — the write-off and the line that took it back — because a stock
   book that can be edited after the fact records nothing.

   Asked first, because it moves stock. The question is drawn into the row
   instead of a second modal: Bootstrap stacks backdrops badly, and this way
   the line being undone stays in view while it is answered. */
var SA_UNDOING = false;

$(document).on('click', '#SaHistBody .sa-undo', function(){
    if (SA_UNDOING) { return; }

    var $b    = $(this);
    var batch = $('#SaHistBatch').text();

    // One question at a time.
    $('#SaHistBody .sa-ask').remove();
    $('#SaHistBody .sa-undo').show();
    $b.hide();

    $b.after(
        '<div class="sa-ask" data-ledger="' + $b.data('ledger') + '">'
      +   '<div class="q">Undo this write-off?</div>'
      +   '<div class="d">' + $b.data('qty') + ' Kg goes back into batch ' + saEsc(batch) + '. '
      +     'The write-off stays on the record with the line that took it back.</div>'
      +   '<div class="b">'
      +     '<a class="yes"><i class="fa fa-undo"></i> Yes, undo it</a>'
      +     '<a class="no">Cancel</a>'
      +   '</div>'
      + '</div>'
    );

    // The panel scrolls, and a question nobody can see is not a question.
    var $box = $b.next('.sa-ask');
    var $pane = $('#SaHistBody').closest('.modal-body');

    if ($box.length && $pane.length) {
        var below = $box[0].getBoundingClientRect().bottom - $pane[0].getBoundingClientRect().bottom;

        if (below > -8) {
            $pane.animate({ scrollTop: $pane.scrollTop() + below + 16 }, 180);
        }
    }
});

$(document).on('click', '#SaHistBody .sa-ask .no', function(){
    $(this).closest('.sa-ask').prev('.sa-undo').show().end().remove();
});

$(document).on('click', '#SaHistBody .sa-ask .yes', function(){
    if (SA_UNDOING) { return; }

    var $ask = $(this).closest('.sa-ask');

    SA_UNDOING = true;
    $ask.addClass('busy').find('.q').html('<i class="fa fa-spinner fa-spin"></i> Undoing…');
    $('.loadingDiv').show();

    $.ajax({
        url: '/admin/stock-adjustment/undo',
        type: 'POST',
        data: { ledger_id: $ask.data('ledger') },
        success: function(res){
            // The listing behind this has to redraw too — the batch now
            // holds more than the row says.
            window.location.href = res.url;
        },
        error: function(xhr){
            SA_UNDOING = false;
            $('.loadingDiv').hide();

            var $btn = $ask.prev('.sa-undo');
            $ask.remove();
            $btn.show().closest('td').find('.sa-uerr').remove();
            $btn.after('<div class="sa-uerr">'
                + ((xhr.responseJSON && xhr.responseJSON.message) || 'That could not be undone.')
                + '</div>');
        }
    });
});

</script>
@stop
