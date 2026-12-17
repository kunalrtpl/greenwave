@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
<style>
/* ══════════════ Packing Material (Current Stock Position) ══════════════
   The packing half of the pair whose other half is Finished Products.
   Same furniture deliberately — a desk moving between the two in the menu
   should not have to learn a second screen.

   One thing is missing by nature rather than by omission: there are no
   batch lines under a packing type. Packing is pooled, so no consignment
   owns a bag on the shelf. What goes under each type instead is how the
   figure was arrived at — received, used, last moved. */

#pksPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#pksPage .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}
#pksPage .sdx-cb{padding:0}
#pksPage .sdx-cb.filters{padding:18px 22px}

#pksPage .pks-filters{display:grid;grid-template-columns:auto 2fr auto;gap:14px 16px;align-items:end}
#pksPage .pks-filters .btns{display:flex;gap:8px}
@media(max-width:900px){#pksPage .pks-filters{grid-template-columns:1fr}}

#pksPage .pks-scope{display:inline-flex;border:1.4px solid var(--line);border-radius:var(--rs);
   overflow:hidden;background:#fff;height:38px}
#pksPage .pks-scope label{display:flex;align-items:center;padding:0 16px;margin:0;cursor:pointer;
   font-size:13px;font-weight:600;color:var(--ink2);white-space:nowrap;
   transition:background-color .15s,color .15s}
#pksPage .pks-scope label + label{border-left:1.4px solid var(--line)}
#pksPage .pks-scope input{position:absolute;opacity:0;pointer-events:none}
#pksPage .pks-scope label.on{background:var(--g);color:#fff}
#pksPage .pks-pick.off{opacity:.45;pointer-events:none}

#pksPage .select2-container{width:100%!important}
#pksPage .select2-container .select2-selection--single{
   height:38px;border:1.4px solid var(--line);border-radius:var(--rs);background:#fff}
#pksPage .select2-container .select2-selection--single .select2-selection__rendered{
   line-height:36px;padding-left:12px;color:var(--ink);font-size:13px}
#pksPage .select2-container .select2-selection--single .select2-selection__arrow{height:36px}

#pksPage .pks-tiles{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin:0 0 18px}
@media(max-width:900px){#pksPage .pks-tiles{grid-template-columns:1fr}}
#pksPage .pks-tile{background:#fff;border:1px solid var(--line);border-radius:var(--r);padding:15px 18px}
#pksPage .pks-tile.lead{background:var(--gsoft2);border-color:#cfe6d8}
#pksPage .pks-tile.warn{background:var(--amberS);border-color:#ead9b0}
#pksPage .pks-tile .k{font-size:10.5px;font-weight:700;letter-spacing:.7px;text-transform:uppercase;
   color:var(--muted)}
#pksPage .pks-tile .v{font-size:25px;font-weight:700;color:var(--ink);margin-top:5px;
   font-variant-numeric:tabular-nums;line-height:1.15}
#pksPage .pks-tile.lead .v{color:var(--gd)}
#pksPage .pks-tile.warn .v{color:var(--amber)}
#pksPage .pks-tile .v small{font-size:12px;font-weight:600;color:var(--muted)}
#pksPage .pks-tile .n{font-size:11.5px;color:var(--muted);margin-top:3px}

#pksPage .pks-sheet{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}
#pksPage .pks-sheet>thead>tr>th{
   background:#f4f6f5;font-size:10.5px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:10px 14px;border:1px solid var(--line);text-align:left;white-space:nowrap}
#pksPage .pks-sheet>thead>tr>th.num{text-align:right}
#pksPage .pks-sheet>tbody>tr>td{
   padding:12px 14px;border:1px solid var(--line2);font-size:13px;vertical-align:top;background:#fff}
#pksPage .pks-sheet>tbody>tr>td.num{text-align:right;font-family:var(--mono);white-space:nowrap}
#pksPage .pks-sheet>tbody>tr:hover>td{background:var(--gsoft2)}

#pksPage .pks-sno{color:var(--muted);font-family:var(--mono);font-size:12px}
#pksPage .pks-name{font-weight:700;color:var(--ink);font-size:13.5px}
#pksPage .pks-tare{font-size:11.5px;color:var(--muted);margin-top:2px}
#pksPage .pks-qty{font-weight:700;color:var(--gd);font-size:14px}
#pksPage .pks-qty small{font-size:11px;font-weight:600;color:var(--muted)}
#pksPage .pks-qty.nil{color:var(--muted)}

/* How the figure was arrived at — the nearest true answer to "where is it". */
/* Movement reads down a column now, so the figure needs no rule to tie it
   to a label and no stretch to reach the right edge of a wide cell. */
#pksPage .pks-mv{font-family:var(--mono);font-size:12.5px;font-weight:600;color:var(--ink)}
#pksPage .pks-mv.in{color:var(--g)}
#pksPage .pks-mv.out{color:var(--red)}
#pksPage .pks-when{font-family:var(--mono);font-size:11.5px;color:var(--ink2)}
#pksPage .pks-dash{color:#c3cdc7;font-size:12px}
#pksPage .pks-none{font-size:12px;color:var(--muted);margin-top:7px}

#pksPage .pks-off{display:inline-block;margin-top:7px;font-size:11px;font-weight:700;
   padding:3px 9px;border-radius:5px;background:var(--amberS);color:var(--amber);
   border:1px solid #ead9b0}

#pksPage .pks-sheet>tbody>tr.tot>td{
   background:#f4f6f5;font-weight:700;border-top:2px solid var(--line);
   border-bottom:2.5px double var(--muted)}
#pksPage .pks-sheet>tbody>tr.tot>td .l{color:var(--gd);text-transform:uppercase;
   font-size:12px;letter-spacing:.5px}

#pksPage .pks-empty{padding:44px 24px;text-align:center;color:var(--muted);font-size:13px;line-height:1.7}
#pksPage .pks-start{padding:52px 24px;text-align:center}
#pksPage .pks-start .ic{font-size:34px;color:#cfd8d3;margin-bottom:12px}
#pksPage .pks-start h3{font-size:15px;font-weight:700;color:var(--ink);margin:0 0 6px}
#pksPage .pks-start p{font-size:13px;color:var(--muted);margin:0;line-height:1.7}

@media(max-width:900px){#pksPage{padding:16px}#pksPage .sdx-head{flex-direction:column}}
@media print{#pksPage .sdx-head .sdx-tools,#pksPage .sdx-cb.filters{display:none}}
</style>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx" id="pksPage">

            <div class="sdx-head">
                <div>
                    <h1>Packing Material <span style="font-weight:500;color:var(--muted)">(Current Stock Position)</span></h1>
                    <div class="sdx-meta">
                        Packs on the shelf as on today, with what was received against
                        each type and what has been used.
                    </div>
                </div>
                @if($report)
                    <div class="sdx-tools">
                        <a class="sdx-btn g sm" target="_blank"
                           href="{{url('admin/current-stock/packing-material/pdf?' . http_build_query(array_except($data, ['ran'])))}}">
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
                    <form method="get" action="{{url('admin/current-stock/packing-material')}}" id="pksForm">
                        <div class="pks-filters">
                            <div class="sdx-f">
                                <label>Show</label>
                                <div class="pks-scope">
                                    <label class="{{ $data['scope'] === 'all' ? 'on' : '' }}">
                                        <input type="radio" name="scope" value="all"
                                               @if($data['scope'] === 'all') checked @endif>
                                        <span>All Packing Material</span>
                                    </label>
                                    <label class="{{ $data['scope'] === 'packing' ? 'on' : '' }}">
                                        <input type="radio" name="scope" value="packing"
                                               @if($data['scope'] === 'packing') checked @endif>
                                        <span>Selected Type</span>
                                    </label>
                                </div>
                            </div>
                            <div class="sdx-f pks-pick {{ $data['scope'] === 'packing' ? '' : 'off' }}" id="pksPick">
                                <label for="f-packing">Packing Type</label>
                                <select name="packing_type_id" id="f-packing" class="sdx-in pksType">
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
                                <label>&nbsp;</label>
                                <div class="btns">
                                    <button type="submit" class="sdx-btn g"><i class="fa fa-search"></i> Show Stock</button>
                                    @if($report)
                                        <a class="sdx-btn ghost" href="{{url('admin/current-stock/packing-material')}}">Reset</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            @if(!$report)
                <div class="sdx-card">
                    <div class="pks-start">
                        <div class="ic"><i class="fa fa-archive"></i></div>
                        <h3>Show stock for all packing material, or pick a type</h3>
                        <p>
                            Every packing type holding packs today, with what was received
                            against it and what has gone out.<br>
                            Packing is pooled, so there are no batch lines — the movement is
                            what says how the figure was arrived at.
                        </p>
                    </div>
                </div>
            @else
                @php
                    $n = function ($value) { return number_format((int) $value); };
                @endphp

                <div class="pks-tiles">
                    <div class="pks-tile lead">
                        <div class="k">Packs On Shelf</div>
                        <div class="v">{{ $n($report['total']) }} <small>packs</small></div>
                        <div class="n">as on {{ $report['as_on']->format('d M Y') }}</div>
                    </div>
                    <div class="pks-tile">
                        <div class="k">Packing Types</div>
                        <div class="v">{{ count($report['types']) }}</div>
                        <div class="n">{{ $report['single'] ? 'the one selected' : 'in stock or used' }}</div>
                    </div>
                    <div class="pks-tile {{ $report['off'] ? 'warn' : '' }}">
                        <div class="k">Ledger Check</div>
                        <div class="v">{{ $report['off'] ? $report['off'] : '✓' }}</div>
                        <div class="n">
                            {{ $report['off']
                                ? ($report['off'] == 1 ? 'type does not tally' : 'types do not tally')
                                : 'every type tallies' }}
                        </div>
                    </div>
                </div>

                <div class="sdx-card">
                    <div class="sdx-ch">
                        <div class="t"><span class="ix"><i class="fa fa-archive"></i></span>
                            Current Stock
                            <small>Packing material &middot; as on {{ $report['as_on']->format('d M Y') }}</small>
                        </div>
                        <span class="sdx-chip {{ count($report['types']) ? 'ok' : 'mute' }}">
                            {{ $report['single'] ? 'Selected type' : 'All packing material' }}
                        </span>
                    </div>
                    <div class="sdx-cb">
                        <table class="pks-sheet">
                            <thead>
                                {{--
                                   Received / used / last moved are columns, not a list
                                   tucked under the name. As a list they sat against the
                                   left of a very wide cell with their figures pushed to
                                   the right of it, and the eye had to cross the gap once
                                   per line. As columns they stack, and a type that has
                                   moved a lot is visible down the sheet rather than one
                                   row at a time.
                                --}}
                                <tr>
                                    <th width="6%">S.No.</th>
                                    <th width="30%">Packing Type</th>
                                    <th width="13%" class="num">Received</th>
                                    <th width="13%" class="num">Used</th>
                                    <th width="15%" class="num">Last Moved</th>
                                    <th width="23%" class="num">Stock (Packs)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($report['types'] as $i => $row)
                                    <tr>
                                        <td><span class="pks-sno">{{ $i + 1 }}</span></td>
                                        <td>
                                            <div class="pks-name">{{ $row['name'] }}</div>
                                            @if($row['tare'] > 0)
                                                <div class="pks-tare">Tare {{ \App\ProductInventory::qty($row['tare']) }} Kg</div>
                                            @endif
                                            @if(!$row['lines'])
                                                <div class="pks-none">Nothing recorded yet</div>
                                            @elseif(!$row['tallies'])
                                                {{-- Said out loud: packing moved without a line being
                                                     written, and the figure cannot be stood behind. --}}
                                                <span class="pks-off">
                                                    ⚠ Ledger says {{ $n($row['ledger']) }} — off by
                                                    {{ $n(abs($row['ledger'] - $row['stock'])) }}
                                                </span>
                                            @endif
                                        </td>
                                        <td class="num">
                                            @if($row['lines'])
                                                <span class="pks-mv in">{{ $n($row['in']) }}</span>
                                            @else
                                                <span class="pks-dash">—</span>
                                            @endif
                                        </td>
                                        <td class="num">
                                            @if($row['lines'] && $row['out'] > 0)
                                                <span class="pks-mv out">{{ $n($row['out']) }}</span>
                                            @else
                                                <span class="pks-dash">—</span>
                                            @endif
                                        </td>
                                        <td class="num">
                                            @if($row['last_move'])
                                                <span class="pks-when">{{ $row['last_move']->format('d M Y') }}</span>
                                            @else
                                                <span class="pks-dash">—</span>
                                            @endif
                                        </td>
                                        <td class="num">
                                            <span class="pks-qty {{ $row['stock'] > 0 ? '' : 'nil' }}">
                                                {{ $n($row['stock']) }} <small>packs</small>
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="pks-empty">
                                            No packing type is holding stock today.
                                        </td>
                                    </tr>
                                @endforelse

                                @if(count($report['types']) > 1)
                                    <tr class="tot">
                                        <td></td>
                                        <td><span class="l">Total packs on shelf</span></td>
                                        <td class="num">{{ $n(array_sum(array_column($report['types'], 'in'))) }}</td>
                                        <td class="num">{{ $n(array_sum(array_column($report['types'], 'out'))) }}</td>
                                        <td></td>
                                        <td class="num">{{ $n($report['total']) }} packs</td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

        </div>
    </div>
</div>

<script>
$(function () {
    $('.pksType').select2({ width: '100%' });

    function paint() {
        var scope = $('#pksForm input[name="scope"]:checked').val();
        $('#pksForm .pks-scope label').each(function () {
            $(this).toggleClass('on', $(this).find('input').is(':checked'));
        });
        $('#pksPick').toggleClass('off', scope !== 'packing');
    }

    $('#pksForm').on('change', 'input[name="scope"]', paint);

    // Picking a type means you want that type — the scope follows rather
    // than making you click twice.
    $('.pksType').on('change', function () {
        if ($(this).val()) {
            $('#pksForm input[name="scope"][value="packing"]').prop('checked', true);
            paint();
        }
    });

    paint();
});
</script>
@endsection
