@php
    /*
     | Movement Analysis — the printed sheet.
     |
     | Self-contained rather than built on reports/_pdf_header: that header
     | is shaped around a dealer's name and a pending-order run, and on this
     | report it rendered an empty grey band where the dealer block would be.
     |
     | Laid out as a balance sheet, because that is what the desk kept by
     | hand: the figures first so the sheet can be read at a glance, then the
     | movements ruled line by line, then where the stock actually sits.
     |
     | mPDF notes: tables for all layout — float and flex are unreliable —
     | and `repeat_header` so the column heads come back on every page.
     */
    $logoCache = public_path('images/greenwave-logo-b64.txt');
    $logoB64   = file_exists($logoCache) ? file_get_contents($logoCache) : null;

    // Trailing zeros off a Kg figure, thousands separated. 1000.000 → 1,000.
    $kg = function ($value) {
        $value = round((float) $value, 3);
        $whole = floor(abs($value)) == abs($value);

        return number_format($value, $whole ? 0 : 3);
    };
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Movement Analysis</title>
<style>
  * { margin:0; padding:0; box-sizing:border-box; }

  body { font-family: dejavusans, sans-serif; font-size:9px; color:#1f2a24; }

  /* ── Letterhead ────────────────────────────────────────────────── */
  table.lh { width:100%; border-collapse:collapse; }
  table.lh td { vertical-align:middle; border:none; }
  .lh-logo   { width:150px; }
  .lh-title  { font-size:17px; font-weight:bold; color:#1a3b29;
               letter-spacing:2.5px; text-align:right; }
  .lh-kicker { font-size:7.5px; color:#8a9a91; text-align:right;
               letter-spacing:1.6px; text-transform:uppercase; margin-top:3px; }

  .rule-a { border-top:2.6px solid #5aa472; margin-top:9px; }
  .rule-b { border-top:0.6px solid #d9e2dd; margin-top:2px; }

  /* ── Who and when ──────────────────────────────────────────────── */
  table.subject { width:100%; border-collapse:collapse; margin-top:14px; }
  table.subject td { border:none; vertical-align:bottom; }
  .pname { font-size:16px; font-weight:bold; color:#14241c; }
  .pcode { font-size:8.5px; color:#7d8c84; letter-spacing:1.2px;
           text-transform:uppercase; margin-top:3px; }
  .period-lbl { font-size:7px; color:#8a9a91; letter-spacing:1.2px;
                text-transform:uppercase; text-align:right; }
  .period-val { font-size:11.5px; font-weight:bold; color:#2f6f4b;
                text-align:right; margin-top:2px; }

  /* ── The four figures ──────────────────────────────────────────── */
  table.tiles { width:100%; border-collapse:separate; border-spacing:6px 0;
                margin-top:14px; }
  table.tiles td { width:25%; border:0.6px solid #d9e2dd;
                   padding:9px 11px; background:#fbfcfb; }
  td.tile-open  { background:#f4f7f5; }
  td.tile-in    { background:#f1f8f3; border-color:#cfe6d8; }
  td.tile-out   { background:#fdf4f3; border-color:#f0d4d1; }
  td.tile-close { background:#eef6f1; border-color:#9ecdb2; }
  .t-k { font-size:6.8px; font-weight:bold; color:#8a9a91;
         letter-spacing:1.1px; text-transform:uppercase; }
  .t-v { font-size:16px; font-weight:bold; color:#14241c; margin-top:4px; }
  .t-v.pos { color:#2f6f4b; }
  .t-v.neg { color:#b93636; }
  .t-u { font-size:7px; font-weight:normal; color:#8a9a91; }
  .t-n { font-size:6.8px; color:#9aa8a1; margin-top:2px; }

  /* ── Section heading ───────────────────────────────────────────── */
  .sec { margin-top:17px; margin-bottom:6px; }
  .sec-t { font-size:9.5px; font-weight:bold; color:#14241c;
           letter-spacing:1.3px; text-transform:uppercase; }
  .sec-s { font-size:7.2px; color:#9aa8a1; margin-top:2px; }

  /* ── The sheet ─────────────────────────────────────────────────── */
  table.ledger { width:100%; border-collapse:collapse; }
  table.ledger thead th {
    background:#1a3b29; color:#fff; padding:6px 8px;
    font-size:7.2px; font-weight:bold; letter-spacing:1px;
    text-transform:uppercase; text-align:left; border:0.6px solid #1a3b29;
  }
  table.ledger thead th.num { text-align:right; }
  table.ledger td { border:0.6px solid #dde5e1; padding:6px 8px;
                    font-size:8.5px; vertical-align:top; }
  table.ledger td.num { text-align:right; }
  table.ledger tr.alt td { background:#fafbfa; }

  .d-day { font-weight:bold; color:#14241c; font-size:9px; }
  .d-yr  { font-size:6.8px; color:#9aa8a1; }

  .ev     { font-weight:bold; color:#14241c; font-size:9px; }
  .ev-to  { font-weight:normal; color:#53655c; }
  .ev-ref { font-size:7.2px; color:#8a9a91; margin-top:2px; }
  .ev-why { font-size:7.2px; color:#b07d1a; margin-top:2px; font-style:italic; }
  .ev-by  { font-size:6.8px; color:#aab5af; margin-top:1px; }

  /* Batch chips: a ruled strip under the event, batch left, qty right.
     The rule is a border on the first column rather than on a wrapper div —
     mPDF carried a div's left border down onto everything after it. */
  table.bch { width:100%; border-collapse:collapse; margin:0; }
  table.bch td { border:none; padding:1.5px 0; font-size:8px; }
  /* No rule now that it stands in its own column — it was there to tie
     the strip to the event above it when both shared a cell. */
  table.bch td.bn { color:#2f4a3b; font-weight:bold; padding-left:0; }
  table.bch td.bq { text-align:right; color:#53655c; }

  .in  { color:#2f6f4b; font-weight:bold; font-size:9.5px; }
  .out { color:#b93636; font-weight:bold; font-size:9.5px; }
  .bal { font-weight:bold; color:#14241c; font-size:9.5px; }
  .u { font-size:7px; color:#8a9a92; font-weight:normal; }
  .ui { font-size:7px; color:#6f9e82; font-weight:normal; }
  .uo { font-size:7px; color:#c08a8a; font-weight:normal; }
  .dash { color:#c8d2cd; }

  /* Opening, closing and the totals line. */
  tr.r-open td  { background:#f4f7f5; }
  tr.r-close td { background:#eef6f1; border-top:1.6px solid #5aa472; }
  tr.r-tot td   { background:#1a3b29; color:#ffffff; font-weight:bold;
                  border:0.6px solid #1a3b29; font-size:9px; }
  .tot-fig { color:#ffffff; font-weight:bold; font-size:10px; }
  .bookend { font-size:8.5px; font-weight:bold; color:#2f6f4b;
             letter-spacing:1.2px; text-transform:uppercase; }
  .none { font-size:7.5px; color:#9aa8a1; font-style:italic; margin-top:2px; }

  .quiet { text-align:center; color:#8a9a91; padding:16px 8px; font-size:8.5px; }

  /* ── Where the stock sits now ──────────────────────────────────── */
  table.pos { width:100%; border-collapse:collapse; }
  table.pos th { background:#f1f5f3; border:0.6px solid #dde5e1; padding:5px 8px;
                 font-size:7px; font-weight:bold; color:#53655c;
                 letter-spacing:0.9px; text-transform:uppercase; text-align:left; }
  table.pos th.num { text-align:right; }
  table.pos td { border:0.6px solid #dde5e1; padding:5px 8px; font-size:8.5px; }
  table.pos td.num { text-align:right; font-weight:bold; }
  table.pos td.bn { font-weight:bold; color:#2f4a3b; }
  table.pos tr.tot td { background:#f1f5f3; font-weight:bold; }

  .note-foot { margin-top:12px; font-size:7.2px; color:#9aa8a1; line-height:1.7; }
</style>
</head>
<body>

{{-- ── Letterhead ────────────────────────────────────────────────── --}}
<table class="lh">
  <tr>
    <td class="lh-logo">
      @if($logoB64)
        <img src="data:image/jpeg;base64,{{ $logoB64 }}" width="140" />
      @else
        <span style="font-size:17px;font-weight:bold;color:#5aa472;letter-spacing:1.5px;">GREENWAVE</span>
      @endif
    </td>
    <td>
      <div class="lh-title">MOVEMENT ANALYSIS</div>
      <div class="lh-kicker">Stock Register &bull; Confidential</div>
    </td>
  </tr>
</table>
<div class="rule-a"></div>
<div class="rule-b"></div>

{{-- ── Who and when ──────────────────────────────────────────────── --}}
<table class="subject">
  <tr>
    <td>
      <div class="pname">{{ optional($report['product'])->product_name ?: 'Product' }}</div>
      @if(optional($report['product'])->product_code)
        <div class="pcode">Code {{ $report['product']->product_code }}</div>
      @endif
    </td>
    <td>
      <div class="period-lbl">Period</div>
      <div class="period-val">
        {{ $report['from']->format('d M Y') }} &ndash; {{ $report['to']->format('d M Y') }}
      </div>
    </td>
  </tr>
</table>

{{-- ── The four figures, so the sheet reads at a glance ──────────── --}}
<table class="tiles">
  <tr>
    <td class="tile-open">
      <div class="t-k">Opening Stock</div>
      <div class="t-v">{{ $kg($report['opening']['total']) }} <span class="t-u">Kg</span></div>
      <div class="t-n">{{ count($report['opening']['batches']) }} {{ count($report['opening']['batches']) == 1 ? 'batch' : 'batches' }}</div>
    </td>
    <td class="tile-in">
      <div class="t-k">Received</div>
      <div class="t-v pos">{{ $kg($report['total_in']) }} <span class="t-u">Kg</span></div>
      <div class="t-n">into stores in this period</div>
    </td>
    <td class="tile-out">
      <div class="t-k">Issued</div>
      <div class="t-v neg">{{ $kg($report['total_out']) }} <span class="t-u">Kg</span></div>
      <div class="t-n">out of stores in this period</div>
    </td>
    <td class="tile-close">
      <div class="t-k">Closing Stock</div>
      <div class="t-v pos">{{ $kg($report['closing']['total']) }} <span class="t-u">Kg</span></div>
      <div class="t-n">{{ count($report['closing']['batches']) }} {{ count($report['closing']['batches']) == 1 ? 'batch' : 'batches' }} on the floor</div>
    </td>
  </tr>
</table>

{{-- ── The sheet ─────────────────────────────────────────────────── --}}
<div class="sec">
  <div class="sec-t">Movement Register</div>
  <div class="sec-s">Every movement in date order, with the batches each one touched</div>
</div>

<table class="ledger" repeat_header="1">
  <thead>
    <tr>
      <th width="10%">Date</th>
      <th width="28%">Particulars</th>
      <th width="19%">Batches</th>
      <th width="13%" class="num">In (Kg)</th>
      <th width="13%" class="num">Out (Kg)</th>
      <th width="17%" class="num">Balance (Kg)</th>
    </tr>
  </thead>
  <tbody>

    <tr class="r-open">
      <td>
        <div class="d-day">{{ $report['from']->format('d M') }}</div>
        <div class="d-yr">{{ $report['from']->format('Y') }}</div>
      </td>
      <td>
        <div class="bookend">Opening Stock</div>
      </td>
      <td>
        @if(count($report['opening']['batches']))
            <table class="bch">
              @foreach($report['opening']['batches'] as $batch => $qty)
                <tr><td class="bn">{{ $batch }}</td><td class="bq">{{ $kg($qty) }} Kg</td></tr>
              @endforeach
            </table>
        @else
          <div class="none">Nothing on the floor.</div>
        @endif
      </td>
      <td class="num dash">&mdash;</td>
      <td class="num dash">&mdash;</td>
      <td class="num bal">{{ $kg($report['opening']['total']) }} <span class="u">Kg</span></td>
    </tr>

    @foreach($report['events'] as $i => $event)
      <tr class="{{ $i % 2 ? 'alt' : '' }}">
        <td>
          <div class="d-day">{{ $event['date']->format('d M') }}</div>
          <div class="d-yr">{{ $event['date']->format('Y') }}</div>
        </td>
        <td>
          <div class="ev">
            {{ $event['what'] }}@if($event['party'])<span class="ev-to"> &mdash; {{ $event['party'] }}</span>@endif
          </div>
          @if($event['ref'])
            <div class="ev-ref">Ref {{ $event['ref'] }}</div>
          @endif
          @if($event['note'])
            <div class="ev-why">{{ $event['note'] }}</div>
          @endif
          @if($event['by'])
            <div class="ev-by">entered by {{ $event['by'] }}</div>
          @endif
        </td>
        <td>
          <table class="bch">
            @foreach($event['batches'] as $batch => $qty)
              <tr>
                <td class="bn">{{ $batch }}</td>
                <td class="bq">{{ $event['out'] > 0 ? '-' : '+' }}{{ $kg($qty) }} Kg</td>
              </tr>
            @endforeach
          </table>
        </td>
        <td class="num">@if($event['in'] > 0)<span class="in">{{ $kg($event['in']) }}</span> <span class="ui">Kg</span>@else<span class="dash">&mdash;</span>@endif</td>
        <td class="num">@if($event['out'] > 0)<span class="out">{{ $kg($event['out']) }}</span> <span class="uo">Kg</span>@else<span class="dash">&mdash;</span>@endif</td>
        <td class="num bal">{{ $kg($event['balance']) }} <span class="u">Kg</span></td>
      </tr>
    @endforeach

    @if(!count($report['events']))
      <tr>
        <td colspan="6" class="quiet">
          Nothing moved in this period &mdash; the opening and closing figures are the same.
        </td>
      </tr>
    @endif

    <tr class="r-tot">
      <td></td>
      <td>Total movement in this period</td>
      <td></td>
      <td class="num"><span class="tot-fig">{{ $kg($report['total_in']) }}</span> <span class="u">Kg</span></td>
      <td class="num"><span class="tot-fig">{{ $kg($report['total_out']) }}</span> <span class="u">Kg</span></td>
      <td class="num">&nbsp;</td>
    </tr>

    <tr class="r-close">
      <td>
        <div class="d-day">{{ $report['to']->format('d M') }}</div>
        <div class="d-yr">{{ $report['to']->format('Y') }}</div>
      </td>
      <td>
        <div class="bookend">Closing Stock</div>
      </td>
      <td>
        @if(count($report['closing']['batches']))
            <table class="bch">
              @foreach($report['closing']['batches'] as $batch => $qty)
                <tr><td class="bn">{{ $batch }}</td><td class="bq">{{ $kg($qty) }} Kg</td></tr>
              @endforeach
            </table>
        @else
          <div class="none">Nothing left on the floor.</div>
        @endif
      </td>
      <td class="num dash">&mdash;</td>
      <td class="num dash">&mdash;</td>
      <td class="num bal">{{ $kg($report['closing']['total']) }} <span class="u">Kg</span></td>
    </tr>

  </tbody>
</table>

{{-- ── Where the stock sits at the end ───────────────────────────── --}}
@if(count($report['closing']['batches']))
  <div class="sec">
    <div class="sec-t">Batch Position on {{ $report['to']->format('d M Y') }}</div>
    <div class="sec-s">What each batch is holding at the close of the period</div>
  </div>

  <table class="pos">
    <thead>
      <tr>
        <th width="40%">Batch No.</th>
        <th width="30%" class="num">Qty (Kg)</th>
        <th width="30%" class="num">Share of Stock</th>
      </tr>
    </thead>
    <tbody>
      @foreach($report['closing']['batches'] as $batch => $qty)
        <tr>
          <td class="bn">{{ $batch }}</td>
          <td class="num">{{ $kg($qty) }} <span class="u">Kg</span></td>
          <td class="num">
            {{ $report['closing']['total'] > 0
                ? number_format(($qty / $report['closing']['total']) * 100, 1) . '%'
                : '—' }}
          </td>
        </tr>
      @endforeach
      <tr class="tot">
        <td>Total</td>
        <td class="num">{{ $kg($report['closing']['total']) }} <span class="u">Kg</span></td>
        <td class="num">100%</td>
      </tr>
    </tbody>
  </table>
@endif

<div class="note-foot">
  Opening stock plus what was received, less what was issued, equals the closing stock.
  Figures are drawn from the stock ledger, so this sheet agrees with the stock on hand.
  Production batches will appear here once job cards are in use.<br>
  Generated {{ $report['generated_at']->format('d M Y, g:i a') }} by {{ $report['generated_by'] }}.
</div>

</body>
</html>
