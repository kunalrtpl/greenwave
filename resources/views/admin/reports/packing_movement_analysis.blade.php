@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
<style>
/* ══════════════ Packing Material (Movement Analysis) ══════════════
   The packing half of the pair whose other half is Finished Products.
   Same balance-sheet shape deliberately: ruled columns, an In side and an
   Out side, and a closing figure that has to agree with the shelf.

   .pma-open / .pma-close rather than .open / .close — Bootstrap owns both
   of those and would collapse the rows out of the card. */

#pmaPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#pmaPage .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}
#pmaPage .sdx-cb{padding:0}
#pmaPage .sdx-cb.filters{padding:18px 22px}

#pmaPage .pma-filters{display:grid;grid-template-columns:2fr 1fr 1fr auto;gap:14px 16px;align-items:end}
#pmaPage .pma-filters .btns{display:flex;gap:8px}
@media(max-width:900px){#pmaPage .pma-filters{grid-template-columns:1fr}}

#pmaPage .select2-container{width:100%!important}
#pmaPage .select2-container .select2-selection--single{
   height:38px;border:1.4px solid var(--line);border-radius:var(--rs);background:#fff}
#pmaPage .select2-container .select2-selection--single .select2-selection__rendered{
   line-height:36px;padding-left:12px;color:var(--ink);font-size:13px}
#pmaPage .select2-container .select2-selection--single .select2-selection__arrow{height:36px}

#pmaPage .pma-sheet{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}
#pmaPage .pma-sheet>thead>tr>th{
   background:#f4f6f5;font-size:10.5px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:10px 14px;border:1px solid var(--line);text-align:left;white-space:nowrap}
#pmaPage .pma-sheet>thead>tr>th.num{text-align:right}
#pmaPage .pma-sheet>tbody>tr>td{
   padding:11px 14px;border:1px solid var(--line2);font-size:13px;vertical-align:top;background:#fff}
#pmaPage .pma-sheet>tbody>tr>td.num{text-align:right;font-family:var(--mono);white-space:nowrap}
#pmaPage .pma-sheet>tbody>tr:hover>td{background:var(--gsoft2)}

#pmaPage .pma-date{font-weight:600;color:var(--ink);white-space:nowrap}
#pmaPage .pma-what{font-weight:600;color:var(--ink)}
#pmaPage .pma-note{font-size:11.5px;color:var(--muted);margin-top:3px;line-height:1.45}
#pmaPage .pma-by{font-size:11px;color:#b6c0ba;margin-top:2px}

/* The unit on every figure, not only in the column head — the same as
   the finished-product register next door. */
#pmaPage .pma-u{font-family:var(--mono);font-size:10.5px;font-weight:600;
   color:var(--muted);margin-left:3px}
#pmaPage .pma-in .pma-u{color:#6f9e82}
#pmaPage .pma-out .pma-u{color:#d8a0a0}

#pmaPage .pma-in{color:var(--gd);font-weight:700}
#pmaPage .pma-out{color:var(--red);font-weight:700}
#pmaPage .pma-bal{font-weight:700;color:var(--ink)}

#pmaPage .pma-sheet>tbody>tr.pma-open>td,
#pmaPage .pma-sheet>tbody>tr.pma-close>td{background:var(--gsoft);border-color:#cfe6d8}
#pmaPage .pma-sheet>tbody>tr.pma-close>td{border-top:2.5px solid var(--g)}
#pmaPage .pma-sheet>tbody>tr.tot>td{
   background:#f4f6f5;font-weight:700;border-top:2px solid var(--line);
   border-bottom:2.5px double var(--muted)}
#pmaPage .pma-sheet>tbody>tr.pma-open>td .pma-what,
#pmaPage .pma-sheet>tbody>tr.pma-close>td .pma-what{color:var(--gd);text-transform:uppercase;
   font-size:12px;letter-spacing:.5px}

#pmaPage .pma-foot{display:flex;justify-content:space-between;align-items:center;gap:12px;
   padding:12px 16px;font-size:12px;color:var(--muted)}
#pmaPage .pma-tally{font-weight:700;padding:4px 11px;border-radius:6px;
   background:var(--gsoft);color:var(--gd);border:1px solid #cfe6d8}
#pmaPage .pma-tally.off{background:var(--redS);color:var(--red);border-color:#f3c9c6}

#pmaPage .pma-empty{padding:44px 24px;text-align:center;color:var(--muted);font-size:13px;line-height:1.7}
#pmaPage .pma-start{padding:52px 24px;text-align:center}
#pmaPage .pma-start .ic{font-size:34px;color:#cfd8d3;margin-bottom:12px}
#pmaPage .pma-start h3{font-size:15px;font-weight:700;color:var(--ink);margin:0 0 6px}
#pmaPage .pma-start p{font-size:13px;color:var(--muted);margin:0;line-height:1.7}

@media(max-width:900px){#pmaPage{padding:16px}#pmaPage .sdx-head{flex-direction:column}}
@media print{#pmaPage .sdx-head .sdx-tools,#pmaPage .sdx-cb.filters{display:none}}
</style>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx" id="pmaPage">

            <div class="sdx-head">
                <div>
                    <h1>Packing Material <span style="font-weight:500;color:var(--muted)">(Movement Analysis)</span></h1>
                    <div class="sdx-meta">
                        One packing type over a date range: what was on the shelf when it
                        opened, every movement, and what is left at the end.
                    </div>
                </div>
                @if($report)
                    <div class="sdx-tools">
                        <a class="sdx-btn g sm" target="_blank"
                           href="{{url('admin/movement-analysis/packing-material/pdf?' . http_build_query($data))}}">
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
                    <form method="get" action="{{url('admin/movement-analysis/packing-material')}}">
                        <div class="pma-filters">
                            <div class="sdx-f">
                                <label for="f-packing">Packing Type <span class="rq">*</span></label>
                                <select name="packing_type_id" id="f-packing" class="sdx-in pmaType" required>
                                    <option value="">— Select Packing Type —</option>
                                    @foreach($packings as $packing)
                                        <option value="{{$packing->id}}"
                                            @if((string) $data['packing_type_id'] === (string) $packing->id) selected @endif>
                                            {{$packing->name}}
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
                                        <a class="sdx-btn ghost" href="{{url('admin/movement-analysis/packing-material')}}">Reset</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            @if(!$report)
                <div class="sdx-card">
                    <div class="pma-start">
                        <div class="ic"><i class="fa fa-exchange"></i></div>
                        <h3>Choose a packing type and a date range</h3>
                        <p>
                            The report shows what was on the shelf when the range opened, then
                            every receipt, every entry that used packs, and every write-off in
                            between.
                        </p>
                    </div>
                </div>
            @else
                @php
                    $n = function ($value) { return number_format((int) $value); };
                @endphp

                <div class="sdx-card">
                    <div class="sdx-ch">
                        <div class="t"><span class="ix"><i class="fa fa-exchange"></i></span>
                            {{ optional($report['packing'])->name ?: 'Packing Type' }}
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
                        <table class="pma-sheet">
                            <thead>
                                <tr>
                                    <th width="12%">Date</th>
                                    <th width="46%">Particulars</th>
                                    <th width="13%" class="num">In (Packs)</th>
                                    <th width="13%" class="num">Out (Packs)</th>
                                    <th width="16%" class="num">Balance (Packs)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="pma-open">
                                    <td><div class="pma-date">{{ $report['from']->format('d/m/y') }}</div></td>
                                    <td><div class="pma-what">Opening Stock</div></td>
                                    <td class="num">—</td>
                                    <td class="num">—</td>
                                    <td class="num pma-bal">{{ $n($report['opening']) }}<span class="pma-u">packs</span></td>
                                </tr>

                                @foreach($report['events'] as $event)
                                    <tr>
                                        <td><div class="pma-date">{{ $event['date']->format('d/m/y') }}</div></td>
                                        <td>
                                            <div class="pma-what">{{ $event['what'] }}</div>
                                            @if($event['ref'])
                                                <div class="pma-note">Ref {{ $event['ref'] }}</div>
                                            @endif
                                            @if($event['note'])
                                                <div class="pma-note">{{ $event['note'] }}</div>
                                            @endif
                                            @if($event['by'])
                                                <div class="pma-by">by {{ $event['by'] }}</div>
                                            @endif
                                        </td>
                                        <td class="num">
                                            @if($event['in'] > 0)
                                                <span class="pma-in">{{ $n($event['in']) }}<span class="pma-u">packs</span></span>
                                            @else — @endif
                                        </td>
                                        <td class="num">
                                            @if($event['out'] > 0)
                                                <span class="pma-out">{{ $n($event['out']) }}<span class="pma-u">packs</span></span>
                                            @else — @endif
                                        </td>
                                        <td class="num pma-bal">{{ $n($event['balance']) }}<span class="pma-u">packs</span></td>
                                    </tr>
                                @endforeach

                                @if(!count($report['events']))
                                    <tr>
                                        <td colspan="5" class="pma-empty">
                                            Nothing moved between these dates.
                                        </td>
                                    </tr>
                                @endif

                                <tr class="tot">
                                    <td></td><td>Total</td>
                                    <td class="num pma-in">{{ $n($report['total_in']) }}<span class="pma-u">packs</span></td>
                                    <td class="num pma-out">{{ $n($report['total_out']) }}<span class="pma-u">packs</span></td>
                                    <td class="num"></td>
                                </tr>
                                <tr class="pma-close">
                                    <td><div class="pma-date">{{ $report['to']->format('d/m/y') }}</div></td>
                                    <td colspan="3"><div class="pma-what">Closing Stock</div></td>
                                    <td class="num pma-bal">{{ $n($report['closing']) }}<span class="pma-u">packs</span></td>
                                </tr>
                            </tbody>
                        </table>

                        <div class="pma-foot">
                            <span>Opening plus In less Out, against what the ledger closed at.</span>
                            <span class="pma-tally {{ $report['tallies'] ? '' : 'off' }}">
                                {{ $report['tallies']
                                    ? '✓ Tallies'
                                    : '⚠ Off by ' . $n(abs($report['opening'] + $report['total_in'] - $report['total_out'] - $report['closing'])) . ' packs' }}
                            </span>
                        </div>
                    </div>
                </div>
            @endif

        </div>
    </div>
</div>

<script>
$(function () { $('.pmaType').select2({ width: '100%' }); });
</script>
@endsection
