@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
<style>
/* ══════════════ Finalize D.O. ══════════════
   The screen keeps the layout it has always had: one outer row per dealer or
   customer, with their planned lines in a table inside the Products cell and
   Generate D.O. beside them. Only the styling and the two confirmations are
   new — nothing has moved. */

#doPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#doPage .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}
#doPage .sdx-cb{padding:0}

/* ── The outer table: one row per party ── */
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
#doPage .do-nm{font-size:14px;font-weight:700;color:var(--ink);line-height:1.3}

/* ── The inner table: that party's planned lines ── */
#doPage table.do-lines{width:100%;border-collapse:separate;border-spacing:0;margin:0;
   border:1px solid var(--line);border-radius:var(--rs);overflow:hidden;background:#fff}
#doPage table.do-lines th{
   background:#fbfcfb;font-size:10.5px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:8px 13px;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line2);text-align:left;white-space:nowrap}
#doPage table.do-lines th:last-child{border-right:none}
#doPage table.do-lines td{padding:10px 13px;border-bottom:1px solid var(--line2);
   border-right:1px solid var(--line2);font-size:13px;vertical-align:middle}
#doPage table.do-lines td:last-child{border-right:none}
#doPage table.do-lines tr:last-child td{border-bottom:none}
#doPage table.do-lines td{border-right-color:var(--line)}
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

/* Undo says what it does. A bare cross reads as "close" or "delete" — this
   one hands stock back and reopens an order line, which is worth a word. */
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

/* ── Confirmations ── */
#UndoPlannedModal .modal-content,#GenerateDoModal .modal-content{
   border:none;border-radius:12px;overflow:hidden;box-shadow:0 18px 50px rgba(20,36,28,.18)}
#UndoPlannedModal .modal-header,#GenerateDoModal .modal-header{padding:16px 22px;border-bottom:1px solid #eef2f0}
#UndoPlannedModal .modal-title,#GenerateDoModal .modal-title{font-size:15px;font-weight:700;color:#14241c;margin:0}
#UndoPlannedModal .modal-header .close,#GenerateDoModal .modal-header .close{margin-top:2px;opacity:.45}
#UndoPlannedModal .modal-body,#GenerateDoModal .modal-body{padding:20px 22px;font-size:13.5px;color:#3a4a42}
#UndoPlannedModal .modal-footer,#GenerateDoModal .modal-footer{padding:14px 22px;border-top:1px solid #eef2f0}
#GenerateDoModal .gd-party{font-size:14px;font-weight:700;color:#14241c;margin-bottom:12px}
#GenerateDoModal .gd-figures{display:grid;grid-template-columns:1fr 1fr;gap:10px}
#GenerateDoModal .gd-figures>div{background:#f1f8f3;border:1px solid #cfe6d8;border-radius:8px;padding:10px 12px}
#GenerateDoModal .gd-figures .n{display:block;font-family:'JetBrains Mono',Menlo,Consolas,monospace;
   font-size:19px;font-weight:700;color:#155e34;line-height:1.1}
#GenerateDoModal .gd-figures .l{display:block;font-size:10.5px;font-weight:600;text-transform:uppercase;
   letter-spacing:.3px;color:#7b8a82;margin-top:3px}
</style>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx" id="doPage">

            <div class="sdx-head">
                <div>
                    <h1>Finalize D.O.</h1>
                    <div class="sdx-meta">
                        Step 2 of 4 — give the material planned for a dealer or customer its D.O. number.
                        Material is still only blocked in its batch; Undo returns it and reopens the order line.
                    </div>
                </div>
                <div class="sdx-tools">
                    <a class="sdx-btn ghost sm" href="{{url('admin/po-dispatch-planning')}}">PO Dispatch Planning</a>
                    <a class="sdx-btn ghost sm" href="{{url('admin/do-ready')}}">D.O. Ready</a>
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
                    <div class="t"><span class="ix"><i class="fa fa-file-text-o"></i></span>
                        Waiting For A D.O. Number
                        <small>planned material, grouped by who it is going to</small>
                    </div>
                </div>
                <div class="sdx-cb">
                    <?php $anyLines = false; ?>
                    <table class="do-outer">
                        <tbody>
                            <tr>
                                <th width="12%">Dealer / Customer</th>
                                <th width="18%">Name</th>
                                <th width="70%">Products</th>
                            </tr>
@foreach($users as $user)
    <?php $sale_invoices = \App\SaleInvoice::getinvoices($user); ?>
    @if(!empty($sale_invoices['sale_invoices']))
        <?php
            // Flattened once here so the rowspan below is counted off the
            // lines actually drawn. The old markup counted invoices instead,
            // which spanned the wrong number of rows the moment one invoice
            // carried more than one product.
            $lines    = [];
            $totalQty = 0;

            foreach ($sale_invoices['sale_invoices'] as $invoice) {
                foreach ($invoice['invoice_items'] as $invoiceItem) {
                    $invoiceItem['sale_invoice_id'] = $invoice['id'];
                    $lines[]  = $invoiceItem;
                    $totalQty += $invoiceItem['qty'];
                }
            }
        ?>
        @if($lines)
            <?php $anyLines = true; ?>
            <tr>
                <td class="party">
                    <span class="sdx-chip {{ $user['action'] == 'dealer' ? 'req' : 'vol' }}">
                        {{ $user['action'] == 'dealer' ? 'Dealer' : 'Customer' }}
                    </span>
                </td>
                <td class="party">
                    <div class="do-nm">{{$user['name']}}</div>
                    <div class="do-sub">{{count($lines)}} {{count($lines) == 1 ? 'line' : 'lines'}} planned</div>
                </td>
                <td>
                    <table class="do-lines">
                        <tr>
                            <th width="36%">Product Name</th>
                            <th width="18%">Batch No.</th>
                            <th width="14%" class="num">Qty</th>
                            <th width="12%">Undo</th>
                            <th width="20%">Actions</th>
                        </tr>
                        @foreach($lines as $key => $invoiceItem)
                            <tr class="body-row">
                                <td>
                                    <div class="do-name">{{$invoiceItem['productinfo']['product_name']}}</div>
                                    <div class="do-sub">{{$invoiceItem['productinfo']['product_code']}}</div>
                                </td>
                                <td>
                                    @if(!empty($invoiceItem['batch_no']))
                                        <span class="do-batch">{{$invoiceItem['batch_no']}}</span>
                                    @else
                                        <span class="sdx-chip mute">No batch</span>
                                    @endif
                                </td>
                                <td class="num">
                                    <span class="do-qty">{{$invoiceItem['qty']}}</span> <span class="do-unit">Kg</span>
                                </td>
                                {{--
                                   Undo returns the qty to the batch it was blocked from and makes
                                   the order line pending again on PO Dispatch Planning. Still the
                                   same link the screen has always carried; the dialog only stops it
                                   being hit by accident.
                                --}}
                                <td>
                                    <a href="javascript:;" class="do-undo UndoPlanned" title="Undo this line"
                                       data-href="{{url('admin/undo-finalize-do/'.$invoiceItem['sale_invoice_id'].'/'.$invoiceItem['purchase_order_item_id'].'/'.$invoiceItem['id'])}}"
                                       data-product="{{$invoiceItem['productinfo']['product_name']}}"
                                       data-qty="{{$invoiceItem['qty']}}"
                                       data-batch="{{$invoiceItem['batch_no']}}"><i class="fa fa-undo"></i> Undo</a>
                                </td>
                                @if($key == 0)
                                    <td class="act" rowspan="{{count($lines) + 1}}">
                                        <a data-saleinvoiceids="{{$sale_invoices['sale_invoice_ids']}}"
                                           data-party="{{$user['name']}}"
                                           data-lines="{{count($lines)}}"
                                           data-qty="{{$totalQty}}"
                                           href="javascript:;" class="sdx-btn g sm generateDO">Generate D.O.</a>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        <tr class="total">
                            <td>Total</td>
                            <td></td>
                            <td class="num"><span class="do-qty">{{$totalQty}}</span> <span class="do-unit">Kg</span></td>
                            <td></td>
                        </tr>
                    </table>
                </td>
            </tr>
        @endif
    @endif
@endforeach
                        </tbody>
                    </table>

                    @if(!$anyLines)
                        <div class="do-empty">
                            Nothing is waiting for a D.O. number.
                            Plan material on <a href="{{url('admin/po-dispatch-planning')}}">PO Dispatch Planning</a> first.
                        </div>
                    @endif
                </div>
            </div>

        </div>
    </div>
</div>

<div class="modal fade" id="UndoPlannedModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-sm" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
                <h5 class="modal-title">Undo this line?</h5>
            </div>
            <div class="modal-body">
                <p id="UndoPlannedText" style="margin-bottom:10px"></p>
                <p class="text-muted" style="font-size:12px;margin-bottom:0">
                    The qty goes back into its batch and the order line becomes pending again on PO Dispatch Planning.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <a href="#" class="btn btn-danger" id="UndoPlannedConfirm">Yes, undo it</a>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="GenerateDoModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-sm" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
                <h5 class="modal-title">Generate the D.O.?</h5>
            </div>
            <div class="modal-body">
                <div class="gd-party" id="GenerateDoParty"></div>
                <div class="gd-figures">
                    <div><span class="n" id="GenerateDoLines">0</span><span class="l">Lines</span></div>
                    <div><span class="n" id="GenerateDoQty">0</span><span class="l">Kg in total</span></div>
                </div>
                <p class="text-muted" style="font-size:12px;margin:14px 0 0">
                    A D.O. number is issued for these lines and they move on to D.O. Ready.
                    Material stays blocked in its batches and can still be undone there, until an invoice is raised.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="GenerateDoConfirm">Yes, generate it</button>
            </div>
        </div>
    </div>
</div>

<script type="text/javascript">
    /* Both confirmations below move stock, so each is allowed to fire exactly
       once: a flag on the action itself, not only a disabled control, because
       a plain link fires again on a second click whatever it looks like. */
    var UNDOING = false;

    $(document).on('click','.UndoPlanned',function(){
        var $b = $(this);

        UNDOING = false;

        $('#UndoPlannedText').text(
            $b.data('qty') + ' kg of ' + $b.data('product')
            + ($b.data('batch') ? ' from batch ' + $b.data('batch') : '')
            + ' will be returned.'
        );
        $('#UndoPlannedConfirm').attr('href', $b.data('href')).text('Yes, undo it');
        $('#UndoPlannedModal').modal('show');
    });

    $(document).on('click','#UndoPlannedConfirm',function(e){
        if(UNDOING){ e.preventDefault(); return false; }

        UNDOING = true;
        $(this).text('Undoing…');
        $('.loadingDiv').show();
    });

    /* Generating the D.O. is the point of no return for this screen — the
       lines leave it and the undo moves to D.O. Ready — so it is confirmed
       with what is about to be numbered rather than fired on one click. */
    var GD_IDS      = null;
    var GENERATING  = false;

    $(document).on('click','.generateDO',function(){
        var $b = $(this);

        GD_IDS     = $b.data('saleinvoiceids');
        GENERATING = false;

        $('#GenerateDoParty').text($b.data('party'));
        $('#GenerateDoLines').text($b.data('lines'));
        $('#GenerateDoQty').text($b.data('qty'));
        $('#GenerateDoConfirm').prop('disabled', false).text('Yes, generate it');
        $('#GenerateDoModal').modal('show');
    });

    $(document).on('click','#GenerateDoConfirm',function(){
        if(!GD_IDS || GENERATING){ return; }

        GENERATING = true;
        $(this).prop('disabled', true).text('Generating…');
        $('.loadingDiv').show();

        $.ajax({
            data : {sale_invoice_ids:GD_IDS},
            type : 'POST',
            url : '/admin/generate-do-numbers',
            success:function(resp){
                window.location.href = resp.url;
            },
            error:function(){
                GENERATING = false;
                $('.loadingDiv').hide();
                $('#GenerateDoModal').modal('hide');
                $('#GenerateDoConfirm').prop('disabled', false).text('Yes, generate it');
            }
        })
    })
</script>
@stop
