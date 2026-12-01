@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
<style>
/* ══════════════ Dispatched Material ══════════════
   The record of what has gone out, one row per invoice with its lines inside
   the Products cell — the layout the screen has always had.

   Nothing here can be changed: the material left its batch when the invoice
   was raised and the lorry has gone. This is the end of the trail that starts
   on PO Dispatch Planning, which is why the batch number is on every line.

   Unlike the other screens in this flow the filter is a plain GET form, not a
   DataTable, so it is free to sit in its own bar above the table. */

#doPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#doPage .sdx-cb{padding:0}
#doPage .sdx-cb.filters{padding:18px 22px}

/* ── The outer table: one row per invoice ── */
#doPage table.do-outer{width:100%;border-collapse:separate;border-spacing:0;margin:0}
#doPage table.do-outer>tbody>tr>th{
   background:#f4f6f5;font-size:11px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:11px 18px;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line);text-align:left;white-space:nowrap}
#doPage table.do-outer>tbody>tr>td{
   padding:16px 18px;border-bottom:1px solid var(--line);border-right:1px solid var(--line);
   font-size:13px;vertical-align:top;background:#fff}
#doPage table.do-outer>tbody>tr>th:last-child,
#doPage table.do-outer>tbody>tr>td:last-child{border-right:none}
#doPage table.do-outer>tbody>tr:last-child>td{border-bottom:none}
#doPage table.do-outer>tbody>tr>td.party{vertical-align:middle}

#doPage .do-no{font-family:var(--mono);font-size:14px;font-weight:700;color:var(--ink);line-height:1.3}
#doPage .do-nm{font-size:14px;font-weight:700;color:var(--ink);line-height:1.3}

/* ── The inner table: that invoice's lines ── */
#doPage table.do-lines{width:100%;border-collapse:separate;border-spacing:0;margin:0;
   border:1px solid var(--line);border-radius:var(--rs);overflow:hidden;background:#fff}
#doPage table.do-lines th{
   background:#fbfcfb;font-size:10.5px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:8px 12px;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line);text-align:left;white-space:nowrap}
#doPage table.do-lines th:last-child{border-right:none}
#doPage table.do-lines td{padding:10px 12px;border-bottom:1px solid var(--line2);
   border-right:1px solid var(--line);font-size:13px;vertical-align:middle}
#doPage table.do-lines td:last-child{border-right:none}
#doPage table.do-lines tr:last-child td{border-bottom:none}
#doPage table.do-lines tr.body-row:hover td{background:var(--gsoft2)}
#doPage table.do-lines tr.total td{background:#f7faf8;font-weight:700}

#doPage .do-name{font-weight:600;color:var(--ink);line-height:1.35}
#doPage .do-sub{font-size:11px;color:var(--muted);margin-top:2px}
#doPage .do-qty{font-family:var(--mono);font-size:14px;font-weight:700;color:var(--ink)}
#doPage .do-unit{font-size:10.5px;font-weight:600;color:var(--muted)}
#doPage .do-batch{font-family:var(--mono);font-size:12.5px;color:var(--ink2)}
#doPage .do-rate{font-family:var(--mono);font-size:12.5px;color:var(--ink2)}
#doPage .num{text-align:right}
#doPage th.num{text-align:right}
#doPage .do-empty{padding:40px 24px;text-align:center;color:var(--muted);font-size:13px}

/* ── Filter bar ── */
#doPage .do-filters{display:grid;grid-template-columns:1.2fr 1.2fr 1fr auto;gap:14px 16px;align-items:end}
#doPage .do-filters .btns{display:flex;gap:8px}
@media(max-width:900px){#doPage .do-filters{grid-template-columns:1fr}}

/* ── simplePaginate ── */
#doPage .do-pager{padding:14px 22px;border-top:1px solid var(--line2)}
#doPage .do-pager .pagination{margin:0}
#doPage .do-pager .pagination>li>a,#doPage .do-pager .pagination>li>span{
   border:1px solid var(--line);color:var(--ink2);font-size:12.5px;padding:6px 13px;margin-right:6px;border-radius:7px!important}
#doPage .do-pager .pagination>li>a:hover{background:var(--gsoft);border-color:#cfe6d8;color:var(--gd)}
#doPage .do-pager .pagination>.disabled>span{color:#c3ccc7;background:#fafbfa}

@media(max-width:1100px){
   #doPage{padding:16px}
   #doPage table.do-outer>tbody>tr>td{padding:12px}
   #doPage table.do-outer>tbody>tr>th{padding:9px 12px}
}
</style>
<?php
    // A dispatch_date of 0000-00-00 is "never set" in this schema, not a date.
    $showDate = function ($value) {
        if (empty($value) || strpos((string) $value, '0000-00-00') === 0) {
            return null;
        }

        $stamp = strtotime($value);

        return $stamp ? date('d M Y', $stamp) : null;
    };

    $filtered = !empty($data['name']) || !empty($data['product_id']) || !empty($data['batch_no']);
?>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx" id="doPage">

            <div class="sdx-head">
                <div>
                    <h1>Dispatched Material</h1>
                    <div class="sdx-meta">
                        What has physically gone out, invoice by invoice. Every line names the batch it
                        came from, so material can be traced back to the day it was received.
                    </div>
                </div>
                <div class="sdx-tools">
                    <a class="sdx-btn ghost sm" href="{{url('admin/po-dispatch-planning')}}">PO Dispatch Planning</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/finalize-do')}}">Finalize D.O.</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/do-ready')}}">D.O. Ready</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/bill-ready')}}">Bill Ready</a>
                </div>
            </div>

            <div class="sdx-card">
                <div class="sdx-cb filters">
                    {{--
                       The filter keeps what was typed into it. It used to come
                       back empty after every search, so there was no way to see
                       what the list on screen was actually filtered by.
                    --}}
                    <form method="get" action="{{url('admin/dispatched-material')}}">
                        <div class="do-filters">
                            <div class="sdx-f">
                                <label for="f-name">Dealer / Customer</label>
                                <input type="text" class="sdx-in" id="f-name" name="name"
                                       placeholder="Search by name"
                                       value="{{ isset($data['name']) ? $data['name'] : '' }}">
                            </div>
                            <div class="sdx-f">
                                <label for="f-product">Product</label>
                                <select name="product_id" id="f-product" class="sdx-in select2">
                                    <option value="">All products</option>
                                    @foreach(products() as $product)
                                        <option value="{{$product['id']}}"
                                            @if(isset($data['product_id']) && $data['product_id'] == $product['id']) selected @endif>
                                            {{$product['product_name']}}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="sdx-f">
                                <label for="f-batch">Batch No.</label>
                                <input type="text" class="sdx-in" id="f-batch" name="batch_no"
                                       placeholder="Search by batch no."
                                       value="{{ isset($data['batch_no']) ? $data['batch_no'] : '' }}">
                            </div>
                            <div class="sdx-f">
                                <label>&nbsp;</label>
                                <div class="btns">
                                    <button type="submit" class="sdx-btn g"><i class="fa fa-search"></i> Filter</button>
                                    @if($filtered)
                                        <a class="sdx-btn ghost" href="{{url('admin/dispatched-material')}}">Clear</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="sdx-card">
                <div class="sdx-ch">
                    <div class="t"><span class="ix"><i class="fa fa-check"></i></span>
                        Dispatched
                        <small>{{$filtered ? 'matching invoices, newest first' : 'every dispatched invoice, newest first'}}</small>
                    </div>
                </div>
                <div class="sdx-cb">
                    <table class="do-outer">
                        <tbody>
                            <tr>
                                <th width="12%">Invoice No.<br>(Date)</th>
                                <th width="8%">Type</th>
                                <th width="14%">Name</th>
                                <th width="43%">Products</th>
                                <th width="12%">LR No.<br>(Date)</th>
                                <th width="11%">Transport</th>
                            </tr>
@foreach($users as $user)
    <?php
        $do_invoices = \App\SaleInvoice::dispatchedMaterials($user['dealer_invoice_no'], $data);

        $lines    = [];
        $totalQty = 0;

        foreach ($do_invoices['sale_invoices'] as $doinvoice) {
            foreach ($doinvoice['invoice_items'] as $invItem) {
                $lines[]  = $invItem;
                $totalQty += $invItem['qty'];
            }
        }
    ?>
    <tr>
        <td class="party">
            <div class="do-no">{{$user['dealer_invoice_no']}}</div>
            <div class="do-sub">{{ $showDate($user['sale_invoice_date']) ?: '—' }}</div>
        </td>
        <td class="party">
            <span class="sdx-chip {{ $user['action'] == 'dealer' ? 'req' : 'vol' }}">{{ucwords($user['action'])}}</span>
        </td>
        <td class="party">
            <div class="do-nm">{{$user['name']}}</div>
            @if(!empty($user['do_ref_no']))
                <div class="do-sub">D.O. {{$user['do_ref_no']}}</div>
            @endif
        </td>
        <td>
            @if($lines)
                <table class="do-lines">
                    <tr>
                        <th width="40%">Product Name</th>
                        <th width="18%" class="num">Qty</th>
                        <th width="21%">Batch No.</th>
                        <th width="21%" class="num">DP</th>
                    </tr>
                    @foreach($lines as $invItem)
                        <tr class="body-row">
                            <td>
                                <div class="do-name">{{$invItem['productinfo']['product_name']}}</div>
                                <div class="do-sub">{{$invItem['productinfo']['product_code']}}</div>
                            </td>
                            <td class="num">
                                <span class="do-qty">{{$invItem['qty']}}</span> <span class="do-unit">Kg</span>
                            </td>
                            <td>
                                @if(!empty($invItem['batch_no']))
                                    <span class="do-batch">{{$invItem['batch_no']}}</span>
                                @else
                                    <span class="sdx-chip mute">No batch</span>
                                @endif
                            </td>
                            <td class="num"><span class="do-rate">₹ {{number_format((float) $invItem['price'], 2)}}</span></td>
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td>Total</td>
                        <td class="num"><span class="do-qty">{{$totalQty}}</span> <span class="do-unit">Kg</span></td>
                        <td></td>
                        <td></td>
                    </tr>
                </table>
            @else
                <span class="do-sub">No line matches this filter.</span>
            @endif
        </td>
        <td class="party">
            <div class="do-batch">{{ $user['lr_no'] ?: '—' }}</div>
            <div class="do-sub">{{ $showDate($user['dispatch_date']) ?: '—' }}</div>
        </td>
        <td class="party">{{ $user['transport_name'] ?: '—' }}</td>
    </tr>
@endforeach
                        </tbody>
                    </table>

                    @if(!count($users))
                        <div class="do-empty">
                            @if($filtered)
                                Nothing dispatched matches this filter.
                                <a href="{{url('admin/dispatched-material')}}">Clear it</a> to see everything.
                            @else
                                Nothing has been dispatched yet.
                            @endif
                        </div>
                    @endif
                </div>
                @if(count($users))
                    {{-- page comes from the pager itself; appending it would pin page 1. --}}
                    <div class="do-pager">{{$users->appends(array_except($data, ['page']))->links()}}</div>
                @endif
            </div>

        </div>
    </div>
</div>
@stop
