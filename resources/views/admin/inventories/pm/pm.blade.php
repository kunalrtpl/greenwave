@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
<style>
/* ══════════════ Incoming Packing Materials ══════════════
   The register of packing received into stores — the same plain paginated
   Laravel table as Ready For Dispatch Material, with the filters in a bar
   of their own above the list rather than inside the thead.

   What arrived is only half the question at this screen; the other half is
   what is left of it. So each row carries its type's balance today beside
   the packs that receipt brought in, and the strip across the top says what
   the floor holds in total. */

#pmPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#pmPage .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}
#pmPage .sdx-cb{padding:0}
#pmPage .sdx-cb.filters{padding:18px 22px}

/* ── The three figures across the top ── */
#pmPage .pm-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:16px}
#pmPage .pm-stat{background:#fff;border:1px solid var(--line);border-radius:var(--r);padding:15px 18px}
#pmPage .pm-stat .k{font-size:10.5px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--muted)}
#pmPage .pm-stat .v{font-family:var(--mono);font-size:24px;font-weight:700;color:var(--ink);line-height:1.25;margin-top:5px}
#pmPage .pm-stat .v small{font-family:inherit;font-size:11.5px;font-weight:600;color:var(--muted);margin-left:3px}
#pmPage .pm-stat .n{font-size:11.5px;color:var(--muted);margin-top:3px;line-height:1.4}
#pmPage .pm-stat.hi{background:var(--gsoft);border-color:#cfe6d8}
#pmPage .pm-stat.hi .v{color:var(--gd)}
@media(max-width:900px){#pmPage .pm-stats{grid-template-columns:1fr}}

/* ── Filter bar ── */
#pmPage .pm-filters{display:grid;grid-template-columns:1.6fr 1fr 1fr auto;gap:14px 16px;align-items:end}
#pmPage .pm-filters .btns{display:flex;gap:8px}
@media(max-width:900px){#pmPage .pm-filters{grid-template-columns:1fr}}

/* ── The table ── */
#pmPage table.pm-table{width:100%;border-collapse:separate;border-spacing:0;margin:0}
#pmPage table.pm-table>thead>tr>th{
   background:#f4f6f5;font-size:11px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:11px 16px;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line);text-align:left;white-space:nowrap}
#pmPage table.pm-table>thead>tr>th:last-child{border-right:none}
#pmPage table.pm-table>tbody>tr>td{
   padding:12px 16px;border-bottom:1px solid var(--line2);border-right:1px solid var(--line2);
   font-size:13px;vertical-align:middle;background:#fff}
#pmPage table.pm-table>tbody>tr>td:last-child{border-right:none}
#pmPage table.pm-table>tbody>tr:hover>td{background:var(--gsoft2)}
#pmPage table.pm-table>tbody>tr:last-child>td{border-bottom:none}

/* ── What a row says ── */
#pmPage .pm-date{font-weight:600;color:var(--ink);line-height:1.3}
#pmPage .pm-name{font-weight:600;color:var(--ink);line-height:1.35}
#pmPage .pm-sub{font-size:11px;color:var(--muted);margin-top:2px}
#pmPage .pm-qty{font-family:var(--mono);font-size:15px;font-weight:700;color:var(--gd);line-height:1.2}
#pmPage .pm-qty.now{color:var(--ink)}
#pmPage .pm-qty.out{color:var(--muted)}
#pmPage .pm-unit{font-size:10.5px;font-weight:600;color:var(--muted)}
#pmPage .pm-remark{font-size:12px;color:var(--ink2);line-height:1.4;max-width:260px}
#pmPage .pm-remark.none{color:#b6c0ba;font-style:italic}
#pmPage .pm-empty{padding:44px 24px;text-align:center;color:var(--muted);font-size:13px}

/* ── Delete ──
   Live only while nothing has gone out of the type since this consignment
   arrived. When something has, the button stays on screen but dead, because
   an action that silently disappears leaves the desk wondering whether it
   ever existed. Hovering it says why. */
#pmPage .pm-del{display:inline-flex;align-items:center;justify-content:center;gap:6px;
   padding:6px 12px;border-radius:7px;background:var(--redS);color:var(--red);border:1px solid #f3c9c6;
   text-decoration:none;font-size:12.5px;font-weight:600;white-space:nowrap;
   transition:background-color .15s,color .15s,border-color .15s}
#pmPage .pm-del:hover{background:var(--red);color:#fff;border-color:var(--red)}
#pmPage .pm-del.off{background:#f4f6f5;border-color:var(--line);color:#b6c0ba;cursor:not-allowed}
#pmPage .pm-del.off:hover{background:#f4f6f5;border-color:var(--line);color:#b6c0ba}

/* Parented to <body> and positioned fixed, so it is never clipped by the
   card and never lands relative to a positioned layout wrapper. */
#pmTip{position:fixed;z-index:10060;display:none;max-width:280px;
   background:#14241c;color:#fff;border-radius:9px;padding:9px 12px;font-size:12px;line-height:1.5;
   box-shadow:0 10px 30px rgba(20,36,28,.3)}

/* ── Pagination ── */
#pmPage .pm-pager{padding:14px 22px;border-top:1px solid var(--line2);
   display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
#pmPage .pm-pager .count{font-size:12.5px;color:var(--muted)}
#pmPage .pm-pager .pagination{margin:0}
#pmPage .pm-pager .pagination>li>a,#pmPage .pm-pager .pagination>li>span{
   border:1px solid var(--line);color:var(--ink2);font-size:12.5px;padding:5px 11px;margin-left:4px;border-radius:7px!important}
#pmPage .pm-pager .pagination>li>a:hover{background:var(--gsoft);border-color:#cfe6d8;color:var(--gd)}
#pmPage .pm-pager .pagination>.active>a,#pmPage .pm-pager .pagination>.active>span,
#pmPage .pm-pager .pagination>.active>a:hover,#pmPage .pm-pager .pagination>.active>span:hover{
   background:var(--g);border-color:var(--g);color:#fff}
#pmPage .pm-pager .pagination>.disabled>span{color:#c3ccc7;background:#fafbfa}

@media(max-width:900px){
   #pmPage{padding:16px}
   #pmPage .sdx-head{flex-direction:column}
   #pmPage table.pm-table>tbody>tr>td,#pmPage table.pm-table>thead>tr>th{padding-left:12px;padding-right:12px}
}
</style>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx" id="pmPage">

            <div class="sdx-head">
                <div>
                    <h1>Packing Material <span style="font-weight:500;color:var(--muted)">(Incoming Entries)</span></h1>
                    <div class="sdx-meta">
                        Every consignment of packing received into stores. Packing has no batches —
                        a bag is a bag — so each row shows what that receipt brought in beside
                        <strong>what is left of that type today</strong>.
                    </div>
                </div>
                <div class="sdx-tools">
                    <a class="sdx-btn g sm" href="{{url('admin/add-incoming-material')}}"><i class="fa fa-plus"></i> Add Incoming Material</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/stock-adjustment/packing-material')}}">Packing Stock Adjustment</a>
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

            {{-- What arrived answers to the filter; what is held does not,
                 because a balance of part of the stores is not a balance. --}}
            <div class="pm-stats">
                <div class="pm-stat">
                    <div class="k">Consignments</div>
                    <div class="v">{{ number_format($summary['receipts']) }}</div>
                    <div class="n">{{ $filtered ? 'matching this filter' : 'received into stores, all time' }}</div>
                </div>
                <div class="pm-stat">
                    <div class="k">Packs Received</div>
                    <div class="v">{{ number_format($summary['received']) }}<small>packs</small></div>
                    <div class="n">{{ $filtered ? 'across the matching consignments' : 'across every consignment' }}</div>
                </div>
                <div class="pm-stat hi">
                    <div class="k">In Stores Now</div>
                    <div class="v">{{ number_format($summary['in_store']) }}<small>packs</small></div>
                    <div class="n">
                        across {{ $summary['types'] }} {{ $summary['types'] == 1 ? 'packing type' : 'packing types' }}
                        · what is left after production and write-offs
                    </div>
                </div>
            </div>

            <div class="sdx-card">
                <div class="sdx-cb filters">
                    {{-- The filter keeps what was typed into it, so it is always
                         readable what the list on screen is filtered by. --}}
                    <form method="get" action="{{url('admin/incoming-entries/packing-material')}}">
                        <div class="pm-filters">
                            <div class="sdx-f">
                                <label for="f-name">Packing Type</label>
                                <input type="text" class="sdx-in" id="f-name" name="name"
                                       placeholder="Search by packing type"
                                       value="{{ isset($data['name']) ? $data['name'] : '' }}">
                            </div>
                            <div class="sdx-f">
                                <label for="f-from">Received From</label>
                                <input type="date" class="sdx-in" id="f-from" name="from"
                                       value="{{ isset($data['from']) ? $data['from'] : '' }}">
                            </div>
                            <div class="sdx-f">
                                <label for="f-to">Received To</label>
                                <input type="date" class="sdx-in" id="f-to" name="to"
                                       value="{{ isset($data['to']) ? $data['to'] : '' }}">
                            </div>
                            <div class="sdx-f">
                                <label>&nbsp;</label>
                                <div class="btns">
                                    <button type="submit" class="sdx-btn g"><i class="fa fa-search"></i> Filter</button>
                                    @if($filtered)
                                        <a class="sdx-btn ghost" href="{{url('admin/incoming-entries/packing-material')}}">Clear</a>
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
                        Packing Received
                        <small>newest first &middot; by the date it came in, not the date it was typed</small>
                    </div>
                    <span class="sdx-chip {{ $filtered ? 'warn' : 'mute' }}">
                        {{ $receipts->total() }} {{ $receipts->total() == 1 ? 'consignment' : 'consignments' }}{{ $filtered ? ' matched' : '' }}
                    </span>
                </div>
                <div class="sdx-cb">
                    <table class="pm-table">
                        <thead>
                            <tr>
                                <th width="13%">Received</th>
                                <th width="27%">Packing Type</th>
                                <th width="13%">Packs In</th>
                                <th width="14%">In Stores Now</th>
                                <th width="18%">Remarks</th>
                                <th width="9%">Added By</th>
                                <th width="8%">History</th>
                                <th width="7%">Delete</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($receipts as $receipt)
                                <tr>
                                    <td>
                                        <div class="pm-date">
                                            {{ !empty($receipt->incoming_date)
                                                ? \Carbon\Carbon::parse($receipt->incoming_date)->format('d M Y')
                                                : '—' }}
                                        </div>
                                        {{-- The date it was entered, when that is not the date it
                                             came in — a backdated entry should say so. --}}
                                        @if(!empty($receipt->created_at) && !empty($receipt->incoming_date)
                                            && \Carbon\Carbon::parse($receipt->created_at)->toDateString()
                                               !== \Carbon\Carbon::parse($receipt->incoming_date)->toDateString())
                                            <div class="pm-sub">
                                                entered {{ \Carbon\Carbon::parse($receipt->created_at)->format('d M Y') }}
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="pm-name">{{ $receipt->name }}</div>
                                        @if((float) $receipt->tare_weight > 0)
                                            <div class="pm-sub">tare {{ rtrim(rtrim(number_format($receipt->tare_weight, 3), '0'), '.') }} kg</div>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="pm-qty">{{ number_format($receipt->stock) }}</span>
                                        <span class="pm-unit">packs</span>
                                    </td>
                                    <td>
                                        <span class="pm-qty {{ (int) $receipt->type_stock > 0 ? 'now' : 'out' }}">
                                            {{ number_format($receipt->type_stock) }}
                                        </span>
                                        <span class="pm-unit">packs</span>
                                        <div class="pm-sub">balance of this type</div>
                                    </td>
                                    <td>
                                        @if(trim($receipt->remarks) !== '')
                                            <div class="pm-remark">{{ $receipt->remarks }}</div>
                                        @else
                                            <div class="pm-remark none">—</div>
                                        @endif
                                    </td>
                                    <td>{{ isset($receipt->addedby->name) ? $receipt->addedby->name : '—' }}</td>
                                    {{--
                                       The same ledger Stock Adjustment shows, read-only from
                                       here. It is the packing type's history, not this one
                                       consignment's — packing is pooled, so a pack on the
                                       shelf belongs to the type rather than to the delivery
                                       it arrived on, and the type is the only thing there is
                                       a history of.
                                    --}}
                                    <td>
                                        <a href="javascript:;" class="sdx-btn ghost sm SpHistory"
                                           data-id="{{$receipt->packing_type_id}}">
                                            <i class="fa fa-history"></i> History
                                        </a>
                                    </td>
                                    {{--
                                       Deleting a consignment takes the packs it credited back
                                       out of stores and reverses its ledger line, so it is only
                                       offered while the whole of it is provably still there.
                                       The server re-checks under a lock, so this button is a
                                       convenience, not the guard.
                                    --}}
                                    <?php $why = isset($blocked[$receipt->id]) ? $blocked[$receipt->id] : null; ?>
                                    <td>
                                        @if($why)
                                            <span class="pm-del off" data-why="{{$why}}">
                                                <i class="fa fa-lock"></i> Delete
                                            </span>
                                        @else
                                            <a href="javascript:;" class="pm-del PmDelete"
                                               data-id="{{$receipt->id}}"
                                               data-name="{{$receipt->name}}"
                                               data-qty="{{number_format($receipt->stock)}}">
                                                <i class="fa fa-trash"></i> Delete
                                            </a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    @if($receipts->count() === 0)
                        <div class="pm-empty">
                            {{-- An out-of-range page is not an empty register, and
                                 saying "nothing received yet" when there is would
                                 send the desk off looking for a lost consignment. --}}
                            @if($receipts->total() > 0)
                                This page is past the end of the list.
                                <a href="{{url('admin/incoming-entries/packing-material?' . http_build_query(array_except($data, ['page'])))}}">Back to the first page</a>.
                            @elseif($filtered)
                                No packing material matches this filter.
                                <a href="{{url('admin/incoming-entries/packing-material')}}">Clear it</a> to see everything.
                            @else
                                No packing material has been received yet.
                                <a href="{{url('admin/add-incoming-material')}}">Add the first consignment</a>.
                            @endif
                        </div>
                    @endif
                </div>
                @if($receipts->lastPage() > 1)
                    <div class="pm-pager">
                        <span class="count">
                            Showing {{$receipts->firstItem()}}–{{$receipts->lastItem()}} of {{$receipts->total()}}
                        </span>
                        {{-- page comes from the pager itself; appending it would pin page 1. --}}
                        {{$receipts->appends(array_except($data, ['page']))->links()}}
                    </div>
                @endif
            </div>

        </div>
    </div>
</div>

<div id="pmTip"></div>

<div class="modal fade" id="PmDeleteModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-sm" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
                <h5 class="modal-title">Delete this consignment?</h5>
            </div>
            <div class="modal-body">
                <p id="PmDeleteText" style="margin-bottom:10px"></p>
                <p class="text-muted" style="font-size:12px;margin-bottom:0">
                    The packs it brought in are taken back out of stores and its ledger entry
                    is reversed. This cannot be undone.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <form method="post" action="" id="PmDeleteForm" style="display:inline">@csrf
                    <button type="submit" class="btn btn-danger" id="PmDeleteConfirm">Yes, delete it</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script type="text/javascript">
/* ══════════════ Why a consignment cannot be deleted ══════════════
   The dead button says what is holding it on hover. One panel on <body>
   follows whichever button is hovered. */
$(document).on('mouseenter', '#pmPage .pm-del.off', function(){
    var why = $(this).attr('data-why');

    if (!why) { return; }

    var $tip = $('#pmTip').appendTo('body').text(why).show();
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

$(document).on('mouseleave', '#pmPage .pm-del.off', function(){
    $('#pmTip').hide();
});

/* ══════════════ Delete ══════════════
   Confirmed first — it takes stock back out and cannot be undone — and
   submitted once, however many times the button is pressed. */
var PM_DELETING = false;

$(document).on('click', '#pmPage .PmDelete', function(){
    var $b = $(this);

    PM_DELETING = false;
    $('#PmDeleteText').text(
        $b.data('qty') + ' packs of ' + $b.data('name') + ' will be removed.'
    );
    $('#PmDeleteForm').attr('action', '{{url('admin/incoming-entries/packing-material/delete')}}/' + $b.data('id'));
    $('#PmDeleteConfirm').prop('disabled', false).text('Yes, delete it');
    $('#PmDeleteModal').modal('show');
});

$(document).on('submit', '#PmDeleteForm', function(){
    if (PM_DELETING) { return false; }

    PM_DELETING = true;
    $('#PmDeleteConfirm').prop('disabled', true).text('Deleting…');
    $('.loadingDiv').show();
});
</script>

@include('admin.inventories.partials.stock-adjustment-styles')
@include('admin.inventories.partials.packing-history-modal')
@stop
