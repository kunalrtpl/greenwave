@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
<div class="page-content-wrapper">
   <div class="page-content">
      <ul class="page-breadcrumb breadcrumb" style="margin-bottom:14px;">
         <li><a href="{{ url('admin/dashboard') }}">Dashboard</a><i class="fa fa-circle"></i></li>
         <li><a href="{{ url('/admin/incoming-entries/finished-products') }}">Incoming Entries</a><i class="fa fa-circle"></i></li>
         <li><span>{{ $title }}</span></li>
      </ul>

      @if(isset($_GET['m']))
         <div role="alert" class="alert alert-success alert-dismissible fade in"><button aria-label="Close" data-dismiss="alert" style="text-indent: 0;" class="close" type="button"><span aria-hidden="true"></span></button> <strong>Success!</strong> {!! $_GET['m'] !!} </div>
      @endif

      {{-- The sampling module's design system (admin.sampling.partials.styles)
           is reused here so this screen and Sample Dispatch read as one product
           rather than two. The bridge at the bottom of this file maps the
           theme's form markup onto it, which is why the appended partial for
           each material type keeps working untouched. --}}
      <div class="sdx" id="invPage">
         <div class="sdx-head">
            <div>
               <h1>{{ $title }}</h1>
               {{-- Both of these follow the type picker, because what the screen
                    does with the entry is not the same for every material. --}}
               <div class="sdx-meta" id="invLead">Record material arriving into the plant.</div>
            </div>
            <a class="sdx-btn ghost sm" href="{{ url('/admin/incoming-entries/finished-products') }}"><i class="fa fa-arrow-left"></i> Back to list</a>
         </div>

         <form id="InventoryForm" role="form" class="form-horizontal" method="post" action="javascript:;" enctype="multipart/form-data" autocomplete="off">
            <input type="hidden" name="_token" value="{{{ csrf_token() }}}" />

            <div class="sdx-card">
               <div class="sdx-ch">
                  <div class="t">
                     <span class="ix">1</span>
                     <div>Material Received<small>What arrived, how much of it, and the batch it came in</small></div>
                  </div>
                  <span class="sdx-chip ok" id="invTypeChip">{{ getMaterialTypes()[defaultMaterialType()] }}</span>
               </div>
               <div class="sdx-cb">
                  <div class="form-body">
                                <div class="form-group">
                                    <label class="col-md-3 control-label">Incoming Date<span class="asteric">*</span></label>
                                    <div class="col-md-4">
                                        <input type="date" class="form-control" name="incoming_date" value="{{date('Y-m-d')}}">
                                        <h4 class="text-center text-danger pt-3" style="display: none;" id="Inventory-incoming_date"></h4>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label class="col-md-3 control-label">Type<span class="asteric">*</span></label>
                                    <div class="col-md-4">
                                        <?php
                                            $materialArr = getMaterialTypes();
                                            // Which type the screen opens on.
                                            $defaultType = defaultMaterialType();
                                        ?>
                                        <select class="form-control" name="type">
                                            {{--
                                               ============================================================
                                               ONLY the types listed in $offeredTypes are shown. The client
                                               asked for Finished Product (RFD) and Packing Material for
                                               now; the rest are not deleted, because they are wanted back
                                               later.

                                               getMaterialTypes() still returns all of them and every other
                                               screen still uses the full list — nothing was taken out of
                                               the helper, so RM / PL / SRM keep working wherever else they
                                               are used.

                                               TO OFFER ANOTHER: add its key to $offeredTypes below.
                                               TO OFFER THEM ALL: replace that line with
                                                   $offeredTypes = array_keys($materialArr);
                                               ============================================================
                                            --}}
                                            <?php $offeredTypes = ['RFDM', 'PM', 'RM']; ?>
                                            @foreach($materialArr as $mkey => $type)
                                                @if(in_array($mkey, $offeredTypes, true))
                                                    <option value="{{$mkey}}" {{ $mkey == $defaultType ? 'selected' : '' }}>{{$type}}</option>
                                                @endif
                                            @endforeach
                                        </select>
                                        <h4 class="text-center text-danger pt-3" style="display: none;" id="Inventory-type"></h4>
                                    </div>
                                </div>
                                <div id="AppendIncomingTypeDetails">
                                    
                                </div>
                                <div class="form-group">
                                    <label class="col-md-3 control-label">Remarks </label>
                                    <div class="col-md-4">
                                        <textarea   placeholder="Remarks..." name="remarks" style="color:gray" class="form-control"></textarea>
                                    </div>
                                </div> 
                            </div>
               </div>
            </div>

            <div class="sdx-actions">
               <div class="note"><i class="fa fa-info-circle"></i> <span id="invSaveNote">Saving records this material.</span></div>
               <a class="sdx-btn ghost" href="{{ url('/admin/incoming-entries/finished-products') }}">Cancel</a>
               <button class="sdx-btn g" type="submit"><i class="fa fa-check"></i> Submit</button>
            </div>
         </form>
      </div>
   </div>
</div>
<style type="text/css">
/* ──────────────────────────────────────────────────────────────────────
   Add Incoming Material — bridge onto the sampling design system.

   The look lives in admin/sampling/partials/styles.blade.php (the .sdx
   tokens Sample Dispatch uses). Nothing is redefined here: this only maps
   the theme's form markup onto those same tokens, because the fields are
   injected by append-material-details.blade.php as
   "label.col-md-3 + div.col-md-4" rows and that partial must keep working
   for every material type, including the ones switched off today.

   Every name, id and class the AJAX depends on is untouched
   (#AppendIncomingTypeDetails, #Inventory-*, .select2, .form-group).
   ────────────────────────────────────────────────────────────────────── */

/* The theme's rows become sdx fields, three to a line. */
#invPage .form-body {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px 20px;
}

/* So the injected rows join that grid instead of sitting a level below it. */
#invPage #AppendIncomingTypeDetails { display: contents; }

#invPage .form-group {
    display: flex;
    flex-direction: column;
    gap: 5px;
    min-width: 0;
    margin: 0;
}

/* Batch No. sits on the same line as Qty, taking the two remaining columns
   so its "already used" warning has room to read on one line.
   Remarks takes the whole row.

   Both are matched twice on purpose: by position with a child combinator,
   which works anywhere, and by field with :has(), which keeps holding if
   the order of the injected rows ever changes. */
#invPage .form-body > .form-group:last-child,
#invPage .form-group:has(textarea) { grid-column: 1 / -1; }

#invPage #AppendIncomingTypeDetails > .form-group:last-child,
#invPage .form-group:has([name="supplier_batch_no"]) { grid-column: span 2; }
/* Attachments take a row of their own, whatever else they happen to be
   next to. Said after the rule above, at the same specificity, because
   this block can be the partial's last child. */
#invPage #AppendIncomingTypeDetails > .form-group.inv-docs-row,
#invPage #AppendIncomingTypeDetails > .form-group.inv-pack-row { grid-column: 1 / -1; }

#invPage .control-label {
    float: none;
    width: auto;
    padding: 0;
    text-align: left;
    font-size: 11.5px;
    font-weight: 600;
    color: var(--ink2);
    text-transform: uppercase;
    letter-spacing: .3px;
    margin: 0;
}

#invPage .asteric { color: var(--red); }

#invPage .form-group > div[class^="col-"],
#invPage .form-group > div[class*=" col-"] {
    float: none;
    width: 100%;
    padding: 0;
}

/* .form-control reads as .sdx-in */
#invPage .form-control {
    height: 40px;
    border: 1.4px solid var(--line);
    border-radius: var(--rs);
    padding: 0 12px;
    font-size: 13.5px;
    background: #fff;
    color: var(--ink) !important;
    width: 100%;
    box-shadow: none;
    transition: border-color .15s, box-shadow .15s;
}

#invPage .form-control:focus {
    outline: none;
    border-color: var(--g);
    box-shadow: 0 0 0 3px var(--gsoft);
}

#invPage textarea.form-control {
    height: auto;
    min-height: 84px;
    padding: 10px 12px;
    resize: vertical;
}

#invPage select.form-control {
    -webkit-appearance: none;
    -moz-appearance: none;
    appearance: none;
    padding-right: 34px;
    background-image: url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath fill='%237b8a82' d='M1.4 0L6 4.6 10.6 0 12 1.4 6 7.4 0 1.4z'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 12px center;
    cursor: pointer;
}

/* Select2 given the same shape, v3 and v4 markup alike. */
#invPage .select2-container { width: 100% !important; }

#invPage .select2-container .select2-choice,
#invPage .select2-container--default .select2-selection--single {
    height: 40px !important;
    line-height: 38px;
    border: 1.4px solid var(--line) !important;
    border-radius: var(--rs) !important;
    background: #fff !important;
    padding-left: 12px;
    color: var(--ink);
}

#invPage .select2-container .select2-choice > .select2-chosen,
#invPage .select2-container--default .select2-selection--single .select2-selection__rendered {
    line-height: 38px;
    color: var(--ink);
    padding-left: 0;
    font-size: 13.5px;
}

#invPage .select2-container .select2-choice .select2-arrow,
#invPage .select2-container--default .select2-selection--single .select2-selection__arrow {
    height: 38px;
    border: 0;
    background: none;
}

/* The soft "already used" notice — the module's own .sdx-note, amber,
   because it is a warning and never stops the entry saving. */
#invPage .batch-no-warning {
    background: var(--amberS);
    border: 1px solid #f0e0bd;
    color: var(--amber);
    border-radius: var(--rs);
    padding: 9px 13px;
    font-size: 12.5px;
    line-height: 1.5;
    margin: 2px 0 0;
}

#invPage .batch-no-warning .fa { margin-right: 6px; }

#invPage .form-control.batch-no-used {
    border-color: #e4c98a;
    background-color: #fffdf7;
}

/* "Allowed For" — the two usage checkboxes sit on one line and read as
   controls, not as a label stack. */
/* ── Attachments ──
   Two drop targets side by side. A bare <input type=file> says "No file
   chosen" and nothing about what it wants; these say what they take, and
   once a file is picked they say which one, so the desk can tell at a
   glance whether the paperwork went on. */
/* No spinners on the number boxes. They are a stray-click away from
   changing a qty by one, and the scroll wheel does the same thing to
   whichever box happens to have focus — see the wheel handler in the
   script below. Typing is the only way these change. */
#invPage input[type=number]{-moz-appearance:textfield;appearance:textfield}
#invPage input[type=number]::-webkit-outer-spin-button,
#invPage input[type=number]::-webkit-inner-spin-button{-webkit-appearance:none;margin:0}

/* ── Packing details ──
   A sum laid out as a sum: type, packs, × fill, = total. The total is read
   only and turns red the moment it stops matching the qty above, because
   that mismatch is the one thing the server will refuse the entry for. */
/* The section heading. Bigger and set on a rule of its own, because this
   is a block with its own question to answer rather than one more field
   label in the column. */
#invPage .pk-head{display:flex;align-items:center;justify-content:space-between;
   flex-wrap:wrap;gap:10px 18px;margin-bottom:14px;padding:9px 0 10px;
   border-bottom:2px solid var(--line)}
#invPage .pk-head .pk-title{float:none;width:auto;margin:0;padding:0;
   font-size:15px;font-weight:700;color:var(--ink);letter-spacing:.2px;
   text-transform:none}
#invPage .pk-head .pk-title .asteric{font-size:15px}
#invPage .pk-head .pk-consume{margin:0}
#invPage .pk-body{padding:0}

/* The packing is still recorded with the box cleared — what the material
   arrived in is worth knowing either way. Only what stores owes changes,
   so the fields stay and a line underneath says what will not happen. */
#invPage .pk-off-note{display:none;align-items:flex-start;gap:8px;
   margin-top:9px;font-size:12.5px;line-height:1.55;color:#7a5c12;
   background:var(--amberS);border:1px solid #ead9b0;border-radius:var(--rs);
   padding:10px 12px}
#invPage .pk-off-note i{color:var(--amber);margin-top:2px}
#invPage .pk-off .pk-off-note{display:flex}

#invPage .inv-pack{display:grid;grid-template-columns:minmax(200px,2fr) 1fr auto 1fr auto 1fr;
   gap:10px;align-items:end}
@media(max-width:900px){
   #invPage .inv-pack{grid-template-columns:1fr 1fr}
   #invPage .inv-pack .pk-x{display:none}
   #invPage .inv-pack .pk-type{grid-column:1/-1}
}
#invPage .inv-pack .pk-f{display:flex;flex-direction:column;gap:5px;min-width:0}
#invPage .inv-pack .pk-f>label{font-size:11px;font-weight:600;color:var(--ink2);
   text-transform:uppercase;letter-spacing:.3px;margin:0}
#invPage .inv-pack .pk-x{font-size:16px;font-weight:700;color:var(--muted);padding-bottom:9px}
#invPage .inv-pack .pk-sum{height:40px;display:flex;align-items:center;gap:5px;padding:0 12px;
   border:1.4px solid var(--line);border-radius:var(--rs);background:#f6f8f7;
   font-size:13.5px;color:var(--muted)}
#invPage .inv-pack .pk-sum b{font-family:var(--mono);font-size:15px;font-weight:700;color:var(--ink)}
#invPage .inv-pack.ok .pk-sum{border-color:#cfe6d8;background:var(--gsoft)}
#invPage .inv-pack.ok .pk-sum b{color:var(--gd)}
#invPage .inv-pack.bad .pk-sum{border-color:#f3c9c6;background:var(--redS)}
#invPage .inv-pack.bad .pk-sum b{color:var(--red)}
/* Waiting for the qty: visibly out of play, not merely unresponsive. */
#invPage .inv-pack.locked{opacity:.55}
#invPage .inv-pack.locked .pk-sum{background:#f1f4f2}
#invPage .inv-pack-msg{font-size:11.5px;color:var(--muted);margin-top:8px}
#invPage .inv-pack-msg i{margin-right:4px}
#invPage .inv-pack-msg.ok{color:var(--gd);font-weight:600}
#invPage .inv-pack-msg.bad{color:var(--red);font-weight:600}

#invPage .inv-docs{display:grid;grid-template-columns:1fr 1fr;gap:12px}
@media(max-width:800px){#invPage .inv-docs{grid-template-columns:1fr}}
#invPage .inv-doc{display:flex;align-items:flex-start;gap:11px;margin:0;cursor:pointer;
   border:1.4px dashed var(--line);border-radius:var(--rs);background:#fbfcfb;padding:12px 14px;
   font-weight:400;transition:border-color .15s,background-color .15s}
#invPage .inv-doc:hover{border-color:#bcd3c4;background:#f6faf7}
#invPage .inv-doc input[type=file]{position:absolute;opacity:0;width:0;height:0}
#invPage .inv-doc .ic{width:32px;height:32px;border-radius:8px;background:#eef2f0;color:var(--muted);
   display:grid;place-items:center;font-size:13px;flex:none;transition:background-color .15s,color .15s}
#invPage .inv-doc .tx{min-width:0;flex:1 1 auto}
#invPage .inv-doc .tx b{display:block;font-size:13px;font-weight:700;color:var(--ink);line-height:1.35}
#invPage .inv-doc .tx b em{font-style:normal;font-size:10px;font-weight:600;color:var(--muted);
   text-transform:uppercase;letter-spacing:.3px;margin-left:5px}
#invPage .inv-doc .tx small{display:block;font-size:11px;color:var(--muted);margin-top:2px;
   overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
#invPage .inv-doc .rm{display:none;flex:none;width:24px;height:24px;border-radius:6px;
   background:var(--redS);color:var(--red);align-items:center;justify-content:center;font-size:10px}
#invPage .inv-doc .rm:hover{background:var(--red);color:#fff}

/* Picked: solid border, the file's own name, and a way to take it off. */
#invPage .inv-doc.on{border-style:solid;border-color:#cfe6d8;background:var(--gsoft2)}
#invPage .inv-doc.on .ic{background:var(--gsoft);color:var(--gd)}
#invPage .inv-doc.on .tx small.d{display:none}
#invPage .inv-doc.on .tx small.f{color:var(--gd);font-weight:600}
#invPage .inv-doc.on .rm{display:inline-flex}

#invPage .inv-checks {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    min-height: 40px;
}

#invPage .inv-check {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    padding: 0 13px;
    height: 40px;
    border: 1.4px solid var(--line);
    border-radius: var(--rs);
    background: #fff;
    font-size: 13px;
    font-weight: 500;
    color: var(--ink2);
    text-transform: none;
    letter-spacing: 0;
    cursor: pointer;
    transition: border-color .15s, background-color .15s, color .15s;
}

#invPage .inv-check input[type="checkbox"] {
    margin: 0;
    width: 15px;
    height: 15px;
    accent-color: var(--g);
    cursor: pointer;
}

/* Ticked reads as on, so the desk can see at a glance what the batch is
   allowed for without reading each box. */
#invPage .inv-check.on {
    background: var(--gsoft2);
    border-color: #cfe6d8;
    color: var(--gd);
}

#invPage .inv-hint {
    font-size: 11px;
    color: var(--muted);
    margin-top: 6px;
}

/* The AJAX error holders, read as .sdx-err does. */
#invPage h4[id^="Inventory-"],
#invPage h4[id^="Product-"] {
    text-align: left !important;
    font-size: 12px;
    font-weight: 500;
    color: var(--red) !important;
    margin: 2px 0 0;
    padding: 0;
    line-height: 1.5;
}

@media (max-width: 1100px) {
    #invPage .form-body { grid-template-columns: repeat(2, 1fr); }
}

@media (max-width: 767px) {
    #invPage .form-body { grid-template-columns: 1fr; }
}
</style>
<script type="text/javascript">
    /* The type is pre-selected, so load its section by itself, exactly as a
       manual change would. This waits for window load, not document ready:
       the layout installs the CSRF token on $.ajaxSetup in its own ready
       handler, and firing before that would get the request rejected (419). */
    $(window).on('load', function(){
        var $type = $('[name=type]');
        if($type.val() && $.trim($('#AppendIncomingTypeDetails').html()) === ''){
            $type.trigger('change');
        }
    });

    /* HIDDEN FOR NOW - DO NOT DELETE.
       This printed the product's type ("Greenwave Textile Products" / trader
       product) under the Product dropdown and loaded that product's packing
       labels. The client asked for the text to go, and the label dropdown it
       fed lives inside the packing block that is switched off in
       append-material-details.blade.php, so the request had nothing left to
       fill either.

       TO BRING IT BACK: uncomment this handler and the <span
       id="AppendProductType"> in append-material-details.blade.php.

    $(document).on('change','[name=product_id]',function(){
        var productId = $(this).val();
        var type = $(this).find(':selected').attr('data-product_type');
        if(type===""){
            $('#AppendProductType').html('');
        }else{
            $('#AppendProductType').html(type);
            $.ajax({
                data : {product_id: productId},
                type : 'GET',
                url : '/admin/inventory/get-product-labels',
                success:function(resp){
                    $('[name=label_id]').html(resp);
                },
                error:function(){

                }
            })
        }
    })
    */

    /* "Allowed For" — a ticked box reads as on. */
    /* ── What this screen is doing right now ──
       The heading, the chip and the note under Submit all used to say
       "finished product", because that was the only type on offer. With the
       others back they have to follow the picker: only RFD and sale return
       land in the product stock ledger, so saying so for a packing label
       would simply be untrue. */
    var INV_TYPES = @json(getMaterialTypes());

    var INV_COPY = {
        RFDM: ['Record finished product arriving into the plant.',
               "Saving credits this qty to the product's incoming stock and writes a ledger entry against the batch."],
        SRM:  ['Record finished product coming back from a dealer or customer.',
               "Saving credits this qty to the product's incoming stock against the batch you enter here."],
        RM:   ['Record raw material arriving into the plant.',
               'Saving records the raw material against the batch you enter here.'],
        PM:   ['Record packing material arriving into the plant.',
               'Saving adds this qty to the packing material in stores.'],
        PL:   ['Record packing labels arriving into the plant.',
               'Saving adds this qty to the labels in stores.']
    };

    function invSayType(){
        var t = $('[name=type]').val();
        var c = INV_COPY[t] || ['Record material arriving into the plant.', 'Saving records this material.'];

        $('#invTypeChip').text(INV_TYPES[t] || '');
        $('#invLead').text(c[0]);
        $('#invSaveNote').text(c[1]);
    }

    $(document).on('change', '[name=type]', invSayType);
    $(function(){ invSayType(); });

    /* ── Attachments ──
       The browser's own "No file chosen" is replaced by the file's name and
       size, so the desk can see what went on without opening anything. */
    /* ── Packing details ──
       The sum is checked as it is typed, because "packs × fill must equal
       the qty" is the one rule that stops the entry, and finding that out
       only on Submit is a wasted trip. The server checks it again: this is
       a convenience, not the guard. */
    /* Clearing the select below fires change.select2, which this function
       is itself bound to. Without the latch it calls itself until the
       stack runs out. */
    var invPackingBusy = false;

    function invPacking(){
        var $pack = $('#invPage .inv-pack');

        if (!$pack.length || invPackingBusy) { return; }

        /* What the material arrived in is recorded either way — the box
           decides whether those packs come out of our stores, not whether
           they are worth writing down. So nothing here is hidden or
           cleared; only the line about stores changes. */
        var $row     = $pack.closest('.inv-pack-row');
        var consumes = $('#inv-packing-consumption').is(':checked');

        $row.toggleClass('pk-off', !consumes);

        var qty   = parseFloat($('[name=stock]').val());
        var packs = parseInt($('#inv-packs').val(), 10);
        var fill  = parseFloat($('#inv-fill').val());
        var $opt  = $('#inv-packing-type option:selected');
        var have  = parseInt($opt.data('stock'), 10);

        /* Nothing here means anything until the qty is known — the packing
           has to account for it, and the boxes fill each other in from it.
           So the section waits, visibly, rather than letting numbers be
           typed that are about to be judged against nothing. */
        var ready = !isNaN(qty) && qty > 0;

        $pack.toggleClass('locked', !ready);
        $pack.find('select, input').prop('disabled', !ready);

        if (!ready) {
            $pack.removeClass('ok bad');
            $('#inv-pack-total').text(0);
            $('#inv-packs-consumed').val('');
            $('#inv-pack-msg').removeClass('ok bad')
                .html('<i class="fa fa-lock"></i> Enter the batch qty above first — the packing has to add up to it.');
            return;
        }

        // The packs that leave stores are the packs this batch came in.
        $('#inv-packs-consumed').val(isNaN(packs) ? '' : packs);

        var total = (!isNaN(packs) && !isNaN(fill)) ? Math.round(packs * fill * 1000) / 1000 : 0;

        $('#inv-pack-total').text(total);
        $pack.removeClass('ok bad');
        $('#inv-pack-msg').removeClass('ok bad');

        if (!total || isNaN(qty) || !qty) {
            $('#inv-pack-msg').text('Packs × fill per pack has to come to the qty entered above.');
            return;
        }

        if (Math.abs(total - qty) > 0.0001) {
            $pack.addClass('bad');
            $('#inv-pack-msg').addClass('bad')
                .text(total + ' Kg does not match the ' + qty + ' Kg entered above.');
            return;
        }

        $pack.addClass('ok');

        /* It adds up. What stores will be left with is only worth saying
           when stores is actually giving the packs out — otherwise the
           figure belongs to someone else's account. */
        if (!consumes) {
            $('#inv-pack-msg').addClass('ok').text('Adds up.');
            return;
        }

        if (!isNaN(have) && !isNaN(packs)) {
            $('#inv-pack-msg').addClass(packs > have ? 'bad' : 'ok')
                .text(packs > have
                    ? 'Only ' + have + ' of this packing in stores — ' + packs + ' needed.'
                    : 'Adds up. ' + packs + ' packs come out of stores, leaving ' + (have - packs) + '.');
        } else {
            $('#inv-pack-msg').addClass('ok').text('Adds up.');
        }
    }

    /* Two of the three numbers decide the third, so typing one fills the
       other in. Only ever into a box the desk has not typed in itself: a
       value somebody entered is never overwritten, and clearing a filled-in
       box hands it back to them. */
    function invFillOther($typed){
        var qty = parseFloat($('[name=stock]').val());

        if (isNaN(qty) || qty <= 0) { return; }

        var isPacks = $typed.is('#inv-packs');
        var $other  = isPacks ? $('#inv-fill') : $('#inv-packs');
        var typed   = parseFloat($typed.val());

        // The box being typed into is theirs now.
        $typed.data('auto', false);

        if (isNaN(typed) || typed <= 0) { return; }

        // Leave alone anything they put there themselves.
        if ($.trim($other.val()) !== '' && $other.data('auto') !== true) { return; }

        var value = isPacks
            ? Math.round((qty / typed) * 1000) / 1000   // fill per pack
            : Math.round(qty / typed);                  // whole packs

        if (!isFinite(value) || value <= 0) { return; }

        $other.val(value).data('auto', true);
    }

    /* The wheel over a focused number box changes its value — a scroll down
       the page silently turns 1000 into 999. Blurring on wheel stops it
       without stopping the page from scrolling. */
    $(document).on('wheel', '#invPage input[type=number]', function(){
        if ($(this).is(':focus')) { $(this).blur(); }
    });

    $(document).on('change', '#inv-packing-consumption', invPacking);
    $(document).on('change', '#inv-packing-type', invPacking);
    $(document).on('input', '#inv-packs, #inv-fill', function(){
        invFillOther($(this));
        invPacking();
    });
    $(document).on('input', '[name=stock]', invPacking);
    /* The partial arrives by ajax, so anything select2 has to be told about
       is told here rather than on document ready. Destroyed first, because
       switching type re-renders the partial and a second init on the same
       element leaves two boxes behind. */
    $(document).on('inv:rendered', function(){
        $('#invPage .select2').each(function(){
            var $sel = $(this);

            if ($sel.hasClass('select2-hidden-accessible')) {
                $sel.select2('destroy');
            }

            $sel.select2({ width: '100%' });
        });
    });

    // select2 fires its own event, not the native one the sum listens for.
    $(document).on('select2:select change.select2', '#inv-packing-type', invPacking);

    $(document).on('inv:rendered', invPacking);

    function invFileSize(bytes){
        if (bytes < 1024) { return bytes + ' B'; }
        if (bytes < 1024 * 1024) { return Math.round(bytes / 1024) + ' KB'; }

        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    }

    $(document).on('change', '#invPage .inv-doc-input', function(){
        var $doc  = $(this).closest('.inv-doc');
        var file  = this.files && this.files[0];
        var $size = $doc.find('small.f');

        if (!file) {
            $doc.removeClass('on');
            $size.text('PDF, JPG or PNG · up to 10 MB');
            return;
        }

        // Refused here as well as on the server: a 40 MB scan that only
        // fails after the upload is a wasted minute.
        if (file.size > 10 * 1024 * 1024) {
            this.value = '';
            $doc.removeClass('on');
            $size.html('<span style="color:#d14343">That file is ' + invFileSize(file.size)
                + ' — the limit is 10 MB.</span>');
            return;
        }

        $doc.addClass('on');
        $size.text(file.name + ' · ' + invFileSize(file.size));
    });

    $(document).on('click', '#invPage .inv-doc .rm', function(e){
        e.preventDefault();
        e.stopPropagation();

        var $doc = $(this).closest('.inv-doc');

        $doc.find('input[type=file]').val('').end()
            .removeClass('on')
            .find('small.f').text('PDF, JPG or PNG · up to 10 MB');
    });

    $(document).on('change', '.inv-check input[type="checkbox"]', function(){
        $(this).closest('.inv-check').toggleClass('on', this.checked);
    });

    $(document).on('inv:rendered', function(){
        $('.inv-check').each(function(){
            $(this).toggleClass('on', $(this).find('input[type="checkbox"]').is(':checked'));
        });
    });

    /* Batch No. already on the books?
       A warning only - the entry saves either way, which is why nothing here
       touches the submit button or the error holders. */
    var batchCheckTimer = null;
    var batchCheckXhr   = null;

    $(document).on('input','[name=supplier_batch_no]',function(){
        var $input  = $(this);
        var $notice = $('#BatchNoWarning');
        var value   = $.trim($input.val());

        clearTimeout(batchCheckTimer);
        if(batchCheckXhr){ batchCheckXhr.abort(); }

        $input.removeClass('batch-no-used');

        if(value === ''){
            $notice.stop(true, true).hide().html('');
            return;
        }

        // Wait for a pause in typing so a long batch number is one request,
        // not one per keystroke.
        batchCheckTimer = setTimeout(function(){
            batchCheckXhr = $.ajax({
                url  : '/admin/inventory/check-batch-no',
                type : 'GET',
                data : { supplier_batch_no: value, type: $('[name=type]').val() },
                success: function(resp){
                    // The field may have moved on while the request was out.
                    if($.trim($input.val()) !== value){ return; }

                    if(resp && resp.used){
                        $input.addClass('batch-no-used');
                        $notice.html('<i class="fa fa-exclamation-triangle"></i> ' + resp.message).stop(true, true).fadeIn(150);
                    }else{
                        $input.removeClass('batch-no-used');
                        $notice.stop(true, true).hide().html('');
                    }
                },
                error: function(){
                    // A failed check must never get in the way of saving.
                    $notice.hide().html('');
                }
            });
        }, 350);
    })

    $(document).on('change','[name=type]',function(){
        var type = $(this).val();
        if(type==""){
            $('#AppendIncomingTypeDetails').html('');
        }else{
            $('.loadingDiv').show();
            $.ajax({
                url : '/admin/append-material-details',
                data : {type :type},
                type : 'POST',
                success:function(resp){
                    $('#AppendIncomingTypeDetails').html(resp.view);
                    refreshSelect2();
                    $(document).trigger('inv:rendered');
                    $('.loadingDiv').hide();
                },
                error:function(){
                }
            })
        }
    })

    $("#InventoryForm").submit(function(e){
        $('.loadingDiv').show();
        e.preventDefault();
        var formdata = new FormData(this);
        $.ajax({
            url: '/admin/add-incoming-material',
            type:'POST',
            data: formdata,
            processData: false,
            contentType: false,
            success: function(data) {
                $('.loadingDiv').hide();
                if(!data.status){
                    $.each(data.errors, function (i, error) {
                        $('#Inventory-'+i).addClass('error-triggered');
                        $('#Inventory-'+i).attr('style', '');
                        $('#Inventory-'+i).html(error);
                        setTimeout(function () {
                            $('#Inventory-'+i).css({
                                'display': 'none'
                            });
                        $('#Inventory-'+i).removeClass('error-triggered');
                        }, 5000);
                    });
                    $('html,body').animate({
                        scrollTop: $('.error-triggered').first().stop().offset().top - 200
                    }, 1000);
                }else{
                    window.location.href= data.url;
                }
            }
        });
    });
    $(document).on("change",'.finalPackingType',function(){ 
        var packingType = $(this).find(':selected').text();  
        var tareWeight =  $(this).find(':selected').data('tare_weight');
        var stock =  $(this).find(':selected').data('stock');
        if(tareWeight >= 0){
            $(this).closest('tr').children('td:eq(0)').find('p').html('<small>(Tare Weight: '+tareWeight+'kg) <br>'+'(Available Stock: '+stock+')</small>');
            $(this).closest('tr').children('td:eq(2)').children().val('');
            $(this).closest('tr').children('td:eq(3)').find('p').html('');
            $(this).closest('tr').children('td:eq(2)').find('p').html('');
        }else{
            $(this).closest('tr').children('td:eq(0)').find('p').html('');

        }
        $(this).closest('tr').children('td:eq(4)').find('p').html(packingType);
        //alert(tareWeight);
    });

    $(document).on("keyup",'.finalNetFillSize',function(){  
        var netfillsize = $(this).val();
        var noofpacks = $(this).closest('tr').children('td:eq(1)').children().val();
        var packingtype = $(this).closest('tr').children('td:eq(0)').children().val();
        var tareWeight = $(this).closest('tr').children('td:eq(0)').children().find(':selected').data('tare_weight');
        if(packingtype ==""){
            $(this).val('');
            alert('Please select packing type');
            return false;
        }else if(noofpacks <=0){
            $(this).val('');
            alert('Please enter No of packs');
            return false;
        }
        var materialFilled = noofpacks * netfillsize;
        var totalnetfillsize =  (parseFloat(tareWeight)+parseFloat(netfillsize)).toFixed(2);

        $(this).closest('tr').children('td:eq(2)').find('p').html('('+totalnetfillsize+'kg)');

        $(this).closest('tr').children('td:eq(3)').find('p').html(materialFilled+' kg');
        
    });
    
    $(document).on("keyup",'.finalNoOfPacks',function(){  
        $(this).closest('tr').children('td:eq(2)').children().val('');
        $(this).closest('tr').children('td:eq(3)').find('p').html('');
    });
</script>
<script type="text/javascript">
    window.history.pushState("", "", "/admin/add-incoming-material");
</script>
@endsection