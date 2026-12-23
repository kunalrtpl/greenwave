@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
@include('admin.inventories.partials.stock-adjustment-styles')
<style>
/* ══════════════ Raw Material (Current Stock Position) ══════════════
   The third of the set, beside Finished Products and Packing Material.
   Same furniture deliberately — a desk moving between the three in the
   menu should not have to learn a third screen.

   Reads like the finished-product sheet rather than the packing one,
   because raw material is held in batches: a consignment arrives with its
   own supplier batch number, and what is left of it is what the drum
   holds. So each material carries the batches making its total up. */

#rcsPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#rcsPage .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}
#rcsPage .sdx-cb{padding:0}
#rcsPage .sdx-cb.filters{padding:18px 22px}

#rcsPage .sdx-ch .t{display:flex;align-items:center;gap:10px;font-size:14px;font-weight:700;color:var(--ink)}
#rcsPage .sdx-ch .t small{font-weight:500;color:var(--muted);font-size:11.5px}
#rcsPage .sdx-ch .ix{display:inline-flex;align-items:center;justify-content:center;
   width:26px;height:26px;border-radius:7px;background:var(--gsoft);color:var(--gd);font-size:12px}

#rcsPage .rcs-filters{display:grid;grid-template-columns:auto 2fr auto;gap:14px 16px;align-items:end}
#rcsPage .rcs-filters .btns{display:flex;gap:8px}
@media(max-width:900px){#rcsPage .rcs-filters{grid-template-columns:1fr}}

#rcsPage .rcs-scope{display:inline-flex;border:1.4px solid var(--line);border-radius:var(--rs);
   overflow:hidden;background:#fff;height:38px}
#rcsPage .rcs-scope label{display:flex;align-items:center;padding:0 16px;margin:0;cursor:pointer;
   font-size:13px;font-weight:600;color:var(--ink2);white-space:nowrap;
   transition:background-color .15s,color .15s}
#rcsPage .rcs-scope label + label{border-left:1.4px solid var(--line)}
#rcsPage .rcs-scope input{position:absolute;opacity:0;pointer-events:none}
#rcsPage .rcs-scope label.on{background:var(--g);color:#fff}
#rcsPage .rcs-pick.off{opacity:.45;pointer-events:none}

#rcsPage .select2-container{width:100%!important}
#rcsPage .select2-container .select2-selection--single{
   height:38px;border:1.4px solid var(--line);border-radius:var(--rs);background:#fff}
#rcsPage .select2-container .select2-selection--single .select2-selection__rendered{
   line-height:36px;padding-left:12px;color:var(--ink);font-size:13px}
#rcsPage .select2-container .select2-selection--single .select2-selection__arrow{height:36px}

#rcsPage .rcs-tiles{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin:0 0 18px}
@media(max-width:900px){#rcsPage .rcs-tiles{grid-template-columns:1fr}}
#rcsPage .rcs-tile{background:#fff;border:1px solid var(--line);border-radius:var(--r);padding:15px 18px}
#rcsPage .rcs-tile.lead{background:var(--gsoft2);border-color:#cfe6d8}
#rcsPage .rcs-tile .k{font-size:10.5px;font-weight:700;letter-spacing:.7px;text-transform:uppercase;
   color:var(--muted)}
#rcsPage .rcs-tile .v{font-size:25px;font-weight:700;color:var(--ink);margin-top:5px;
   font-variant-numeric:tabular-nums;line-height:1.15}
#rcsPage .rcs-tile.lead .v{color:var(--gd)}
#rcsPage .rcs-tile .v small{font-size:12px;font-weight:600;color:var(--muted)}
#rcsPage .rcs-tile .n{font-size:11.5px;color:var(--muted);margin-top:3px}

#rcsPage .rcs-sheet{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}
#rcsPage .rcs-sheet>thead>tr>th{
   background:#f4f6f5;font-size:10.5px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:10px 14px;border:1px solid var(--line);text-align:left;white-space:nowrap}
#rcsPage .rcs-sheet>thead>tr>th.num{text-align:right}
#rcsPage .rcs-sheet>tbody>tr>td{
   padding:12px 14px;border:1px solid var(--line2);font-size:13px;vertical-align:top;background:#fff}
#rcsPage .rcs-sheet>tbody>tr>td.num{text-align:right;font-family:var(--mono);white-space:nowrap}
#rcsPage .rcs-sheet>tbody>tr:hover>td{background:var(--gsoft2)}

#rcsPage .rcs-sno{color:var(--muted);font-family:var(--mono);font-size:12px}
#rcsPage .rcs-name{font-weight:700;color:var(--ink);font-size:13.5px}
#rcsPage .rcs-code{font-size:11.5px;color:var(--muted);margin-top:2px}
#rcsPage .rcs-qty{font-weight:700;color:var(--gd);font-size:14px}
#rcsPage .rcs-qty small{font-size:11px;font-weight:600;color:var(--muted)}
#rcsPage .rcs-qty.nil{color:var(--muted)}

/* ── The batch lines under each material ──
   Capped rather than left to fill the cell: a batch number and its
   quantity belong within a glance of each other, and a column wide enough
   for the longest material name is far wider than that. */
#rcsPage .rcs-batches{margin:0;padding:0;list-style:none;max-width:360px}
#rcsPage .rcs-batches li{display:flex;align-items:center;gap:10px;font-size:12.5px;
   color:var(--ink2);line-height:1.9}
/* Fixed widths rather than a stretch: the three run as columns down the
   sheet, so batch sits under batch and figure under figure. */
#rcsPage .rcs-batches .no{font-family:var(--mono);font-weight:600;color:var(--ink);
   flex:1 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
#rcsPage .rcs-batches .on{flex:0 0 76px;font-size:11px;color:var(--muted);white-space:nowrap}
#rcsPage .rcs-batches .q{flex:0 0 86px;font-family:var(--mono);text-align:right;
   white-space:nowrap;color:var(--ink)}
#rcsPage .rcs-batches li.loose .no{overflow:visible;text-overflow:clip;
   color:var(--amber);font-family:inherit;font-weight:600}

/* Where the batch came from. Raw material has one source today, so the
   mark says which stage of QC it has reached instead — approved is the
   one that matters, the rest are neutral. */
#rcsPage .rcs-tag{display:inline-block;min-width:38px;text-align:center;
   font-size:9.5px;font-weight:700;letter-spacing:.6px;padding:2px 6px;border-radius:4px;
   background:var(--blueS);color:var(--blue);border:1px solid #cfe0f2}
#rcsPage .rcs-tag.ok{background:var(--gsoft);color:var(--gd);border-color:#cfe6d8}
#rcsPage .rcs-tag.loose{background:var(--amberS);color:var(--amber);border-color:#ead9b0}

/* Quiet until the row is under the cursor: an aid, not part of the
   figures being read. */
#rcsPage .rcs-hist{flex:0 0 20px;text-align:center;font-size:12px;
   color:#dfe6e2;text-decoration:none;transition:color .12s}
#rcsPage tr:hover .rcs-hist{color:var(--muted)}
#rcsPage .rcs-hist:hover,#rcsPage tr:hover .rcs-hist:hover{color:var(--g)}
#rcsPage .rcs-hist.off{cursor:default}
#rcsPage .rcs-none{font-size:12px;color:var(--muted);margin-top:7px}

#rcsPage .rcs-sheet>tbody>tr.tot>td{
   background:#f4f6f5;font-weight:700;border-top:2px solid var(--line);
   border-bottom:2.5px double var(--muted)}
#rcsPage .rcs-sheet>tbody>tr.tot>td .l{color:var(--gd);text-transform:uppercase;
   font-size:12px;letter-spacing:.5px}

#rcsPage .rcs-empty{padding:44px 24px;text-align:center;color:var(--muted);font-size:13px;line-height:1.7}
#rcsPage .rcs-start{padding:52px 24px;text-align:center}
#rcsPage .rcs-start .ic{font-size:34px;color:#cfd8d3;margin-bottom:12px}
#rcsPage .rcs-start h3{font-size:15px;font-weight:700;color:var(--ink);margin:0 0 6px}
#rcsPage .rcs-start p{font-size:13px;color:var(--muted);margin:0;line-height:1.7}

@media(max-width:900px){#rcsPage{padding:16px}#rcsPage .sdx-head{flex-direction:column}}
@media print{#rcsPage .sdx-head .sdx-tools,#rcsPage .sdx-cb.filters{display:none}}
</style>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx" id="rcsPage">

            <div class="sdx-head">
                <div>
                    <h1>Raw Material <span style="font-weight:500;color:var(--muted)">(Current Stock Position)</span></h1>
                    <div class="sdx-meta">
                        Raw material in stores as on today, with the batches each
                        total is held against.
                    </div>
                </div>
                @if($report)
                    <div class="sdx-tools">
                        <a class="sdx-btn g sm" target="_blank"
                           href="{{url('admin/current-stock/raw-material/pdf?' . http_build_query(array_except($data, ['ran'])))}}">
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
                    <form method="get" action="{{url('admin/current-stock/raw-material')}}" id="rcsForm">
                        <div class="rcs-filters">
                            <div class="sdx-f">
                                <label>Show</label>
                                <div class="rcs-scope">
                                    <label class="{{ $data['scope'] === 'all' ? 'on' : '' }}">
                                        <input type="radio" name="scope" value="all"
                                               @if($data['scope'] === 'all') checked @endif>
                                        <span>All Raw Material</span>
                                    </label>
                                    <label class="{{ $data['scope'] === 'material' ? 'on' : '' }}">
                                        <input type="radio" name="scope" value="material"
                                               @if($data['scope'] === 'material') checked @endif>
                                        <span>Selected Material</span>
                                    </label>
                                </div>
                            </div>
                            <div class="sdx-f rcs-pick {{ $data['scope'] === 'material' ? '' : 'off' }}" id="rcsPick">
                                <label for="f-material">Raw Material</label>
                                <select name="raw_material_id" id="f-material" class="sdx-in rcsType">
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
                                <label>&nbsp;</label>
                                <div class="btns">
                                    <button type="submit" class="sdx-btn g"><i class="fa fa-search"></i> Show Stock</button>
                                    @if($report)
                                        <a class="sdx-btn ghost" href="{{url('admin/current-stock/raw-material')}}">Reset</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            @if(!$report)
                <div class="sdx-card">
                    <div class="rcs-start">
                        <div class="ic"><i class="fa fa-flask"></i></div>
                        <h3>Show stock for all raw material, or pick one</h3>
                        <p>
                            Every raw material holding stock today, with the batches
                            making each total up.
                        </p>
                    </div>
                </div>
            @else
                @php
                    $qty = function ($value) { return \App\RawMaterialStockLedger::formatQty($value); };
                @endphp

                <div class="rcs-tiles">
                    <div class="rcs-tile lead">
                        <div class="k">Stock In Stores</div>
                        <div class="v">{{ $qty($report['total']) }} <small>Kg</small></div>
                        <div class="n">as on {{ $report['as_on']->format('d M Y') }}</div>
                    </div>
                    <div class="rcs-tile">
                        <div class="k">Raw Materials</div>
                        <div class="v">{{ count($report['materials']) }}</div>
                        <div class="n">{{ $report['single'] ? 'the one selected' : 'holding stock today' }}</div>
                    </div>
                    <div class="rcs-tile">
                        <div class="k">Batches</div>
                        <div class="v">{{ $report['batch_count'] }}</div>
                        <div class="n">with quantity left in them</div>
                    </div>
                </div>

                <div class="sdx-card">
                    <div class="sdx-ch">
                        <div class="t"><span class="ix"><i class="fa fa-flask"></i></span>
                            Current Stock
                            <small>Raw material &middot; as on {{ $report['as_on']->format('d M Y') }}</small>
                        </div>
                        <span class="sdx-chip {{ count($report['materials']) ? 'ok' : 'mute' }}">
                            {{ $report['single'] ? 'Selected material' : 'All raw material' }}
                        </span>
                    </div>
                    <div class="sdx-cb">
                        <table class="rcs-sheet">
                            <thead>
                                <tr>
                                    <th width="6%">S.No.</th>
                                    <th width="32%">Raw Material</th>
                                    <th width="32%">Held Against</th>
                                    <th width="22%" class="num">Stock (Kg)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($report['materials'] as $i => $row)
                                    <tr>
                                        <td><span class="rcs-sno">{{ $i + 1 }}</span></td>
                                        <td>
                                            <div class="rcs-name">{{ $row['name'] }}</div>
                                            <div class="rcs-code">{{ $row['code'] }}</div>
                                        </td>
                                        <td>
                                            @if(count($row['batches']) || $row['unbatched'] != 0)
                                                <ul class="rcs-batches">
                                                    @foreach($row['batches'] as $batch)
                                                        <?php $approved = $batch['status'] === 'QC Approved'; ?>
                                                        <li title="{{ $batch['status'] }} · {{ $qty($batch['received']) }} Kg received">
                                                            <span class="rcs-tag {{ $approved ? 'ok' : '' }}">{{ $approved ? 'QC' : 'NEW' }}</span>
                                                            <span class="no">{{ $batch['batch_no'] }}</span>
                                                            @if($batch['received_on'])
                                                                <span class="on">{{ $batch['received_on']->format('d M Y') }}</span>
                                                            @endif
                                                            <span class="q">{{ $qty($batch['qty']) }} Kg</span>
                                                            {{-- Straight into this batch's own ledger, the
                                                                 same popup Stock Adjustment shows. --}}
                                                            <a href="javascript:;" class="rcs-hist RmHistory"
                                                               data-id="{{ $batch['id'] }}"
                                                               title="History of batch {{ $batch['batch_no'] }}"><i class="fa fa-history"></i></a>
                                                        </li>
                                                    @endforeach

                                                    @if($row['unbatched'] != 0)
                                                        {{-- Shown rather than absorbed: a storeman who cannot
                                                             find this in stores needs to know it was never
                                                             batched. Opening balances, and anything the job
                                                             card module still moves on its own. --}}
                                                        <li class="loose"
                                                            title="Opening balance, or stock moved before the raw material ledger existed">
                                                            <span class="rcs-tag loose">—</span>
                                                            <span class="no">Not held against any batch</span>
                                                            <span class="q">{{ $qty($row['unbatched']) }} Kg</span>
                                                            {{-- No batch, so nothing to open. --}}
                                                            <span class="rcs-hist off"></span>
                                                        </li>
                                                    @endif
                                                </ul>
                                            @else
                                                <div class="rcs-none">No batches holding stock.</div>
                                            @endif
                                        </td>
                                        <td class="num">
                                            <span class="rcs-qty {{ $row['stock'] > 0 ? '' : 'nil' }}">
                                                {{ $qty($row['stock']) }} <small>Kg</small>
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="rcs-empty">
                                            No raw material is holding stock today.
                                        </td>
                                    </tr>
                                @endforelse

                                @if(count($report['materials']) > 1)
                                    <tr class="tot">
                                        <td></td>
                                        <td><span class="l">Total stock in stores</span></td>
                                        <td></td>
                                        <td class="num">{{ $qty($report['total']) }} Kg</td>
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

@include('admin.inventories.partials.raw-material-history-modal')

<script>
$(function () {
    $('.rcsType').select2({ width: '100%' });

    function paint() {
        var scope = $('#rcsForm input[name="scope"]:checked').val();
        $('#rcsForm .rcs-scope label').each(function () {
            $(this).toggleClass('on', $(this).find('input').is(':checked'));
        });
        $('#rcsPick').toggleClass('off', scope !== 'material');
    }

    $('#rcsForm').on('change', 'input[name="scope"]', paint);

    // Picking a material means you want that material — the scope follows
    // rather than making you click twice.
    $('.rcsType').on('change', function () {
        if ($(this).val()) {
            $('#rcsForm input[name="scope"][value="material"]').prop('checked', true);
            paint();
        }
    });

    paint();
});
</script>
@endsection
