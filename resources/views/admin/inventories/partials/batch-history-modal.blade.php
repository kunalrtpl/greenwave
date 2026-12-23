{{--
   The batch history popup — everything that has happened to one batch,
   oldest first, with a running balance so the last line is what it holds
   today.

   Shared rather than copied: Stock Adjustment owns this ledger, but
   Incoming Entries shows the same batches and the desk asked to read the
   history from there too. One copy means the two cannot drift apart.

   $canUndo — whether a write-off may be taken back from here. Stock
   Adjustment passes true; the entries screens do not, because undoing a
   write-off is that screen's business and a page you came to in order to
   look at a batch should not also reverse stock on it.

   The click handlers bind on the class rather than on a page id, so any
   screen can drop a `.SaHistory` button on a row and get this popup.
--}}
@php $canUndo = isset($canUndo) ? $canUndo : false; @endphp

<div class="modal fade adj-ledger" id="SaHistoryModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
                <h5 class="modal-title">Batch History — <span id="SaHistBatch"></span></h5>
                <a href="javascript:;" class="lg-pdf off" id="SaHistPdf" target="_blank">
                    <i class="fa fa-file-pdf-o"></i> Download PDF
                </a>
            </div>
            <div class="modal-body" id="SaHistBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>

<script>
/* Whether a write-off may be taken back from here. */
var SA_CAN_UNDO = {{ $canUndo ? 'true' : 'false' }};

/* ══════════════ History ══════════════
   Everything that has happened to one batch, oldest first, with a running
   balance so the last line is what it holds today. */
function saEsc(v){
    return $('<div>').text(v === null || v === undefined ? '' : v).html();
}

/** "2026-11-17" reads as "17 Nov 2026"; anything else is left alone. */
function saDate(v){
    var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(v || '');

    if (!m) { return saEsc(v); }

    var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

    return parseInt(m[3], 10) + ' ' + months[parseInt(m[2], 10) - 1] + ' ' + m[1];
}

$(document).on('click', '.SaHistory', function(){
    var ref = $(this).data('ref');

    $('#SaHistBatch').text('');
    $('#SaHistBody').html('<div style="padding:40px;text-align:center;color:#7b8a82;font-size:13px">Loading…</div>');
    // Dead until there is something to print.
    $('#SaHistPdf').addClass('off').attr('href', 'javascript:;');
    $('#SaHistoryModal').modal('show');

    $.get('/admin/stock-adjustment/history', { batch_ref: ref }, function(res){
        $('#SaHistBatch').text(res.batch_no);

        var html = '<div class="sa-top">'
                 +   '<span class="p">' + saEsc(res.product) + '</span>'
                 +   '<span class="s">Batch ' + saEsc(res.batch_no)
                 +     ' &middot; ' + saEsc(res.source) + '</span>'
                 + '</div>';

        if (!res.rows.length) {
            $('#SaHistBody').html(html + '<div class="sa-none">Nothing recorded yet.</div>');
            return;
        }

        $('#SaHistPdf')
            .removeClass('off')
            .attr('href', '/admin/stock-adjustment/history-pdf?batch_ref=' + encodeURIComponent(ref));

    /* The unit, said on the figure itself. A number read off this popup
       and written down elsewhere should carry what it is measured in,
       not rely on the reader having seen the column head. */
    function saUnit(text) {
        return text + '<span class="sa-u">Kg</span>';
    }

        var totalIn = 0, totalOut = 0;

        html += '<div class="sa-wrap"><table class="sa-led">'
             +    '<thead><tr>'
             +      '<th width="16%">Date</th>'
             +      '<th>Particulars</th>'
             +      '<th class="n" width="15%">In (Kg)</th>'
             +      '<th class="n" width="15%">Out (Kg)</th>'
             +      '<th class="n" width="17%">Balance (Kg)</th>'
             +    '</tr></thead><tbody>';

        $.each(res.rows, function(_, r){
            totalIn  += r['in'];
            totalOut += r.out;

            // Whatever else is worth knowing about this line, under it.
            var notes = [];
            if (r.note) { notes.push(saEsc(r.note)); }
            if (r.who)  { notes.push('by ' + saEsc(r.who)); }

            /* A write-off can be taken back while nothing has taken it
               back yet; once it has, the row is struck through so both the
               mistake and the correction stay readable. */
            var tail = '';

            if (r.undo_id && SA_CAN_UNDO) {
                tail = '<a href="javascript:;" class="sa-undo" data-ledger="' + r.undo_id + '"'
                     + ' data-qty="' + r.out + '"><i class="fa fa-undo"></i> Undo this write-off</a>';
            } else if (r.undone) {
                tail = '<span class="sa-was">Undone</span>';
            }

            html += '<tr' + (r.undone ? ' class="gone"' : '') + '>'
                 +    '<td class="dt">' + saDate(r.on) + '</td>'
                 +    '<td><div class="pt">' + saEsc(r.what) + '</div>'
                 +        (notes.length ? '<div class="pn">' + notes.join(' &middot; ') + '</div>' : '')
                 +        tail
                 +    '</td>'
                 +    '<td class="n pos">' + (r['in'] > 0 ? saUnit(r['in'].toFixed(3)) : '<span class="nil">&mdash;</span>') + '</td>'
                 +    '<td class="n neg">' + (r.out > 0 ? saUnit(r.out.toFixed(3)) : '<span class="nil">&mdash;</span>') + '</td>'
                 +    '<td class="n bal">' + saUnit(r.balance.toFixed(3)) + '</td>'
                 +  '</tr>';
        });

        totalIn  = Math.round(totalIn * 1000) / 1000;
        totalOut = Math.round(totalOut * 1000) / 1000;

        html += '<tr class="tot">'
             +    '<td></td><td>Total</td>'
             +    '<td class="n">' + saUnit(totalIn.toFixed(3)) + '</td>'
             +    '<td class="n">' + saUnit(totalOut.toFixed(3)) + '</td>'
             +    '<td class="n"></td>'
             +  '</tr>'
             +  '<tr class="sa-close">'
             +    '<td></td><td colspan="3">Closing balance &mdash; still in stores</td>'
             +    '<td class="n">' + saUnit(res.remaining.toFixed(3)) + '</td>'
             +  '</tr>'
             +  '</tbody></table>';

        /* The ledger has to come out at the batch's own figure. If it does
           not, something moved stock without writing a line, and saying so
           here is better than quietly showing a wrong total. */
        var ledger = Math.round((totalIn - totalOut) * 1000) / 1000;
        var agrees = Math.abs(ledger - res.remaining) < 0.001;

        html += '<div class="sa-foot">'
             +    '<span>In less Out, against what the batch holds today.</span>'
             +    '<span class="sa-tally' + (agrees ? '' : ' off') + '">'
             +      (agrees ? '\u2713 Tallies' : '\u26A0 Off by ' + (ledger - res.remaining).toFixed(3) + ' Kg')
             +    '</span>'
             +  '</div></div>';

        $('#SaHistBody').html(html);
    }).fail(function(){
        $('#SaHistBody').html('<div style="padding:40px;text-align:center;color:#d14343;font-size:13px">'
            + 'That history could not be loaded.</div>');
    });
});

/* ══════════════ Undo a write-off ══════════════
   The qty goes back into the batch it came off. Both lines stay in the
   ledger — the write-off and the line that took it back — because a stock
   book that can be edited after the fact records nothing.

   Asked first, because it moves stock. The question is drawn into the row
   instead of a second modal: Bootstrap stacks backdrops badly, and this way
   the line being undone stays in view while it is answered. */
var SA_UNDOING = false;

$(document).on('click', '#SaHistBody .sa-undo', function(){
    if (SA_UNDOING) { return; }

    var $b    = $(this);
    var batch = $('#SaHistBatch').text();

    // One question at a time.
    $('#SaHistBody .sa-ask').remove();
    $('#SaHistBody .sa-undo').show();
    $b.hide();

    $b.after(
        '<div class="sa-ask" data-ledger="' + $b.data('ledger') + '">'
      +   '<div class="q">Undo this write-off?</div>'
      +   '<div class="d">' + $b.data('qty') + ' Kg goes back into batch ' + saEsc(batch) + '. '
      +     'The write-off stays on the record with the line that took it back.</div>'
      +   '<div class="b">'
      +     '<a class="yes"><i class="fa fa-undo"></i> Yes, undo it</a>'
      +     '<a class="no">Cancel</a>'
      +   '</div>'
      + '</div>'
    );

    // The panel scrolls, and a question nobody can see is not a question.
    var $box = $b.next('.sa-ask');
    var $pane = $('#SaHistBody').closest('.modal-body');

    if ($box.length && $pane.length) {
        var below = $box[0].getBoundingClientRect().bottom - $pane[0].getBoundingClientRect().bottom;

        if (below > -8) {
            $pane.animate({ scrollTop: $pane.scrollTop() + below + 16 }, 180);
        }
    }
});

$(document).on('click', '#SaHistBody .sa-ask .no', function(){
    $(this).closest('.sa-ask').prev('.sa-undo').show().end().remove();
});

$(document).on('click', '#SaHistBody .sa-ask .yes', function(){
    if (SA_UNDOING) { return; }

    var $ask = $(this).closest('.sa-ask');

    SA_UNDOING = true;
    $ask.addClass('busy').find('.q').html('<i class="fa fa-spinner fa-spin"></i> Undoing…');
    $('.loadingDiv').show();

    $.ajax({
        url: '/admin/stock-adjustment/undo',
        type: 'POST',
        data: { ledger_id: $ask.data('ledger') },
        success: function(res){
            // The listing behind this has to redraw too — the batch now
            // holds more than the row says.
            window.location.href = res.url;
        },
        error: function(xhr){
            SA_UNDOING = false;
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
