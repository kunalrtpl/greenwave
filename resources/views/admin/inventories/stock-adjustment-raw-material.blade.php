@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
@include('admin.inventories.partials.stock-adjustment-styles')
<?php $filtered = !empty($data['name']) || !empty($data['batch_no']); ?>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx adj" id="rsPage">

            <div class="sdx-head">
                <div>
                    <h1>Raw Material <span style="font-weight:500;color:var(--muted)">(Stock Adjustment)</span></h1>
                    <div class="sdx-meta">
                        Write a batch down when material is damaged, leaked, expired or miscounted.
                        This screen only takes stock <strong>out</strong> — stock comes in through Add Incoming Material.
                    </div>
                </div>
                <div class="sdx-tools">
                    <a class="sdx-btn ghost sm" href="{{url('admin/add-incoming-material')}}">Add Incoming Material</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/incoming-entries/raw-material')}}">Raw Material Entries</a>
                </div>
            </div>

            {{-- The three books the desk writes stock off in. Raw material is
                 held in batches like finished product, so this tab lists
                 batches rather than a pool the way packing does. --}}
            <div class="adj-tabs">
                <a href="{{url('admin/stock-adjustment/finished-products')}}">
                    <i class="fa fa-cube"></i> Finished Product Batches
                </a>
                <a href="{{url('admin/stock-adjustment/packing-material')}}">
                    <i class="fa fa-archive"></i> Packing Material
                </a>
                <a class="on" href="{{url('admin/stock-adjustment/raw-material')}}">
                    <i class="fa fa-flask"></i> Raw Material
                </a>
            </div>

            @if(Session::has('flash_message_error'))
                <div class="sdx-note bad">{!! session('flash_message_error') !!}</div>
            @endif
            @if(Session::has('flash_message_success'))
                <div class="sdx-note ok">{!! session('flash_message_success') !!}</div>
            @endif

            <div class="sdx-card">
                <div class="sdx-cb filters">
                    <form method="get" action="{{url('admin/stock-adjustment/raw-material')}}">
                        <div class="sa-filters">
                            <div class="sdx-f">
                                <label for="f-name">Raw Material</label>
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
                                        <a class="sdx-btn ghost" href="{{url('admin/stock-adjustment/raw-material')}}">Clear</a>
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
                                <th width="13%">Received</th>
                                <th width="22%">Raw Material</th>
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
                                    // The supplier's number is what the desk quotes; ours is
                                    // the fallback for material that arrived without one.
                                    $batchNo  = $batch->supplier_batch_no ?: $batch->batch_no;
                                ?>
                                <tr>
                                    <td>
                                        {{--
                                           The day the material arrived, which is what the list is
                                           ordered by. The entry date is shown under it only when
                                           the two differ — a backdated entry otherwise read as
                                           "25 Nov, 10:55 AM" with a time from a different day.
                                        --}}
                                        <?php
                                            $arrived = $batch->incoming_date ?: $batch->created_at;
                                            $entered = date('Y-m-d', strtotime($batch->created_at));
                                        ?>
                                        <div class="sa-date">{{date('d M Y', strtotime($arrived))}}</div>
                                        @if(date('Y-m-d', strtotime($arrived)) !== $entered)
                                            <div class="sa-sub">entered {{date('j M', strtotime($entered))}}</div>
                                        @else
                                            <div class="sa-sub">{{date('h:i A', strtotime($batch->created_at))}}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="sa-name">{{$batch->material_name}}</div>
                                        <div class="sa-sub">{{$batch->coding}}</div>
                                    </td>
                                    <td><span class="sa-batch">{{$batchNo}}</span></td>
                                    <td>
                                        <div class="sa-qty {{ $left <= 0 ? 'spent' : '' }}">
                                            {{\App\RawMaterialStockLedger::formatQty($left)}} <span class="sa-unit">Kg</span>
                                        </div>
                                        <div class="sa-bar"><i style="width:{{$pct}}%"></i></div>
                                        <div class="sa-sub">of {{\App\RawMaterialStockLedger::formatQty($received)}} Kg received</div>
                                    </td>
                                    <td><div class="sa-sub" style="margin:0;font-weight:600;color:var(--ink2);font-size:12px">{{ $batch->addedby ? $batch->addedby->name : 'System' }}</div></td>
                                    <td>
                                        <div class="sa-acts">
                                            @if($left > 0)
                                                <a href="javascript:;" class="sdx-btn g sm RsWriteOff"
                                                   data-id="{{$batch->id}}"
                                                   data-batch="{{$batchNo}}"
                                                   data-material="{{$batch->material_name}}"
                                                   data-left="{{\App\RawMaterialStockLedger::formatQty($left)}}">Write Off</a>
                                            @endif
                                            <a href="javascript:;" class="sdx-btn ghost sm RmHistory"
                                               data-id="{{$batch->id}}"><i class="fa fa-history"></i> History</a>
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
                                <a href="{{url('admin/stock-adjustment/raw-material')}}">Clear it</a> to see everything.
                            @else
                                No raw material is in stores.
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

<div class="modal fade sdx adj-dialog" id="RsWriteOffModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
                <h5 class="modal-title">Write Off From Batch <span id="RsBatchNo"></span></h5>
            </div>
            <form method="post" action="{{url('admin/stock-adjustment/raw-material')}}" id="RsWriteOffForm">@csrf
                <input type="hidden" name="batch_id" value="">
                <div class="modal-body">
                    <div class="sdx-two">
                        <div class="sdx-f">
                            <label>Raw Material</label>
                            <div class="sdx-readonly" id="RsMaterial"></div>
                        </div>
                        <div class="sdx-f">
                            <label>Left In Batch</label>
                            <div class="sdx-readonly"><strong id="RsLeft">0</strong> Kg</div>
                        </div>
                    </div>
                    <div class="sdx-two">
                        <div class="sdx-f">
                            <label for="rs-qty">Qty To Write Off (Kg) <span class="rq">*</span></label>
                            <input type="number" name="qty" class="sdx-in" id="rs-qty" min="0.001" step="0.001" placeholder="0" required>
                            <div class="sdx-hint" id="rs-qty-hint">This qty leaves the batch for good.</div>
                        </div>
                        <div class="sdx-f">
                            <label for="rs-date">Date <span class="rq">*</span></label>
                            <input type="date" name="adjustment_date" class="sdx-in" id="rs-date"
                                   value="{{date('Y-m-d')}}" required>
                        </div>
                    </div>
                    <div class="sdx-f">
                        <label for="rs-reason">Reason <span class="rq">*</span></label>
                        <select name="reason" class="sdx-in" id="rs-reason" required>
                            <option value="">— Select Reason —</option>
                            @foreach($reasons as $value => $label)
                                <option value="{{$value}}">{{$label}}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sdx-f">
                        <label for="rs-remarks">Remarks</label>
                        <textarea name="remarks" class="sdx-in" id="rs-remarks" rows="2"
                                  placeholder="What happened — required when the reason is Other"></textarea>
                    </div>
                    <div class="sdx-note" style="margin:16px 0 0">
                        Stock only comes out here. It is recorded against this batch in the raw material
                        ledger with the reason and your name, and shows up under History.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="sdx-btn ghost" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="sdx-btn g" id="RsWriteOffSubmit">Write It Off</button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('admin.inventories.partials.raw-material-history-modal', ['canUndo' => true])
</div>

<script type="text/javascript">
/* ══════════════ Write off ══════════════
   The dialog caps the qty at what the batch holds, but the server re-reads
   the batch under a lock before it writes anything down — the figure here is
   however many minutes old and production may have drawn on it since. */
var RS_SAVING = false;

$(document).on('click', '#rsPage .RsWriteOff', function(){
    var $b = $(this);

    RS_SAVING = false;
    $('#RsWriteOffForm [name=batch_id]').val($b.data('id'));
    $('#RsBatchNo').text($b.data('batch'));
    $('#RsMaterial').text($b.data('material'));
    $('#RsLeft').text($b.data('left'));
    $('#rs-qty').val('').attr('max', $b.data('left'));
    $('#rs-reason').val('');
    $('#rs-remarks').val('');
    $('#RsWriteOffSubmit').prop('disabled', false).text('Write It Off');
    $('#RsWriteOffModal').modal('show');
});

/* Remarks are what the reason does not say, so Other insists on them. */
$(document).on('change', '#rs-reason', function(){
    var other = $(this).val() === 'Other';

    $('#rs-remarks').prop('required', other)
        .attr('placeholder', other ? 'Say what the reason is' : 'Optional');
});

$(document).on('input', '#rs-qty', function(){
    var left = parseFloat($('#RsLeft').text());
    var qty  = parseFloat($(this).val());

    $(this).toggleClass('has-err', !isNaN(qty) && qty > left);
    $('#rs-qty-hint').html(!isNaN(qty) && qty > left
        ? '<span style="color:#d14343">Only ' + left + ' Kg is left in this batch.</span>'
        : 'This qty leaves the batch for good.');
});

/* Writing stock off cannot be undone from here, so it goes exactly once. */
$(document).on('submit', '#RsWriteOffForm', function(){
    if (RS_SAVING) { return false; }

    RS_SAVING = true;
    $('#RsWriteOffSubmit').prop('disabled', true).text('Saving…');
    $('.loadingDiv').show();

    return true;
});
</script>
@stop
