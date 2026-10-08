@extends('reports.pdf.layout')
@use('App\Support\Format')
@php $cash = $report['cash']; @endphp

@section('title', 'Laporan tahunan '.$report['year'])
@section('heading', 'Laporan Tahunan Jimpitan')
@section('period', 'Tahun '.$report['year'].' · sampai '.Format::date($report['through']).($report['block'] ? ' · Blok '.$report['block'] : ''))
@section('footnote', 'Tahun '.$report['year'])

@push('styles')
    <style>
        .matrix th, .matrix td { padding: 4px 4px; font-size: 7.5px; }
        .matrix .cell { line-height: 1.35; }
    </style>
@endpush

@section('content')
    <h2 style="margin-top: 0">Kas tahunan</h2>

    <table style="page-break-inside: avoid"><tr>
        <td style="width: 32%; vertical-align: top">
            <table class="box">
                <tr><td colspan="2" class="label">Saldo awal &amp; pemasukan</td></tr>
                <tr><td>Saldo kas awal tahun</td><td class="num"><b>{{ Format::rupiah($cash['opening']) }}</b></td></tr>
                @if ($cash['opening_entries'] > 0)
                    <tr><td>Saldo awal saat mulai pakai</td><td class="num"><b>{{ Format::rupiah($cash['opening_entries']) }}</b></td></tr>
                @endif
                <tr><td>Jimpitan lewat ronda</td><td class="num green"><b>{{ Format::rupiah($cash['patrol_deposits']) }}</b></td></tr>
                <tr><td>Setoran langsung</td><td class="num green"><b>{{ Format::rupiah($cash['direct_deposits']) }}</b></td></tr>
                @if ($cash['loan_disbursements'] > 0)
                    <tr><td>Pinjaman masuk kas</td><td class="num"><b>{{ Format::rupiah($cash['loan_disbursements']) }}</b></td></tr>
                @endif
                @if ($cash['other_in'] > 0)
                    <tr><td>Koreksi masuk</td><td class="num"><b>{{ Format::rupiah($cash['other_in']) }}</b></td></tr>
                @endif
                <tr class="total-line"><td>Total masuk</td><td class="num">{{ Format::rupiah($cash['total_in']) }}</td></tr>
            </table>
        </td>
        <td style="width: 1.5%"></td>
        <td style="width: 32%; vertical-align: top">
            <table class="box">
                <tr><td colspan="2" class="label">Penggunaan dana &amp; saldo akhir</td></tr>
                @foreach ($cash['expenses'] as $item)
                    <tr><td>{{ $item['name'] }} <span class="muted">· {{ $item['percent'] }}%</span></td><td class="num red"><b>{{ Format::rupiah($item['amount']) }}</b></td></tr>
                @endforeach
                @if (count($cash['expenses']) === 0)
                    <tr><td colspan="2" class="muted">Belum ada pengeluaran tahun ini.</td></tr>
                @endif
                @if ($cash['other_out'] > 0)
                    <tr><td>Koreksi keluar</td><td class="num"><b>{{ Format::rupiah($cash['other_out']) }}</b></td></tr>
                @endif
                <tr class="total-line"><td>Total keluar</td><td class="num">{{ Format::rupiah($cash['total_out']) }}</td></tr>
                <tr><td><b>Saldo kas akhir</b></td><td class="num"><b>{{ Format::rupiah($cash['closing']) }}</b></td></tr>
                @foreach ($cash['loans'] as $loan)
                    <tr class="warn"><td>Sisa pinjaman ke {{ $loan['lender'] }}</td><td class="num"><b>{{ Format::rupiah($loan['outstanding']) }}</b></td></tr>
                @endforeach
            </table>
        </td>
        <td style="width: 1.5%"></td>
        <td style="width: 33%; vertical-align: top">
            <table class="data">
                <thead><tr><th>Bulan</th><th class="num">Masuk</th><th class="num">Keluar</th><th class="num">Saldo akhir</th></tr></thead>
                <tbody>
                    @foreach ($cash['months'] as $index => $month)
                        <tr class="{{ $month['closing'] === null ? 'night' : '' }}">
                            <td>{{ Format::monthShort($index) }}@if ($month['closed']) <span class="green small">· tutup</span>@endif</td>
                            @if ($month['closing'] === null)
                                <td class="num" colspan="3">—</td>
                            @else
                                <td class="num">{{ Format::number($month['in']) }}</td>
                                <td class="num red">{{ Format::number($month['out']) }}</td>
                                <td class="num"><b>{{ Format::number($month['closing']) }}</b></td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </td>
    </tr></table>

    <h2>Iuran per penghuni <span class="muted small" style="font-weight: normal">· tiap bulan: atas total setor, bawah saldo akhir bulan itu</span></h2>

    @if (count($report['rows']) > 0)
        <table class="data matrix">
            <thead>
                <tr>
                    <th style="width: 34px">Rumah</th>
                    <th>Penghuni</th>
                    @foreach ($report['months'] as $index => $month)
                        <th class="num" style="width: 47px">{{ Format::monthShort($index) }}</th>
                    @endforeach
                    <th class="num" style="width: 54px">Total setor</th>
                    <th class="num" style="width: 54px">Saldo akhir</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td><b>{{ $row['house'] }}</b></td>
                        <td>{{ $row['resident'] }}</td>
                        @foreach ($row['months'] as $cell)
                            <td class="num cell">
                                @if ($cell)
                                    {{ Format::number($cell['contributed']) }}<br>
                                    <span class="{{ $cell['closing_balance'] < 0 ? 'red' : ($cell['closing_balance'] > 0 ? 'green' : 'muted') }}">{{ Format::signed($cell['closing_balance']) }}</span>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                        @endforeach
                        <td class="num"><b>{{ Format::number($row['contributed']) }}</b></td>
                        <td class="num {{ $row['closing_balance'] < 0 ? 'red' : ($row['closing_balance'] > 0 ? 'green' : '') }}"><b>{{ Format::signed($row['closing_balance']) }}</b></td>
                    </tr>
                @endforeach
                <tr class="strong">
                    <td>Total</td>
                    <td>{{ count($report['rows']) }} penghuni</td>
                    @foreach ($report['totals']['months'] as $index => $cell)
                        <td class="num cell">
                            @if ($cash['months'][$index]['closing'] !== null)
                                {{ Format::number($cell['contributed']) }}<br>{{ Format::signed($cell['closing_balance']) }}
                            @else
                                —
                            @endif
                        </td>
                    @endforeach
                    <td class="num">{{ Format::number($report['totals']['contributed']) }}</td>
                    <td class="num">{{ Format::signed($report['totals']['closing_balance']) }}</td>
                </tr>
            </tbody>
        </table>
    @else
        <p class="muted" style="text-align: center; padding: 30px">Belum ada penghuni yang tercatat di tahun ini.</p>
    @endif
@endsection
