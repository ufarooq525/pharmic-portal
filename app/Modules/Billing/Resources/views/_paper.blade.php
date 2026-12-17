<style>
    @page { size: Letter portrait; margin: 12mm; }
    * { box-sizing: border-box }
    body { margin:0; background:#edf3f4; color:#15252b; font:14px/1.4 Arial, sans-serif; font-variant-numeric:tabular-nums }
    .toolbar,.paper { max-width:960px; margin:20px auto }
    .toolbar { display:flex; justify-content:end; align-items:center; padding:0 12px; gap:8px }
    .toolbar a { color:#075951; background:white; border:1px solid #a4c5c2; border-radius:10px; font-weight:bold; text-decoration:none; padding:11px 14px }
    @media screen and (max-width:640px) {
        .toolbar { display:grid; grid-template-columns:1fr 1.5fr; gap:6px; margin:6px auto; text-align:center }
        .toolbar :is(a,button) { min-height:40px; padding:9px 6px }
        .toolbar [data-share-pdf] { grid-column:1/-1 }
        .paper .brand img { display:block; margin:auto; max-height:32px }
        .paper .brand { gap:4px }
    }
    button { border:0; border-radius:10px; background:#096e66; color:white; font:inherit; font-weight:bold; padding:12px 20px; cursor:pointer }
    .paper { padding:32px; background:white; border-radius:14px; box-shadow:0 8px 24px #162b3512; overflow-wrap:anywhere }
    .brand,.document,.parties,.summary,.signatures { display:grid; align-items:center; gap:16px; grid-template-columns:1fr 1fr }
    .brand,.document { grid-template-columns:1fr 2fr 1fr; text-align:center }
    .brand img { max-width:100%; max-height:72px }
    h1,h2,p { margin:0 }
    h1 { font-size:1.5em }
    h2 { font-size:1.2em; text-transform:uppercase; letter-spacing:.1em; border:1.5px solid; padding:4px 8px; justify-self:center }
    .document { border-bottom:2px solid; margin-top:15px; padding-bottom:10px }
    .document small { display:block; letter-spacing:.09em }
    .parties,.summary { align-items:start; padding:14px 0 }
    .right,.amounts { text-align:right }
    .label { text-transform:uppercase; letter-spacing:.1em; font-size:.85em; font-weight:bold; color:#435a61 }
    table { width:100%; border-collapse:collapse; text-align:right; font-size:.92em }
    th,td { padding:7px 4px; white-space:nowrap }
    th { border-block:1.5px solid; font-size:.92em; background:#f2f6f7 }
    td { border-bottom:1px solid #bbc8cb; vertical-align:top }
    .item { white-space:normal; text-align:left; min-width:96px; max-width:200px }
    small { display:block; color:#43545c; font-size:.9em }
    .amounts p { display:flex; justify-content:space-between; gap:10px; margin-bottom:3px }
    .amounts .grand { font-size:1.16em; border-top:2px solid; padding-top:4px; font-weight:700 }
    .issue-balance { border-top:1px solid; margin-top:10px; padding-top:8px }
    .issue-balance p:last-child { font-weight:700 }
    .item small { overflow-wrap:anywhere }
    footer { border-top:1px solid; padding-top:10px; font-size:.92em; margin-top:35px }
    .terms { white-space:pre-line; margin:4px 0 12px }
    .signatures { margin-top:40px; gap:22%; text-align:center }
    .signatures span { border-top:1px solid; padding-top:5px }
    @media screen and (max-width:850px) {
        .paper { padding:12px 16px; margin:0; border-radius:0 }
        .brand { grid-template-columns:1fr; gap:6px }
        .brand img { max-width:145px }
        .document { grid-template-columns:1fr 1fr }
        .document h2 { grid-column:1/-1; grid-row:1 }
        .parties,.summary { grid-template-columns:1fr }
        .parties .right { text-align:left }
        table,tbody { display:block }
        thead { display:none }
        tr { display:grid; grid-template-columns:1fr 1fr; gap:4px 12px; border-top:2px solid; padding:8px 0 }
        td { display:flex; align-items:baseline; flex-wrap:wrap; justify-content:space-between; padding:5px 0 }
        td small { width:100% }
        .item { grid-column:1/-1; display:block; max-width:none; font-size:1.13em }
        td[data-title]::before { content:attr(data-title); color:#43545c }
    }
    @media print {
        body { background:white; font-size:9.5pt; color:black }
        .toolbar { display:none }
        .paper { margin:0; padding:0; max-width:none; box-shadow:none }
        .short { display:flex; flex-direction:column; min-height:249mm }
        .short footer { margin-top:auto }
        table { font-size:8.4pt }
        th,td { padding:5px 3px }
        .item { min-width:70px }
        thead { display:table-header-group }
        tr,.summary,footer,.signatures { break-inside:avoid }
        .brand img { max-height:16mm }
    }
</style>
