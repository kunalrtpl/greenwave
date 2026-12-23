@php
    /*
     | Raw Material — Movement Analysis, printed.
     |
     | The third of the set, beside reports/movement_analysis_pdf and
     | reports/packing_movement_analysis_pdf. Same letterhead, same four
     | tiles, same ruled register, so the three read as one set of papers.
     |
     | Unlike packing, raw material is held in batches, so every line can
     | name the drum it moved.
     |
     | mPDF notes: tables for all layout, `repeat_header` for the column
     | heads, and a dedicated .tot-fig class — a descendant selector like
     | `tr.r-tot td .in` is not applied, so the totals would print dark on
     | the dark band without it.
     */
    $logoCache = public_path('images/greenwave-logo-b64.txt');
    $logoB64   = file_exists($logoCache) ? file_get_contents($logoCache) : null;

    // Trailing zeros off, thousands separated. 1000.000 → 1,000.
    $n = function ($value) {
        $value = round((float) $value, 3);

        return number_format($value, (floor(abs($value)) == abs($value)) ? 0 : 3);
    };
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Raw Material — Movement Analysis</title>
<style>
  * { margin:0; padding:0; box-sizing:border-box; }
  body { font-family: dejavusans, sans-serif; font-size:9px; color:#1f2a24; }

  table.lh { width:100%; border-collapse:collapse; }
  table.lh td { vertical-align:middle; border:none; }
  .lh-logo   { width:150px; }
  .lh-title  { font-size:15px; font-weight:bold; color:#1a3b29;
               letter-spacing:2px; text-align:right; text-transform:uppercase; }
  .lh-kicker { font-size:7.5px; color:#8a9a91; text-align:right;
               letter-spacing:1.6px; text-transform:uppercase; margin-top:3px; }

  .rule-a { border-top:2.6px solid #5aa472; margin-top:9px; }
  .rule-b { border-top:0.6px solid #d9e2dd; margin-top:2px; }

  table.subject { width:100%; border-collapse:collapse; margin-top:14px; }
  table.subject td { border:none; vertical-align:bottom; }
  .pname { font-size:16px; font-weight:bold; color:#14241c; }
  .pcode { font-size:8.5px; color:#7d8c84; letter-spacing:1.2px;
           text-transform:uppercase; margin-top:3px; }
  .asat-lbl { font-size:7px; color:#8a9a91; letter-spacing:1.2px;
              text-transform:uppercase; text-align:right; }
  .asat-val { font-size:11.5px; font-weight:bold; color:#2f6f4b;
              text-align:right; margin-top:2px; }

  table.tiles { width:100%; border-collapse:separate; border-spacing:6px 0; margin-top:14px; }
  table.tiles td { width:25%; border:0.6px solid #d9e2dd;
                   padding:9px 11px; background:#fbfcfb; }
  td.tile-in    { background:#f1f8f3; border-color:#cfe6d8; }
  td.tile-out   { background:#fdf4f3; border-color:#f0d4d1; }
  td.tile-close { background:#eef6f1; border-color:#9ecdb2; }
  .t-k { font-size:6.8px; font-weight:bold; color:#8a9a91;
         letter-spacing:1.1px; text-transform:uppercase; }
  .t-v { font-size:15px; font-weight:bold; color:#14241c; margin-top:4px; }
  .t-v.pos { color:#2f6f4b; }
  .t-v.neg { color:#b93636; }
  .t-u { font-size:7px; font-weight:normal; color:#8a9a91; }
  .t-n { font-size:6.8px; color:#9aa8a1; margin-top:2px; }

  .sec { margin-top:17px; margin-bottom:6px; }
  .sec-t { font-size:9.5px; font-weight:bold; color:#14241c;
           letter-spacing:1.3px; text-transform:uppercase; }
  .sec-s { font-size:7.2px; color:#9aa8a1; margin-top:2px; }

  table.led { width:100%; border-collapse:collapse; }
  table.led thead th {
    background:#1a3b29; color:#fff; padding:6px 8px;
    font-size:7.2px; font-weight:bold; letter-spacing:1px;
    text-transform:uppercase; text-align:left; border:0.6px solid #1a3b29;
  }
  table.led thead th.num { text-align:right; }
  table.led td { border:0.6px solid #dde5e1; padding:6px 8px;
                 font-size:8.5px; vertical-align:top; }
  table.led td.num { text-align:right; white-space:nowrap; }
  table.led tr.alt td { background:#fafbfa; }

  .d-day { font-weight:bold; color:#14241c; font-size:9px; }
  .ev    { font-weight:bold; color:#14241c; font-size:9px; }
  .ev-n  { font-size:7.2px; color:#8a9a91; margin-top:2px; }
  .ev-by { font-size:6.8px; color:#aab5af; margin-top:1px; }

  .in  { color:#2f6f4b; font-weight:bold; font-size:9.5px; }
  .out { color:#b93636; font-weight:bold; font-size:9.5px; }
  .bal { font-weight:bold; color:#14241c; font-size:9.5px; }
  .u { font-size:7px; color:#8a9a92; font-weight:normal; }
  .ui { font-size:7px; color:#6f9e82; font-weight:normal; }
  .uo { font-size:7px; color:#c08a8a; font-weight:normal; }
  .dash { color:#c8d2cd; }

  tr.r-open td  { background:#eef6f1; border-color:#9ecdb2; font-weight:bold; }
  tr.r-tot td   { background:#1a3b29; color:#ffffff; font-weight:bold;
                  border:0.6px solid #1a3b29; font-size:9px; }
  .tot-fig { color:#ffffff; font-weight:bold; font-size:10px; }
  tr.r-close td { background:#eef6f1; border-top:1.6px solid #5aa472; font-weight:bold; }
  .bookend { font-size:8.5px; font-weight:bold; color:#2f6f4b;
             letter-spacing:1.2px; text-transform:uppercase; }

  .ev-b { font-size:7.4px; font-weight:bold; color:#3a4a42; margin-top:2px; }

  .quiet { text-align:center; color:#8a9a91; padding:16px 8px; font-size:8.5px; }

  table.tally { width:100%; border-collapse:collapse; margin-top:10px; }
  table.tally td { border:none; font-size:7.5px; color:#8a9a91; vertical-align:middle; }
  .tally-badge { font-size:8px; font-weight:bold; letter-spacing:0.5px; padding:4px 10px; }
  .tally-ok  { color:#2f6f4b; background:#eef6f1; border:0.6px solid #9ecdb2; }
  .tally-off { color:#b93636; background:#fdf4f3; border:0.6px solid #f0d4d1; }

  .note-foot { margin-top:12px; font-size:7.2px; color:#9aa8a1; line-height:1.7; }
</style>
</head>
<body>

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
      <div class="lh-title">Raw Material Movement</div>
      <div class="lh-kicker">Movement Analysis &bull; Confidential</div>
    </td>
  </tr>
</table>
<div class="rule-a"></div>
<div class="rule-b"></div>

<table class="subject">
  <tr>
    <td>
      <div class="pname">{{ optional($report['material'])->name ?: 'Raw Material' }}</div>
      <div class="pcode">{{ optional($report['material'])->coding ?: 'Raw Material' }}</div>
    </td>
    <td>
      <div class="asat-lbl">Period</div>
      <div class="asat-val">
        {{ $report['from']->format('d M Y') }} &mdash; {{ $report['to']->format('d M Y') }}
      </div>
    </td>
  </tr>
</table>

<table class="tiles">
  <tr>
    <td>
      <div class="t-k">Opening Stock</div>
      <div class="t-v">{{ $n($report['opening']) }} <span class="t-u">Kg</span></div>
      <div class="t-n">on {{ $report['from']->format('d M Y') }}</div>
    </td>
    <td class="tile-in">
      <div class="t-k">Received</div>
      <div class="t-v pos">{{ $n($report['total_in']) }} <span class="t-u">Kg</span></div>
      <div class="t-n">in over the period</div>
    </td>
    <td class="tile-out">
      <div class="t-k">Issued</div>
      <div class="t-v neg">{{ $n($report['total_out']) }} <span class="t-u">Kg</span></div>
      <div class="t-n">used and written off</div>
    </td>
    <td class="tile-close">
      <div class="t-k">Closing Stock</div>
      <div class="t-v pos">{{ $n($report['closing']) }} <span class="t-u">Kg</span></div>
      <div class="t-n">on {{ $report['to']->format('d M Y') }}</div>
    </td>
  </tr>
</table>

<div class="sec">
  <div class="sec-t">Movement Register</div>
  <div class="sec-s">Everything that moved between these dates, with a running balance</div>
</div>

<table class="led" repeat_header="1">
  <thead>
    <tr>
      <th width="12%">Date</th>
      <th width="46%">Particulars</th>
      <th width="13%" class="num">In (Kg)</th>
      <th width="13%" class="num">Out (Kg)</th>
      <th width="16%" class="num">Balance (Kg)</th>
    </tr>
  </thead>
  <tbody>
    <tr class="r-open">
      <td><span class="d-day">{{ $report['from']->format('d M Y') }}</span></td>
      <td><span class="bookend">Opening Stock</span></td>
      <td class="num dash">&mdash;</td>
      <td class="num dash">&mdash;</td>
      <td class="num bal">{{ $n($report['opening']) }} <span class="u">Kg</span></td>
    </tr>

    @forelse($report['events'] as $i => $event)
      <tr class="{{ $i % 2 ? 'alt' : '' }}">
        <td><span class="d-day">{{ $event['date']->format('d M Y') }}</span></td>
        <td>
          <div class="ev">{{ $event['what'] }}</div>
          {{-- Which drum moved. On paper it is the batch number that is
               quoted back when a figure is questioned months later. --}}
          @if($event['batch'])<div class="ev-b">Batch {{ $event['batch'] }}</div>@endif
          @if($event['doc_ref'])<div class="ev-n">Ref {{ $event['doc_ref'] }}</div>@endif
          @if($event['note'])<div class="ev-n">{{ $event['note'] }}</div>@endif
          @if($event['by'])<div class="ev-by">by {{ $event['by'] }}</div>@endif
        </td>
        <td class="num">@if($event['in'] > 0)<span class="in">{{ $n($event['in']) }}</span> <span class="ui">Kg</span>@else<span class="dash">&mdash;</span>@endif</td>
        <td class="num">@if($event['out'] > 0)<span class="out">{{ $n($event['out']) }}</span> <span class="uo">Kg</span>@else<span class="dash">&mdash;</span>@endif</td>
        <td class="num bal">{{ $n($event['balance']) }} <span class="u">Kg</span></td>
      </tr>
    @empty
      <tr><td colspan="5" class="quiet">Nothing moved between these dates.</td></tr>
    @endforelse

    <tr class="r-tot">
      <td></td>
      <td>Total movement</td>
      <td class="num"><span class="tot-fig">{{ $n($report['total_in']) }}</span> <span class="u">Kg</span></td>
      <td class="num"><span class="tot-fig">{{ $n($report['total_out']) }}</span> <span class="u">Kg</span></td>
      <td class="num">&nbsp;</td>
    </tr>

    <tr class="r-close">
      <td><span class="d-day">{{ $report['to']->format('d M Y') }}</span></td>
      <td colspan="3"><span class="bookend">Closing Stock</span></td>
      <td class="num bal">{{ $n($report['closing']) }} <span class="u">Kg</span></td>
    </tr>
  </tbody>
</table>

<table class="tally">
  <tr>
    <td>Opening plus In less Out, against what the ledger closed at.</td>
    <td align="right">
      <span class="tally-badge {{ $report['tallies'] ? 'tally-ok' : 'tally-off' }}">
        @if($report['tallies'])
          &#10003; TALLIES
        @else
          &#9888; OFF BY
          {{ $n(abs($report['opening'] + $report['total_in'] - $report['total_out'] - $report['closing'])) }}
          KG
        @endif
      </span>
    </td>
  </tr>
</table>

<div class="note-foot">
  @if(!$report['tallies'])
    The register does not close where the ledger says it does, which means raw material moved
    without a line being written against it. Worth looking into before this sheet is relied on.<br>
  @endif
  Balances are read from the ledger rather than recomputed &mdash; each was written under the lock
  that moved the stock, so it is the authority on what stores held at that moment.<br>
  Generated {{ $report['generated_at']->format('d M Y, g:i a') }} by {{ $report['generated_by'] }}.
</div>

</body>
</html>
