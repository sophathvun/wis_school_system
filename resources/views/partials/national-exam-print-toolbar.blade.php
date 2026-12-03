<style>
    .national-exam-print-toolbar{display:flex;justify-content:flex-end;gap:10px;padding:12px 16px;background:#27395b;font:14px Arial,sans-serif}
    .national-exam-print-toolbar button{padding:9px 18px;border:1px solid #fff;border-radius:8px;background:#fff;color:#27395b;font-weight:600;cursor:pointer}
    @media print{.national-exam-print-toolbar{display:none!important}}
</style>
<nav class="national-exam-print-toolbar" aria-label="Print controls">
    <button type="button" onclick="document.fonts.ready.then(()=>window.print())">Print</button>
    <button type="button" onclick="window.close()">Close</button>
</nav>
