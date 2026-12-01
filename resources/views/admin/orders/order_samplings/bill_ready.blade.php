@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
<style>
/* ══════════════ Bill Ready ══════════════
   The screen keeps the layout it has always had: one outer row per invoice,
   with its lines in a table inside the Products cell and Update beside them.
   Only the styling and what each cell says are new — nothing has moved.

   By this point the material is gone: the invoice was raised at D.O. Ready
   and the qty left its batch for good there. All that is left is to record
   how it travelled, which is what sends it on to Dispatched Material. */

#doPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#doPage .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}
#doPage .sdx-cb{padding:0}

/* ── The outer table: one row per invoice ── */
#doPage table.do-outer{width:100%;border-collapse:separate;border-spacing:0;margin:0}
#doPage table.do-outer>tbody>tr>th{
   background:#f4f6f5;font-size:11px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:11px 20px;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line);text-align:left;white-space:nowrap}
#doPage table.do-outer>tbody>tr>td{
   padding:16px 20px;border-bottom:1px solid var(--line);border-right:1px solid var(--line);
   font-size:13px;vertical-align:top;background:#fff}
#doPage table.do-outer>tbody>tr>th:last-child,
#doPage table.do-outer>tbody>tr>td:last-child{border-right:none}
#doPage table.do-outer>tbody>tr:last-child>td{border-bottom:none}
#doPage table.do-outer>tbody>tr>td.party{vertical-align:middle}

#doPage .do-no{font-family:var(--mono);font-size:14px;font-weight:700;color:var(--ink);line-height:1.3}
#doPage .do-nm{font-size:14px;font-weight:700;color:var(--ink);line-height:1.3}
#doPage .do-amt{font-family:var(--mono);font-size:12.5px;font-weight:600;color:var(--gd);margin-top:3px}

/* ── The inner table: that invoice's lines ── */
#doPage table.do-lines{width:100%;border-collapse:separate;border-spacing:0;margin:0;
   border:1px solid var(--line);border-radius:var(--rs);overflow:hidden;background:#fff}
#doPage table.do-lines th{
   background:#fbfcfb;font-size:10.5px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:8px 13px;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line);text-align:left;white-space:nowrap}
#doPage table.do-lines th:last-child{border-right:none}
#doPage table.do-lines td{padding:10px 13px;border-bottom:1px solid var(--line2);
   border-right:1px solid var(--line);font-size:13px;vertical-align:middle}
#doPage table.do-lines td:last-child{border-right:none}
#doPage table.do-lines tr:last-child td{border-bottom:none}
#doPage table.do-lines tr.body-row:hover td{background:var(--gsoft2)}
#doPage table.do-lines tr.total td{background:#f7faf8;font-weight:700}
#doPage table.do-lines td.act{background:#fff;vertical-align:middle;text-align:center}

#doPage .do-name{font-weight:600;color:var(--ink);line-height:1.35}
#doPage .do-sub{font-size:11px;color:var(--muted);margin-top:2px}
#doPage .do-qty{font-family:var(--mono);font-size:14px;font-weight:700;color:var(--ink)}
#doPage .do-unit{font-size:10.5px;font-weight:600;color:var(--muted)}
#doPage .do-batch{font-family:var(--mono);font-size:12.5px;color:var(--ink2)}
#doPage .num{text-align:right}
#doPage th.num{text-align:right}
#doPage .do-empty{padding:40px 24px;text-align:center;color:var(--muted);font-size:13px}

@media(max-width:1100px){
   #doPage{padding:16px}
   #doPage table.do-outer>tbody>tr>td{padding:12px}
   #doPage table.do-outer>tbody>tr>th{padding:9px 12px}
}

/* ── The transport dialog ── */
#BulkUpdateTransortModal .modal-dialog{width:520px;max-width:calc(100% - 20px)}
#BulkUpdateTransortModal .modal-content{border:none;border-radius:12px;overflow:hidden;box-shadow:0 18px 50px rgba(20,36,28,.18)}
#BulkUpdateTransortModal .modal-header{padding:16px 22px;border-bottom:1px solid #eef2f0}
#BulkUpdateTransortModal .modal-title{font-size:15px;font-weight:700;color:#14241c;margin:0}
#BulkUpdateTransortModal .modal-header .close{margin-top:2px;opacity:.45}
#BulkUpdateTransortModal .modal-body{padding:22px;position:relative}
#BulkUpdateTransortModal .modal-footer{padding:14px 22px;border-top:1px solid #eef2f0}
#BulkUpdateTransortModal .sdx-f{margin-bottom:16px}
#BulkUpdateTransortModal .sdx-f:last-child{margin-bottom:0}
#BulkUpdateTransortModal .sdx-two{display:grid;grid-template-columns:1fr 1fr;gap:16px 18px}
@media(max-width:520px){#BulkUpdateTransortModal .sdx-two{grid-template-columns:1fr}}
</style>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx" id="doPage">

            <div class="sdx-head">
                <div>
                    <h1>Bill Ready</h1>
                    <div class="sdx-meta">
                        Step 4 of 4 — record how the invoiced material travelled. The stock has already
                        left its batch, so this records the transport and sends the invoice on to
                        Dispatched Material.
                    </div>
                </div>
                <div class="sdx-tools">
                    <a class="sdx-btn ghost sm" href="{{url('admin/po-dispatch-planning')}}">PO Dispatch Planning</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/finalize-do')}}">Finalize D.O.</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/do-ready')}}">D.O. Ready</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/dispatched-material')}}">Dispatched Material</a>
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
                    <div class="t"><span class="ix"><i class="fa fa-truck"></i></span>
                        Bill Ready — Dispatch Required
                        <small>invoiced material waiting for its transport details</small>
                    </div>
                </div>
                <div class="sdx-cb">
                    <?php $anyLines = false; ?>
                    <table class="do-outer">
                        <tbody>
                            <tr>
                                <th width="13%">Invoice No.<br>(Date)</th>
                                <th width="9%">Type</th>
                                <th width="15%">Name</th>
                                <th width="63%">Products</th>
                            </tr>
@foreach($users as $user)
    <?php
        $do_invoices = \App\SaleInvoice::billinvoices($user['dealer_invoice_no']);

        // Flattened once here so the rowspan below counts the lines actually
        // drawn. The old markup counted invoices instead, which spanned the
        // wrong number of rows as soon as one invoice carried two products.
        $lines    = [];
        $totalQty = 0;
        $billed   = 0;

        foreach ($do_invoices['sale_invoices'] as $doinvoice) {
            $billed += (float) $doinvoice['grand_total'];

            foreach ($doinvoice['invoice_items'] as $invItem) {
                $lines[]  = $invItem;
                $totalQty += $invItem['qty'];
            }
        }
    ?>
    @if($lines)
        <?php $anyLines = true; ?>
        <tr>
            <td class="party">
                <div class="do-no">{{$user['dealer_invoice_no']}}</div>
                <div class="do-sub">{{date('d M Y',strtotime($user['sale_invoice_date']))}}</div>
                @if($billed > 0)
                    <div class="do-amt">₹ {{number_format($billed, 2)}}</div>
                @endif
            </td>
            <td class="party">
                <span class="sdx-chip {{ $user['action'] == 'dealer' ? 'req' : 'vol' }}">{{ucwords($user['action'])}}</span>
            </td>
            <td class="party">
                <div class="do-nm">{{$user['name']}}</div>
                <div class="do-sub">D.O. {{$user['do_ref_no']}}</div>
            </td>
            <td>
                <table class="do-lines">
                    <tr>
                        <th width="40%">Product Name</th>
                        <th width="18%" class="num">Qty</th>
                        <th width="18%">Batch No.</th>
                        <th width="24%">Actions</th>
                    </tr>
                    @foreach($lines as $key => $invItem)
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
                            {{--
                               No Undo here on purpose. The invoice was raised at D.O. Ready and
                               the qty left its batch for good at that moment; the server refuses
                               an undo against an invoiced line, so offering one would be a lie.
                            --}}
                            @if($key == 0)
                                <td class="act" rowspan="{{count($lines) + 1}}">
                                    <a data-action="{{$user['action']}}"
                                       data-dealer_id="{{$user['dealer_id']}}"
                                       data-customer_id="{{$user['customer_id']}}"
                                       data-saleinvoiceids="{{$do_invoices['sale_invoice_ids']}}"
                                       data-invoice="{{$user['dealer_invoice_no']}}"
                                       data-party="{{$user['name']}}"
                                       data-qty="{{$totalQty}}"
                                       href="javascript:;" class="sdx-btn g sm BulkUpdateTransport">Add Transport</a>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td>Total</td>
                        <td class="num"><span class="do-qty">{{$totalQty}}</span> <span class="do-unit">Kg</span></td>
                        <td></td>
                    </tr>
                </table>
            </td>
        </tr>
    @endif
@endforeach
                        </tbody>
                    </table>

                    @if(!$anyLines)
                        <div class="do-empty">
                            No invoice is waiting for transport details.
                            Raise one on <a href="{{url('admin/do-ready')}}">D.O. Ready</a> first.
                        </div>
                    @endif
                </div>
            </div>

        </div>
    </div>
</div>

<div class="modal fade sdx" id="BulkUpdateTransortModal" tabindex="-1" role="dialog" aria-labelledby="BulkUpdateTransortModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
                <h5 class="modal-title" id="BulkUpdateTransortModalLabel">Dispatch Invoice <span id="TransportInvoice"></span></h5>
            </div>
            <form action="{{url('/admin/update-bulk-transport-details')}}" method="post" autocomplete="off" id="BulkTransportForm">@csrf
                <input type="hidden" name="sale_invoice_ids" value="">
                <input type="hidden" name="customer_id" value="">
                <input type="hidden" name="dealer_id" value="">
                <div class="modal-body">
                    {{-- Loader overlay --}}
                    <div id="formLoader" style="display:none; position:absolute; top:0; left:0; width:100%; height:100%; background:rgba(255,255,255,0.85); z-index:999;">
                        <div style="position:absolute; top:50%; left:50%; transform:translate(-50%,-50%); text-align:center;">
                            <i class="fa fa-spinner fa-spin" style="font-size:26px;color:#1f7a44"></i>
                            <p style="margin-top:10px;font-size:13px;font-weight:600;color:#155e34">Dispatching order…</p>
                        </div>
                    </div>
                    <div class="sdx-f">
                        <label>Going To</label>
                        <div class="sdx-readonly" id="TransportParty"></div>
                    </div>
                    <div class="sdx-f">
                        <label for="transport-name">Transport Name <span class="rq">*</span></label>
                        <input type="text" name="transport_name" placeholder="Enter transport name" class="sdx-in" id="transport-name" required>
                    </div>
                    <div class="sdx-two">
                        <div class="sdx-f">
                            <label for="sale-date">Dispatch Date <span class="rq">*</span></label>
                            <input type="date" name="dispatch_date" class="sdx-in" id="sale-date" required>
                        </div>
                        <div class="sdx-f">
                            <label for="invoice-number">LR Number <span class="rq">*</span></label>
                            <input type="text" name="lr_no" placeholder="Enter LR number" class="sdx-in" id="invoice-number" required>
                        </div>
                    </div>
                    <div class="sdx-note ok" style="margin:16px 0 0">
                        <strong id="TransportQty">0</strong> Kg goes out on this invoice. Saving moves it to Dispatched Material.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="sdx-btn ghost" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="sdx-btn g" id="BulkTransportSubmitBtn">
                        <span id="BtnText">Save Transport</span>
                        <span id="BtnSpinner" style="display:none;"><i class="fa fa-spinner fa-spin"></i> Dispatching…</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script type="text/javascript">
    /* DISPATCHING guards the submit itself, not only the button: pressing
       Enter in the LR box submits the form whatever state the button is in,
       and a second submission would dispatch the same invoice twice. */
    var DISPATCHING = false;

    $(document).on('click', '.BulkUpdateTransport', function(){
        var $b = $(this);

        DISPATCHING = false;
        $('[name=sale_invoice_ids]').val($b.data('saleinvoiceids'));
        $('[name=customer_id]').val($b.data('customer_id'));
        $('[name=dealer_id]').val($b.data('dealer_id'));
        $('#TransportInvoice').text($b.data('invoice'));
        $('#TransportParty').text($b.data('party'));
        $('#TransportQty').text($b.data('qty'));
        $('#BulkUpdateTransortModal').modal('show');
    });

    $(document).on('submit', '#BulkTransportForm', function(){
        if(DISPATCHING){ return false; }

        DISPATCHING = true;

        $('#formLoader').show();
        $('#BulkTransportSubmitBtn').prop('disabled', true);
        $('#BtnText').hide();
        $('#BtnSpinner').show();

        // Nothing may dismiss the dialog while the post is in flight.
        $('#BulkUpdateTransortModal').find('.close').prop('disabled', true);

        var modal = $('#BulkUpdateTransortModal').data('bs.modal');
        if (modal && modal._config) {
            modal._config.backdrop = 'static';
            modal._config.keyboard = false;
        }

        return true; // Allow form to submit normally
    });

    // Reset modal state when it's hidden (e.g. after redirect back on error)
    $('#BulkUpdateTransortModal').on('hidden.bs.modal', function(){
        DISPATCHING = false;
        $('#formLoader').hide();
        $('#BulkTransportSubmitBtn').prop('disabled', false);
        $('#BtnText').show();
        $('#BtnSpinner').hide();
        $('#BulkUpdateTransortModal').find('.close').prop('disabled', false);
    });
</script>
@stop
