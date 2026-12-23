@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
{{-- The history popup's own styling — it is shared with Stock Adjustment,
     which is where this ledger is written. --}}
@include('admin.inventories.partials.stock-adjustment-styles')
<style>
/* ══════════════ Raw Material (Incoming Entries) ══════════════
   The register of raw material batches in stores — a plain paginated
   Laravel table, drawn like its finished-product neighbour at
   /admin/incoming-entries/finished-products so a desk moving between the
   two is reading one screen.

   The old version built every row as a string of HTML inside a DataTables
   ajax handler, which is why none of it could be styled or tested. */

#rmPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#rmPage .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}
#rmPage .sdx-cb{padding:0}
#rmPage .sdx-cb.filters{padding:18px 22px}

/* ── Card header ── */
#rmPage .sdx-ch .t{display:flex;align-items:center;gap:10px;font-size:14px;font-weight:700;color:var(--ink)}
#rmPage .sdx-ch .t small{font-weight:500;color:var(--muted);font-size:11.5px}
#rmPage .sdx-ch .ix{display:inline-flex;align-items:center;justify-content:center;
   width:26px;height:26px;border-radius:7px;background:var(--gsoft);color:var(--gd);font-size:12px}

/* ── Filter bar ── */
#rmPage .rm-filters{display:grid;grid-template-columns:1.3fr 1fr 1.1fr 1fr auto;gap:14px 16px;align-items:end}
#rmPage .rm-filters .btns{display:flex;gap:8px}
@media(max-width:1000px){#rmPage .rm-filters{grid-template-columns:1fr}}

/* ── The table ── */
#rmPage table.rm-table{width:100%;border-collapse:separate;border-spacing:0;margin:0}
#rmPage table.rm-table>thead>tr>th{
   background:#f4f6f5;font-size:11px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:11px 16px;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line);text-align:left;white-space:nowrap}
#rmPage table.rm-table>thead>tr>th:last-child{border-right:none}
#rmPage table.rm-table>tbody>tr>td{
   padding:12px 16px;border-bottom:1px solid var(--line2);border-right:1px solid var(--line2);
   font-size:13px;vertical-align:middle;background:#fff}
#rmPage table.rm-table>tbody>tr>td:last-child{border-right:none}
#rmPage table.rm-table>tbody>tr:hover>td{background:var(--gsoft2)}
#rmPage table.rm-table>tbody>tr:last-child>td{border-bottom:none}

/* ── What a row says ── */
#rmPage .rm-date{font-weight:600;color:var(--ink);line-height:1.3}
#rmPage .rm-name{font-weight:600;color:var(--ink);line-height:1.35}
#rmPage .rm-sub{font-size:11px;color:var(--muted);margin-top:2px}
#rmPage .rm-batch{font-family:var(--mono);font-size:13px;font-weight:600;color:var(--ink)}
#rmPage .rm-serial{font-family:var(--mono);font-size:10.5px;color:var(--muted);margin-top:3px}
#rmPage .rm-remark{font-size:12px;color:var(--ink2);line-height:1.4;max-width:220px}
#rmPage .rm-qty{font-family:var(--mono);font-size:15px;font-weight:700;color:var(--gd);line-height:1.2}
#rmPage .rm-qty.spent{color:var(--muted)}
#rmPage .rm-unit{font-size:10.5px;font-weight:600;color:var(--muted)}
#rmPage .rm-bar{height:4px;border-radius:4px;background:var(--line);overflow:hidden;margin:6px 0 3px;max-width:120px}
#rmPage .rm-bar>i{display:block;height:100%;background:var(--g)}
#rmPage .rm-empty{padding:44px 24px;text-align:center;color:var(--muted);font-size:13px}

/* ── Status ──
   The stage a batch has reached on its way through QC. Approved is the
   one that matters, so it is the only one in house green; the rest are
   neutral, because "sample sent to lab" is not a result. */
#rmPage .rm-status{display:inline-flex;align-items:center;gap:6px;padding:4px 11px;border-radius:30px;
   font-size:11.5px;font-weight:600;white-space:nowrap;
   background:var(--slateS);border:1.4px solid #dfe5e9;color:var(--slate)}
#rmPage .rm-status.ok{background:var(--gsoft);border-color:#cfe6d8;color:var(--gd)}
#rmPage .rm-status.wait{background:var(--amberS);border-color:#ead9b0;color:var(--amber)}
#rmPage .rm-status.bad{background:var(--redS);border-color:#f3c9c6;color:var(--red)}

/* ── Documents ──
   Two small chips per batch, as the finished-product list draws them:
   grey when nothing is attached, green and a link once there is. */
#rmPage .rm-docs{display:flex;gap:6px;flex-wrap:wrap}
#rmPage .rm-doc{display:inline-flex;align-items:stretch;border-radius:30px;overflow:hidden;
   border:1.4px solid var(--line);background:#f4f6f5;font-size:11px;font-weight:600}
#rmPage .rm-doc a{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;
   color:var(--muted);text-decoration:none;transition:background-color .15s,color .15s}
#rmPage .rm-doc a:hover{background:#e9eeeb;color:var(--ink2)}
#rmPage .rm-doc i{font-size:10px}
#rmPage .rm-doc.on{background:var(--gsoft);border-color:#cfe6d8}
#rmPage .rm-doc.on a{color:var(--gd)}
#rmPage .rm-doc.on a:hover{background:#d9ebe0}
#rmPage .rm-doc .none{padding:4px 10px;color:#b3beb8}

/* ── Actions ── */
#rmPage .rm-acts{display:flex;align-items:center;justify-content:center;gap:6px}
#rmPage .rm-ic{display:inline-flex;align-items:center;justify-content:center;
   width:30px;height:30px;border-radius:7px;text-decoration:none;font-size:13px;
   border:1px solid var(--line);background:#fff;color:var(--slate);
   transition:background-color .15s,color .15s,border-color .15s}
#rmPage .rm-ic.hist:hover{background:var(--gsoft);color:var(--gd);border-color:#cfe6d8}
#rmPage .rm-ic.del{background:var(--redS);color:var(--red);border-color:#f3c9c6}
#rmPage .rm-ic.del:hover{background:var(--red);color:#fff;border-color:var(--red)}
/* Stays on screen but dead once the batch has been drawn from: an action
   that silently disappears leaves the desk wondering whether it existed.
   Hovering it says why. */
#rmPage .rm-ic.off{background:#f6f8f7;color:#c3ccc7;border-color:var(--line2);cursor:not-allowed}

/* ── Pagination ── */
#rmPage .rm-pager{padding:14px 22px;border-top:1px solid var(--line2);
   display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
#rmPage .rm-pager .count{font-size:12.5px;color:var(--muted)}
#rmPage .rm-pager .pagination{margin:0}
#rmPage .rm-pager .pagination>li>a,#rmPage .rm-pager .pagination>li>span{
   border:1px solid var(--line);color:var(--ink2);font-size:12.5px;padding:5px 11px;margin-left:4px;border-radius:7px!important}
#rmPage .rm-pager .pagination>li>a:hover{background:var(--gsoft);border-color:#cfe6d8;color:var(--gd)}
#rmPage .rm-pager .pagination>.active>a,#rmPage .rm-pager .pagination>.active>span,
#rmPage .rm-pager .pagination>.active>a:hover,#rmPage .rm-pager .pagination>.active>span:hover{
   background:var(--g);border-color:var(--g);color:#fff}
#rmPage .rm-pager .pagination>.disabled>span{color:#c3ccc7;background:#fafbfa}
</style>

<div class="page-content-wrapper">
<div class="page-content">
<div class="sdx" id="rmPage">

    <div class="sdx-head">
        <div>
            <h1 class="sdx-h1">Raw Material</h1>
            <p class="sdx-sub">Every batch of raw material received into stores, newest first.</p>
        </div>
        <div class="sdx-tools">
            <a class="sdx-btn g sm" href="{{url('admin/add-incoming-material')}}"><i class="fa fa-plus"></i> Add Incoming Material</a>
            <a class="sdx-btn ghost sm" href="{{url('admin/current-stock/raw-material')}}">Current Stock</a>
            <a class="sdx-btn ghost sm" href="{{url('admin/stock-adjustment/raw-material')}}">Stock Adjustment</a>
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
            <form method="get" action="{{url('admin/incoming-entries/raw-material')}}">
                <div class="rm-filters">
                    <div class="sdx-f">
                        <label for="f-name">Raw Material</label>
                        <input type="text" class="sdx-in" id="f-name" name="name"
                               placeholder="Search by name, code or serial no."
                               value="{{ isset($data['name']) ? $data['name'] : '' }}">
                    </div>
                    <div class="sdx-f">
                        <label for="f-batch">Batch No.</label>
                        <input type="text" class="sdx-in" id="f-batch" name="batch_no"
                               placeholder="Search by batch no."
                               value="{{ isset($data['batch_no']) ? $data['batch_no'] : '' }}">
                    </div>
                    <div class="sdx-f">
                        <label for="f-status">Status</label>
                        <select name="status" id="f-status" class="sdx-in">
                            <option value="">All statuses</option>
                            @foreach($statuses as $status)
                                <option value="{{$status}}"
                                    @if(isset($data['status']) && $data['status'] === $status) selected @endif>
                                    {{$status}}
                                </option>
                            @endforeach
                            <option value="QC Approved"
                                @if(isset($data['status']) && $data['status'] === 'QC Approved') selected @endif>
                                QC Approved
                            </option>
                        </select>
                    </div>
                    <div class="sdx-f">
                        <label for="f-show">Show</label>
                        <select name="show" id="f-show" class="sdx-in">
                            <option value="">Batches with stock left</option>
                            <option value="all" @if(isset($data['show']) && $data['show'] === 'all') selected @endif>
                                All batches, spent ones too
                            </option>
                        </select>
                    </div>
                    <div class="sdx-f">
                        <label>&nbsp;</label>
                        <div class="btns">
                            <button type="submit" class="sdx-btn g"><i class="fa fa-search"></i> Filter</button>
                            @if($filtered)
                                <a class="sdx-btn ghost" href="{{url('admin/incoming-entries/raw-material')}}">Clear</a>
                            @endif
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="sdx-card">
        <div class="sdx-ch">
            <div class="t"><span class="ix"><i class="fa fa-flask"></i></span>
                Batches In Stores
                <small>newest first &middot; the bar shows how much of each batch is left</small>
            </div>
            <span class="sdx-chip {{ $filtered ? 'warn' : 'mute' }}">
                {{ $batches->total() }} {{ $batches->total() == 1 ? 'batch' : 'batches' }}{{ $filtered ? ' matched' : '' }}
            </span>
        </div>
        <div class="sdx-cb">
            <table class="rm-table">
                <thead>
                    <tr>
                        {{-- These add up to 100. Left to a browser, the slack
                             goes to whichever column has the most in it, so
                             adding anything to a cell shifts the whole sheet. --}}
                        <th width="10%">Received</th>
                        <th width="20%">Raw Material</th>
                        <th width="14%">Left In Batch</th>
                        <th width="15%">Batch No.</th>
                        <th width="13%">Status</th>
                        <th width="10%">Documents</th>
                        <th width="10%">Added By</th>
                        <th width="8%" style="text-align:center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($batches as $batch)
                        <?php
                            $received = (float) $batch->stock;
                            $left     = (float) $batch->remaining_stock;
                            $pct      = $received > 0 ? max(0, min(100, round(($left / $received) * 100))) : 0;
                            // Untouched is the only state in which the entry
                            // may be deleted: once material has been drawn
                            // out, deleting the receipt would leave those
                            // withdrawals standing on stock that never came.
                            $untouched = abs($received - $left) < 0.001;

                            $tone = 'wait';
                            if ($batch->status === 'QC Approved')        { $tone = 'ok'; }
                            elseif ($batch->status === 'QC Rejected')    { $tone = 'bad'; }
                            elseif ($batch->status === 'Incoming Material') { $tone = ''; }
                        ?>
                        <tr>
                            {{--
                               The day the material arrived, which is what the list
                               is ordered by. The entry date sits under it only when
                               the two differ, so a backdated batch does not read as
                               though it arrived on the day it was typed in.
                            --}}
                            <?php
                                $arrived = $batch->incoming_date ?: $batch->created_at;
                                $entered = date('Y-m-d', strtotime($batch->created_at));
                            ?>
                            <td>
                                <div class="rm-date">{{date('d M Y', strtotime($arrived))}}</div>
                                @if(date('Y-m-d', strtotime($arrived)) !== $entered)
                                    <div class="rm-sub">entered {{date('j M', strtotime($entered))}}</div>
                                @else
                                    <div class="rm-sub">{{date('h:i A', strtotime($batch->created_at))}}</div>
                                @endif
                            </td>
                            <td>
                                <div class="rm-name">{{$batch->name}}</div>
                                <div class="rm-sub">{{$batch->coding}}</div>
                            </td>
                            <td>
                                <div class="rm-qty {{ $left <= 0 ? 'spent' : '' }}">
                                    {{\App\RawMaterialStockLedger::formatQty($left)}} <span class="rm-unit">Kg</span>
                                </div>
                                <div class="rm-bar"><i style="width:{{$pct}}%"></i></div>
                                <div class="rm-sub">of {{\App\RawMaterialStockLedger::formatQty($received)}} Kg received</div>
                            </td>
                            <td>
                                <span class="rm-batch">{{ $batch->supplier_batch_no ?: $batch->batch_no }}</span>
                                {{-- Ours, under the supplier's, and only when the two
                                     differ — otherwise the line repeats itself. --}}
                                @if($batch->batch_no && $batch->supplier_batch_no && $batch->batch_no !== $batch->supplier_batch_no)
                                    <div class="rm-serial">{{$batch->batch_no}}</div>
                                @endif
                                <div class="rm-serial">{{$batch->serial_no}}</div>
                            </td>
                            <td><span class="rm-status {{$tone}}">{{$batch->status}}</span></td>
                            <td>
                                <div class="rm-docs">
                                    @foreach(['coa' => 'COA', 'qc_report' => 'QC'] as $field => $label)
                                        <?php $file = $batch->{$field}; ?>
                                        <span class="rm-doc {{ $file ? 'on' : '' }}">
                                            @if($file)
                                                <a href="{{ asset('images/backend_images/inventories/'.$file) }}"
                                                   target="_blank" title="Open the {{$label}} for this batch">
                                                    <i class="fa fa-paperclip"></i> {{$label}}
                                                </a>
                                            @else
                                                <span class="none" title="No {{$label}} attached to this batch">
                                                    <i class="fa fa-minus"></i> {{$label}}
                                                </span>
                                            @endif
                                        </span>
                                    @endforeach
                                </div>
                            </td>
                            <td>
                                <div class="rm-sub" style="margin:0;font-size:12px;color:var(--ink2)">
                                    {{ $batch->addedby ? $batch->addedby->name : '—' }}
                                </div>
                                @if($batch->remarks)
                                    <div class="rm-remark">{{ str_limit($batch->remarks, 60) }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="rm-acts">
                                    <a class="rm-ic hist" href="javascript:;"
                                       onclick="rmHistory({{$batch->id}})"
                                       title="Everything that has moved for this batch">
                                        <i class="fa fa-history"></i>
                                    </a>
                                    @if($untouched)
                                        <a class="rm-ic del"
                                           href="{{url('/admin/delete-rm-entry/'.$batch->id)}}"
                                           title="Delete this entry and take its stock back out"
                                           onclick="return confirm('Delete this entry? The {{\App\RawMaterialStockLedger::formatQty($received)}} Kg it added will be taken back out of stores.');">
                                            <i class="fa fa-times"></i>
                                        </a>
                                    @else
                                        <span class="rm-ic off"
                                              title="This batch has already been drawn from, so the entry cannot be deleted. Write the remaining stock off instead.">
                                            <i class="fa fa-times"></i>
                                        </span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    @if($batches->count() === 0)
                        <tr>
                            <td colspan="8" class="rm-empty">
                                @if($filtered)
                                    No raw material batch matches that filter.
                                @else
                                    No raw material has been received yet.
                                    <a href="{{url('admin/add-incoming-material')}}">Add an incoming entry</a>.
                                @endif
                            </td>
                        </tr>
                    @endif
                </tbody>
            </table>
            @if($batches->hasPages() || $batches->total() > 0)
                <div class="rm-pager">
                    <span class="count">
                        Showing {{ $batches->firstItem() }}&ndash;{{ $batches->lastItem() }}
                        of {{ $batches->total() }}
                    </span>
                    {{ $batches->appends(array_except($data, ['page']))->links() }}
                </div>
            @endif
        </div>
    </div>

</div>
</div>
</div>

@include('admin.inventories.partials.raw-material-history-modal')
@endsection
