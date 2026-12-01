@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
<style>
/* ══════════════ D.O. Ready ══════════════
   The screen keeps the layout it has always had: one outer row per D.O., with
   its lines in a table inside the Products cell and Update beside them. Only
   the styling and the two confirmations are new — nothing has moved.

   This is the last stop where material can still be given back. Filling in the
   invoice number moves the D.O. on to Bill Ready, and from there the qty that
   was blocked in its batch is simply gone: Undo is refused by the server, not
   merely hidden here. */

#doPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#doPage .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}
#doPage .sdx-cb{padding:0}

/* ── The outer table: one row per D.O. ── */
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

/* ── The inner table: that D.O.'s lines ── */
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

/* Undo says what it does — a bare cross reads as "close" or "delete". */
#doPage .do-undo{display:inline-flex;align-items:center;justify-content:center;gap:6px;
   padding:6px 12px;border-radius:7px;background:var(--redS);color:var(--red);border:1px solid #f3c9c6;
   text-decoration:none;font-size:12.5px;font-weight:600;white-space:nowrap;
   transition:background-color .15s,color .15s,border-color .15s}
#doPage .do-undo:hover{background:var(--red);color:#fff;border-color:var(--red)}

@media(max-width:1100px){
   #doPage{padding:16px}
   #doPage table.do-outer>tbody>tr>td{padding:12px}
   #doPage table.do-outer>tbody>tr>th{padding:9px 12px}
}

/* ── Dialogs ── */
#UndoDoLineModal .modal-content,#BulkUpdatesaleInvoiceModal .modal-content{
   border:none;border-radius:12px;overflow:hidden;box-shadow:0 18px 50px rgba(20,36,28,.18)}
#UndoDoLineModal .modal-header,#BulkUpdatesaleInvoiceModal .modal-header{padding:16px 22px;border-bottom:1px solid #eef2f0}
#UndoDoLineModal .modal-title,#BulkUpdatesaleInvoiceModal .modal-title{font-size:15px;font-weight:700;color:#14241c;margin:0}
#UndoDoLineModal .modal-header .close,#BulkUpdatesaleInvoiceModal .modal-header .close{margin-top:2px;opacity:.45}
#UndoDoLineModal .modal-body,#BulkUpdatesaleInvoiceModal .modal-body{padding:20px 22px;font-size:13.5px;color:#3a4a42}
#UndoDoLineModal .modal-footer,#BulkUpdatesaleInvoiceModal .modal-footer{padding:14px 22px;border-top:1px solid #eef2f0}
#BulkUpdatesaleInvoiceModal .modal-dialog{width:480px;max-width:calc(100% - 20px)}
#BulkUpdatesaleInvoiceModal .sdx-f{margin-bottom:16px}
#BulkUpdatesaleInvoiceModal .sdx-f:last-child{margin-bottom:0}
#BulkUpdatesaleInvoiceModal .sdx-note{margin:16px 0 0}
</style>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx" id="doPage">

            <div class="sdx-head">
                <div>
                    <h1>D.O. Ready</h1>
                    <div class="sdx-meta">
                        Step 3 of 4 — raise the invoice against a D.O. This is the last point at which
                        material can be given back: once an invoice number is on it, the qty leaves its
                        batch for good and Undo is refused.
                    </div>
                </div>
                <div class="sdx-tools">
                    <a class="sdx-btn ghost sm" href="{{url('admin/po-dispatch-planning')}}">PO Dispatch Planning</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/finalize-do')}}">Finalize D.O.</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/bill-ready')}}">Bill Ready</a>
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
                    <div class="t"><span class="ix"><i class="fa fa-list-alt"></i></span>
                        D.O. Ready — Invoice Required
                        <small>numbered D.O.s waiting for an invoice number</small>
                    </div>
                </div>
                <div class="sdx-cb">
                    <?php $anyLines = false; ?>
                    <table class="do-outer">
                        <tbody>
                            <tr>
                                <th width="12%">D.O. No.<br>(Date)</th>
                                <th width="9%">Type</th>
                                <th width="15%">Name</th>
                                <th width="64%">Products</th>
                            </tr>
@foreach($users as $user)
    <?php
        $do_invoices = \App\SaleInvoice::doinvoices($user['do_ref_no']);

        // Flattened once here so the rowspan below counts the lines actually
        // drawn. The old markup counted invoices instead, which spanned the
        // wrong number of rows as soon as one invoice carried two products.
        $lines    = [];
        $totalQty = 0;

        foreach ($do_invoices['sale_invoices'] as $doinvoice) {
            foreach ($doinvoice['invoice_items'] as $invItem) {
                $invItem['sale_invoice_id'] = $doinvoice['id'];
                $lines[]  = $invItem;
                $totalQty += $invItem['qty'];
            }
        }
    ?>
    @if($lines)
        <?php $anyLines = true; ?>
        <tr>
            <td class="party">
                <div class="do-no">{{$user['do_ref_no']}}</div>
                <div class="do-sub">{{date('d M Y',strtotime($user['do_date']))}}</div>
            </td>
            <td class="party">
                <span class="sdx-chip {{ $user['action'] == 'dealer' ? 'req' : 'vol' }}">{{ucwords($user['action'])}}</span>
            </td>
            <td class="party">
                <div class="do-nm">{{$user['name']}}</div>
                <div class="do-sub">{{count($lines)}} {{count($lines) == 1 ? 'line' : 'lines'}}</div>
            </td>
            <td>
                <table class="do-lines">
                    <tr>
                        <th width="34%">Product Name</th>
                        <th width="16%" class="num">Qty</th>
                        <th width="16%">Batch No.</th>
                        <th width="14%">Undo</th>
                        <th width="20%">Actions</th>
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
                               Undo sends this line back to PO Dispatch Planning: the qty returns
                               to the batch it was blocked from and the order line is pending
                               again. Offered only here, because the next step bills it.
                            --}}
                            <td>
                                <a href="javascript:;"
                                   class="do-undo UndoDoLine"
                                   title="Send this line back to PO Dispatch Planning"
                                   data-item="{{$invItem['id']}}"
                                   data-product="{{$invItem['productinfo']['product_name']}}"
                                   data-qty="{{$invItem['qty']}}"
                                   data-batch="{{$invItem['batch_no']}}"><i class="fa fa-undo"></i> Undo</a>
                            </td>
                            @if($key == 0)
                                <td class="act" rowspan="{{count($lines) + 1}}">
                                    <a data-dealer_id="{{$user['dealer_id']}}"
                                       data-customer_id="{{$user['customer_id']}}"
                                       data-saleinvoiceids="{{$do_invoices['sale_invoice_ids']}}"
                                       data-do="{{$user['do_ref_no']}}"
                                       data-party="{{$user['name']}}"
                                       data-qty="{{$totalQty}}"
                                       href="javascript:;" class="sdx-btn g sm DoBulkUpdate">Add Invoice No.</a>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td>Total</td>
                        <td class="num"><span class="do-qty">{{$totalQty}}</span> <span class="do-unit">Kg</span></td>
                        <td></td>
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
                            No D.O. is waiting for an invoice.
                            Number one on <a href="{{url('admin/finalize-do')}}">Finalize D.O.</a> first.
                        </div>
                    @endif
                </div>
            </div>

        </div>
    </div>
</div>

<div class="modal fade sdx" id="BulkUpdatesaleInvoiceModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
                <h5 class="modal-title">Raise Invoice For <span id="SaleInvoiceDo"></span></h5>
            </div>
            <form action="{{url('/admin/update-bulk-sale-invoice')}}" method="post" autocomplete="off" id="SaleInvoiceForm">@csrf
                <input type="hidden" name="sale_invoice_ids" value="">
                <input type="hidden" name="dealer_id" value="">
                <input type="hidden" name="customer_id" value="">
                <div class="modal-body">
                    <div class="sdx-f">
                        <label>Going To</label>
                        <div class="sdx-readonly" id="SaleInvoiceParty"></div>
                    </div>
                    <div class="sdx-f">
                        <label for="sale-date">Invoice Date <span class="rq">*</span></label>
                        <input type="date" name="sale_invoice_date" class="sdx-in" id="sale-date" required>
                    </div>
                    <div class="sdx-f">
                        <label for="invoice-number">Invoice Number <span class="rq">*</span></label>
                        <input type="text" name="invoice_number" placeholder="Enter invoice number" class="sdx-in" id="invoice-number" required>
                    </div>
                    <div class="sdx-note">
                        <strong id="SaleInvoiceQty">0</strong> Kg is being billed. Once this is saved the
                        material leaves its batch for good — the D.O. moves to Bill Ready and can no
                        longer be undone.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="sdx-btn ghost" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="sdx-btn g" id="SaleInvoiceSubmit">Save Invoice No.</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="UndoDoLineModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-sm" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
                <h5 class="modal-title">Undo this line?</h5>
            </div>
            <div class="modal-body">
                <p id="UndoDoLineText" style="margin-bottom:10px"></p>
                <p class="text-muted" style="font-size:12px;margin-bottom:0">
                    The qty goes back into its batch and the order line becomes pending again on PO Dispatch Planning.
                </p>
                <p class="text-danger" id="UndoDoLineError" style="display:none;margin-top:10px"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="UndoDoLineConfirm">Yes, undo it</button>
            </div>
        </div>
    </div>
</div>
<script type="text/javascript">
    /* Undo puts a planned line back on PO Dispatch Planning. The server does
       the whole reversal in one transaction — batch, ledger, product stock and
       the PO line — and refuses once an invoice has been raised against the
       D.O., so a page left open cannot give back material that has gone.

       UNDOING guards the request itself rather than only the button: one
       request at a time, whatever a double click or a stray Enter does. */
    var UNDO_ITEM = null;
    var UNDOING   = false;

    $(document).on('click','.UndoDoLine',function(){
        var $b = $(this);
        UNDO_ITEM = $b.data('item');
        UNDOING   = false;

        $('#UndoDoLineText').text(
            $b.data('qty') + ' kg of ' + $b.data('product')
            + ($b.data('batch') ? ' from batch ' + $b.data('batch') : '')
            + ' will be returned.'
        );
        $('#UndoDoLineError').hide().text('');
        $('#UndoDoLineConfirm').prop('disabled', false).text('Yes, undo it');
        $('#UndoDoLineModal').modal('show');
    });

    $(document).on('click','#UndoDoLineConfirm',function(){
        if(!UNDO_ITEM || UNDOING){ return; }

        UNDOING = true;
        $(this).prop('disabled', true).text('Undoing…');
        $('.loadingDiv').show();

        $.ajax({
            url: '/admin/undo-do-ready',
            type: 'POST',
            data: { sale_invoice_item_id: UNDO_ITEM },
            success: function(res){
                // The page is leaving; the lock stays on deliberately.
                window.location.href = res.url;
            },
            error: function(xhr){
                UNDOING = false;
                $('.loadingDiv').hide();
                $('#UndoDoLineConfirm').prop('disabled', false).text('Yes, undo it');
                $('#UndoDoLineError')
                    .text((xhr.responseJSON && xhr.responseJSON.message) || 'That could not be undone.')
                    .show();
            }
        });
    });

    /* Raising the invoice is the point of no return for this material, so the
       form is allowed to be submitted exactly once. */
    var BILLING = false;

    $(document).on('click','.DoBulkUpdate',function(){
        var $b = $(this);

        BILLING = false;
        $('[name=sale_invoice_ids]').val($b.data('saleinvoiceids'));
        $('[name=dealer_id]').val($b.data('dealer_id'));
        $('[name=customer_id]').val($b.data('customer_id'));
        $('#SaleInvoiceDo').text($b.data('do'));
        $('#SaleInvoiceParty').text($b.data('party'));
        $('#SaleInvoiceQty').text($b.data('qty'));
        $('#SaleInvoiceSubmit').prop('disabled', false).text('Save Invoice No.');
        $('#BulkUpdatesaleInvoiceModal').modal('show');
    });

    $(document).on('submit','#SaleInvoiceForm',function(){
        if(BILLING){ return false; }

        BILLING = true;
        $('#SaleInvoiceSubmit').prop('disabled', true).text('Saving…');
        $('.loadingDiv').show();
    });
</script>
@stop
