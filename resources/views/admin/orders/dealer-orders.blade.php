@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
<style>
/* ══════════════ Dealer Orders ══════════════
   The register every dispatch starts from. It keeps its Metronic DataTable —
   server-side paging, and the filter row has to stay inside the <table>
   because that is where the plugin binds it from. Everything below is a
   bridge from the markup the plugin generates onto the sampling design
   system, so this screen reads like the flow it feeds. */

#doPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#doPage .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}
#doPage .sdx-chip.violet{background:var(--violetS);color:var(--violet)}

/* ── The table ── */
#doPage .table-container{margin:0}
#doPage .table-scrollable{border:1px solid var(--line);border-radius:var(--rs);overflow:auto;margin:0}
#doPage table#datatable_ajax{width:100%;margin:0;border:none;border-collapse:separate;border-spacing:0;background:#fff}
#doPage table#datatable_ajax>thead>tr.heading>th{
   background:#f4f6f5;font-size:11px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:11px 14px;border:none;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line);white-space:nowrap;vertical-align:middle}
#doPage table#datatable_ajax>thead>tr.heading>th:last-child{border-right:none}
#doPage table#datatable_ajax>thead>tr.filter>td{
   background:#fbfcfb;padding:9px 10px;border:none;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line2);vertical-align:top}
#doPage table#datatable_ajax>thead>tr.filter>td:last-child{border-right:none}
#doPage table#datatable_ajax>tbody>tr>td{
   padding:12px 14px;border:none;border-bottom:1px solid var(--line2);
   border-right:1px solid var(--line2);font-size:13px;vertical-align:middle;background:#fff}
#doPage table#datatable_ajax>tbody>tr>td:last-child{border-right:none}
#doPage table#datatable_ajax>tbody>tr:hover>td{background:var(--gsoft2)}
#doPage table#datatable_ajax>tbody>tr:last-child>td{border-bottom:none}

/* Filter inputs, as the design system draws them. */
#doPage .form-filter{height:32px;border:1.4px solid var(--line);border-radius:7px;padding:0 9px;
   font-size:12.5px;background:#fff;color:var(--ink);width:100%;box-shadow:none;transition:border-color .15s}
#doPage .form-filter:focus{outline:none;border-color:var(--g);box-shadow:0 0 0 3px var(--gsoft)}
#doPage .form-filter+.form-filter{margin-top:6px}
#doPage .filter .form-group{margin:0}
#doPage .do-filter-btns{display:flex;gap:6px;flex-wrap:nowrap}
#doPage .do-filter-btns .sdx-btn{height:32px;padding:0 10px;gap:6px;align-items:center;white-space:nowrap}

/* ── What a row says ── */
#doPage .do-date{font-weight:600;color:var(--ink);line-height:1.3;white-space:nowrap}
#doPage .do-nm{font-weight:600;color:var(--ink);line-height:1.35}
#doPage .do-no{font-family:var(--mono);font-size:12.5px;font-weight:700;color:var(--ink)}
#doPage .do-sub{font-size:11px;color:var(--muted);margin-top:2px}
#doPage .do-remark{font-size:12px;color:var(--ink2);line-height:1.4;max-width:200px}
#doPage .do-qty{font-family:var(--mono);font-size:13.5px;font-weight:700;color:var(--ink);white-space:nowrap}
#doPage .do-qty.muted{font-weight:600;color:var(--ink2)}
/* What is still owed, in the same amber as the Sales Pending chip. */
#doPage .do-qty.pending{color:var(--amber)}
#doPage .do-unit{font-size:10px;font-weight:600;color:var(--muted)}
#doPage .do-name{font-weight:600;color:var(--ink);line-height:1.35}
#doPage .num{text-align:right}
#doPage th.num{text-align:right}

/* ── The products table inside a row ── */
#doPage table.do-lines{width:100%;border-collapse:separate;border-spacing:0;margin:0;
   border:1px solid var(--line);border-radius:var(--rs);overflow:hidden;background:#fff}
#doPage table.do-lines th{
   background:#fbfcfb;font-size:10px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:7px 11px;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line);text-align:left;white-space:nowrap}
#doPage table.do-lines th:last-child{border-right:none}
#doPage table.do-lines td{padding:9px 11px;border-bottom:1px solid var(--line2);
   border-right:1px solid var(--line);font-size:12.5px;vertical-align:middle}
#doPage table.do-lines td:last-child{border-right:none}
#doPage table.do-lines tr:last-child td{border-bottom:none}
#doPage table.do-lines tr.body-row:hover td{background:var(--gsoft2)}
#doPage table.do-lines tr.total td{background:#f7faf8;font-weight:700}

/* ── The invoice link on a completed line ── */
#doPage a.do-inv{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:30px;
   background:var(--gsoft);border:1.4px solid #cfe6d8;color:var(--gd);
   font-size:11.5px;font-weight:600;white-space:nowrap;text-decoration:none;
   transition:background-color .15s,color .15s,border-color .15s}
#doPage a.do-inv:hover{background:var(--g);border-color:var(--g);color:#fff;text-decoration:none}
#doPage a.do-inv i{font-size:10px}

/* ── Sale Invoice details popup ──
   Wider than Bootstrap's default: five dated columns do not fit a modal-lg
   without wrapping, and a wrapped date reads as two dates. */
#DoInvModal .modal-dialog{width:92%;max-width:1020px;margin:30px auto}
#DoInvModal .modal-content{border:none;border-radius:var(--r);overflow:hidden;
   box-shadow:0 24px 60px rgba(20,36,28,.26)}
#DoInvModal .modal-header{background:#155e34;border:none;padding:18px 22px}
#DoInvModal .dv-head{display:flex;align-items:center;gap:13px}
#DoInvModal .dv-ic{width:38px;height:38px;flex:0 0 38px;border-radius:10px;
   background:rgba(255,255,255,.13);display:flex;align-items:center;justify-content:center;
   color:#cfe6d8;font-size:16px}
#DoInvModal .dv-eyebrow{color:#9ecdb2;font-size:9.5px;font-weight:700;
   letter-spacing:1.3px;text-transform:uppercase}
#DoInvModal .modal-header .modal-title{color:#fff;font-size:16px;font-weight:700;
   letter-spacing:.2px;margin:2px 0 0;line-height:1.25}
#DoInvModal .modal-header .dv-sub{color:#a9cfba;font-size:11.5px;margin-top:2px}
#DoInvModal .modal-header .close{color:#fff;opacity:.7;text-shadow:none;font-size:26px;
   margin-top:-4px;font-weight:300}
#DoInvModal .modal-header .close:hover{opacity:1}
#DoInvModal .modal-body{padding:0;background:#fff}
#DoInvModal .modal-footer{border-top:1px solid var(--line2);padding:12px 22px;background:#fbfcfb}
#DoInvModal .modal-footer .sdx-btn{min-width:92px;justify-content:center}

/* The two figures above the table. */
#DoInvModal .dv-top{display:flex;gap:10px;padding:16px 22px 0;flex-wrap:wrap}
#DoInvModal .dv-stat{flex:1;min-width:150px;border:1px solid var(--line);border-radius:var(--rs);
   padding:11px 14px;background:#fbfcfb}
#DoInvModal .dv-stat.hi{background:var(--gsoft);border-color:#cfe6d8}
#DoInvModal .dv-stat .k{font-size:10px;font-weight:700;letter-spacing:.5px;
   text-transform:uppercase;color:var(--muted)}
#DoInvModal .dv-stat .v{font-family:var(--mono);font-size:19px;font-weight:700;color:var(--ink);margin-top:3px}
#DoInvModal .dv-stat.hi .v{color:var(--gd)}
#DoInvModal .dv-stat .v small{font-family:inherit;font-size:11px;font-weight:600;color:var(--muted);margin-left:3px}
#DoInvModal .dv-stat .n{font-size:11px;color:var(--muted);margin-top:2px}

#DoInvModal .dv-wrap{padding:16px 22px 20px}
#DoInvModal table.dv{width:100%;border-collapse:separate;border-spacing:0;
   border:1px solid var(--line);border-radius:var(--rs);overflow:hidden;background:#fff}
#DoInvModal table.dv th{background:#f4f6f5;font-size:10px;font-weight:700;letter-spacing:.4px;
   text-transform:uppercase;color:var(--muted);padding:9px 12px;
   border-bottom:1px solid var(--line);border-right:1px solid var(--line);
   text-align:left;white-space:nowrap}
#DoInvModal table.dv th:last-child{border-right:none}
#DoInvModal table.dv td{padding:10px 12px;border-bottom:1px solid var(--line2);
   border-right:1px solid var(--line2);font-size:12.5px;vertical-align:middle}
#DoInvModal table.dv td:last-child{border-right:none}
#DoInvModal table.dv tr:last-child td{border-bottom:none}
#DoInvModal table.dv tbody tr:hover td{background:var(--gsoft2)}
#DoInvModal table.dv tr.tot td{background:#f7faf8;font-weight:700;border-top:1.6px solid var(--line)}
#DoInvModal .dv-no{font-family:var(--mono);font-weight:700;color:var(--ink)}
#DoInvModal .dv-batch{font-family:var(--mono);font-weight:600;color:var(--ink2)}
#DoInvModal .dv-qty{font-family:var(--mono);font-weight:700;color:var(--gd)}
#DoInvModal .dv-none{color:#b6c0ba}
#DoInvModal .dv-do{font-size:10.5px;color:var(--muted);margin-top:2px}
#DoInvModal .dv-load{padding:46px;text-align:center;color:var(--muted);font-size:13px}
#DoInvModal .dv-err{margin:16px 22px;padding:12px 14px;border-radius:var(--rs);
   background:#fdeceb;border:1px solid #f3c9c6;color:#d14343;font-size:12.5px}

@media(max-width:900px){
   #DoInvModal .modal-dialog{width:96%;margin:12px auto}
   #DoInvModal .dv-top{flex-direction:column}
}

/* ── DataTable's own furniture ── */
#doPage .dataTables_wrapper{padding:0}
#doPage .dataTables_wrapper .row{margin:0}
#doPage .dataTables_wrapper .row:first-child{margin-bottom:12px}
#doPage .dataTables_wrapper .row:last-child{margin-top:12px}
#doPage .dataTables_info,#doPage .dataTables_length,#doPage .dataTables_paginate{font-size:12.5px;color:var(--muted)}
#doPage .dataTables_length select{height:30px;border:1.4px solid var(--line);border-radius:7px;font-size:12.5px;padding:0 6px;background:#fff}
#doPage .pagination{margin:0}
#doPage .pagination>li>a,#doPage .pagination>li>span{border:1px solid var(--line);color:var(--ink2);font-size:12.5px;padding:5px 11px;margin-left:4px;border-radius:7px!important}
#doPage .pagination>li>a:hover{background:var(--gsoft);border-color:#cfe6d8;color:var(--gd)}
#doPage .pagination>.active>a,#doPage .pagination>.active>span,
#doPage .pagination>.active>a:hover,#doPage .pagination>.active>span:hover{background:var(--g);border-color:var(--g);color:#fff}
#doPage .dataTables_wrapper .table-group-actions{display:none}

@media(max-width:900px){
   #doPage{padding:16px}
   #doPage .sdx-head{flex-direction:column}
}
</style>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx" id="doPage">

            <div class="sdx-head">
                <div>
                    <h1>Dealer Orders</h1>
                    <div class="sdx-meta">
                        Every purchase order a dealer has placed. <strong>Pending</strong> is what each
                        line still owes — that is the qty PO Dispatch Planning works through.
                    </div>
                </div>
                <div class="sdx-tools">
                    <a class="sdx-btn ghost sm" href="{{url('admin/customer-orders')}}">Customer Orders</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/po-dispatch-planning')}}">PO Dispatch Planning</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/pending-orders-report')}}">Pending Orders Report</a>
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

            <div class="sdx-card">
                <div class="sdx-ch">
                    <div class="t"><span class="ix"><i class="fa fa-shopping-cart"></i></span>
                        Purchase Orders
                        <small>newest first · the list opens on orders waiting for approval</small>
                    </div>
                </div>
                <div class="sdx-cb">
                    {{--
                       The table keeps its DataTable markup exactly as it was:
                       Metronic binds the filter inputs and the search / reset
                       buttons from inside the <table> itself, so the filter
                       row has to stay in the thead.
                    --}}
                    <div class="table-container">
                        <table class="table table-striped table-bordered table-hover" id="datatable_ajax">
                            <thead>
                                <tr role="row" class="heading">
                                    <th width="9%">Date</th>
                                    <th width="13%">Dealer</th>
                                    <th width="10%">Order Type</th>
                                    <th width="12%">PO No.</th>
                                    <th width="26%">Products</th>
                                    <th width="12%">Remarks</th>
                                    <th width="11%">Status</th>
                                    <th width="7%">Action</th>
                                </tr>
                                <tr role="row" class="filter">
                                    <td></td>
                                    <td>
                                        <input type="text" class="form-control form-filter input-sm" name="dealer_info" placeholder="Dealer name">
                                    </td>
                                    <td>
                                        <select class="form-control form-filter input-sm" name="order_type">
                                            <option value="">All types</option>
                                            <option value="minipack">Mini Pack Order</option>
                                            <option value="standard">Standard Order</option>
                                        </select>
                                    </td>
                                    <td></td>
                                    <td>
                                        <select class="form-control form-filter input-sm select2"
                                                name="item_product_id"
                                                style="width:100%">
                                            <option value="">All Products</option>
                                            @foreach(products() as $product)
                                                <option value="{{ $product['id'] }}">
                                                    {{ $product['product_name'] }} ({{ $product['size'] }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td></td>
                                    <td>
                                        <select class="form-control form-filter input-sm" name="status">
                                            <option value="">All statuses</option>
                                            <option value="pending" selected>Pending Approval</option>
                                            <option value="approved">Sales Pending</option>
                                            <option value="completed">Completed / Adjusted / Cancelled</option>
                                            <option value="rejected">Rejected</option>
                                            <option value="On Hold">On Hold</option>
                                        </select>
                                    </td>
                                    <td>
                                        <div class="do-filter-btns">
                                            <button class="sdx-btn g sm filter-submit"><i class="fa fa-search"></i></button>
                                            <button class="sdx-btn ghost sm filter-cancel"><i class="fa fa-refresh"></i></button>
                                        </div>
                                    </td>
                                </tr>
                            </thead>
                            <tbody>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>
{{-- The design tokens live on .sdx, and Bootstrap moves a modal to the end
     of <body> — outside #doPage. Without the class here every var() in the
     rules below resolves to nothing: the green header came out white on
     white, and the buttons came out unstyled. --}}
<div class="modal fade sdx" id="DoInvModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
                <div class="dv-head">
                    <span class="dv-ic"><i class="fa fa-file-text-o"></i></span>
                    <div>
                        <div class="dv-eyebrow">Sale Invoice Details</div>
                        <h5 class="modal-title" id="DoInvTitle">&nbsp;</h5>
                        <div class="dv-sub" id="DoInvSub">&nbsp;</div>
                    </div>
                </div>
            </div>
            <div class="modal-body" id="DoInvBody">
                <div class="dv-load"><i class="fa fa-spinner fa-spin"></i> Loading…</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="sdx-btn ghost" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script type="text/javascript">
    window.history.pushState("", "", "/admin/dealer-orders");

/* ══════════════ Sale Invoice details ══════════════
   One line of a completed order, and the invoices that carried it out.
   Fetched when it is asked for rather than rendered into every row: a page
   of twenty orders would otherwise carry a hundred tables nobody opens. */

function doInvCell(value){
    return value ? $('<div>').text(value).html()
                 : '<span class="dv-none">&mdash;</span>';
}

$(document).on('click', '#doPage .DoInvoices', function(){
    var id = $(this).data('id');

    $('#DoInvTitle').html('&nbsp;');
    $('#DoInvSub').html('&nbsp;');
    $('#DoInvBody').html('<div class="dv-load"><i class="fa fa-spinner fa-spin"></i> Loading…</div>');
    $('#DoInvModal').modal('show');

    $.ajax({
        url: '/admin/dealer-orders/invoices/' + id,
        type: 'GET',
        success: function(res){
            if (!res || !res.status) {
                $('#DoInvBody').html('<div class="dv-err">That order line could not be read.</div>');
                return;
            }

            $('#DoInvTitle').text(res.product);
            $('#DoInvSub').text(
                (res.code ? res.code + ' · ' : '')
                + res.invoices.length + (res.invoices.length === 1 ? ' invoice' : ' invoices')
            );

            if (!res.invoices.length) {
                $('#DoInvBody').html(
                    '<div class="dv-load">Nothing has been invoiced against this line yet.</div>'
                );
                return;
            }

            var html = ''
                + '<div class="dv-top">'
                +   '<div class="dv-stat"><div class="k">Ordered</div>'
                +     '<div class="v">' + res.ordered + '<small>Kg</small></div>'
                +     '<div class="n">on this line of the order</div></div>'
                +   '<div class="dv-stat hi"><div class="k">Dispatched</div>'
                +     '<div class="v">' + res.sent + '<small>Kg</small></div>'
                +     '<div class="n">across ' + res.invoices.length
                +       (res.invoices.length === 1 ? ' invoice' : ' invoices') + '</div></div>'
                + '</div>'
                + '<div class="dv-wrap"><table class="dv"><thead><tr>'
                +   '<th width="20%">Invoice Number</th>'
                +   '<th width="13%">Invoice Date</th>'
                +   '<th width="13%">LR No.</th>'
                +   '<th width="14%">Dispatch Date</th>'
                +   '<th width="18%">Transport Name</th>'
                +   '<th width="11%">Batch No.</th>'
                +   '<th width="11%" class="num">Qty (Kg)</th>'
                + '</tr></thead><tbody>';

            $.each(res.invoices, function(i, inv){
                html += '<tr>'
                     +  '<td>'
                     +    (inv.billed
                            ? '<span class="dv-no">' + doInvCell(inv.invoice_no) + '</span>'
                            : '<span class="sdx-chip warn">Not billed yet</span>')
                     +    (inv.do_ref_no ? '<div class="dv-do">D.O. ' + doInvCell(inv.do_ref_no) + '</div>' : '')
                     +  '</td>'
                     +  '<td>' + doInvCell(inv.invoice_date) + '</td>'
                     +  '<td>' + doInvCell(inv.lr_no) + '</td>'
                     +  '<td>' + doInvCell(inv.dispatch_date) + '</td>'
                     +  '<td>' + doInvCell(inv.transport) + '</td>'
                     +  '<td><span class="dv-batch">' + doInvCell(inv.batch_no) + '</span></td>'
                     +  '<td class="num"><span class="dv-qty">' + doInvCell(inv.qty) + '</span></td>'
                     + '</tr>';
            });

            html += '<tr class="tot"><td colspan="6">Total dispatched</td>'
                 +  '<td class="num">' + res.sent + ' Kg</td></tr>'
                 +  '</tbody></table></div>';

            $('#DoInvBody').html(html);
        },
        error: function(xhr){
            var msg = (xhr.responseJSON && xhr.responseJSON.message)
                        || 'Those invoice details could not be loaded.';

            $('#DoInvBody').html('<div class="dv-err">' + $('<div>').text(msg).html() + '</div>');
        }
    });
});
</script>
@stop
