@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
{{-- The batch history popup's own styling — shared with Stock Adjustment,
     which is where this ledger is written. --}}
@include('admin.inventories.partials.stock-adjustment-styles')
<style>
/* ══════════════ Raw Material (Movement Analysis) ══════════════
   The third of the set, beside Finished Products and Packing Material.
   Same balance-sheet shape deliberately: ruled columns, an In side and an
   Out side, and a closing figure that has to agree with stores.

   Unlike packing, raw material is held in batches, so every line can name
   the one it moved and open that batch's own ledger.

   .rma-open / .rma-close rather than .open / .close — Bootstrap owns both
   of those and would collapse the rows out of the card. */

#rmaPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#rmaPage .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}
#rmaPage .sdx-cb{padding:0}
#rmaPage .sdx-cb.filters{padding:18px 22px}

#rmaPage .rma-filters{display:grid;grid-template-columns:2fr 1fr 1fr auto;gap:14px 16px;align-items:end}
#rmaPage .rma-filters .btns{display:flex;gap:8px}
@media(max-width:900px){#rmaPage .rma-filters{grid-template-columns:1fr}}

#rmaPage .select2-container{width:100%!important}
#rmaPage .select2-container .select2-selection--single{
   height:38px;border:1.4px solid var(--line);border-radius:var(--rs);background:#fff}
#rmaPage .select2-container .select2-selection--single .select2-selection__rendered{
   line-height:36px;padding-left:12px;color:var(--ink);font-size:13px}
#rmaPage .select2-container .select2-selection--single .select2-selection__arrow{height:36px}

#rmaPage .rma-sheet{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}
#rmaPage .rma-sheet>thead>tr>th{
   background:#f4f6f5;font-size:10.5px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:10px 14px;border:1px solid var(--line);text-align:left;white-space:nowrap}
#rmaPage .rma-sheet>thead>tr>th.num{text-align:right}
#rmaPage .rma-sheet>tbody>tr>td{
   padding:11px 14px;border:1px solid var(--line2);font-size:13px;vertical-align:top;background:#fff}
#rmaPage .rma-sheet>tbody>tr>td.num{text-align:right;font-family:var(--mono);white-space:nowrap}
#rmaPage .rma-sheet>tbody>tr:hover>td{background:var(--gsoft2)}

#rmaPage .rma-date{font-weight:600;color:var(--ink);white-space:nowrap}
#rmaPage .rma-what{font-weight:600;color:var(--ink)}
#rmaPage .rma-note{font-size:11.5px;color:var(--muted);margin-top:3px;line-height:1.45}
#rmaPage .rma-by{font-size:11px;color:#b6c0ba;margin-top:2px}

/* The unit on every figure, not only in the column head — the same as
   the finished-product register next door. */
#rmaPage .rma-u{font-family:var(--mono);font-size:10.5px;font-weight:600;
   color:var(--muted);margin-left:3px}
#rmaPage .rma-in .rma-u{color:#6f9e82}
#rmaPage .rma-out .rma-u{color:#d8a0a0}

#rmaPage .rma-in{color:var(--gd);font-weight:700}
#rmaPage .rma-out{color:var(--red);font-weight:700}
#rmaPage .rma-bal{font-weight:700;color:var(--ink)}

#rmaPage .rma-sheet>tbody>tr.rma-open>td,
#rmaPage .rma-sheet>tbody>tr.rma-close>td{background:var(--gsoft);border-color:#cfe6d8}
#rmaPage .rma-sheet>tbody>tr.rma-close>td{border-top:2.5px solid var(--g)}
#rmaPage .rma-sheet>tbody>tr.tot>td{
   background:#f4f6f5;font-weight:700;border-top:2px solid var(--line);
   border-bottom:2.5px double var(--muted)}
#rmaPage .rma-sheet>tbody>tr.rma-open>td .rma-what,
#rmaPage .rma-sheet>tbody>tr.rma-close>td .rma-what{color:var(--gd);text-transform:uppercase;
   font-size:12px;letter-spacing:.5px}

#rmaPage .rma-foot{display:flex;justify-content:space-between;align-items:center;gap:12px;
   padding:12px 16px;font-size:12px;color:var(--muted)}
#rmaPage .rma-tally{font-weight:700;padding:4px 11px;border-radius:6px;
   background:var(--gsoft);color:var(--gd);border:1px solid #cfe6d8}
#rmaPage .rma-tally.off{background:var(--redS);color:var(--red);border-color:#f3c9c6}

#rmaPage .rma-empty{padding:44px 24px;text-align:center;color:var(--muted);font-size:13px;line-height:1.7}
#rmaPage .rma-start{padding:52px 24px;text-align:center}
#rmaPage .rma-start .ic{font-size:34px;color:#cfd8d3;margin-bottom:12px}
#rmaPage .rma-start h3{font-size:15px;font-weight:700;color:var(--ink);margin:0 0 6px}
#rmaPage .rma-start p{font-size:13px;color:var(--muted);margin:0;line-height:1.7}

/* The batch a movement belongs to, under what happened. Quiet: it is
   which drum moved, not one of the figures being checked. */
#rmaPage .rma-batch{display:inline-flex;align-items:center;gap:5px;margin-top:3px;
   font-family:var(--mono);font-size:11px;font-weight:600;color:var(--ink2);
   text-decoration:none;padding:1px 7px;border-radius:4px;
   background:var(--slateS);border:1px solid #dfe5e9;transition:background-color .15s,color .15s}
#rmaPage a.rma-batch:hover{background:var(--gsoft);border-color:#cfe6d8;color:var(--gd);text-decoration:none}
#rmaPage .rma-batch i{font-size:9px;opacity:.6}

@media(max-width:900px){#rmaPage{padding:16px}#rmaPage .sdx-head{flex-direction:column}}
@media print{#rmaPage .sdx-head .sdx-tools,#rmaPage .sdx-cb.filters{display:none}}
</style>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx" id="rmaPage">

            <div class="sdx-head">
                <div>
                    <h1>Raw Material <span style="font-weight:500;color:var(--muted)">(Movement Analysis)</span></h1>
                    <div class="sdx-meta">
                        One raw material, one date range, and every movement in between —
                        what stores held when it opened, and what is left at the end.
                    </div>
                </div>
                @if($report)
                    <div class="sdx-tools">
                        <a class="sdx-btn g sm" target="_blank"
                           href="{{url('admin/movement-analysis/raw-material/pdf?' . http_build_query($data))}}">
                            <i class="fa fa-file-pdf-o"></i> Download PDF
                        </a>
                    </div>
                @endif
            </div>

            @if(Session::has('flash_message_error'))
                <div class="sdx-note bad">{!! session('flash_message_error') !!}</div>
            @endif
            @if($error)
                <div class="sdx-note bad">{{ $error }}</div>
            @endif

            <div class="sdx-card">
                <div class="sdx-cb filters">
                    <form method="get" action="{{url('admin/movement-analysis/raw-material')}}">
                        <div class="rma-filters">
                            <div class="sdx-f">
                                <label for="f-material">Raw Material <span class="rq">*</span></label>
                                <select name="raw_material_id" id="f-material" class="sdx-in rmaType" required>
                                    <option value="">— Select Raw Material —</option>
                                    @foreach($materials as $material)
                                        <option value="{{$material->id}}"
                                            @if((string) $data['raw_material_id'] === (string) $material->id) selected @endif>
                                            {{$material->name}}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="sdx-f">
                                <label for="f-from">From <span class="rq">*</span></label>
                                {{-- Nothing has moved tomorrow, so neither box offers it. --}}
                                <input type="date" class="sdx-in" id="f-from" name="from"
                                       value="{{$data['from']}}" max="{{ date('Y-m-d') }}" required>
                            </div>
                            <div class="sdx-f">
                                <label for="f-to">To <span class="rq">*</span></label>
                                <input type="date" class="sdx-in" id="f-to" name="to"
                                       value="{{$data['to']}}" max="{{ date('Y-m-d') }}" required>
                            </div>
                            <div class="sdx-f">
                                <label>&nbsp;</label>
                                <div class="btns">
                                    <button type="submit" class="sdx-btn g"><i class="fa fa-search"></i> Show Movement</button>
                                    @if($report)
                                        <a class="sdx-btn ghost" href="{{url('admin/movement-analysis/raw-material')}}">Reset</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            @if(!$report)
                <div class="sdx-card">
                    <div class="rma-start">
                        <div class="ic"><i class="fa fa-exchange"></i></div>
                        <h3>Choose a raw material and a date range</h3>
                        <p>
                            The report shows what stores held when the range opened, then
                            every consignment received, everything issued to production and
                            every write-off in between.
                        </p>
                    </div>
                </div>
            @else
                @php
                    $qty = function ($value) { return \App\RawMaterialStockLedger::formatQty($value); };
                @endphp

                <div class="sdx-card">
                    <div class="sdx-ch">
                        <div class="t"><span class="ix"><i class="fa fa-exchange"></i></span>
                            {{ optional($report['material'])->name ?: 'Raw Material' }}
                            <small>
                                {{ $report['from']->format('d M Y') }} to {{ $report['to']->format('d M Y') }}
                            </small>
                        </div>
                        <span class="sdx-chip {{ count($report['events']) ? 'ok' : 'mute' }}">
                            {{ count($report['events']) }}
                            {{ count($report['events']) == 1 ? 'movement' : 'movements' }}
                        </span>
                    </div>
                    <div class="sdx-cb">
                        <table class="rma-sheet">
                            <thead>
                                <tr>
                                    <th width="12%">Date</th>
                                    <th width="46%">Particulars</th>
                                    <th width="13%" class="num">In (Kg)</th>
                                    <th width="13%" class="num">Out (Kg)</th>
                                    <th width="16%" class="num">Balance (Kg)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="rma-open">
                                    <td><div class="rma-date">{{ $report['from']->format('d/m/y') }}</div></td>
                                    <td><div class="rma-what">Opening Stock</div></td>
                                    <td class="num">—</td>
                                    <td class="num">—</td>
                                    <td class="num rma-bal">{{ $qty($report['opening']) }}<span class="rma-u">Kg</span></td>
                                </tr>

                                @foreach($report['events'] as $event)
                                    <tr>
                                        <td><div class="rma-date">{{ $event['date']->format('d/m/y') }}</div></td>
                                        <td>
                                            <div class="rma-what">{{ $event['what'] }}</div>
                                            {{-- Which drum moved. A link into that batch's own
                                                 ledger when the line names one; plain text when
                                                 it does not, because there is nothing to open. --}}
                                            @if($event['batch'])
                                                @if($event['ref'])
                                                    <a href="javascript:;" class="rma-batch RmHistory"
                                                       data-id="{{ (int) str_replace('rawmaterial:', '', $event['ref']) }}"
                                                       title="History of batch {{ $event['batch'] }}">
                                                        <i class="fa fa-history"></i> Batch {{ $event['batch'] }}
                                                    </a>
                                                @else
                                                    <span class="rma-batch">Batch {{ $event['batch'] }}</span>
                                                @endif
                                            @endif
                                            @if($event['doc_ref'])
                                                <div class="rma-note">Ref {{ $event['doc_ref'] }}</div>
                                            @endif
                                            @if($event['note'])
                                                <div class="rma-note">{{ $event['note'] }}</div>
                                            @endif
                                            @if($event['by'])
                                                <div class="rma-by">by {{ $event['by'] }}</div>
                                            @endif
                                        </td>
                                        <td class="num">
                                            @if($event['in'] > 0)
                                                <span class="rma-in">{{ $qty($event['in']) }}<span class="rma-u">Kg</span></span>
                                            @else — @endif
                                        </td>
                                        <td class="num">
                                            @if($event['out'] > 0)
                                                <span class="rma-out">{{ $qty($event['out']) }}<span class="rma-u">Kg</span></span>
                                            @else — @endif
                                        </td>
                                        <td class="num rma-bal">{{ $qty($event['balance']) }}<span class="rma-u">Kg</span></td>
                                    </tr>
                                @endforeach

                                @if(!count($report['events']))
                                    <tr>
                                        <td colspan="5" class="rma-empty">
                                            Nothing moved between these dates.
                                        </td>
                                    </tr>
                                @endif

                                <tr class="tot">
                                    <td></td><td>Total</td>
                                    <td class="num rma-in">{{ $qty($report['total_in']) }}<span class="rma-u">Kg</span></td>
                                    <td class="num rma-out">{{ $qty($report['total_out']) }}<span class="rma-u">Kg</span></td>
                                    <td class="num"></td>
                                </tr>
                                <tr class="rma-close">
                                    <td><div class="rma-date">{{ $report['to']->format('d/m/y') }}</div></td>
                                    <td colspan="3"><div class="rma-what">Closing Stock</div></td>
                                    <td class="num rma-bal">{{ $qty($report['closing']) }}<span class="rma-u">Kg</span></td>
                                </tr>
                            </tbody>
                        </table>

                        <div class="rma-foot">
                            <span>Opening plus In less Out, against what the ledger closed at.</span>
                            <span class="rma-tally {{ $report['tallies'] ? '' : 'off' }}">
                                {{ $report['tallies']
                                    ? '✓ Tallies'
                                    : '⚠ Off by ' . $qty(abs($report['opening'] + $report['total_in'] - $report['total_out'] - $report['closing'])) . ' Kg' }}
                            </span>
                        </div>
                    </div>
                </div>
            @endif

        </div>
    </div>
</div>

@include('admin.inventories.partials.raw-material-history-modal')

<script>
$(function () { $('.rmaType').select2({ width: '100%' }); });
</script>
@endsection
