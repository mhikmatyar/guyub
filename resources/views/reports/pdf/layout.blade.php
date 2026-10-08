{{-- Kerangka PDF laporan (mockup v2 L1). dompdf tidak mendukung flex/grid, jadi tata letak memakai tabel. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    <style>
        @page { margin: 16mm 14mm 16mm 14mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #131A15; margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        .kop td { vertical-align: top; padding: 0 0 12px 0; }
        .kop { border-bottom: 1px solid #E4E7E1; margin-bottom: 16px; }
        .eyebrow { font-size: 9px; letter-spacing: 2px; text-transform: uppercase; color: #5F6A62; }
        h1 { font-size: 22px; margin: 4px 0 2px 0; }
        h2 { font-size: 13px; margin: 16px 0 6px 0; }
        .period { font-size: 12px; color: #5F6A62; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 10px; font-size: 9px; font-weight: bold; }
        .badge-open { background: #F0F2EE; color: #5F6A62; }
        .badge-closed { background: #E6F2EB; color: #17603D; }
        .badge-revised { background: #FDF3E1; color: #9A5B00; }
        .data { border: 1px solid #E4E7E1; }
        .data th { background: #1F5C3F; color: #ffffff; font-weight: bold; text-align: left; padding: 7px 8px; }
        .data td { padding: 5px 8px; border-bottom: 1px solid #E4E7E1; vertical-align: top; }
        .data tr { page-break-inside: avoid; }
        .num { text-align: right; white-space: nowrap; }
        .strong td, .strong th { font-weight: bold; background: #F4F5F2; }
        .out td { color: #B42318; }
        .night td { color: #5F6A62; font-style: italic; }
        .red { color: #B42318; }
        .green { color: #17603D; }
        .muted { color: #5F6A62; }
        .warn { color: #9A5B00; }
        .box { border: 1px solid #E4E7E1; padding: 10px 12px; }
        .box td { padding: 3px 0; }
        .box .label { font-size: 8px; letter-spacing: 2px; text-transform: uppercase; color: #5F6A62; padding-bottom: 6px; }
        .total-line td { border-top: 1px dashed #D3D8D0; padding-top: 6px; font-weight: bold; font-size: 11px; }
        .sign { margin-top: 28px; page-break-inside: avoid; }
        .sign td { text-align: center; width: 50%; }
        .sign .name { display: inline-block; min-width: 170px; border-top: 1px solid #131A15; padding-top: 5px; margin-top: 54px; font-weight: bold; }
        .footer { position: fixed; bottom: -9mm; left: 0; right: 0; font-size: 8px; color: #5F6A62; border-top: 1px solid #E4E7E1; padding-top: 4px; }
        .small { font-size: 8px; }
        .note { font-size: 9px; color: #5F6A62; line-height: 1.5; margin-top: 8px; }
    </style>
    @stack('styles')
</head>
<body>
    <div class="footer">
        <table><tr>
            <td>dihitung otomatis dari transaksi · guyub · dicetak {{ $printedAt }}</td>
            <td class="num">@yield('footnote')</td>
        </tr></table>
    </div>

    <table class="kop"><tr>
        @if ($logo)
            <td style="width: 54px"><img src="{{ $logo }}" alt="" style="width: 44px; height: 44px;"></td>
        @endif
        <td>
            <div class="eyebrow">{{ $tenantName }}</div>
            <h1>@yield('heading')</h1>
            <div class="period">@yield('period')</div>
        </td>
        <td class="num" style="width: 34%">
            @isset($report['closing'])
                @php $closing = $report['closing']; @endphp
                @if (! $closing['closed'])
                    <span class="badge badge-open">Belum tutup buku</span>
                @elseif ($closing['revised'])
                    <span class="badge badge-revised">Tutup buku · {{ \App\Support\Format::date($closing['closed_at']) }} · direvisi</span>
                @else
                    <span class="badge badge-closed">Tutup buku · {{ \App\Support\Format::date($closing['closed_at']) }}</span>
                @endif
            @endisset
        </td>
    </tr></table>

    @yield('content')
</body>
</html>
