@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
<style>
/* ══════════════ Product Current Stock ══════════════
   What is on the floor as on today — every product, or one of them — with
   the batches making each total up underneath it.

   Drawn as a register rather than a plain table: the product line carries
   the figure that matters, and the batch lines indented under it say where
   that figure is physically sitting. That is how the stores desk wrote it
   by hand, and it is the question the sheet gets asked — not "how much",
   but "how much, and which drums".

   No date box anywhere. "As on current date" is the whole report; a date
   field would promise a back-dated balance this cannot work out. */

#pcsPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#pcsPage .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}
#pcsPage .sdx-cb{padding:0}
#pcsPage .sdx-cb.filters{padding:18px 22px}

/* ── Filter bar ── */
#pcsPage .pcs-filters{display:grid;grid-template-columns:auto 2fr auto;gap:14px 16px;align-items:end}
#pcsPage .pcs-filters .btns{display:flex;gap:8px}
@media(max-width:900px){#pcsPage .pcs-filters{grid-template-columns:1fr}}

/* All Products / Selected Product, as the client drew it at the top. */
#pcsPage .pcs-scope{display:inline-flex;border:1.4px solid var(--line);border-radius:var(--rs);
   overflow:hidden;background:#fff;height:38px}
#pcsPage .pcs-scope label{display:flex;align-items:center;padding:0 16px;margin:0;cursor:pointer;
   font-size:13px;font-weight:600;color:var(--ink2);white-space:nowrap;
   transition:background-color .15s,color .15s}
#pcsPage .pcs-scope label + label{border-left:1.4px solid var(--line)}
#pcsPage .pcs-scope input{position:absolute;opacity:0;pointer-events:none}
#pcsPage .pcs-scope input:checked + span{color:#fff}
#pcsPage .pcs-scope label.on{background:var(--g);color:#fff}

/* The product box is dimmed, not hidden, when All Products is chosen —
   a control that vanishes makes the form jump as you click. */
#pcsPage .pcs-pick.off{opacity:.45;pointer-events:none}

#pcsPage .select2-container{width:100%!important}
#pcsPage .select2-container .select2-selection--single{
   height:38px;border:1.4px solid var(--line);border-radius:var(--rs);background:#fff}
#pcsPage .select2-container .select2-selection--single .select2-selection__rendered{
   line-height:36px;padding-left:12px;color:var(--ink);font-size:13px}
#pcsPage .select2-container .select2-selection--single .select2-selection__arrow{height:36px}

/* ── Summary tiles ── */
#pcsPage .pcs-tiles{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin:0 0 18px}
@media(max-width:900px){#pcsPage .pcs-tiles{grid-template-columns:1fr}}
#pcsPage .pcs-tile{background:#fff;border:1px solid var(--line);border-radius:var(--r);padding:15px 18px}
#pcsPage .pcs-tile.lead{background:var(--gsoft2);border-color:#cfe6d8}
#pcsPage .pcs-tile .k{font-size:10.5px;font-weight:700;letter-spacing:.7px;text-transform:uppercase;
   color:var(--muted)}
#pcsPage .pcs-tile .v{font-size:25px;font-weight:700;color:var(--ink);margin-top:5px;
   font-variant-numeric:tabular-nums;line-height:1.15}
#pcsPage .pcs-tile.lead .v{color:var(--gd)}
#pcsPage .pcs-tile .v small{font-size:12px;font-weight:600;color:var(--muted)}
#pcsPage .pcs-tile .n{font-size:11.5px;color:var(--muted);margin-top:3px}

/* ── The register ── */
#pcsPage .pcs-sheet{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}
#pcsPage .pcs-sheet>thead>tr>th{
   background:#f4f6f5;font-size:10.5px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:10px 14px;border:1px solid var(--line);text-align:left;white-space:nowrap}
#pcsPage .pcs-sheet>thead>tr>th.num{text-align:right}
#pcsPage .pcs-sheet>tbody>tr>td{
   padding:12px 14px;border:1px solid var(--line2);font-size:13px;vertical-align:top;background:#fff}
#pcsPage .pcs-sheet>tbody>tr>td.num{text-align:right;font-family:var(--mono);white-space:nowrap}
#pcsPage .pcs-sheet>tbody>tr:hover>td{background:var(--gsoft2)}

#pcsPage .pcs-sno{color:var(--muted);font-family:var(--mono);font-size:12px}
#pcsPage .pcs-name{font-weight:700;color:var(--ink);font-size:13.5px}
#pcsPage .pcs-code{font-size:11.5px;color:var(--muted);margin-top:2px;font-family:var(--mono)}
#pcsPage .pcs-qty{font-weight:700;color:var(--gd);font-size:14px}
#pcsPage .pcs-qty small{font-size:11px;font-weight:600;color:var(--muted)}
#pcsPage .pcs-qty.nil{color:var(--muted)}

/* The batch lines under each product. */
/* Capped rather than left to fill the cell: a batch number and its
   quantity belong within a glance of each other, and a column wide enough
   for the longest product name is far wider than that. */
#pcsPage .pcs-batches{margin:0;padding:0;list-style:none;max-width:360px}
/* Quiet until the row is under the cursor: an aid, not part of the
   figures being read. */
#pcsPage .pcs-hist{flex:0 0 20px;text-align:center;font-size:12px;
   color:#dfe6e2;text-decoration:none;transition:color .12s}
#pcsPage tr:hover .pcs-hist{color:var(--muted)}
#pcsPage .pcs-hist:hover,#pcsPage tr:hover .pcs-hist:hover{color:var(--g)}
#pcsPage .pcs-hist.off{cursor:default}
#pcsPage .pcs-batches li{display:flex;align-items:center;gap:10px;font-size:12.5px;
   color:var(--ink2);line-height:1.9}
/* Fixed widths rather than a stretch: the three run as columns down the
   sheet, so batch sits under batch and figure under figure. */
#pcsPage .pcs-batches .no{font-family:var(--mono);font-weight:600;color:var(--ink);
   flex:1 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
#pcsPage .pcs-batches .on{flex:0 0 76px;font-size:11px;color:var(--muted);white-space:nowrap}
#pcsPage .pcs-batches .q{flex:0 0 86px;font-family:var(--mono);text-align:right;
   white-space:nowrap;color:var(--ink)}
/* The quantity is last and fixed-width, so it lands on the strip's right
   edge whether or not the line carries a date — the loose line keeps its
   figure in column while using the freed width for its words. */
#pcsPage .pcs-batches li.loose .no{overflow:visible;text-overflow:clip}

/* (Inw) / (Pro) — where the batch came from, in the client's own shorthand. */
#pcsPage .pcs-tag{display:inline-block;min-width:38px;text-align:center;
   font-size:9.5px;font-weight:700;letter-spacing:.6px;padding:2px 6px;border-radius:4px;
   background:var(--blueS);color:var(--blue);border:1px solid #cfe0f2}
#pcsPage .pcs-tag.pro{background:var(--violetS);color:var(--violet);border-color:#d9cffa}

/* Stock the product holds that no batch accounts for — opening balances and
   anything received before the batch ledger existed. Said plainly rather
   than folded into the total. */
#pcsPage .pcs-batches li.loose .no{color:var(--amber);font-family:inherit;font-weight:600}
#pcsPage .pcs-tag.loose{background:var(--amberS);color:var(--amber);border-color:#ead9b0}
#pcsPage .pcs-none{font-size:12px;color:var(--muted);margin-top:7px}

#pcsPage .pcs-sheet>tbody>tr.tot>td{
   background:#f4f6f5;font-weight:700;border-top:2px solid var(--line);
   border-bottom:2.5px double var(--muted)}
#pcsPage .pcs-sheet>tbody>tr.tot>td .l{color:var(--gd);text-transform:uppercase;
   font-size:12px;letter-spacing:.5px}

#pcsPage .pcs-empty{padding:44px 24px;text-align:center;color:var(--muted);font-size:13px;line-height:1.7}

/* ── The blank state ── */
#pcsPage .pcs-start{padding:52px 24px;text-align:center}
#pcsPage .pcs-start .ic{font-size:34px;color:#cfd8d3;margin-bottom:12px}
#pcsPage .pcs-start h3{font-size:15px;font-weight:700;color:var(--ink);margin:0 0 6px}
#pcsPage .pcs-start p{font-size:13px;color:var(--muted);margin:0;line-height:1.7}

@media(max-width:900px){
   #pcsPage{padding:16px}
   #pcsPage .sdx-head{flex-direction:column}
}
@media print{
   #pcsPage .sdx-head .sdx-tools,#pcsPage .sdx-cb.filters{display:none}
}
</style>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx" id="pcsPage">

            <div class="sdx-head">
                <div>
                    <h1>Finished Products <span style="font-weight:500;color:var(--muted)">(Current Stock Position)</span></h1>
                    <div class="sdx-meta">
                        Finished product on the floor as on today, with the batches
                        each total is sitting in.
                    </div>
                </div>
                @if($report)
                    <div class="sdx-tools">
                        <a class="sdx-btn g sm" target="_blank"
                           href="{{url('admin/current-stock/finished-products/pdf?' . http_build_query(array_except($data, ['ran'])))}}">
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
                    <form method="get" action="{{url('admin/current-stock/finished-products')}}" id="pcsForm">
                        <div class="pcs-filters">
                            <div class="sdx-f">
                                <label>Show</label>
                                <div class="pcs-scope">
                                    <label class="{{ $data['scope'] === 'all' ? 'on' : '' }}">
                                        <input type="radio" name="scope" value="all"
                                               @if($data['scope'] === 'all') checked @endif>
                                        <span>All Products</span>
                                    </label>
                                    <label class="{{ $data['scope'] === 'product' ? 'on' : '' }}">
                                        <input type="radio" name="scope" value="product"
                                               @if($data['scope'] === 'product') checked @endif>
                                        <span>Selected Product</span>
                                    </label>
                                </div>
                            </div>
                            <div class="sdx-f pcs-pick {{ $data['scope'] === 'product' ? '' : 'off' }}" id="pcsPick">
                                <label for="f-product">Product</label>
                                <select name="product_id" id="f-product" class="sdx-in pcsProduct">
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
                                <label>&nbsp;</label>
                                <div class="btns">
                                    <button type="submit" class="sdx-btn g"><i class="fa fa-search"></i> Show Stock</button>
                                    @if($report)
                                        <a class="sdx-btn ghost" href="{{url('admin/current-stock/finished-products')}}">Reset</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            @if(!$report)
                <div class="sdx-card">
                    <div class="pcs-start">
                        <div class="ic"><i class="fa fa-cubes"></i></div>
                        <h3>Show stock for all products, or pick one</h3>
                        <p>
                            Every product holding stock today, with the batch numbers
                            making each figure up underneath it.<br>
                            Production batches will appear here too once job cards are switched on.
                        </p>
                    </div>
                </div>
            @else
                @php
                    /* Thousands separated, trailing zeros off — the same rule
                       the PDF uses, so the screen and the printed sheet read
                       the same. 105453 is a figure nobody can scan; 105,453 is. */
                    $qty = function ($value) {
                        $value = round((float) $value, 3);

                        return number_format($value, (floor(abs($value)) == abs($value)) ? 0 : 3);
                    };
                @endphp

                <div class="pcs-tiles">
                    <div class="pcs-tile lead">
                        <div class="k">Stock On Floor</div>
                        <div class="v">{{ $qty($report['total']) }} <small>Kg</small></div>
                        <div class="n">as on {{ $report['as_on']->format('d M Y') }}</div>
                    </div>
                    <div class="pcs-tile">
                        <div class="k">Products</div>
                        <div class="v">{{ count($report['products']) }}</div>
                        <div class="n">{{ $report['single'] ? 'the one selected' : 'holding stock today' }}</div>
                    </div>
                    <div class="pcs-tile">
                        <div class="k">Batches</div>
                        <div class="v">{{ $report['batch_count'] }}</div>
                        <div class="n">with quantity left in them</div>
                    </div>
                </div>

                <div class="sdx-card">
                    <div class="sdx-ch">
                        <div class="t"><span class="ix"><i class="fa fa-cubes"></i></span>
                            Current Stock
                            <small>Finished product &middot; as on {{ $report['as_on']->format('d M Y') }}</small>
                        </div>
                        <span class="sdx-chip {{ count($report['products']) ? 'ok' : 'mute' }}">
                            {{ $report['single'] ? 'Selected product' : 'All products' }}
                        </span>
                    </div>
                    <div class="sdx-cb">
                        <table class="pcs-sheet">
                            <thead>
                                {{--
                                   The batch strip gets its own column rather than sitting
                                   under the product name. Under the name it had the whole
                                   width of the sheet to stretch across, so a batch number
                                   sat at the far left and its quantity at the far right
                                   with a hand's width of nothing between them. Beside the
                                   name it is the width it needs, and batch, date and
                                   quantity line up down the sheet.
                                --}}
                                <tr>
                                    <th width="6%">S.No.</th>
                                    <th width="32%">Product</th>
                                    <th width="32%">Held Against</th>
                                    <th width="22%" class="num">Stock (Kg)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($report['products'] as $i => $row)
                                    <tr>
                                        <td><span class="pcs-sno">{{ $i + 1 }}</span></td>
                                        <td>
                                            <div class="pcs-name">{{ $row['name'] }}</div>
                                            <div class="pcs-code">{{ $row['code'] }}</div>
                                        </td>
                                        <td>
                                            @if(count($row['batches']) || $row['unbatched'] != 0)
                                                <ul class="pcs-batches">
                                                    @foreach($row['batches'] as $batch)
                                                        <li title="{{ $batch['source_name'] }}">
                                                            <span class="pcs-tag {{ $batch['tag'] === 'PRO' ? 'pro' : '' }}">{{ $batch['tag'] }}</span>
                                                            <span class="no">{{ $batch['batch_no'] }}</span>
                                                            @if($batch['received_on'])
                                                                <span class="on">{{ \Carbon\Carbon::parse($batch['received_on'])->format('d M Y') }}</span>
                                                            @endif
                                                            <span class="q">{{ $qty($batch['qty']) }} Kg</span>
                                                            {{-- Straight into this batch's own ledger, the
                                                                 same popup Stock Adjustment shows. --}}
                                                            <a href="javascript:;" class="pcs-hist SaHistory"
                                                               data-ref="{{ $batch['ref'] }}"
                                                               title="History of batch {{ $batch['batch_no'] }}"><i class="fa fa-history"></i></a>
                                                        </li>
                                                    @endforeach

                                                    @if($row['unbatched'] != 0)
                                                        {{-- Shown rather than absorbed: a storeman who cannot find
                                                             this on the floor needs to know it was never batched. --}}
                                                        <li class="loose"
                                                            title="Opening balance, or stock received before batches were recorded">
                                                            <span class="pcs-tag loose">—</span>
                                                            <span class="no">Not held against any batch</span>
                                                            <span class="q">{{ $qty($row['unbatched']) }} Kg</span>
                                                            {{-- No batch, so nothing to open. --}}
                                                            <span class="pcs-hist off"></span>
                                                        </li>
                                                    @endif
                                                </ul>
                                            @else
                                                <div class="pcs-none">No batches holding stock.</div>
                                            @endif
                                        </td>
                                        <td class="num">
                                            <span class="pcs-qty {{ $row['stock'] > 0 ? '' : 'nil' }}">
                                                {{ $qty($row['stock']) }} <small>Kg</small>
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="pcs-empty">
                                            No product is holding stock today.
                                        </td>
                                    </tr>
                                @endforelse

                                @if(count($report['products']) > 1)
                                    <tr class="tot">
                                        <td></td>
                                        <td><span class="l">Total stock on floor</span></td>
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

<script>
$(function () {
    $('.pcsProduct').select2({ width: '100%' });

    /* The scope buttons drive the product box: picking a product means you
       want that product, so it switches the scope over for you rather than
       making you click twice. */
    function paint() {
        var scope = $('#pcsForm input[name="scope"]:checked').val();
        $('#pcsForm .pcs-scope label').each(function () {
            $(this).toggleClass('on', $(this).find('input').is(':checked'));
        });
        $('#pcsPick').toggleClass('off', scope !== 'product');
    }

    $('#pcsForm').on('change', 'input[name="scope"]', paint);

    $('.pcsProduct').on('change', function () {
        if ($(this).val()) {
            $('#pcsForm input[name="scope"][value="product"]').prop('checked', true);
            paint();
        }
    });

    paint();
});
</script>

@include('admin.inventories.partials.stock-adjustment-styles')
@include('admin.inventories.partials.batch-history-modal')
@endsection
