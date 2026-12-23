{{--
   The packing history popup — every movement against one packing type,
   oldest first, with a running balance.

   Shared rather than copied: Stock Adjustment owns this ledger, but
   Incoming Entries lists the consignments that feed it and the desk asked
   to read the history from there too. One copy means the two cannot drift
   apart.

   $canUndo — whether a write-off may be taken back from here. Stock
   Adjustment passes true; the entries screens do not, because undoing a
   write-off is that screen's business and a page you came to in order to
   look at a consignment should not also reverse stock.

   The click handlers bind on the class rather than on a page id, so any
   screen can drop a `.SpHistory` button on a row and get this popup.
--}}
@php $canUndo = isset($canUndo) ? $canUndo : false; @endphp

<div class="modal fade adj-ledger" id="SpHistoryModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
                <h5 class="modal-title">Packing History — <span id="SpHistName"></span></h5>
                <a href="javascript:;" class="lg-pdf off" id="SpHistPdf" target="_blank">
                    <i class="fa fa-file-pdf-o"></i> Download PDF
                </a>
            </div>
            <div class="modal-body" id="SpHistBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
/* Whether a write-off may be taken back from here. */
var SP_CAN_UNDO = {{ $canUndo ? 'true' : 'false' }};

/* ══════════════ History ══════════════
   The same ledger the batch tab draws, for a packing type: every movement
   oldest first, with a running balance that ends on what stores hold. */
function spEsc(v){
    return $('<div>').text(v === null || v === undefined ? '' : v).html();
}

    /* As on the finished-product popup: the unit travels with the figure. */
    function spUnit(text) {
        return text + '<span class="sa-u">packs</span>';
    }

    function spDate(v){
    var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(v || '');

    if (!m) { return spEsc(v); }

    var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

    return parseInt(m[3], 10) + ' ' + months[parseInt(m[2], 10) - 1] + ' ' + m[1];
}

$(document).on('click', '.SpHistory', function(){
    var id = $(this).data('id');

    $('#SpHistName').text('');
    $('#SpHistBody').html('<div style="padding:40px;text-align:center;color:#7b8a82;font-size:13px">Loading…</div>');
    // Dead until there is something to print.
    $('#SpHistPdf').addClass('off').attr('href', 'javascript:;');
    $('#SpHistoryModal').modal('show');

    $.get('/admin/stock-adjustment/packing-history', { packing_type_id: id }, function(res){
        $('#SpHistName').text(res.name);

        var html = '<div class="sa-top">'
                 +   '<span class="p">' + spEsc(res.name) + '</span>'
                 +   '<span class="s">Packing material &middot; no batches</span>'
                 + '</div>';

        if (!res.rows.length) {
            $('#SpHistBody').html(html + '<div class="sa-none">Nothing recorded yet.</div>');
            return;
        }

        $('#SpHistPdf')
            .removeClass('off')
            .attr('href', '/admin/stock-adjustment/packing-history-pdf?packing_type_id=' + encodeURIComponent(id));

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
            if (r.note) { notes.push(spEsc(r.note)); }
            if (r.who)  { notes.push('by ' + spEsc(r.who)); }

            var tail = '';

            if (r.undo_id && SP_CAN_UNDO) {
                tail = '<a href="javascript:;" class="sa-undo" data-ledger="' + r.undo_id + '"'
                     + ' data-qty="' + r.out + '"><i class="fa fa-undo"></i> Undo this write-off</a>';
            } else if (r.undone) {
                tail = '<span class="sa-was">Undone</span>';
            }

            html += '<tr' + (r.undone ? ' class="gone"' : '') + '>'
                 +    '<td class="dt">' + spDate(r.on) + '</td>'
                 +    '<td><div class="pt">' + spEsc(r.what) + '</div>'
                 +        (notes.length ? '<div class="pn">' + notes.join(' &middot; ') + '</div>' : '')
                 +        tail
                 +    '</td>'
                 +    '<td class="n pos">' + (r['in'] > 0 ? spUnit(r['in']) : '<span class="nil">&mdash;</span>') + '</td>'
                 +    '<td class="n neg">' + (r.out > 0 ? spUnit(r.out) : '<span class="nil">&mdash;</span>') + '</td>'
                 +    '<td class="n bal">' + spUnit(r.balance) + '</td>'
                 +  '</tr>';
        });

        html += '<tr class="tot">'
             +    '<td></td><td>Total</td>'
             +    '<td class="n">' + spUnit(totalIn) + '</td>'
             +    '<td class="n">' + spUnit(totalOut) + '</td>'
             +    '<td class="n"></td>'
             +  '</tr>'
             +  '<tr class="sa-close">'
             +    '<td></td><td colspan="3">Closing balance &mdash; in stores</td>'
             +    '<td class="n">' + spUnit(res.remaining) + '</td>'
             +  '</tr>'
             +  '</tbody></table>';

        var ledger = totalIn - totalOut;
        var agrees = ledger === res.remaining;

        html += '<div class="sa-foot">'
             +    '<span>In less Out, against what stores hold today.</span>'
             +    '<span class="sa-tally' + (agrees ? '' : ' off') + '">'
             +      (agrees ? '✓ Tallies' : '⚠ Off by ' + (ledger - res.remaining))
             +    '</span>'
             +  '</div></div>';

        $('#SpHistBody').html(html);
    }).fail(function(){
        $('#SpHistBody').html('<div style="padding:40px;text-align:center;color:#d14343;font-size:13px">'
            + 'That history could not be loaded.</div>');
    });
});

/* ══════════════ Undo a write-off ══════════════
   Asked first, inside the row, for the same reasons as the batch tab. */
var SP_UNDOING = false;

$(document).on('click', '#SpHistBody .sa-undo', function(){
    if (SP_UNDOING) { return; }

    var $b = $(this);

    $('#SpHistBody .sa-ask').remove();
    $('#SpHistBody .sa-undo').show();
    $b.hide();

    $b.after(
        '<div class="sa-ask" data-ledger="' + $b.data('ledger') + '">'
      +   '<div class="q">Undo this write-off?</div>'
      +   '<div class="d">' + $b.data('qty') + ' packs go back into stores. '
      +     'The write-off stays on the record with the line that took it back.</div>'
      +   '<div class="b">'
      +     '<a class="yes"><i class="fa fa-undo"></i> Yes, undo it</a>'
      +     '<a class="no">Cancel</a>'
      +   '</div>'
      + '</div>'
    );

    var $box  = $b.next('.sa-ask');
    var $pane = $('#SpHistBody').closest('.modal-body');

    if ($box.length && $pane.length) {
        var below = $box[0].getBoundingClientRect().bottom - $pane[0].getBoundingClientRect().bottom;

        if (below > -8) {
            $pane.animate({ scrollTop: $pane.scrollTop() + below + 16 }, 180);
        }
    }
});

$(document).on('click', '#SpHistBody .sa-ask .no', function(){
    $(this).closest('.sa-ask').prev('.sa-undo').show().end().remove();
});

$(document).on('click', '#SpHistBody .sa-ask .yes', function(){
    if (SP_UNDOING) { return; }

    var $ask = $(this).closest('.sa-ask');

    SP_UNDOING = true;
    $ask.addClass('busy').find('.q').html('<i class="fa fa-spinner fa-spin"></i> Undoing…');
    $('.loadingDiv').show();

    $.ajax({
        url: '/admin/stock-adjustment/packing-undo',
        type: 'POST',
        data: { ledger_id: $ask.data('ledger') },
        success: function(res){ window.location.href = res.url; },
        error: function(xhr){
            SP_UNDOING = false;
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
