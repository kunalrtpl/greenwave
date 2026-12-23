@php
    /*
     | A stock ledger, printed — a finished-product batch or a packing type.
     |
     | Both sheets are the same shape: an opening line, every movement after
     | it, a closing balance and a tally. So they share this view and differ
     | only in what a quantity is called (Kg or packs) and how many decimals
     | it carries.
     |
     | Laid out like the Movement Analysis sheet, which is its sibling: the
     | figures first so it reads at a glance, then the ruled register.
     |
     | mPDF notes: tables for all layout — float and flex are unreliable —
     | and `repeat_header` so the column heads come back on every page.
     */
    $logoCache = public_path('images/greenwave-logo-b64.txt');
    $logoB64   = file_exists($logoCache) ? file_get_contents($logoCache) : null;

    $dp   = $sheet['decimals'];
    $unit = $sheet['unit'];

    // Trailing zeros off, thousands separated. 1000.000 → 1,000.
    $qty = function ($value) use ($dp) {
        $value = round((float) $value, 3);

        return number_format($value, (floor(abs($value)) == abs($value)) ? 0 : $dp);
    };

    $day = function ($value) {
        if (empty($value)) { return '—'; }

        try { return \Carbon\Carbon::parse($value)->format('d M Y'); }
        catch (\Exception $e) { return '—'; }
    };
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $sheet['kind'] }}</title>
<style>
  * { margin:0; padding:0; box-sizing:border-box; }

  body { font-family: dejavusans, sans-serif; font-size:9px; color:#1f2a24; }

  /* ── Letterhead ────────────────────────────────────────────────── */
  table.lh { width:100%; border-collapse:collapse; }
  table.lh td { vertical-align:middle; border:none; }
  .lh-logo   { width:150px; }
  .lh-title  { font-size:17px; font-weight:bold; color:#1a3b29;
               letter-spacing:2.5px; text-align:right; text-transform:uppercase; }
  .lh-kicker { font-size:7.5px; color:#8a9a91; text-align:right;
               letter-spacing:1.6px; text-transform:uppercase; margin-top:3px; }

  .rule-a { border-top:2.6px solid #5aa472; margin-top:9px; }
  .rule-b { border-top:0.6px solid #d9e2dd; margin-top:2px; }

  /* ── Subject ───────────────────────────────────────────────────── */
  table.subject { width:100%; border-collapse:collapse; margin-top:14px; }
  table.subject td { border:none; vertical-align:bottom; }
  .pname { font-size:16px; font-weight:bold; color:#14241c; }
  .pcode { font-size:8.5px; color:#7d8c84; letter-spacing:1.2px;
           text-transform:uppercase; margin-top:3px; }
  .asat-lbl { font-size:7px; color:#8a9a91; letter-spacing:1.2px;
              text-transform:uppercase; text-align:right; }
  .asat-val { font-size:11.5px; font-weight:bold; color:#2f6f4b;
              text-align:right; margin-top:2px; }

  /* ── The three figures ─────────────────────────────────────────── */
  table.tiles { width:100%; border-collapse:separate; border-spacing:6px 0; margin-top:14px; }
  table.tiles td { width:33.33%; border:0.6px solid #d9e2dd;
                   padding:9px 11px; background:#fbfcfb; }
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

  /* ── The register ──────────────────────────────────────────────── */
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

  /* A write-off that was taken back stays on the sheet, struck through:
     both the mistake and the correction are part of the record. */
  tr.gone td { color:#9aa8a1; }
  tr.gone td .ev { color:#9aa8a1; text-decoration:line-through; }
  .undone-tag { display:inline-block; font-size:6.5px; font-weight:bold;
                letter-spacing:0.8px; text-transform:uppercase;
                color:#8a6d1f; background:#fdf4e3; border:0.6px solid #ead9b0;
                padding:1px 5px; margin-top:2px; }

  tr.r-tot td   { background:#1a3b29; color:#ffffff; font-weight:bold;
                  border:0.6px solid #1a3b29; font-size:9px; }
  .tot-fig { color:#ffffff; font-weight:bold; font-size:10px; }
  tr.r-close td { background:#eef6f1; border-top:1.6px solid #5aa472;
                  font-weight:bold; }
  .bookend { font-size:8.5px; font-weight:bold; color:#2f6f4b;
             letter-spacing:1.2px; text-transform:uppercase; }

  .quiet { text-align:center; color:#8a9a91; padding:16px 8px; font-size:8.5px; }

  /* ── The tally ─────────────────────────────────────────────────── */
  table.tally { width:100%; border-collapse:collapse; margin-top:10px; }
  table.tally td { border:none; font-size:7.5px; color:#8a9a91; vertical-align:middle; }
  .tally-badge { font-size:8px; font-weight:bold; letter-spacing:0.5px;
                 padding:4px 10px; }
  .tally-ok  { color:#2f6f4b; background:#eef6f1; border:0.6px solid #9ecdb2; }
  .tally-off { color:#b93636; background:#fdf4f3; border:0.6px solid #f0d4d1; }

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
      <div class="lh-title">{{ $sheet['kind'] }}</div>
      <div class="lh-kicker">Stock Register &bull; Confidential</div>
    </td>
  </tr>
</table>
<div class="rule-a"></div>
<div class="rule-b"></div>

{{-- ── Subject ───────────────────────────────────────────────────── --}}
<table class="subject">
  <tr>
    <td>
      <div class="pname">{{ $sheet['title'] }}</div>
      <div class="pcode">{{ $sheet['subtitle'] }}</div>
    </td>
    <td>
      <div class="asat-lbl">As At</div>
      <div class="asat-val">{{ $sheet['generated_at']->format('d M Y') }}</div>
    </td>
  </tr>
</table>

{{-- ── The three figures ─────────────────────────────────────────── --}}
<table class="tiles">
  <tr>
    <td class="tile-in">
      <div class="t-k">Total In</div>
      <div class="t-v pos">{{ $qty($sheet['total_in']) }} <span class="t-u">{{ $unit }}</span></div>
      <div class="t-n">received and put back</div>
    </td>
    <td class="tile-out">
      <div class="t-k">Total Out</div>
      <div class="t-v neg">{{ $qty($sheet['total_out']) }} <span class="t-u">{{ $unit }}</span></div>
      <div class="t-n">issued, dispatched and written off</div>
    </td>
    <td class="tile-close">
      <div class="t-k">Still In Stores</div>
      <div class="t-v pos">{{ $qty($sheet['remaining']) }} <span class="t-u">{{ $unit }}</span></div>
      <div class="t-n">closing balance today</div>
    </td>
  </tr>
</table>

{{-- ── The register ──────────────────────────────────────────────── --}}
<div class="sec">
  <div class="sec-t">Movement Register</div>
  <div class="sec-s">Everything that has moved, in date order, with a running balance</div>
</div>

@if(!count($sheet['rows']))
  <table class="led">
    <thead>
      <tr>
        <th width="13%">Date</th>
        <th width="45%">Particulars</th>
        <th width="13%" class="num">In ({{ $unit }})</th>
        <th width="13%" class="num">Out ({{ $unit }})</th>
        <th width="16%" class="num">Balance ({{ $unit }})</th>
      </tr>
    </thead>
    <tbody>
      <tr><td colspan="5" class="quiet">Nothing has been recorded against this yet.</td></tr>
    </tbody>
  </table>
@else
  <table class="led" repeat_header="1">
    <thead>
      <tr>
        <th width="13%">Date</th>
        <th width="45%">Particulars</th>
        <th width="13%" class="num">In ({{ $unit }})</th>
        <th width="13%" class="num">Out ({{ $unit }})</th>
        <th width="16%" class="num">Balance ({{ $unit }})</th>
      </tr>
    </thead>
    <tbody>
      @foreach($sheet['rows'] as $i => $row)
        <tr class="{{ !empty($row['undone']) ? 'gone' : ($i % 2 ? 'alt' : '') }}">
          <td><span class="d-day">{{ $day($row['on']) }}</span></td>
          <td>
            <div class="ev">{{ $row['what'] }}</div>
            @if(!empty($row['note']))
              <div class="ev-n">{{ $row['note'] }}</div>
            @endif
            @if(!empty($row['who']))
              <div class="ev-by">by {{ $row['who'] }}</div>
            @endif
            @if(!empty($row['undone']))
              <div class="undone-tag">Undone</div>
            @endif
          </td>
          <td class="num">@if($row['in'] > 0)<span class="in">{{ $qty($row['in']) }}</span> <span class="ui">{{ $unit }}</span>@else<span class="dash">&mdash;</span>@endif</td>
          <td class="num">@if($row['out'] > 0)<span class="out">{{ $qty($row['out']) }}</span> <span class="uo">{{ $unit }}</span>@else<span class="dash">&mdash;</span>@endif</td>
          <td class="num bal">{{ $qty($row['balance']) }} <span class="u">{{ $unit }}</span></td>
        </tr>
      @endforeach

      <tr class="r-tot">
        <td></td>
        <td>Total movement</td>
        <td class="num"><span class="tot-fig">{{ $qty($sheet['total_in']) }}</span> <span class="u">{{ $unit }}</span></td>
        <td class="num"><span class="tot-fig">{{ $qty($sheet['total_out']) }}</span> <span class="u">{{ $unit }}</span></td>
        <td class="num">&nbsp;</td>
      </tr>

      <tr class="r-close">
        <td></td>
        <td><span class="bookend">Closing Balance</span> &mdash; still in stores</td>
        <td class="num dash">&mdash;</td>
        <td class="num dash">&mdash;</td>
        <td class="num bal">{{ $qty($sheet['remaining']) }} <span class="u">{{ $unit }}</span></td>
      </tr>
    </tbody>
  </table>
@endif

{{-- ── The tally ─────────────────────────────────────────────────── --}}
<table class="tally">
  <tr>
    <td>In less Out, against what is held today.</td>
    <td align="right">
      <span class="tally-badge {{ $sheet['tallies'] ? 'tally-ok' : 'tally-off' }}">
        @if($sheet['tallies'])
          &#10003; TALLIES
        @else
          &#9888; OFF BY {{ $qty($sheet['drift']) }} {{ strtoupper($unit) }}
        @endif
      </span>
    </td>
  </tr>
</table>

<div class="note-foot">
  @if(!$sheet['tallies'])
    The register does not come out at the figure held today, which means stock moved
    without a line being written against it. Worth looking into before this sheet is relied on.<br>
  @endif
  A write-off that was taken back is left on the register and struck through, so both the
  entry and the correction stay on the record.<br>
  Generated {{ $sheet['generated_at']->format('d M Y, g:i a') }} by {{ $sheet['generated_by'] }}.
</div>

</body>
</html>
