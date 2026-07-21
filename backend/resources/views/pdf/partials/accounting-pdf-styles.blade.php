@include('pdf.partials.page-margins-accounting')
body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #111; line-height: 1.25; }
.acct-header { text-align: center; margin-bottom: 6px; }
.doc-title { font-size: 11px; font-weight: bold; line-height: 1.2; margin-bottom: 3px; text-transform: uppercase; }
.logo-wrap { margin: 2px 0; }
.company-logo { display: block; margin: 0 auto; max-height: 22px; width: auto; }
.entity-name { font-size: 10px; font-weight: bold; line-height: 1.2; margin-top: 2px; }
.party-block { margin-top: 4px; }
.party-name { font-size: 10px; font-weight: bold; line-height: 1.2; }
.detail-line { color: #444; font-size: 7.5px; line-height: 1.2; margin-top: 1px; }
.period-line { font-size: 8px; color: #333; margin-top: 5px; margin-bottom: 4px; line-height: 1.2; }
.right { text-align: right; }
.center { text-align: center; }
.row-alt { background-color: #F5F5F5; }
.row-opening,
.row-closing,
.row-totals { background-color: #fff; }
table.data { width: 100%; border-collapse: collapse; table-layout: fixed; }
table.data thead { display: table-header-group; }
table.data tbody tr { page-break-inside: avoid; }
.closing-note { margin-top: 6px; font-size: 9px; font-weight: bold; }
.summary { margin-top: 8px; width: 100%; }
.summary td { border: none; padding: 2px 0; }
