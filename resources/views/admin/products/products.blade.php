@extends('layouts.adminLayout.backendLayout')
@section('content')

@include('admin.sampling.partials.styles')

<style>
/* ── Finished Products ──────────────────────────────────────────────────
   The register of what this factory sells. Built on the same sdx styles
   as the entry screens so the two read as one product, and server-paged
   rather than through DataTables: the filters belong in the URL, where a
   reload and a shared link both keep them. */

/* No gutter of its own: the layout already gives this page the same 20px
   on each side that every other admin screen gets. Padding it again put
   the content 20px further in than Raw Materials next door, so it jumped
   when you moved between them. */
#pdPage{font-size:14px;padding:0 0 20px}

#pdPage .pd-filters{display:grid;grid-template-columns:1.4fr 1fr 1fr 1fr 1.1fr auto;
   gap:14px 16px;align-items:end}
#pdPage .pd-filters .btns{display:flex;gap:8px}
@media(max-width:1200px){#pdPage .pd-filters{grid-template-columns:1fr 1fr 1fr}}
@media(max-width:700px){#pdPage .pd-filters{grid-template-columns:1fr}}

/* ── The table ── */
#pdPage table.pd-table{width:100%;border-collapse:separate;border-spacing:0;margin:0}
#pdPage table.pd-table>thead>tr>th{
   background:#f4f6f5;font-size:11px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:11px 16px;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line);text-align:left;white-space:nowrap}
#pdPage table.pd-table>thead>tr>th:last-child{border-right:none}
#pdPage table.pd-table>tbody>tr>td{
   padding:10px 14px;border-bottom:1px solid var(--line2);border-right:1px solid var(--line2);
   font-size:13px;vertical-align:middle;background:#fff}
#pdPage table.pd-table>tbody>tr>td:last-child{border-right:none}
#pdPage table.pd-table>tbody>tr:hover>td{background:var(--gsoft2)}
#pdPage table.pd-table>tbody>tr:last-child>td{border-bottom:none}

#pdPage .sdx-ch .t{font-size:15px;font-weight:700;color:var(--ink);
   display:flex;align-items:center;gap:9px}
#pdPage .sdx-ch .t .ix{width:26px;height:26px;border-radius:7px;background:var(--gsoft);
   color:var(--gd);display:grid;place-items:center;font-size:12px;flex:none}
#pdPage .sdx-ch .t small{font-size:11.5px;font-weight:500;color:var(--muted)}

#pdPage .pd-sno{font-family:var(--mono);font-size:12px;color:var(--muted)}

#pdPage .pd-name{font-weight:600;color:var(--ink);font-size:13.5px;line-height:1.35}
#pdPage .pd-code{font-family:var(--mono);font-size:11px;color:var(--muted);margin-top:2px}
#pdPage .pd-type{font-size:12px;color:var(--ink2);line-height:1.4}
#pdPage .pd-ver{font-family:var(--mono);font-size:12px;color:var(--ink2)}

/* The price, or the fact that there is not one yet. "Pending" is said in
   amber rather than red: nothing is wrong, it has simply not been done. */
#pdPage .pd-price{font-family:var(--mono);font-size:13px;font-weight:600;color:var(--ink);white-space:nowrap}
#pdPage .pd-pending{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.3px;
   padding:2px 7px;border-radius:5px;background:var(--amberS);color:var(--amber);
   border:1px solid #ead9b0}
#pdPage .pd-na{font-size:11.5px;color:var(--muted)}

/* ── Availability ──
   Two columns, one question. Both are offered because they mean different
   things — out of stock for now, against gone for good — but only one can
   be true at a time, so ticking either disables the other. */
#pdPage .pd-flags{display:flex;flex-direction:column;gap:5px}
#pdPage .pd-flag{display:inline-flex;align-items:center;gap:6px;font-size:11.5px;
   color:var(--ink2);cursor:pointer;white-space:nowrap}
#pdPage .pd-flag input{margin:0;cursor:pointer}
#pdPage .pd-flag.off{color:#b6c0ba;cursor:not-allowed}
#pdPage .pd-flag.off input{cursor:not-allowed}

/* ── Status ──
   Our own switch, not the template's. The template's is built of three
   70px blocks inside a box it then clips, so the Inactive half was cut
   off and the cell read as a green pill next to an empty white box. The
   classes the handler in admin-script.js binds on and reads — the id, the
   rel, and bootstrap-switch-on/off — are kept exactly; only the markup
   it never touches is ours. */
#pdPage .pd-switch{display:inline-flex;align-items:center;gap:7px;cursor:pointer;
   padding:5px 11px 5px 8px;border-radius:30px;border:1px solid var(--line);
   font-size:11.5px;font-weight:700;letter-spacing:.2px;user-select:none;
   transition:background-color .14s,border-color .14s,color .14s}
#pdPage .pd-switch .pd-dot{width:9px;height:9px;border-radius:50%;flex:none;
   transition:background-color .14s}
#pdPage .pd-switch .pd-on,#pdPage .pd-switch .pd-off{display:none}

#pdPage .pd-switch.bootstrap-switch-on{background:var(--gsoft);border-color:#cfe6d8;color:var(--gd)}
#pdPage .pd-switch.bootstrap-switch-on .pd-dot{background:var(--g)}
#pdPage .pd-switch.bootstrap-switch-on .pd-on{display:inline}

#pdPage .pd-switch.bootstrap-switch-off{background:var(--slateS);border-color:#dfe4e7;color:var(--slate)}
#pdPage .pd-switch.bootstrap-switch-off .pd-dot{background:#a9b3ba}
#pdPage .pd-switch.bootstrap-switch-off .pd-off{display:inline}

#pdPage .pd-switch:hover{border-color:var(--g)}

/* ── The three pills ──
   Basic, QC and Costing are the three things a product needs before it
   can be sold. Green when done, amber when not — amber rather than red
   because an unfinished product is normal, not broken. Grey once the
   product is switched off, when none of it applies any more. */
#pdPage .pd-acts{display:flex;gap:5px;flex-wrap:nowrap}
#pdPage .pd-pill{display:inline-flex;align-items:center;gap:5px;
   padding:4px 10px;border-radius:6px;font-size:11.5px;font-weight:600;
   text-decoration:none;white-space:nowrap;border:1px solid transparent;
   transition:background-color .14s,color .14s,border-color .14s}
#pdPage .pd-pill.green{background:var(--gsoft);color:var(--gd);border-color:#cfe6d8}
#pdPage .pd-pill.green:hover{background:var(--g);color:#fff;border-color:var(--g)}
#pdPage .pd-pill.red{background:var(--amberS);color:var(--amber);border-color:#ead9b0}
#pdPage .pd-pill.red:hover{background:var(--amber);color:#fff;border-color:var(--amber)}
#pdPage .pd-pill.grey{background:#f4f6f5;color:#9aa8a1;border-color:var(--line)}
#pdPage .pd-pill.grey:hover{background:#eceff0;color:var(--slate)}

#pdPage .pd-empty{padding:44px 20px;text-align:center;color:var(--muted);font-size:13px}

/* ── Paging ── */
#pdPage .pd-pager{padding:14px 22px;border-top:1px solid var(--line2);
   display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px}
#pdPage .pd-pager .count{font-size:12.5px;color:var(--muted)}
#pdPage .pd-pager .pagination{margin:0}
#pdPage .pd-pager .pagination>li>a,#pdPage .pd-pager .pagination>li>span{
   color:var(--ink2);border-color:var(--line);padding:6px 12px;font-size:13px}
#pdPage .pd-pager .pagination>li>a:hover{background:var(--gsoft);border-color:#cfe6d8;color:var(--gd)}
#pdPage .pd-pager .pagination>.active>a,#pdPage .pd-pager .pagination>.active>span,
#pdPage .pd-pager .pagination>.active>a:hover,#pdPage .pd-pager .pagination>.active>span:hover{
   background:var(--g);border-color:var(--g);color:#fff}
#pdPage .pd-pager .pagination>.disabled>span{color:#c3ccc7;background:#fafbfa}

#pdPage .pd-note{font-size:12px;color:var(--amber);background:var(--amberS);
   border:1px solid #ead9b0;border-radius:var(--rs);padding:9px 12px;margin-bottom:14px}
</style>

<div class="page-content-wrapper">
<div class="page-content">
<div class="sdx" id="pdPage">
    <div class="sdx-head">
        <div>
            <h1>Finished Products <span style="font-weight:500;color:var(--muted)">(Products Management)</span></h1>
            <p>Everything this factory sells. <strong>Basic</strong>, <strong>QC</strong> and
               <strong>Costing</strong> show what is still to be filled in on each one.</p>
        </div>
        <div class="sdx-tools">
            <a class="sdx-btn g" href="{{action('Admin\ProductsController@addEditProduct')}}">
                <i class="fa fa-plus"></i> Add Product
            </a>
        </div>
    </div>

    {{-- Filters. Submitted by GET so a reload, the back button and a link
         pasted to somebody else all land on the same list. --}}
    <div class="sdx-card">
        <div class="sdx-cb">
            <form method="get" action="{{url('admin/products')}}">
                <div class="pd-filters">
                <div class="sdx-f">
                    <label for="f-search">Product</label>
                    <input type="text" class="sdx-in" id="f-search" name="search"
                           placeholder="Name, code or HSN"
                           value="{{ isset($data['search']) ? $data['search'] : '' }}">
                </div>

                <div class="sdx-f">
                    <label for="f-type">Type</label>
                    <select name="product_type" id="f-type" class="sdx-in">
                        <option value="">All types</option>
                        @foreach(product_types() as $key => $productType)
                            <option value="{{$key}}"
                                @if(isset($data['product_type']) && $data['product_type'] !== '' && (int) $data['product_type'] === (int) $key) selected @endif>
                                {{$productType}}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="sdx-f">
                    <label for="f-avail">Availability</label>
                    <select name="availability" id="f-avail" class="sdx-in">
                        @php
                            $availabilityOptions = [
                                ''              => 'All products',
                                'available'     => 'On sale',
                                'not_available' => 'Not available',
                                'discontinued'  => 'Discontinued',
                            ];
                        @endphp
                        @foreach($availabilityOptions as $value => $label)
                            <option value="{{$value}}"
                                @if($value !== '' && isset($data['availability']) && $data['availability'] === $value) selected @endif>
                                {{$label}}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="sdx-f">
                    <label for="f-status">Status</label>
                    <select name="status" id="f-status" class="sdx-in">
                        <option value="">Active and inactive</option>
                        <option value="1" @if(isset($data['status']) && $data['status'] === '1') selected @endif>Active</option>
                        <option value="0" @if(isset($data['status']) && $data['status'] === '0') selected @endif>Inactive</option>
                    </select>
                </div>

                <div class="sdx-f">
                    <label for="f-incomplete">Readiness</label>
                    <select name="incomplete" id="f-incomplete" class="sdx-in">
                        <option value="">Ready or not</option>
                        <option value="1" @if(!empty($data['incomplete'])) selected @endif>
                            Something still to fill in
                        </option>
                    </select>
                </div>

                <div class="sdx-f">
                    <label>&nbsp;</label>
                    <div class="btns">
                        <button type="submit" class="sdx-btn g"><i class="fa fa-search"></i> Filter</button>
                        @if($filtered)
                            <a class="sdx-btn ghost" href="{{url('admin/products')}}">Clear</a>
                        @endif
                    </div>
                </div>
                </div>
            </form>
        </div>
    </div>

    <div class="sdx-card">
        <div class="sdx-ch">
            <div class="t"><span class="ix"><i class="fa fa-cubes"></i></span>
                Product Register
                <small>newest first</small>
            </div>
            <span class="sdx-chip {{ $filtered ? 'warn' : 'mute' }}">
                {{ $products->total() }} {{ $products->total() == 1 ? 'product' : 'products' }}{{ $filtered ? ' matched' : '' }}
            </span>
        </div>

        <div class="sdx-cb">
            @if(!empty($data['incomplete']))
                {{-- Said rather than hidden: readiness is worked out from four
                     relations and cannot be a where clause, so this one filter
                     thins each page instead of the query. --}}
                <div class="pd-note">
                    <i class="fa fa-info-circle"></i>
                    Readiness is worked out per product, so this filter thins each page
                    rather than the whole list — a page may show fewer than 50, and the
                    count above is before it is applied.
                </div>
            @endif

            <table class="pd-table">
                <thead>
                    <tr>
                        <th width="4%">S.No.</th>
                        <th width="12%">Type</th>
                        <th width="25%">Product</th>
                        <th width="13%">Availability</th>
                        <th width="6%">Version</th>
                        <th width="11%" style="text-align:right">Dealer Price</th>
                        <th width="10%">Status</th>
                        <th width="19%">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @php $productTypes = product_types(); @endphp

                    @forelse($products as $i => $product)
                        @php
                            $qc      = \App\Http\Controllers\Admin\ProductsController::qcState($product);
                            $costing = \App\Http\Controllers\Admin\ProductsController::costingState($product);
                            $price   = \App\Http\Controllers\Admin\ProductsController::dealerPrice($product);
                            $basic   = $product->status ? 'green' : 'grey';
                            $sampling = ($product->product_status_type ?? null) === 'sampling';
                        @endphp
                        <tr>
                            <td>
                                <span class="pd-sno">{{ $products->firstItem() + $i }}</span>
                            </td>
                            <td>
                                <div class="pd-type">
                                    {{ isset($productTypes[$product->is_trader_product])
                                        ? $productTypes[$product->is_trader_product] : '—' }}
                                </div>
                            </td>
                            <td>
                                <div class="pd-name">{{ $product->product_name }}</div>
                                @if($product->product_code)
                                    <div class="pd-code">{{ $product->product_code }}</div>
                                @endif
                            </td>
                            <td>
                                {{-- The two columns behind "Availability", still
                                     editable in place as they were before. --}}
                                <div class="pd-flags">
                                    <label class="pd-flag {{ $product->discontinued ? 'off' : '' }}"
                                           title="Out of stock for now">
                                        <input type="checkbox" class="not_available_toggle"
                                               data-id="{{$product->id}}"
                                               @if($product->not_available) checked @endif
                                               @if($product->discontinued) disabled @endif>
                                        Not available
                                    </label>
                                    <label class="pd-flag {{ $product->not_available ? 'off' : '' }}"
                                           title="Gone for good">
                                        <input type="checkbox" class="discontinued_toggle"
                                               data-id="{{$product->id}}"
                                               @if($product->discontinued) checked @endif
                                               @if($product->not_available) disabled @endif>
                                        Discontinued
                                    </label>
                                </div>
                            </td>
                            <td><span class="pd-ver">{{ $product->version ?: '—' }}</span></td>
                            <td style="text-align:right">
                                @if($price !== null)
                                    <span class="pd-price">Rs. {{ number_format($price, 2) }}</span>
                                @elseif($product->status)
                                    <span class="pd-pending">Pending</span>
                                @else
                                    <span class="pd-na">—</span>
                                @endif
                            </td>
                            <td>
                                {{-- The template's own switch markup: one handler in
                                     admin-script.js drives every switch in the admin,
                                     and it reads these classes. --}}
                                <div id="{{$product->id}}" rel="products"
                                     title="Click to switch this product on or off"
                                     class="pd-switch toogle_switch bootstrap-switch-{{ $product->status ? 'on' : 'off' }}">
                                    <span class="pd-dot"></span>
                                    <span class="pd-on">Active</span>
                                    <span class="pd-off">Inactive</span>
                                </div>
                            </td>
                            <td>
                                <div class="pd-acts">
                                    <a class="pd-pill {{$basic}}" title="Edit this product"
                                       href="{{url('/admin/add-edit-product/'.$product->id)}}">Basic</a>

                                    @if(!$sampling)
                                        <a class="pd-pill {{$qc}}"
                                           title="{{ $qc === 'red' ? 'QC paperwork is not complete' : 'Product QC' }}"
                                           href="{{url('/admin/product-qc/'.$product->id)}}">QC</a>

                                        <a class="pd-pill {{$costing}}"
                                           title="{{ $costing === 'red' ? 'Costing is not complete' : 'Product costing' }}"
                                           href="{{url('/admin/product-costing/'.$product->id)}}">Costing</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <div class="pd-empty">
                                    @if($filtered)
                                        No product matches these filters.
                                    @else
                                        No products yet.
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($products->hasPages())
            <div class="pd-pager">
                <span class="count">
                    Showing {{ $products->firstItem() }}–{{ $products->lastItem() }}
                    of {{ $products->total() }}
                </span>
                {{ $products->appends(array_except($data, ['page']))->links() }}
            </div>
        @endif
    </div>
</div>
</div>
</div>

<script type="text/javascript">
/* ── Availability ──
   The two boxes are mutually exclusive, so ticking one disables the other
   here as well as on the server. The row is put back as it was if the
   save fails, rather than left showing a state the database does not
   hold. */
function pdFlag($box, url, field, $other){
    var on = $box.is(':checked') ? 1 : 0;

    $box.prop('disabled', true);

    $.ajax({
        url: url,
        type: 'POST',
        data: (function(){
            var d = {_token: '{{csrf_token()}}', product_id: $box.data('id')};
            d[field] = on;
            return d;
        })(),
        success: function(){
            $box.prop('disabled', false);
            $other.prop('disabled', on === 1)
                  .closest('.pd-flag').toggleClass('off', on === 1);
            $box.closest('.pd-flag').removeClass('off');
        },
        error: function(){
            $box.prop('checked', !on).prop('disabled', false);
            alert('That could not be saved. Please try again.');
        }
    });
}

$(document).on('change', '#pdPage .not_available_toggle', function(){
    var $box = $(this);
    pdFlag($box, '/admin/products/toggle-not-available', 'not_available',
           $box.closest('.pd-flags').find('.discontinued_toggle'));
});

$(document).on('change', '#pdPage .discontinued_toggle', function(){
    var $box = $(this);
    pdFlag($box, '/admin/products/toggle-discontinued', 'discontinued',
           $box.closest('.pd-flags').find('.not_available_toggle'));
});
</script>

@stop
