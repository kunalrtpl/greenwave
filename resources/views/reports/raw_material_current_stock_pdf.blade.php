@php
    /*
     | Raw Material Current Stock, printed.
     |
     | What is in stores as on today: a numbered line per raw material with
     | its total, and the batches making that total up indented underneath.
     |
     | Shaped like the finished-product sheet rather than the packing one,
     | because raw material is held in batches too. Same letterhead and
     | palette as every other printed report, so they read as one set of
     | papers.
     |
     | mPDF notes: tables for all layout — float and flex are unreliable —
     | and `repeat_header` so the column heads come back on every page.
     */
    $logoCache = public_path('images/greenwave-logo-b64.txt');
    $logoB64   = file_exists($logoCache) ? file_get_contents($logoCache) : null;

    // Trailing zeros off, thousands separated. 1000.000 → 1,000.
    $kg = function ($value) {
        $value = round((float) $value, 3);

        return number_format($value, (floor(abs($value)) == abs($value)) ? 0 : 3);
    };

    $day = function ($value) {
        if (empty($value)) { return null; }

        try { return \Carbon\Carbon::parse($value)->format('d M Y'); }
        catch (\Exception $e) { return null; }
    };
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Raw Material Current Stock</title>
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
  td.tile-lead { background:#eef6f1; border-color:#9ecdb2; }
  .t-k { font-size:6.8px; font-weight:bold; color:#8a9a91;
         letter-spacing:1.1px; text-transform:uppercase; }
  .t-v { font-size:16px; font-weight:bold; color:#14241c; margin-top:4px; }
  .t-v.pos { color:#2f6f4b; }
  .t-u { font-size:7px; font-weight:normal; color:#8a9a91; }
  .t-n { font-size:6.8px; color:#9aa8a1; margin-top:2px; }

  /* ── Section heading ───────────────────────────────────────────── */
  .sec { margin-top:17px; margin-bottom:6px; }
  .sec-t { font-size:9.5px; font-weight:bold; color:#14241c;
           letter-spacing:1.3px; text-transform:uppercase; }
  .sec-s { font-size:7.2px; color:#9aa8a1; margin-top:2px; }

  /* ── The register ──────────────────────────────────────────────── */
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

  /* The batch strip under each product. The rule sits on the first cell
     rather than on a wrapper: a div's border-left leaks onto the siblings
     that follow it in mPDF. */
  table.bch { width:100%; border-collapse:collapse; }
  table.bch td { border:none; padding:1.5px 0; font-size:7.8px; vertical-align:middle; }
  table.bch td.tg { width:30px; }
  table.bch td.bn { padding-left:0;
                    font-weight:bold; color:#14241c; }
  table.bch td.on { width:56px; color:#9aa8a1; font-size:7.2px; }
  table.bch td.bq { width:62px; text-align:right; color:#3a4a42; font-weight:bold; }

  .tag { font-size:6.2px; font-weight:bold; letter-spacing:0.5px;
         padding:1.5px 4px; border:0.6px solid #cfe0f2;
         background:#e9f1fa; color:#1f5e9a; }
  .tag.ok    { background:#e8f3ec; color:#1a6b3c; border-color:#bfdfcc; }
  .tag.loose { background:#fdf4e3; color:#8a6d1f; border-color:#ead9b0; }

  td.bn.loose { color:#8a6d1f; font-weight:normal; }

  .no-bch { font-size:7.2px; color:#9aa8a1; margin-top:5px; }

  tr.r-tot td { background:#1a3b29; color:#ffffff; font-weight:bold;
                border:0.6px solid #1a3b29; font-size:9px; }
  .tot-fig { color:#ffffff; font-weight:bold; font-size:10.5px; }

  .quiet { text-align:center; color:#8a9a91; padding:16px 8px; font-size:8.5px; }

  .note-foot { margin-top:12px; font-size:7.2px; color:#9aa8a1; line-height:1.7; }
  .key { margin-top:10px; font-size:7.2px; color:#8a9a91; }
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
      <div class="lh-title">Raw Material Current Stock</div>
      <div class="lh-kicker">Raw Material &bull; Confidential</div>
    </td>
  </tr>
</table>
<div class="rule-a"></div>
<div class="rule-b"></div>

{{-- ── Subject ───────────────────────────────────────────────────── --}}
@php
    $lead = count($report['materials']) === 1 ? $report['materials'][0] : null;
@endphp
<table class="subject">
  <tr>
    <td>
      <div class="pname">{{ $lead ? $lead['name'] : 'All Raw Material' }}</div>
      <div class="pcode">
        {{ $lead ? $lead['code'] : 'Every raw material holding stock today' }}
      </div>
    </td>
    <td>
      <div class="asat-lbl">As On</div>
      <div class="asat-val">{{ $report['as_on']->format('d M Y') }}</div>
    </td>
  </tr>
</table>

{{-- ── The three figures ─────────────────────────────────────────── --}}
<table class="tiles">
  <tr>
    <td class="tile-lead">
      <div class="t-k">Stock In Stores</div>
      <div class="t-v pos">{{ $kg($report['total']) }} <span class="t-u">Kg</span></div>
      <div class="t-n">as on {{ $report['as_on']->format('d M Y') }}</div>
    </td>
    <td>
      <div class="t-k">Raw Materials</div>
      <div class="t-v">{{ count($report['materials']) }}</div>
      <div class="t-n">{{ $report['single'] ? 'the one selected' : 'holding stock today' }}</div>
    </td>
    <td>
      <div class="t-k">Batches</div>
      <div class="t-v">{{ $report['batch_count'] }}</div>
      <div class="t-n">with quantity left in them</div>
    </td>
  </tr>
</table>

{{-- ── The register ──────────────────────────────────────────────── --}}
<div class="sec">
  <div class="sec-t">Stock Register</div>
  <div class="sec-s">Each material's total, with the batches it is sitting in underneath</div>
</div>

<table class="reg" repeat_header="1">
  <thead>
    <tr>
      <th width="7%" style="text-align:center">S.No.</th>
      <th width="29%">Raw Material</th>
      <th width="41%">Held Against</th>
      <th width="23%" class="num">Stock (Kg)</th>
    </tr>
  </thead>
  <tbody>
    @forelse($report['materials'] as $i => $row)
      <tr class="{{ $i % 2 ? 'alt' : '' }}">
        <td class="sno">{{ $i + 1 }}</td>
        <td>
          <div class="p-name">{{ $row['name'] }}</div>
          <div class="p-code">{{ $row['code'] }}</div>
        </td>
        <td>
          @if(count($row['batches']) || $row['unbatched'] != 0)
            <table class="bch">
              @foreach($row['batches'] as $batch)
                <tr>
                  <?php $approved = $batch['status'] === 'QC Approved'; ?>
                  <td class="tg"><span class="tag {{ $approved ? 'ok' : '' }}">{{ $approved ? 'QC' : 'NEW' }}</span></td>
                  <td class="bn">{{ $batch['batch_no'] }}</td>
                  <td class="on">{{ $day($batch['received_on']) }}</td>
                  <td class="bq">{{ $kg($batch['qty']) }} Kg</td>
                </tr>
              @endforeach

              @if($row['unbatched'] != 0)
                {{-- Shown rather than absorbed into the total: a storeman who
                     cannot find this on the floor needs to know it was never
                     held against a batch. --}}
                <tr>
                  <td class="tg"><span class="tag loose">&mdash;</span></td>
                  <td class="bn loose" colspan="2">Not held against any batch</td>
                  <td class="bq">{{ $kg($row['unbatched']) }} Kg</td>
                </tr>
              @endif
            </table>
          @else
            <div class="no-bch">No batches holding stock.</div>
          @endif
        </td>
        <td class="num">
          <span class="p-qty {{ $row['stock'] > 0 ? '' : 'nil' }}">{{ $kg($row['stock']) }}</span>
          <span class="p-u">Kg</span>
        </td>
      </tr>
    @empty
      <tr><td colspan="4" class="quiet">No raw material is holding stock today.</td></tr>
    @endforelse

    @if(count($report['materials']) > 1)
      <tr class="r-tot">
        <td></td>
        <td>Total stock in stores</td>
        <td></td>
        <td class="num"><span class="tot-fig">{{ $kg($report['total']) }} Kg</span></td>
      </tr>
    @endif
  </tbody>
</table>

<div class="key">
  <span class="tag ok">QC</span> passed internal QC &nbsp;&nbsp;
  <span class="tag">NEW</span> received, not yet approved
</div>

<div class="note-foot">
  Stock is the figure the material holds today. Where the batches under it do not add up to that
  figure, the difference is carried on its own line &mdash; stock entered as an opening balance,
  or moved before the raw material ledger existed, was never held against one.<br>
  Generated {{ $report['generated_at']->format('d M Y, g:i a') }} by {{ $report['generated_by'] }}.
</div>

</body>
</html>
