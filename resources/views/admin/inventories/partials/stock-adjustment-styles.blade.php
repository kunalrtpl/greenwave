{{--
   The Stock Adjustment look, shared by both of its tabs.

   Finished-product batches and packing material are written down on the
   same screen and must look the same doing it, so the styling lives here
   rather than in either page. Scoped by class — .adj for the page,
   .adj-dialog for the write-off box, .adj-ledger for the history — because
   two pages cannot share an id.
--}}
<style>
/* ══════════════ Stock Adjustment ══════════════
   Stores writing a batch down. The list is the batches Add Incoming Material
   created; the two things a row can do are take stock off it and show
   everything that has ever happened to it.

   Only ever takes stock out. Putting stock in is Add Incoming Material's
   job, and a screen that did both would make a stock figure into whatever
   somebody last typed. */

.adj{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

.adj .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}
.adj .sdx-cb{padding:0}
.adj .sdx-cb.filters{padding:18px 22px}

.adj .sa-filters{display:grid;grid-template-columns:1.3fr 1fr 1fr auto;gap:14px 16px;align-items:end}
.adj .sa-filters .btns{display:flex;gap:8px}
@media(max-width:900px){.adj .sa-filters{grid-template-columns:1fr}}

/* ── The table ── */
.adj table.sa-table{width:100%;border-collapse:separate;border-spacing:0;margin:0}
.adj table.sa-table>thead>tr>th{
   background:#f4f6f5;font-size:11px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
   color:var(--muted);padding:11px 16px;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line);text-align:left;white-space:nowrap}
.adj table.sa-table>thead>tr>th:last-child{border-right:none}
.adj table.sa-table>tbody>tr>td{
   padding:12px 16px;border-bottom:1px solid var(--line2);border-right:1px solid var(--line2);
   font-size:13px;vertical-align:middle;background:#fff}
.adj table.sa-table>tbody>tr>td:last-child{border-right:none}
.adj table.sa-table>tbody>tr:hover>td{background:var(--gsoft2)}
.adj table.sa-table>tbody>tr:last-child>td{border-bottom:none}

.adj .sa-date{font-weight:600;color:var(--ink);line-height:1.3;white-space:nowrap}
.adj .sa-name{font-weight:600;color:var(--ink);line-height:1.35}
.adj .sa-sub{font-size:11px;color:var(--muted);margin-top:2px}
.adj .sa-batch{font-family:var(--mono);font-size:13px;font-weight:700;color:var(--ink)}
.adj .sa-qty{font-family:var(--mono);font-size:15px;font-weight:700;color:var(--gd);line-height:1.2}
.adj .sa-qty.spent{color:var(--muted)}
.adj .sa-unit{font-size:10.5px;font-weight:600;color:var(--muted)}
.adj .sa-bar{height:4px;border-radius:4px;background:var(--line);overflow:hidden;margin:6px 0 3px;max-width:120px}
.adj .sa-bar>i{display:block;height:100%;background:var(--g)}
.adj .sa-acts{display:flex;gap:7px;flex-wrap:wrap}
/* The two things this screen writes down. One screen, because it is one
   job; two tabs, because batches and bags are not alike. */
.adj .adj-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:16px;
   border-bottom:1px solid var(--line);padding-bottom:10px}
.adj .adj-tabs a{display:inline-flex;align-items:center;gap:8px;padding:8px 15px;border-radius:9px;
   font-size:13.5px;font-weight:600;color:var(--ink2);text-decoration:none;
   border:1.4px solid transparent;transition:background-color .15s,color .15s,border-color .15s}
.adj .adj-tabs a:hover{background:#f4f6f5;color:var(--ink)}
.adj .adj-tabs a.on{background:var(--gsoft);color:var(--gd);border-color:#cfe6d8}

.adj .sa-empty{padding:44px 24px;text-align:center;color:var(--muted);font-size:13px}

/* ── Pagination ── */
.adj .sa-pager{padding:14px 22px;border-top:1px solid var(--line2);
   display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.adj .sa-pager .count{font-size:12.5px;color:var(--muted)}
.adj .sa-pager .pagination{margin:0}
.adj .sa-pager .pagination>li>a,.adj .sa-pager .pagination>li>span{
   border:1px solid var(--line);color:var(--ink2);font-size:12.5px;padding:5px 11px;margin-left:4px;border-radius:7px!important}
.adj .sa-pager .pagination>li>a:hover{background:var(--gsoft);border-color:#cfe6d8;color:var(--gd)}
.adj .sa-pager .pagination>.active>a,.adj .sa-pager .pagination>.active>span,
.adj .sa-pager .pagination>.active>a:hover,.adj .sa-pager .pagination>.active>span:hover{
   background:var(--g);border-color:var(--g);color:#fff}
.adj .sa-pager .pagination>.disabled>span{color:#c3ccc7;background:#fafbfa}

/* ── Dialogs ── */
.adj-dialog .modal-dialog{width:520px;max-width:calc(100% - 20px)}
.adj-ledger .modal-dialog{width:820px;max-width:calc(100% - 20px)}
.adj-dialog .modal-content,.adj-ledger .modal-content{
   border:none;border-radius:12px;overflow:hidden;box-shadow:0 18px 50px rgba(20,36,28,.18)}
.adj-dialog .modal-header,.adj-ledger .modal-header{padding:16px 22px;border-bottom:1px solid #eef2f0}
.adj-dialog .modal-title,.adj-ledger .modal-title{font-size:15px;font-weight:700;color:#14241c;margin:0}
.adj-dialog .modal-header .close,.adj-ledger .modal-header .close{margin-top:2px;opacity:.45}
.adj-dialog .modal-body{padding:22px}
.adj-ledger .modal-body{padding:0;max-height:70vh;overflow:auto}
.adj-dialog .modal-footer,.adj-ledger .modal-footer{padding:14px 22px;border-top:1px solid #eef2f0}
.adj-dialog .sdx-f{margin-bottom:16px}
.adj-dialog .sdx-f:last-child{margin-bottom:0}
.adj-dialog .sdx-two{display:grid;grid-template-columns:1fr 1fr;gap:16px 18px}
@media(max-width:520px){.adj-dialog .sdx-two{grid-template-columns:1fr}}

/* ── The history panel ──
   Drawn as a ledger, the way a balance sheet reads: one ruled row per
   movement, money columns right-aligned in a fixed-width face so the digits
   line up, a totals rule, and a closing balance under a double line. The
   closing figure is the batch's own remaining_stock — if the two ever
   disagree, something moved stock without recording it. */

.adj-ledger .sa-top{display:flex;align-items:baseline;gap:10px;flex-wrap:wrap;
   padding:14px 22px;background:#fbfcfb;border-bottom:1px solid #e6ebe8}
.adj-ledger .sa-top .p{font-size:14px;font-weight:700;color:#14241c}
.adj-ledger .sa-top .s{font-size:11.5px;color:#7b8a82}

.adj-ledger .sa-wrap{padding:18px 22px 22px}
.adj-ledger table.sa-led{width:100%;border-collapse:collapse;
   border:1.4px solid #cfd8d3;background:#fff;table-layout:fixed}
.adj-ledger table.sa-led th,
.adj-ledger table.sa-led td{border:1px solid #d9e0dc;padding:9px 12px;
   font-size:12.5px;color:#3a4a42;vertical-align:top}
.adj-ledger table.sa-led thead th{background:#eef2f0;font-size:10.5px;font-weight:700;
   letter-spacing:.5px;text-transform:uppercase;color:#55636d;text-align:left;
   border-bottom:1.4px solid #cfd8d3;white-space:nowrap}
.adj-ledger table.sa-led thead th.n{text-align:right}
.adj-ledger table.sa-led tbody tr:hover td{background:#f7faf8}

.adj-ledger table.sa-led .dt{white-space:nowrap;color:#14241c;font-weight:600}
.adj-ledger table.sa-led .pt{font-weight:600;color:#14241c;line-height:1.4}
.adj-ledger table.sa-led .pn{font-size:11px;color:#7b8a82;margin-top:3px;line-height:1.45}
.adj-ledger table.sa-led .n{text-align:right;white-space:nowrap;
   font-family:'JetBrains Mono',Menlo,Consolas,monospace}
.adj-ledger table.sa-led .n.pos{color:#1f7a44;font-weight:700}
.adj-ledger table.sa-led .n.neg{color:#d14343;font-weight:700}
/* The unit, kept quiet so the figure still reads first. */
.adj-ledger table.sa-led .sa-u{font-size:10px;font-weight:600;color:#9aa8a1;margin-left:3px}
.adj-ledger table.sa-led .n.pos .sa-u{color:#6f9e82}
.adj-ledger table.sa-led .n.neg .sa-u{color:#d8a0a0}
.adj-ledger table.sa-led .n.bal{color:#14241c;font-weight:700;background:#fbfcfb}
.adj-ledger table.sa-led .nil{color:#c3ccc7}

/* The two rules an accounts sheet closes on.
   Named sa-close, not close: Bootstrap owns .close for the dismiss button in
   a modal header and floats it right, which collapsed this row to 9px. */
.adj-ledger table.sa-led tr.tot td{background:#eef2f0;font-weight:700;color:#14241c;
   border-top:1.4px solid #cfd8d3}
.adj-ledger table.sa-led tr.sa-close td{background:#f1f8f3;font-weight:700;color:#155e34;
   border-top:3px double #1f7a44;font-size:13px}
.adj-ledger table.sa-led tr.sa-close td.n{font-family:'JetBrains Mono',Menlo,Consolas,monospace;
   font-size:15px}

.adj-ledger .sa-foot{display:flex;align-items:center;justify-content:space-between;gap:12px;
   flex-wrap:wrap;margin-top:10px;font-size:11px;color:#7b8a82}
.adj-ledger .sa-tally{color:#1f7a44;font-weight:600}
.adj-ledger .sa-tally.off{color:#d14343}
.adj-ledger .sa-none{padding:40px;text-align:center;color:#7b8a82;font-size:13px}

/* Undo sits in the particulars cell, on the write-off it would take back. */
.adj-ledger .sa-undo{display:inline-flex;align-items:center;gap:5px;margin-top:6px;
   padding:3px 9px;border-radius:6px;background:#fdeceb;color:#d14343;border:1px solid #f3c9c6;
   text-decoration:none;font-size:11px;font-weight:600;
   transition:background-color .15s,color .15s}
.adj-ledger .sa-undo:hover{background:#d14343;color:#fff;border-color:#d14343}
.adj-ledger .sa-undo.busy{opacity:.5;pointer-events:none}
.adj-ledger .sa-was{display:inline-block;margin-top:6px;padding:3px 9px;border-radius:6px;
   background:#eef2f0;color:#7b8a82;font-size:11px;font-weight:600}
.adj-ledger .sa-uerr{font-size:11px;color:#d14343;margin-top:5px;font-weight:600}

/* The confirm step. Drawn inside the row rather than as a second modal:
   Bootstrap stacks backdrops badly, and asking right where the action is
   keeps the line being undone in view while the question is answered. */
.adj-ledger .sa-ask{margin-top:8px;border:1.4px solid #f3c9c6;background:#fdeceb;
   border-radius:8px;padding:10px 12px}
.adj-ledger .sa-ask .q{font-size:12px;font-weight:700;color:#b93636;line-height:1.45}
.adj-ledger .sa-ask .d{font-size:11px;color:#8a5f5c;margin-top:3px;line-height:1.45}
.adj-ledger .sa-ask .b{display:flex;gap:7px;margin-top:9px}
.adj-ledger .sa-ask .b a{display:inline-flex;align-items:center;gap:5px;padding:5px 11px;
   border-radius:6px;font-size:11.5px;font-weight:600;text-decoration:none;cursor:pointer}
.adj-ledger .sa-ask .b .yes{background:#d14343;color:#fff;border:1px solid #d14343}
.adj-ledger .sa-ask .b .yes:hover{background:#b93636}
.adj-ledger .sa-ask .b .no{background:#fff;color:#55636d;border:1px solid #e6ebe8}
.adj-ledger .sa-ask .b .no:hover{border-color:#c6d2cc;color:#14241c}
.adj-ledger .sa-ask.busy{opacity:.55;pointer-events:none}
.adj-ledger tr.gone .pt,.adj-ledger tr.gone .n{text-decoration:line-through;opacity:.55}

@media(max-width:900px){
   .adj{padding:16px}
   .adj .sdx-head{flex-direction:column}
}

/* ── Download PDF, up in the ledger popup's header ──
   Beside the close cross, where the eye already is when the sheet has been
   read — not at the bottom, past the footer rule. Close stays below.

   The header is a flex row so the floated .close lands after the button
   rather than on top of it, and so the title takes the slack between them.

   Dead while the ledger is still loading and whenever there is nothing on
   it, so the button never hands back an empty sheet. Shared by both tabs. */
.adj-ledger .modal-header{display:flex;align-items:center;gap:12px}
.adj-ledger .modal-header .modal-title{flex:1;margin:0;min-width:0}
.adj-ledger .modal-header .close{float:none;margin:0;order:3;flex:0 0 auto;line-height:1}
.adj-ledger .modal-footer{text-align:right}

.adj-ledger .lg-pdf{order:2;flex:0 0 auto;
   display:inline-flex;align-items:center;gap:7px;padding:6px 13px;border-radius:7px;
   background:#155e34;border:1px solid #155e34;color:#fff;font-size:12px;font-weight:600;
   text-decoration:none;white-space:nowrap;transition:background-color .15s,border-color .15s}
.adj-ledger .lg-pdf:hover,.adj-ledger .lg-pdf:focus{background:#1f7a44;border-color:#1f7a44;
   color:#fff;text-decoration:none}
.adj-ledger .lg-pdf i{font-size:11.5px}
.adj-ledger .lg-pdf.off{background:#f4f6f5;border-color:#e6ebe8;color:#b6c0ba;
   pointer-events:none;cursor:not-allowed}
</style>
