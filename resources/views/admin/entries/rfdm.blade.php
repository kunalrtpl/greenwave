@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
<style>
/* ══════════════ Ready For Dispatch Material ══════════════
   The register of RFD batches in stores — a plain paginated Laravel table,
   so the filters sit in their own bar above the list rather than inside the
   thead, which is the only place the old DataTable plugin could bind them.

   Allowed For is editable straight from the list: each flag is a pill the
   stores desk clicks. */

#rfPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#rfPage .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}
#rfPage .sdx-cb{padding:0}
#rfPage .sdx-cb.filters{padding:18px 22px}

/* ── Filter bar ── */
#rfPage .rf-filters{display:grid;grid-template-columns:1.3fr 1fr 1.2fr auto;gap:14px 16px;align-items:end}
#rfPage .rf-filters .btns{display:flex;gap:8px}
@media(max-width:900px){#rfPage .rf-filters{grid-template-columns:1fr}}

/* ── The table ── */
#rfPage table.rf-table{width:100%;border-collapse:separate;border-spacing:0;margin:0}
#rfPage table.rf-table>thead>tr>th{
   background:#f4f6f5;font-size:11px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:11px 16px;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line);text-align:left;white-space:nowrap}
#rfPage table.rf-table>thead>tr>th:last-child{border-right:none}
#rfPage table.rf-table>tbody>tr>td{
   padding:12px 16px;border-bottom:1px solid var(--line2);border-right:1px solid var(--line2);
   font-size:13px;vertical-align:middle;background:#fff}
#rfPage table.rf-table>tbody>tr>td:last-child{border-right:none}
#rfPage table.rf-table>tbody>tr:hover>td{background:var(--gsoft2)}
#rfPage table.rf-table>tbody>tr:last-child>td{border-bottom:none}

/* ── What a row says ── */
#rfPage .rf-date{font-weight:600;color:var(--ink);line-height:1.3}
#rfPage .rf-name{font-weight:600;color:var(--ink);line-height:1.35}
#rfPage .rf-sub{font-size:11px;color:var(--muted);margin-top:2px}
#rfPage .rf-sub.strong{color:var(--ink2);font-weight:600;font-size:12px;margin:0}
#rfPage .rf-batch{font-family:var(--mono);font-size:13px;font-weight:600;color:var(--ink)}
#rfPage .rf-remark{font-size:12px;color:var(--ink2);line-height:1.4;max-width:240px}
#rfPage .rf-qty{font-family:var(--mono);font-size:15px;font-weight:700;color:var(--gd);line-height:1.2}
#rfPage .rf-qty.spent{color:var(--muted)}
#rfPage .rf-unit{font-size:10.5px;font-weight:600;color:var(--muted)}
#rfPage .rf-bar{height:4px;border-radius:4px;background:var(--line);overflow:hidden;margin:6px 0 3px;max-width:120px}
#rfPage .rf-bar>i{display:block;height:100%;background:var(--g)}
#rfPage .rf-empty{padding:44px 24px;text-align:center;color:var(--muted);font-size:13px}

/* ── Allowed For: two pills you click to flip ── */
#rfPage .rf-pills{display:flex;flex-direction:column;gap:6px;align-items:flex-start}
#rfPage .rf-pill{display:inline-flex;align-items:center;gap:6px;padding:4px 11px;border-radius:30px;
   font-size:11.5px;font-weight:600;white-space:nowrap;text-decoration:none;cursor:pointer;
   background:#f4f6f5;border:1.4px solid var(--line);color:var(--muted);
   transition:background-color .15s,color .15s,border-color .15s,opacity .15s}
#rfPage .rf-pill:hover{border-color:#c6d2cc;color:var(--ink2);text-decoration:none}
#rfPage .rf-pill.on{background:var(--gsoft);border-color:#cfe6d8;color:var(--gd)}
#rfPage .rf-pill.on:hover{background:#d9ebe0;color:var(--gd)}
#rfPage .rf-pill.busy{opacity:.45;pointer-events:none}
#rfPage .rf-pill i{font-size:10px}

/* ── Pagination ── */
#rfPage .rf-pager{padding:14px 22px;border-top:1px solid var(--line2);
   display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
#rfPage .rf-pager .count{font-size:12.5px;color:var(--muted)}
#rfPage .rf-pager .pagination{margin:0}
#rfPage .rf-pager .pagination>li>a,#rfPage .rf-pager .pagination>li>span{
   border:1px solid var(--line);color:var(--ink2);font-size:12.5px;padding:5px 11px;margin-left:4px;border-radius:7px!important}
#rfPage .rf-pager .pagination>li>a:hover{background:var(--gsoft);border-color:#cfe6d8;color:var(--gd)}
#rfPage .rf-pager .pagination>.active>a,#rfPage .rf-pager .pagination>.active>span,
#rfPage .rf-pager .pagination>.active>a:hover,#rfPage .rf-pager .pagination>.active>span:hover{
   background:var(--g);border-color:var(--g);color:#fff}
#rfPage .rf-pager .pagination>.disabled>span{color:#c3ccc7;background:#fafbfa}

/* ── Delete ──
   Live only while nothing has used the batch. When something has, the button
   stays on screen but dead, because an action that silently disappears
   leaves the desk wondering whether it ever existed. Hovering it says why. */
#rfPage .rf-del{display:inline-flex;align-items:center;justify-content:center;gap:6px;
   padding:6px 12px;border-radius:7px;background:var(--redS);color:var(--red);border:1px solid #f3c9c6;
   text-decoration:none;font-size:12.5px;font-weight:600;white-space:nowrap;
   transition:background-color .15s,color .15s,border-color .15s}
#rfPage .rf-del:hover{background:var(--red);color:#fff;border-color:var(--red)}
#rfPage .rf-del.off{background:#f4f6f5;border-color:var(--line);color:#b6c0ba;cursor:not-allowed}
#rfPage .rf-del.off:hover{background:#f4f6f5;border-color:var(--line);color:#b6c0ba}

/* Parented to <body> and positioned fixed, so it is never clipped by the
   card and never lands relative to a positioned layout wrapper. */
#rfTip{position:fixed;z-index:10060;display:none;max-width:260px;
   background:#14241c;color:#fff;border-radius:9px;padding:9px 12px;font-size:12px;line-height:1.5;
   box-shadow:0 10px 30px rgba(20,36,28,.3)}

/* A toast for the flag changes, so a click is never silent. */
#rfToast{position:fixed;right:22px;bottom:22px;z-index:10050;display:none;max-width:340px;
   background:#14241c;color:#fff;border-radius:9px;padding:12px 16px;font-size:12.5px;line-height:1.45;
   box-shadow:0 10px 30px rgba(20,36,28,.28)}
#rfToast.bad{background:#b93636}

@media(max-width:900px){
   #rfPage{padding:16px}
   #rfPage .sdx-head{flex-direction:column}
   #rfPage table.rf-table>tbody>tr>td,#rfPage table.rf-table>thead>tr>th{padding-left:12px;padding-right:12px}
}
</style>
<?php $filtered = !empty($data['name']) || !empty($data['batch_no']) || !empty($data['allowed_for']); ?>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx" id="rfPage">

            <div class="sdx-head">
                <div>
                    <h1>Ready For Dispatch Material</h1>
                    <div class="sdx-meta">
                        Every RFD batch received into stores. <strong>Allowed For</strong> decides which
                        dropdowns a batch is offered on — click a pill to change it without leaving this list.
                    </div>
                </div>
                <div class="sdx-tools">
                    <a class="sdx-btn g sm" href="{{url('admin/add-incoming-material')}}"><i class="fa fa-plus"></i> Add Incoming Material</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/sample-dispatch/create')}}">Sample Dispatch</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/po-dispatch-planning')}}">PO Dispatch Planning</a>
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
                    {{-- The filter keeps what was typed into it, so it is always
                         readable what the list on screen is filtered by. --}}
                    <form method="get" action="{{url('admin/entry/rfdm')}}">
                        <div class="rf-filters">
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
                                <label for="f-allowed">Allowed For</label>
                                <select name="allowed_for" id="f-allowed" class="sdx-in">
                                    @php
                                        $usageOptions = [
                                            ''            => 'All batches',
                                            'sample'      => 'On the sample list',
                                            'no_sample'   => 'Held back from samples',
                                            'dispatch'    => 'On the dispatch list',
                                            'no_dispatch' => 'Held back from dispatch',
                                        ];
                                    @endphp
                                    @foreach($usageOptions as $value => $label)
                                        <option value="{{$value}}"
                                            @if(isset($data['allowed_for']) && $data['allowed_for'] === $value && $value !== '') selected @endif>
                                            {{$label}}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="sdx-f">
                                <label>&nbsp;</label>
                                <div class="btns">
                                    <button type="submit" class="sdx-btn g"><i class="fa fa-search"></i> Filter</button>
                                    @if($filtered)
                                        <a class="sdx-btn ghost" href="{{url('admin/entry/rfdm')}}">Clear</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="sdx-card">
                <div class="sdx-ch">
                    <div class="t"><span class="ix"><i class="fa fa-cubes"></i></span>
                        Batches In Stores
                        <small>newest first · the bar shows how much of each batch is left</small>
                    </div>
                    <span class="sdx-chip {{ $filtered ? 'warn' : 'mute' }}">
                        {{ $batches->total() }} {{ $batches->total() == 1 ? 'batch' : 'batches' }}{{ $filtered ? ' matched' : '' }}
                    </span>
                </div>
                <div class="sdx-cb">
                    <table class="rf-table">
                        <thead>
                            <tr>
                                <th width="11%">Received</th>
                                <th width="20%">Product</th>
                                <th width="13%">Left In Batch</th>
                                <th width="12%">Batch No.</th>
                                <th width="17%">Allowed For</th>
                                <th width="14%">Remarks</th>
                                <th width="9%">Added By</th>
                                <th width="8%">Delete</th>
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
                                        <div class="rf-date">{{date('d M Y', strtotime($batch->created_at))}}</div>
                                        <div class="rf-sub">{{date('h:i A', strtotime($batch->created_at))}}</div>
                                    </td>
                                    <td>
                                        <div class="rf-name">{{$batch->product_name}}</div>
                                        <div class="rf-sub">{{$batch->product_code}}</div>
                                    </td>
                                    <td>
                                        <div class="rf-qty {{ $left <= 0 ? 'spent' : '' }}">
                                            {{\App\ProductInventory::qty($left)}} <span class="rf-unit">Kg</span>
                                        </div>
                                        <div class="rf-bar"><i style="width:{{$pct}}%"></i></div>
                                        <div class="rf-sub">of {{\App\ProductInventory::qty($received)}} Kg received</div>
                                    </td>
                                    <td><span class="rf-batch">{{$batch->supplier_batch_no}}</span></td>
                                    {{--
                                       Each pill flips one flag on this batch. Deliberately not behind a
                                       confirmation: the flag only decides whether the batch is offered
                                       on a dropdown from now on, and anything already dispatched out of
                                       it keeps resolving either way.
                                    --}}
                                    <td>
                                        <div class="rf-pills">
                                            @foreach([
                                                'used_in_sample'         => 'Sample',
                                                'used_in_dispatch_order' => 'Dispatch Order',
                                            ] as $field => $label)
                                                <?php $on = !empty($batch->{$field}); ?>
                                                <a href="javascript:;"
                                                   class="rf-pill {{ $on ? 'on' : '' }}"
                                                   data-id="{{$batch->id}}"
                                                   data-field="{{$field}}"
                                                   data-next="{{ $on ? 0 : 1 }}"
                                                   title="{{ $on ? 'Click to hold this batch back' : 'Click to allow this batch' }}">
                                                    <i class="fa {{ $on ? 'fa-check' : 'fa-ban' }}"></i> {{$label}}
                                                </a>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td>
                                        @if(trim((string) $batch->remarks) !== '')
                                            <div class="rf-remark">{{$batch->remarks}}</div>
                                        @else
                                            <span class="rf-sub">—</span>
                                        @endif
                                    </td>
                                    <td><div class="rf-sub strong">{{ $batch->addedby ? $batch->addedby->name : 'System' }}</div></td>
                                    {{--
                                       Deleting a batch takes back the stock it credited and
                                       reverses its ledger line, so it is only offered while
                                       nothing has used the batch. The server re-checks under
                                       a lock, so this button is a convenience, not the guard.
                                    --}}
                                    <?php $why = isset($blocked[$batch->id]) ? $blocked[$batch->id] : null; ?>
                                    <td>
                                        @if($why)
                                            <span class="rf-del off" data-why="{{$why}}">
                                                <i class="fa fa-lock"></i> Delete
                                            </span>
                                        @else
                                            <a href="javascript:;" class="rf-del RfDelete"
                                               data-id="{{$batch->id}}"
                                               data-batch="{{$batch->supplier_batch_no}}"
                                               data-qty="{{\App\ProductInventory::qty($batch->stock)}}"
                                               data-product="{{$batch->product_name}}">
                                                <i class="fa fa-trash"></i> Delete
                                            </a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    @if(!count($batches))
                        <div class="rf-empty">
                            @if($filtered)
                                No batch matches this filter.
                                <a href="{{url('admin/entry/rfdm')}}">Clear it</a> to see everything.
                            @else
                                No RFD material has been received yet.
                                <a href="{{url('admin/add-incoming-material')}}">Add the first batch</a>.
                            @endif
                        </div>
                    @endif
                </div>
                @if($batches->lastPage() > 1)
                    <div class="rf-pager">
                        <span class="count">
                            Showing {{$batches->firstItem()}}–{{$batches->lastItem()}} of {{$batches->total()}}
                        </span>
                        {{-- page comes from the pager itself; appending it would pin page 1. --}}
                        {{$batches->appends(array_except($data, ['page']))->links()}}
                    </div>
                @endif
            </div>

        </div>
    </div>
</div>

<div id="rfToast"></div>
<div id="rfTip"></div>

<div class="modal fade" id="RfDeleteModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-sm" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
                <h5 class="modal-title">Delete this batch?</h5>
            </div>
            <div class="modal-body">
                <p id="RfDeleteText" style="margin-bottom:10px"></p>
                <p class="text-muted" style="font-size:12px;margin-bottom:0">
                    The qty it credited is taken back out of stock and its ledger entry is reversed.
                    This cannot be undone.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <form method="post" action="" id="RfDeleteForm" style="display:inline">@csrf
                    <button type="submit" class="btn btn-danger" id="RfDeleteConfirm">Yes, delete it</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script type="text/javascript">
/* ══════════════ Allowed For ══════════════
   A pill flips one flag on one batch. No confirmation: the flag only decides
   whether the batch is offered on a dropdown from now on, and anything
   already dispatched out of it keeps resolving either way — so the worst a
   stray click does is hide a batch until it is clicked again.

   The pill is redrawn from what the server says it saved, never from what
   was clicked, so the list cannot drift away from the database. */

var rfToastTimer = null;

function rfToast(message, bad){
    clearTimeout(rfToastTimer);

    $('#rfToast').text(message).toggleClass('bad', !!bad).fadeIn(120);

    rfToastTimer = setTimeout(function(){ $('#rfToast').fadeOut(200); }, 3200);
}

/* ══════════════ Why a batch cannot be deleted ══════════════
   The dead button says what is holding the batch on hover. One panel on
   <body> follows whichever button is hovered. */
$(document).on('mouseenter', '#rfPage .rf-del.off', function(){
    var why = $(this).attr('data-why');

    if (!why) { return; }

    var $tip = $('#rfTip').appendTo('body').text(why).show();
    var box  = this.getBoundingClientRect();
    var top  = box.bottom + 7;

    if (box.bottom + $tip.outerHeight() + 16 > window.innerHeight) {
        top = Math.max(8, box.top - $tip.outerHeight() - 7);
    }

    $tip.css({
        top:  top,
        left: Math.max(8, Math.min(box.left, window.innerWidth - $tip.outerWidth() - 12))
    });
});

$(document).on('mouseleave', '#rfPage .rf-del.off', function(){
    $('#rfTip').hide();
});

/* ══════════════ Delete ══════════════
   Confirmed first — it takes stock back out and cannot be undone — and
   submitted once, however many times the button is pressed. */
var RF_DELETING = false;

$(document).on('click', '#rfPage .RfDelete', function(){
    var $b = $(this);

    RF_DELETING = false;
    $('#RfDeleteText').text(
        'Batch ' + $b.data('batch') + ' of ' + $b.data('product')
        + ' (' + $b.data('qty') + ' Kg) will be removed.'
    );
    $('#RfDeleteForm').attr('action', '{{url('admin/delete-osp-entry')}}/' + $b.data('id'));
    $('#RfDeleteConfirm').prop('disabled', false).text('Yes, delete it');
    $('#RfDeleteModal').modal('show');
});

$(document).on('submit', '#RfDeleteForm', function(){
    if (RF_DELETING) { return false; }

    RF_DELETING = true;
    $('#RfDeleteConfirm').prop('disabled', true).text('Deleting…');
    $('.loadingDiv').show();
});

$(document).on('click', '#rfPage .rf-pill', function(){
    var $pill = $(this);
    var next  = parseInt($pill.data('next'), 10) ? 1 : 0;

    // One request per pill at a time.
    $pill.addClass('busy');

    $.ajax({
        url: '/admin/inventory/batch-usage',
        type: 'POST',
        data: { id: $pill.data('id'), field: $pill.data('field'), value: next },
        success: function(res){
            var on = !!res.value;

            $pill.removeClass('busy')
                 .toggleClass('on', on)
                 .data('next', on ? 0 : 1)
                 .attr('title', on ? 'Click to hold this batch back' : 'Click to allow this batch')
                 .find('i').attr('class', on ? 'fa fa-check' : 'fa fa-ban');

            rfToast(res.message);
        },
        error: function(xhr){
            // Nothing was saved, so the pill is left exactly as it was.
            $pill.removeClass('busy');
            rfToast((xhr.responseJSON && xhr.responseJSON.message) || 'That could not be changed.', true);
        }
    });
});
</script>
@stop
