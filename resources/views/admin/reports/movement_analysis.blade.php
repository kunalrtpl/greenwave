@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
<style>
/* ══════════════ Movement Analysis ══════════════
   The register the stores desk kept by hand: opening stock batch by batch,
   every movement after it, and what is left. Laid out as a balance sheet
   because that is what it is — ruled columns, an In side and an Out side,
   and a total that has to agree with the stock figure.

   Production is absent only because job cards are on hold. Those movements
   are already in the ledger's vocabulary, so they will appear here on the
   day they are switched on. */

#maPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#maPage .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}
#maPage .sdx-cb{padding:0}
#maPage .sdx-cb.filters{padding:18px 22px}

/* ── Filter bar ── */
#maPage .ma-filters{display:grid;grid-template-columns:2fr 1fr 1fr auto;gap:14px 16px;align-items:end}
#maPage .ma-filters .btns{display:flex;gap:8px}
@media(max-width:900px){#maPage .ma-filters{grid-template-columns:1fr}}

/* select2 has to be told to match the other inputs. */
#maPage .select2-container{width:100%!important}
#maPage .select2-container .select2-selection--single{
   height:38px;border:1.4px solid var(--line);border-radius:var(--rs);background:#fff}
#maPage .select2-container .select2-selection--single .select2-selection__rendered{
   line-height:36px;padding-left:12px;color:var(--ink);font-size:13px}
#maPage .select2-container .select2-selection--single .select2-selection__arrow{height:36px}

/* ── The sheet ── */
#maPage .ma-sheet{width:100%;border-collapse:collapse;margin:0;
   font-variant-numeric:tabular-nums}
#maPage .ma-sheet>thead>tr>th{
   background:#f4f6f5;font-size:10.5px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:10px 14px;border:1px solid var(--line);text-align:left;white-space:nowrap}
#maPage .ma-sheet>thead>tr>th.num{text-align:right}
#maPage .ma-sheet>tbody>tr>td{
   padding:11px 14px;border:1px solid var(--line2);font-size:13px;vertical-align:top;background:#fff}
#maPage .ma-sheet>tbody>tr>td.num{text-align:right;font-family:var(--mono);white-space:nowrap}
#maPage .ma-sheet>tbody>tr:hover>td{background:var(--gsoft2)}

#maPage .ma-date{font-weight:600;color:var(--ink);white-space:nowrap}
#maPage .ma-what{font-weight:600;color:var(--ink)}
#maPage .ma-party{font-weight:400;color:var(--ink2)}
#maPage .ma-note{font-size:11.5px;color:var(--muted);margin-top:3px;line-height:1.45}
#maPage .ma-by{font-size:11px;color:#b6c0ba;margin-top:2px}

/* The batch breakdown that sits under each event, as on the desk's sheet. */
/* Its own column now, so no rule is needed to tie it to the event above
   and no cap to stop it stretching across an empty half-cell. */
#maPage .ma-batches{margin:0;padding:0;list-style:none}
#maPage .ma-batches li{font-size:12px;color:var(--ink2);line-height:1.9;
   display:flex;align-items:center;gap:10px}
#maPage .ma-batches .b{font-family:var(--mono);font-weight:600;color:var(--ink);
   flex:1 1 auto;min-width:0}
#maPage .ma-batches .q{font-family:var(--mono);flex:0 0 86px;text-align:right}

/* The way into one batch's own ledger. Kept quiet until the row is under
   the cursor: it is an aid, not part of the figures being read. */
#maPage .ma-hist{flex:0 0 20px;text-align:center;font-size:12px;
   color:#c3cdc7;text-decoration:none;transition:color .12s}
#maPage .ma-hist:hover{color:var(--g)}
#maPage tr:hover .ma-hist{color:var(--muted)}
#maPage tr:hover .ma-hist:hover{color:var(--g)}
#maPage .ma-hist.off{cursor:default}

/* The unit, said on every figure rather than only in the column head —
   a number lifted out of this sheet should carry what it is measured in. */
#maPage .ma-u{font-family:var(--mono);font-size:10.5px;font-weight:600;
   color:var(--muted);margin-left:3px}
#maPage .ma-in .ma-u{color:#6f9e82}
#maPage .ma-out .ma-u{color:#d8a0a0}

#maPage .ma-in{color:var(--gd);font-weight:700}
#maPage .ma-out{color:var(--red);font-weight:700}
#maPage .ma-bal{font-weight:700;color:var(--ink)}

/* ── Opening, closing and the totals line ── */
#maPage .ma-sheet>tbody>tr.ma-open>td,
#maPage .ma-sheet>tbody>tr.ma-close>td{background:var(--gsoft);border-color:#cfe6d8}
#maPage .ma-sheet>tbody>tr.ma-close>td{border-top:2.5px solid var(--g)}
#maPage .ma-sheet>tbody>tr.tot>td{
   background:#f4f6f5;font-weight:700;border-top:2px solid var(--line);
   border-bottom:2.5px double var(--muted)}
#maPage .ma-sheet>tbody>tr.ma-open>td .ma-what,
#maPage .ma-sheet>tbody>tr.ma-close>td .ma-what{color:var(--gd);text-transform:uppercase;
   font-size:12px;letter-spacing:.5px}

#maPage .ma-empty{padding:44px 24px;text-align:center;color:var(--muted);font-size:13px;line-height:1.7}

/* ── The blank state, before anything is chosen ── */
#maPage .ma-start{padding:52px 24px;text-align:center}
#maPage .ma-start .ic{font-size:34px;color:#cfd8d3;margin-bottom:12px}
#maPage .ma-start h3{font-size:15px;font-weight:700;color:var(--ink);margin:0 0 6px}
#maPage .ma-start p{font-size:13px;color:var(--muted);margin:0;line-height:1.7}

@media(max-width:900px){
   #maPage{padding:16px}
   #maPage .sdx-head{flex-direction:column}
}
@media print{
   #maPage .sdx-head .sdx-tools,#maPage .sdx-cb.filters{display:none}
}
</style>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx" id="maPage">

            <div class="sdx-head">
                <div>
                    <h1>Finished Products <span style="font-weight:500;color:var(--muted)">(Movement Analysis)</span></h1>
                    <div class="sdx-meta">
                        One product over a date range: what was on the floor when it opened,
                        every movement batch by batch, and what is left at the end.
                    </div>
                </div>
                @if($report)
                    <div class="sdx-tools">
                        <a class="sdx-btn g sm" target="_blank"
                           href="{{url('admin/movement-analysis/finished-products/pdf?' . http_build_query($data))}}">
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
                    <form method="get" action="{{url('admin/movement-analysis/finished-products')}}">
                        <div class="ma-filters">
                            <div class="sdx-f">
                                <label for="f-product">Product <span class="rq">*</span></label>
                                <select name="product_id" id="f-product" class="sdx-in maProduct" required>
                                    <option value="">— Select Product —</option>
                                    @foreach($products as $product)
                                        <option value="{{$product['id']}}"
                                            @if((string) $data['product_id'] === (string) $product['id']) selected @endif>
                                            {{$product['product_name']}} ({{$product['product_code']}})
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
                                        <a class="sdx-btn ghost" href="{{url('admin/movement-analysis/finished-products')}}">Reset</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            @if(!$report)
                <div class="sdx-card">
                    <div class="ma-start">
                        <div class="ic"><i class="fa fa-line-chart"></i></div>
                        <h3>Choose a product and a date range</h3>
                        <p>
                            The report shows opening stock batch by batch, then every incoming entry,
                            sale and write-off in between, and what is left at the end.<br>
                            Production batches will appear here too once job cards are switched on.
                        </p>
                    </div>
                </div>
            @else
                <div class="sdx-card">
                    <div class="sdx-ch">
                        <div class="t"><span class="ix"><i class="fa fa-line-chart"></i></span>
                            {{ optional($report['product'])->product_name ?: 'Product' }}
                            <small>
                                {{ optional($report['product'])->product_code }}
                                &middot; {{ $report['from']->format('d M Y') }} to {{ $report['to']->format('d M Y') }}
                            </small>
                        </div>
                        <span class="sdx-chip {{ count($report['events']) ? 'ok' : 'mute' }}">
                            {{ count($report['events']) }}
                            {{ count($report['events']) == 1 ? 'movement' : 'movements' }}
                        </span>
                    </div>
                    <div class="sdx-cb">
                        <table class="ma-sheet">
                            <thead>
                                <tr>
                                    <th width="9%">Date</th>
                                    <th width="29%">Particulars</th>
                                    <th width="21%">Batches</th>
                                    <th width="12%" class="num">In (Kg)</th>
                                    <th width="12%" class="num">Out (Kg)</th>
                                    <th width="17%" class="num">Balance (Kg)</th>
                                </tr>
                            </thead>
@php
    /*
     | One batch line, wherever the sheet shows batches.
     |
     | The history link is only drawn when the number resolves to a batch
     | row. A line written before batches were named reads "No batch", and
     | there is nothing to open.
     */
    $batchLine = function ($batch, $qty, $sign = '') use ($report) {
        $ref  = isset($report['refs'][(string) $batch]) ? $report['refs'][(string) $batch] : null;
        $out  = '<li><span class="b">' . e($batch) . '</span>';
        $out .= '<span class="q">' . $sign . e(\App\ProductInventory::qty($qty))
              . '<span class="ma-u">Kg</span></span>';

        if ($ref) {
            $out .= '<a href="javascript:;" class="ma-hist SaHistory" data-ref="' . e($ref) . '"'
                  . ' title="History of batch ' . e($batch) . '"><i class="fa fa-history"></i></a>';
        } else {
            $out .= '<span class="ma-hist off"></span>';
        }

        return $out . '</li>';
    };
@endphp
                            <tbody>
                                {{-- Opening: what every batch held the moment the range began. --}}
                                <tr class="ma-open">
                                    <td><div class="ma-date">{{ $report['from']->format('d/m/y') }}</div></td>
                                    <td>
                                        <div class="ma-what">Opening Stock</div>
                                    </td>
                                    <td>
                                        @if(count($report['opening']['batches']))
                                            <ul class="ma-batches">
                                                @foreach($report['opening']['batches'] as $batch => $qty)
                                                    {!! $batchLine($batch, $qty) !!}
                                                @endforeach
                                            </ul>
                                        @else
                                            <div class="ma-note">Nothing on the floor on this date.</div>
                                        @endif
                                    </td>
                                    <td class="num">—</td>
                                    <td class="num">—</td>
                                    <td class="num ma-bal">{{ \App\ProductInventory::qty($report['opening']['total']) }}<span class="ma-u">Kg</span></td>
                                </tr>

                                @foreach($report['events'] as $event)
                                    <tr>
                                        <td><div class="ma-date">{{ $event['date']->format('d/m/y') }}</div></td>
                                        <td>
                                            <div class="ma-what">
                                                {{ $event['what'] }}@if($event['party'])<span class="ma-party"> — {{ $event['party'] }}</span>@endif
                                            </div>
                                            @if($event['ref'])
                                                <div class="ma-note">Ref {{ $event['ref'] }}</div>
                                            @endif
                                            @if($event['note'])
                                                <div class="ma-note">{{ $event['note'] }}</div>
                                            @endif
                                            @if($event['by'])
                                                <div class="ma-by">by {{ $event['by'] }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            {{-- The batches the event drew on, as the desk wrote them. --}}
                                            <ul class="ma-batches">
                                                @foreach($event['batches'] as $batch => $qty)
                                                    {!! $batchLine($batch, $qty, $event['out'] > 0 ? '−' : '') !!}
                                                @endforeach
                                            </ul>
                                        </td>
                                        <td class="num">
                                            @if($event['in'] > 0)
                                                <span class="ma-in">{{ \App\ProductInventory::qty($event['in']) }}<span class="ma-u">Kg</span></span>
                                            @else — @endif
                                        </td>
                                        <td class="num">
                                            @if($event['out'] > 0)
                                                <span class="ma-out">{{ \App\ProductInventory::qty($event['out']) }}<span class="ma-u">Kg</span></span>
                                            @else — @endif
                                        </td>
                                        <td class="num ma-bal">{{ \App\ProductInventory::qty($event['balance']) }}<span class="ma-u">Kg</span></td>
                                    </tr>
                                @endforeach

                                @if(!count($report['events']))
                                    <tr>
                                        <td colspan="6">
                                            <div class="ma-empty">
                                                Nothing moved in this range.<br>
                                                The opening and closing figures are therefore the same.
                                            </div>
                                        </td>
                                    </tr>
                                @endif

                                {{-- The two sides totalled, so the sheet can be checked at a glance. --}}
                                <tr class="tot">
                                    <td></td>
                                    <td>Total movement in this period</td>
                                    <td></td>
                                    <td class="num ma-in">{{ \App\ProductInventory::qty($report['total_in']) }}<span class="ma-u">Kg</span></td>
                                    <td class="num ma-out">{{ \App\ProductInventory::qty($report['total_out']) }}<span class="ma-u">Kg</span></td>
                                    <td class="num"></td>
                                </tr>

                                <tr class="ma-close">
                                    <td><div class="ma-date">{{ $report['to']->format('d/m/y') }}</div></td>
                                    <td>
                                        <div class="ma-what">Closing Stock</div>
                                    </td>
                                    <td>
                                        @if(count($report['closing']['batches']))
                                            <ul class="ma-batches">
                                                @foreach($report['closing']['batches'] as $batch => $qty)
                                                    {!! $batchLine($batch, $qty) !!}
                                                @endforeach
                                            </ul>
                                        @else
                                            <div class="ma-note">Nothing left on the floor on this date.</div>
                                        @endif
                                    </td>
                                    <td class="num">—</td>
                                    <td class="num">—</td>
                                    <td class="num ma-bal">{{ \App\ProductInventory::qty($report['closing']['total']) }}<span class="ma-u">Kg</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

        </div>
    </div>
</div>

<script type="text/javascript">
$(function(){
    // A searchable product list — there are several hundred of them.
    $('#maPage .maProduct').select2({ placeholder: 'Search by name or code', width: '100%' });
});
</script>

@include('admin.inventories.partials.stock-adjustment-styles')
@include('admin.inventories.partials.batch-history-modal')
@stop
