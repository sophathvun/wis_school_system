<!doctype html>
<html lang="km">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        @font-face{font-family:contract-body;src:url('data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/khmer/KhmerOSsiemreap.ttf'))) }}') format('truetype')}
        *{box-sizing:border-box}body{margin:0;background:#eef2f7;color:#172033;font:14px/1.8 contract-body,Arial,sans-serif}
        .contract-toolbar{max-width:210mm;margin:20px auto;padding:16px 20px;background:#fff;border:1px solid #dce3ef;border-radius:14px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
        .contract-toolbar small{display:block;color:#66758a}.contract-toolbar button{padding:10px 18px;border:1px solid #ced8e7;border-radius:10px;background:#fff;color:#26364f;cursor:pointer}.contract-toolbar button:first-child{background:#3b70c6;color:#fff;border-color:#3b70c6}
        .contract-sheet{width:210mm;height:297mm;padding:10mm;margin:0 auto 24px;background:#fff;box-shadow:0 5px 24px #182a461a;break-inside:avoid}
        .contract-sheet img{display:block;width:100%;height:100%;object-fit:contain;object-position:center top}
        @page{size:A4 portrait;margin:0}
        @media print{body{background:#fff}.contract-toolbar{display:none}.contract-sheet{margin:0;box-shadow:none}}
        @media screen and (max-width:820px){.contract-toolbar{margin:12px}.contract-sheet{width:calc(100% - 24px);height:auto;aspect-ratio:210/297;padding:4.76%;margin:0 12px 20px}.contract-sheet img{height:auto;max-height:100%;object-fit:contain}}
    </style>
</head>
<body>
    <header class="contract-toolbar"><div><strong>{{ $title }}</strong><small>Blank form · A4 portrait · Complete and sign by hand</small></div><div><button type="button" data-contract-print>Print</button> <button type="button" data-contract-close>Close</button></div></header>
    <main class="contract-sheet"><img src="{{ $image }}" alt="{{ $title }} — blank form"></main>
    <script>
        document.querySelector('[data-contract-print]').addEventListener('click',async()=>{await document.fonts.ready;await document.querySelector('.contract-sheet img').decode();window.print();});
        document.querySelector('[data-contract-close]').addEventListener('click',()=>window.close());
    </script>
</body>
</html>
