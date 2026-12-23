{{--
   The raw material history popup — every movement against one batch,
   oldest first, with a running balance.

   Shared rather than copied, like its finished-product and packing
   counterparts: Stock Adjustment owns this ledger, but Incoming Entries
   lists the consignments that feed it and the desk reads the history from
   there too. One copy means the two cannot drift apart.

   The balance shown is the batch's own, not the material's — the material
   may hold plenty across other drums, and a popup opened on one batch
   that printed the whole-stores figure would read as though this drum
   held it.

   $canUndo — whether a write-off may be taken back from here. Stock
   Adjustment passes true; the entries screen does not, because undoing a
   write-off is that screen's business and a page you came to in order to
   look at a consignment should not also reverse stock.
--}}
@php $canUndo = isset($canUndo) ? $canUndo : false; @endphp

<div class="modal fade adj-ledger" id="RmHistoryModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
                <h5 class="modal-title">Raw Material History &mdash; <span id="RmHistName"></span></h5>
                <a href="javascript:;" class="lg-pdf off" id="RmHistPdf" target="_blank">
                    <i class="fa fa-file-pdf-o"></i> Download PDF
                </a>
            </div>
            <div class="modal-body" id="RmHistBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
/* Whether a write-off may be taken back from here. */
var RM_CAN_UNDO = {{ $canUndo ? 'true' : 'false' }};

function rmEsc(v){
    return $('<div>').text(v === null || v === undefined ? '' : v).html();
}

/* As on the other two popups: the unit travels with the figure. */
function rmUnit(text){
    return text + '<span class="sa-u">Kg</span>';
}

/* Three places, trailing zeros dropped, so 500.000 reads as 500 — the
   same shape RawMaterialStockLedger::formatQty() prints server-side. */
function rmQty(v){
    var n = parseFloat(v || 0);

    return (Math.round(n * 1000) / 1000).toString();
}

function rmDate(v){
    var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(v || '');

    if (!m) { return rmEsc(v); }

    var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

    return parseInt(m[3], 10) + ' ' + months[parseInt(m[2], 10) - 1] + ' ' + m[1];
}

/* Called straight from a row, and bound on the class too, so any screen
   can drop a `.RmHistory` button on a row and get this popup. */
function rmHistory(id){
    $('#RmHistName').text('');
    $('#RmHistBody').html('<div style="padding:40px;text-align:center;color:#7b8a82;font-size:13px">Loading…</div>');
    // Dead until there is something to print.
    $('#RmHistPdf').addClass('off').attr('href', 'javascript:;');
    $('#RmHistoryModal').modal('show');

    $.get('/admin/stock-adjustment/raw-material-history', { batch_id: id }, function(res){
        $('#RmHistName').text(res.name);

        var html = '<div class="sa-top">'
                 +   '<span class="p">' + rmEsc(res.name) + '</span>'
                 +   '<span class="s">Batch ' + rmEsc(res.batch_no) + '</span>'
                 + '</div>';

        if (!res.rows.length) {
            $('#RmHistBody').html(html + '<div class="sa-none">Nothing recorded yet.</div>');
            return;
        }

        $('#RmHistPdf')
            .removeClass('off')
            .attr('href', '/admin/stock-adjustment/raw-material-history-pdf?batch_id=' + encodeURIComponent(id));

        var totalIn = 0, totalOut = 0;

        html += '<div class="sa-wrap"><table class="sa-led">'
             +    '<thead><tr>'
             +      '<th width="16%">Date</th><th>Particulars</th>'
             +      '<th class="n" width="14%">In</th><th class="n" width="14%">Out</th>'
             +      '<th class="n" width="16%">Balance</th>'
             +    '</tr></thead><tbody>';

        $.each(res.rows, function(_, r){
            totalIn  += r['in'];
            totalOut += r.out;

            var notes = [];
            if (r.note) { notes.push(rmEsc(r.note)); }
            if (r.who)  { notes.push('by ' + rmEsc(r.who)); }

            var tail = '';

            if (r.undo_id && RM_CAN_UNDO) {
                tail = '<a href="javascript:;" class="sa-undo" data-ledger="' + r.undo_id + '"'
                     + ' data-qty="' + rmQty(r.out) + '"><i class="fa fa-undo"></i> Undo this write-off</a>';
            } else if (r.undone) {
                tail = '<span class="sa-was">Undone</span>';
            }

            html += '<tr' + (r.undone ? ' class="gone"' : '') + '>'
                 +    '<td class="dt">' + rmDate(r.on) + '</td>'
                 +    '<td><div class="pt">' + rmEsc(r.what) + '</div>'
                 +        (notes.length ? '<div class="pn">' + notes.join(' &middot; ') + '</div>' : '')
                 +        tail
                 +    '</td>'
                 +    '<td class="n pos">' + (r['in'] > 0 ? rmUnit(rmQty(r['in'])) : '<span class="nil">&mdash;</span>') + '</td>'
                 +    '<td class="n neg">' + (r.out > 0 ? rmUnit(rmQty(r.out)) : '<span class="nil">&mdash;</span>') + '</td>'
                 +    '<td class="n bal">' + rmUnit(rmQty(r.balance)) + '</td>'
                 +  '</tr>';
        });

        html += '<tr class="tot">'
             +    '<td></td><td>Total</td>'
             +    '<td class="n">' + rmUnit(rmQty(totalIn)) + '</td>'
             +    '<td class="n">' + rmUnit(rmQty(totalOut)) + '</td>'
             +    '<td class="n"></td>'
             +  '</tr>'
             +  '<tr class="sa-close">'
             +    '<td></td><td colspan="3">Closing balance &mdash; left in this batch</td>'
             +    '<td class="n">' + rmUnit(rmQty(res.remaining)) + '</td>'
             +  '</tr>'
             +  '</tbody></table>';

        /* Rounded before comparing: these are decimals, and 0.1 + 0.2 is
           not 0.3 in a browser any more than it is anywhere else. */
        var ledger = Math.round((totalIn - totalOut) * 1000) / 1000;
        var held   = Math.round(parseFloat(res.remaining || 0) * 1000) / 1000;
        var agrees = Math.abs(ledger - held) < 0.001;

        html += '<div class="sa-foot">'
             +    '<span>In less Out, against what this batch holds today.</span>'
             +    '<span class="sa-tally' + (agrees ? '' : ' off') + '">'
             +      (agrees ? '✓ Tallies' : '⚠ Off by ' + rmQty(ledger - held) + ' Kg')
             +    '</span>'
             +  '</div></div>';

        $('#RmHistBody').html(html);
    }).fail(function(){
        $('#RmHistBody').html('<div style="padding:40px;text-align:center;color:#d14343;font-size:13px">'
            + 'That history could not be loaded.</div>');
    });
}

$(document).on('click', '.RmHistory', function(){
    rmHistory($(this).data('id'));
});

/* ══════════════ Undo a write-off ══════════════
   Asked first, inside the row, as on the other two tabs. */
var RM_UNDOING = false;

$(document).on('click', '#RmHistBody .sa-undo', function(){
    if (RM_UNDOING) { return; }

    var $b = $(this);

    $('#RmHistBody .sa-ask').remove();
    $('#RmHistBody .sa-undo').show();
    $b.hide();

    $b.after(
        '<div class="sa-ask" data-ledger="' + $b.data('ledger') + '">'
      +   '<div class="q">Undo this write-off?</div>'
      +   '<div class="d">' + $b.data('qty') + ' Kg goes back into this batch and into stores. '
      +     'The write-off stays on the record with the line that took it back.</div>'
      +   '<div class="b">'
      +     '<a class="yes"><i class="fa fa-undo"></i> Yes, undo it</a>'
      +     '<a class="no">Cancel</a>'
      +   '</div>'
      + '</div>'
    );

    var $box  = $b.next('.sa-ask');
    var $pane = $('#RmHistBody').closest('.modal-body');

    if ($box.length && $pane.length) {
        var below = $box[0].getBoundingClientRect().bottom - $pane[0].getBoundingClientRect().bottom;

        if (below > -8) {
            $pane.animate({ scrollTop: $pane.scrollTop() + below + 16 }, 180);
        }
    }
});

$(document).on('click', '#RmHistBody .sa-ask .no', function(){
    $(this).closest('.sa-ask').prev('.sa-undo').show().end().remove();
});

$(document).on('click', '#RmHistBody .sa-ask .yes', function(){
    if (RM_UNDOING) { return; }

    var $ask = $(this).closest('.sa-ask');

    RM_UNDOING = true;
    $ask.addClass('busy').find('.q').html('<i class="fa fa-spinner fa-spin"></i> Undoing…');
    $('.loadingDiv').show();

    $.ajax({
        url: '/admin/stock-adjustment/raw-material-undo',
        type: 'POST',
        data: { ledger_id: $ask.data('ledger') },
        success: function(res){ window.location.href = res.url; },
        error: function(xhr){
            RM_UNDOING = false;
            $('.loadingDiv').hide();

            var $btn = $ask.prev('.sa-undo');
            $ask.remove();
            $btn.show().closest('td').find('.sa-uerr').remove();
            $btn.after('<div class="sa-uerr">'
                + ((xhr.responseJSON && xhr.responseJSON.message) || 'That could not be undone.')
                + '</div>');
        }
    });
});
</script>
