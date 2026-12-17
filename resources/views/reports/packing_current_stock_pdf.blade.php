@php
    /*
     | Packing Material — Current Stock Position, printed.
     |
     | Same letterhead, palette and page furniture as the finished-product
     | sheet, so the pair reads as one set of papers.
     |
     | No batch strip: packing is pooled, so nothing on the shelf belongs to
     | a consignment. What sits under each type is its movement instead.
     |
     | mPDF notes: tables for all layout, and `repeat_header` so the column
     | heads come back on every page.
     */
    $logoCache = public_path('images/greenwave-logo-b64.txt');
    $logoB64   = file_exists($logoCache) ? file_get_contents($logoCache) : null;

    $n = function ($value) { return number_format((int) $value); };
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Packing Material — Current Stock Position</title>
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
  table.tiles td { width:33.33%; border:0.6px solid #d9e2dd;
                   padding:9px 11px; background:#fbfcfb; }
  td.tile-lead { background:#eef6f1; border-color:#9ecdb2; }
  td.tile-warn { background:#fdf4e3; border-color:#ead9b0; }
  .t-k { font-size:6.8px; font-weight:bold; color:#8a9a91;
         letter-spacing:1.1px; text-transform:uppercase; }
  .t-v { font-size:16px; font-weight:bold; color:#14241c; margin-top:4px; }
  .t-v.pos  { color:#2f6f4b; }
  .t-v.warn { color:#8a6d1f; }
  .t-u { font-size:7px; font-weight:normal; color:#8a9a91; }
  .t-n { font-size:6.8px; color:#9aa8a1; margin-top:2px; }

  .sec { margin-top:17px; margin-bottom:6px; }
  .sec-t { font-size:9.5px; font-weight:bold; color:#14241c;
           letter-spacing:1.3px; text-transform:uppercase; }
  .sec-s { font-size:7.2px; color:#9aa8a1; margin-top:2px; }

  table.reg { width:100%; border-collapse:collapse; }
  table.reg thead th {
    background:#1a3b29; color:#fff; padding:6px 8px;
    font-size:7.2px; font-weight:bold; letter-spacing:1px;
    text-transform:uppercase; text-align:left; border:0.6px solid #1a3b29;
  }
  table.reg thead th.num { text-align:right; }
  table.reg td { border:0.6px solid #dde5e1; padding:7px 8px;
                 font-size:8.5px; vertical-align:top; }
  table.reg td.num { text-align:right; white-space:nowrap; }
  table.reg td.sno { text-align:center; color:#8a9a91; font-weight:bold; }
  table.reg tr.alt td { background:#fafbfa; }

  .p-name { font-weight:bold; color:#14241c; font-size:9.5px; }
  .p-code { font-size:7.2px; color:#8a9a91; margin-top:1px; }
  .p-qty  { font-weight:bold; color:#2f6f4b; font-size:10.5px; }
  .p-qty.nil { color:#9aa8a1; }
  .p-u    { font-size:7px; font-weight:normal; color:#8a9a91; }

  /* The rule sits on the first cell, not on a wrapper: a div's border-left
     leaks onto the siblings that follow it in mPDF. */
  /* Movement is a column of its own now, so it needs a figure style
     rather than a keyed list. Each has its own class: mPDF does not
     apply descendant selectors such as `td .in`. */
  .mv-in  { font-weight:bold; color:#2f6f4b; font-size:9px; }
  .mv-out { font-weight:bold; color:#b93636; font-size:9px; }
  .mv-on  { color:#3a4a42; font-size:8px; }
  .mv-no  { color:#b6c0ba; font-size:8px; }

  .off { display:inline-block; margin-top:5px; font-size:6.8px; font-weight:bold;
         padding:2px 6px; background:#fdf4e3; color:#8a6d1f; border:0.6px solid #ead9b0; }
  .no-mv { font-size:7.2px; color:#9aa8a1; margin-top:5px; }

  tr.r-tot td { background:#1a3b29; color:#ffffff; font-weight:bold;
                border:0.6px solid #1a3b29; font-size:9px; }
  .tot-fig { color:#ffffff; font-weight:bold; font-size:10.5px; }

  .quiet { text-align:center; color:#8a9a91; padding:16px 8px; font-size:8.5px; }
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
      <div class="lh-title">Packing Material Stock</div>
      <div class="lh-kicker">Current Stock Position &bull; Confidential</div>
    </td>
  </tr>
</table>
<div class="rule-a"></div>
<div class="rule-b"></div>

@php $lead = count($report['types']) === 1 ? $report['types'][0] : null; @endphp
<table class="subject">
  <tr>
    <td>
      <div class="pname">{{ $lead ? $lead['name'] : 'All Packing Material' }}</div>
      <div class="pcode">
        {{ $lead ? 'Packing type' : 'Every type in stock or used' }}
      </div>
    </td>
    <td>
      <div class="asat-lbl">As On</div>
      <div class="asat-val">{{ $report['as_on']->format('d M Y') }}</div>
    </td>
  </tr>
</table>

<table class="tiles">
  <tr>
    <td class="tile-lead">
      <div class="t-k">Packs On Shelf</div>
      <div class="t-v pos">{{ $n($report['total']) }} <span class="t-u">packs</span></div>
      <div class="t-n">as on {{ $report['as_on']->format('d M Y') }}</div>
    </td>
    <td>
      <div class="t-k">Packing Types</div>
      <div class="t-v">{{ count($report['types']) }}</div>
      <div class="t-n">{{ $report['single'] ? 'the one selected' : 'in stock or used' }}</div>
    </td>
    <td class="{{ $report['off'] ? 'tile-warn' : '' }}">
      <div class="t-k">Ledger Check</div>
      <div class="t-v {{ $report['off'] ? 'warn' : 'pos' }}">
        {{-- The tick is markup, not text: escaped it printed as its own
             entity on the sheet. --}}
        @if($report['off']){{ $n($report['off']) }}@else&#10003;@endif
      </div>
      <div class="t-n">
        {{ $report['off']
            ? ($report['off'] == 1 ? 'type does not tally' : 'types do not tally')
            : 'every type tallies' }}
      </div>
    </td>
  </tr>
</table>

<div class="sec">
  <div class="sec-t">Stock Register</div>
  <div class="sec-s">Each type's packs on the shelf, with what has moved against it</div>
</div>

<table class="reg" repeat_header="1">
  <thead>
    <tr>
      <th width="7%" style="text-align:center">S.No.</th>
      <th width="31%">Packing Type</th>
      <th width="14%" class="num">Received</th>
      <th width="13%" class="num">Used</th>
      <th width="15%" class="num">Last Moved</th>
      <th width="20%" class="num">Stock (Packs)</th>
    </tr>
  </thead>
  <tbody>
    @forelse($report['types'] as $i => $row)
      <tr class="{{ $i % 2 ? 'alt' : '' }}">
        <td class="sno">{{ $i + 1 }}</td>
        <td>
          <div class="p-name">{{ $row['name'] }}</div>
          @if($row['tare'] > 0)
            <div class="p-code">Tare {{ \App\ProductInventory::qty($row['tare']) }} Kg</div>
          @endif

          @if(!$row['lines'])
            <div class="no-mv">Nothing recorded yet</div>
          @elseif(!$row['tallies'])
            <div class="off">&#9888; LEDGER SAYS {{ $n($row['ledger']) }} &mdash; OFF BY
              {{ $n(abs($row['ledger'] - $row['stock'])) }}</div>
          @endif
        </td>
        <td class="num">
          @if($row['lines'])<span class="mv-in">{{ $n($row['in']) }}</span>@else<span class="mv-no">&mdash;</span>@endif
        </td>
        <td class="num">
          @if($row['lines'] && $row['out'] > 0)<span class="mv-out">{{ $n($row['out']) }}</span>@else<span class="mv-no">&mdash;</span>@endif
        </td>
        <td class="num">
          @if($row['last_move'])<span class="mv-on">{{ $row['last_move']->format('d M Y') }}</span>@else<span class="mv-no">&mdash;</span>@endif
        </td>
        <td class="num">
          <span class="p-qty {{ $row['stock'] > 0 ? '' : 'nil' }}">{{ $n($row['stock']) }}</span>
          <span class="p-u">packs</span>
        </td>
      </tr>
    @empty
      <tr><td colspan="6" class="quiet">No packing type is holding stock today.</td></tr>
    @endforelse

    @if(count($report['types']) > 1)
      <tr class="r-tot">
        <td></td>
        <td>Total packs on shelf</td>
        <td class="num"><span class="tot-fig">{{ $n(array_sum(array_column($report['types'], 'in'))) }}</span></td>
        <td class="num"><span class="tot-fig">{{ $n(array_sum(array_column($report['types'], 'out'))) }}</span></td>
        <td></td>
        <td class="num"><span class="tot-fig">{{ $n($report['total']) }} packs</span></td>
      </tr>
    @endif
  </tbody>
</table>

<div class="note-foot">
  Packing is pooled, so no consignment owns a pack on the shelf and there is nothing to break the
  figure down into. What is shown instead is everything received against each type and everything
  taken out &mdash; which is how the figure was arrived at.<br>
  Generated {{ $report['generated_at']->format('d M Y, g:i a') }} by {{ $report['generated_by'] }}.
</div>

</body>
</html>
