@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
@include('admin.inventories.partials.stock-adjustment-styles')
<?php $filtered = !empty($data['name']); ?>
<div class="page-content-wrapper">
    <div class="page-content">
        {{--
           The packing tab of Stock Adjustment. Same screen, same look — the
           styling comes from the partial both tabs share.

           Packing has no batches: a bag is a bag. So this lists the packing
           types themselves rather than consignments, and a type's history is
           everything that has ever moved for it — received, used on a
           finished-product entry, written off here.
        --}}
        <div class="sdx adj" id="spPage">

            <div class="sdx-head">
                <div>
                    <h1>Packing Material <span style="font-weight:500;color:var(--muted)">(Stock Adjustment)</span></h1>
                    <div class="sdx-meta">
                        Write packing material down when bags are torn, lost or miscounted.
                        This screen only takes stock <strong>out</strong> — packing comes in through Add Incoming Material.
                    </div>
                </div>
                <div class="sdx-tools">
                    <a class="sdx-btn ghost sm" href="{{url('admin/add-incoming-material')}}">Add Incoming Material</a>
                </div>
            </div>

            <div class="adj-tabs">
                <a href="{{url('admin/stock-adjustment/finished-products')}}">
                    <i class="fa fa-cube"></i> Finished Product Batches
                </a>
                <a class="on" href="{{url('admin/stock-adjustment/packing-material')}}">
                    <i class="fa fa-archive"></i> Packing Material
                </a>
                <a href="{{url('admin/stock-adjustment/raw-material')}}">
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
                    <form method="get" action="{{url('admin/stock-adjustment/finished-products')}}">
                        <input type="hidden" name="tab" value="packing">
                        <div class="sa-filters">
                            <div class="sdx-f">
                                <label for="f-name">Packing Type</label>
                                <input type="text" class="sdx-in" id="f-name" name="name"
                                       placeholder="Search by name"
                                       value="{{ isset($data['name']) ? $data['name'] : '' }}">
                            </div>
                            <div class="sdx-f">
                                <label for="f-show">Show</label>
                                <select name="show" id="f-show" class="sdx-in">
                                    <option value="">With stock in stores</option>
                                    <option value="all" @if($data['show'] === 'all') selected @endif>All packing types</option>
                                </select>
                            </div>
                            <div class="sdx-f">
                                <label>&nbsp;</label>
                                <div class="btns">
                                    <button type="submit" class="sdx-btn g"><i class="fa fa-search"></i> Filter</button>
                                    @if($filtered || $data['show'] === 'all')
                                        <a class="sdx-btn ghost" href="{{url('admin/stock-adjustment/packing-material')}}">Clear</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="sdx-card">
                <div class="sdx-ch">
                    <div class="t"><span class="ix"><i class="fa fa-archive"></i></span>
                        Packing In Stores
                        <small>History shows everything that has moved for a packing type</small>
                    </div>
                    <span class="sdx-chip {{ $filtered ? 'warn' : 'mute' }}">
                        {{ $packings->total() }} {{ $packings->total() == 1 ? 'type' : 'types' }}{{ $filtered ? ' matched' : '' }}
                    </span>
                </div>
                <div class="sdx-cb">
                    <table class="sa-table">
                        <thead>
                            <tr>
                                <th width="44%">Packing Type</th>
                                <th width="16%">Tare Weight</th>
                                <th width="17%">In Stores</th>
                                <th width="23%">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($packings as $packing)
                                <?php $have = (int) $packing->stock; ?>
                                <tr>
                                    <td><div class="sa-name">{{$packing->name}}</div></td>
                                    <td><div class="sa-sub" style="margin:0">{{ $packing->tare_weight + 0 }} Kg</div></td>
                                    <td>
                                        <div class="sa-qty {{ $have <= 0 ? 'spent' : '' }}">
                                            {{$have}} <span class="sa-unit">packs</span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="sa-acts">
                                            @if($have > 0)
                                                <a href="javascript:;" class="sdx-btn g sm SpWriteOff"
                                                   data-id="{{$packing->id}}"
                                                   data-name="{{$packing->name}}"
                                                   data-have="{{$have}}">Write Off</a>
                                            @endif
                                            <a href="javascript:;" class="sdx-btn ghost sm SpHistory"
                                               data-id="{{$packing->id}}"><i class="fa fa-history"></i> History</a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    @if(!count($packings))
                        <div class="sa-empty">
                            @if($filtered)
                                No packing type matches this filter.
                                <a href="{{url('admin/stock-adjustment/packing-material')}}">Clear it</a> to see everything.
                            @else
                                No packing material is in stores.
                                <a href="{{url('admin/add-incoming-material')}}">Receive some</a> first.
                            @endif
                        </div>
                    @endif
                </div>
                @if($packings->lastPage() > 1)
                    <div class="sa-pager">
                        <span class="count">Showing {{$packings->firstItem()}}–{{$packings->lastItem()}} of {{$packings->total()}}</span>
                        {{$packings->appends(array_except($data, ['page']))->links()}}
                    </div>
                @endif
            </div>

        </div>
    </div>
</div>

<div class="modal fade sdx adj-dialog" id="SpWriteOffModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
                <h5 class="modal-title">Write Off <span id="SpName"></span></h5>
            </div>
            <form method="post" action="{{url('admin/stock-adjustment/packing')}}" id="SpWriteOffForm">@csrf
                <input type="hidden" name="packing_type_id" value="">
                <div class="modal-body">
                    <div class="sdx-two">
                        <div class="sdx-f">
                            <label>In Stores</label>
                            <div class="sdx-readonly"><strong id="SpHave">0</strong> packs</div>
                        </div>
                        <div class="sdx-f">
                            <label for="sa-qty">Packs To Write Off <span class="rq">*</span></label>
                            <input type="number" name="qty" class="sdx-in" id="sa-qty" min="1" step="1" placeholder="0" required>
                            <div class="sdx-hint" id="sa-qty-hint">These packs leave stores for good.</div>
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
                        Stock only comes out here. It is recorded in the packing ledger with the
                        reason and your name, and shows up under History.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="sdx-btn ghost" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="sdx-btn g" id="SpWriteOffSubmit">Write It Off</button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('admin.inventories.partials.packing-history-modal', ['canUndo' => true])

<script type="text/javascript">
/* ══════════════ Write off ══════════════
   The dialog caps the qty at what stores hold, but the server re-reads the
   figure under a lock before it writes anything down. */
var SP_SAVING = false;

$(document).on('click', '#spPage .SpWriteOff', function(){
    var $b = $(this);

    SP_SAVING = false;
    $('#SpWriteOffForm [name=packing_type_id]').val($b.data('id'));
    $('#SpName').text($b.data('name'));
    $('#SpHave').text($b.data('have'));
    $('#sa-qty').val('').attr('max', $b.data('have'));
    $('#sa-reason').val('');
    $('#sa-remarks').val('');
    $('#SpWriteOffSubmit').prop('disabled', false).text('Write It Off');
    $('#SpWriteOffModal').modal('show');
});

$(document).on('change', '#sa-reason', function(){
    var other = $(this).val() === 'Other';

    $('#sa-remarks').prop('required', other)
        .attr('placeholder', other ? 'Say what the reason is' : 'Optional');
});

$(document).on('input', '#sa-qty', function(){
    var have = parseInt($('#SpHave').text(), 10);
    var qty  = parseInt($(this).val(), 10);

    $(this).toggleClass('has-err', !isNaN(qty) && qty > have);
    $('#sa-qty-hint').html(!isNaN(qty) && qty > have
        ? '<span style="color:#d14343">Only ' + have + ' in stores.</span>'
        : 'These packs leave stores for good.');
});

$(document).on('submit', '#SpWriteOffForm', function(){
    if (SP_SAVING) { return false; }

    SP_SAVING = true;
    $('#SpWriteOffSubmit').prop('disabled', true).text('Saving…');
    $('.loadingDiv').show();

    return true;
});

</script>
@stop
