<style>
/* Invoice PDF (dompdf): side-by-side blocks so a short invoice fits one page. Tables lay out reliably in dompdf. */
.invoice {font-size:8.5pt;line-height:1.3}
.invoice p {margin:0 0 1.5pt}
.invoice .brand,.invoice .document,.invoice .parties,.invoice .summary {display:table;width:100%;table-layout:fixed}
.invoice .brand > div,.invoice .document > *,.invoice .parties > div,.invoice .summary > div {display:table-cell;vertical-align:top}
.invoice .brand {padding:0 0 5pt;border-bottom:1pt solid #078375}
.invoice .brand > div {vertical-align:middle}
.invoice .brand .logo {width:22%}
.invoice .brand .logo img {float:none;width:78pt}
.invoice .brand .name {text-align:center}
.invoice .brand .right {width:22%}
.invoice h1 {font-size:13pt;margin:0 0 2pt}
.invoice .document {margin:0;padding:4pt 0;border-bottom:1.5pt solid #10514d}
.invoice .document > * {vertical-align:middle}
.invoice .document h2 {font-size:11pt;margin:0;text-align:center;letter-spacing:2pt;text-transform:uppercase}
.invoice .parties {margin:0;padding:5pt 0 6pt}
.invoice .parties > div {width:58%}
.invoice .parties > .right {width:42%}
.invoice .parties strong {font-size:10pt}
.invoice .label {font-size:7pt;letter-spacing:.6pt;text-transform:uppercase;color:#425c66}
.invoice table {margin-top:0;font-size:7.8pt}
.invoice th,.invoice td {padding:2pt 3pt;line-height:1.2}
.invoice td small {font-size:6.6pt;line-height:1.1;color:#425c66}
.invoice .summary {padding:6pt 0;page-break-inside:avoid}
.invoice .summary > div {width:50%;padding-right:14pt}
.invoice .summary > .amounts {padding:0 0 0 14pt}
.invoice .amounts,.invoice .issue-balance {page-break-inside:auto}
.invoice .amounts p {padding:1.5pt 0;margin:0}
.invoice .amounts .grand {font-size:11pt;margin:2pt 0}
.invoice .amounts > b {display:block;font-size:7.5pt;margin:2pt 0 4pt}
.invoice .issue-balance {margin-top:3pt}
.invoice .issue-balance .label {border:0;margin-top:2pt}
.invoice footer {padding:4pt 0 0;border-bottom:0;page-break-inside:avoid}
.invoice .terms {margin:1pt 0 4pt}
.invoice .signatures {display:table;width:100%;table-layout:fixed;border-collapse:separate;border-spacing:28pt 0;margin-top:26pt}
.invoice .signatures span {display:table-cell;width:50%;padding:2pt 0 0;border-top:.6pt solid #153143;text-align:center;vertical-align:top}
</style>
