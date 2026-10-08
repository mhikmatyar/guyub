@extends('reports.pdf.layout')
@use('App\Support\Format')

@section('title', 'Rekap penghuni '.Format::month($report['month']))
@section('heading', 'Rekap Iuran per Penghuni')
@section('period', Format::month($report['month']).($report['block'] ? ' · Blok '.$report['block'] : ''))
@section('footnote', Format::month($report['month']))

@section('content')
    @if (count($report['rows']) > 0)
        <table class="data">
            <thead>
                <tr>
                    <th style="width: 44px">Rumah</th>
                    <th>Penghuni</th>
                    <th class="num" style="width: 62px">Saldo awal</th>
                    <th class="num" style="width: 62px">Setor</th>
                    <th class="num" style="width: 62px">Kewajiban</th>
                    <th class="num" style="width: 66px">Saldo akhir</th>
                    <th class="num" style="width: 40px">Hari setor</th>
                    <th class="num" style="width: 46px">Tertutup</th>
                    <th class="num" style="width: 54px">Menunggak</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td><b>{{ $row['house'] }}</b></td>
                        <td>{{ $row['resident'] }}</td>
                        <td class="num {{ $row['opening_balance'] < 0 ? 'red' : '' }}">{{ Format::signed($row['opening_balance']) }}</td>
                        <td class="num">{{ Format::number($row['contributed']) }}</td>
                        <td class="num">{{ Format::number($row['obligation']) }}</td>
                        <td class="num {{ $row['closing_balance'] < 0 ? 'red' : ($row['closing_balance'] > 0 ? 'green' : '') }}"><b>{{ Format::signed($row['closing_balance']) }}</b></td>
                        <td class="num">{{ $row['paid_days'] }}</td>
                        <td class="num">{{ $row['covered_days'] }}</td>
                        <td class="num {{ $row['arrears_days'] > 0 ? 'red' : '' }}">{{ $row['arrears_days'] }}</td>
                    </tr>
                @endforeach
                <tr class="strong">
                    <td>Total</td>
                    <td>{{ count($report['rows']) }} penghuni</td>
                    <td class="num">{{ Format::signed($report['totals']['opening_balance']) }}</td>
                    <td class="num">{{ Format::number($report['totals']['contributed']) }}</td>
                    <td class="num">{{ Format::number($report['totals']['obligation']) }}</td>
                    <td class="num">{{ Format::signed($report['totals']['closing_balance']) }}</td>
                    <td class="num">{{ $report['totals']['paid_days'] }}</td>
                    <td class="num">{{ $report['totals']['covered_days'] }}</td>
                    <td class="num">{{ $report['totals']['arrears_days'] }}</td>
                </tr>
            </tbody>
        </table>
    @else
        <p class="muted" style="text-align: center; padding: 30px">Belum ada penghuni yang tercatat di bulan ini.</p>
    @endif

    <p class="note">
        Saldo akhir = saldo awal + setor − kewajiban. "Tertutup" = hari tanpa setoran yang masih tertutup saldo;
        "Menunggak" = hari tanpa setoran saat saldo sudah minus.
    </p>
@endsection
