{{-- Stiker QR rumah (T-69): 3 × 4 stiker per halaman A4, garis putus-putus sebagai batas gunting.
     dompdf tidak mendukung flex/grid, jadi tata letak memakai tabel. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Stiker QR rumah · {{ $tenantName }}</title>
    <style>
        @page { margin: 10mm 9mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; color: #131A15; margin: 0; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        tr { page-break-inside: avoid; }
        td { width: 33.33%; height: 66mm; border: 1px dashed #B9C0B6; text-align: center; vertical-align: middle; padding: 3mm; }
        td.empty { border: none; }
        .qr { width: 44mm; height: 44mm; }
        .code { font-size: 26px; font-weight: bold; line-height: 1.1; margin-top: 1mm; }
        .tenant { font-size: 8px; letter-spacing: 1.5px; text-transform: uppercase; color: #5F6A62; margin-top: 1mm; }
        .hint { font-size: 7px; color: #5F6A62; margin-top: 0.5mm; }
        .none { font-size: 12px; color: #5F6A62; padding-top: 40mm; text-align: center; }
    </style>
</head>
<body>
    @if (count($stickers) === 0)
        <p class="none">Belum ada data rumah{{ $block ? ' di blok '.$block : '' }}.</p>
    @else
        <table>
            @foreach (array_chunk($stickers, 3) as $row)
                <tr>
                    @foreach ($row as $sticker)
                        <td>
                            <img class="qr" src="{{ $sticker['qr'] }}" alt="QR rumah {{ $sticker['code'] }}">
                            <div class="code">{{ $sticker['code'] }}</div>
                            <div class="tenant">{{ $tenantName }}</div>
                            <div class="hint">Jimpitan · scan dengan aplikasi Guyub</div>
                        </td>
                    @endforeach
                    @for ($i = count($row); $i < 3; $i++)
                        <td class="empty"></td>
                    @endfor
                </tr>
            @endforeach
        </table>
    @endif
</body>
</html>
