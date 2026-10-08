@extends('reports.pdf.layout')
@use('App\Support\Format')

@section('title', 'Laporan kas '.Format::month($report['month']))
@section('heading', 'Laporan Kas Jimpitan')
@section('period', Format::month($report['month']).' · '.Format::dateShort($report['from']).' – '.Format::dateShort($report['to']))
@section('footnote', Format::month($report['month']))

@section('content')
    <table class="data">
        <thead>
            <tr>
                <th style="width: 58px">Tanggal</th>
                <th>Keterangan</th>
                <th class="num" style="width: 78px">Masuk</th>
                <th class="num" style="width: 78px">Keluar</th>
                <th class="num" style="width: 86px">Saldo</th>
            </tr>
        </thead>
        <tbody>
            <tr class="strong">
                <td>{{ Format::dateShort($report['from']) }}</td>
                <td>Saldo awal</td>
                <td></td>
                <td></td>
                <td class="num">{{ Format::number($report['opening_balance']) }}</td>
            </tr>
            @foreach ($report['rows'] as $row)
                <tr class="{{ $row['type'] === 'out' ? 'out' : ($row['type'] === 'night' ? 'night' : '') }}">
                    <td>{{ Format::dateShort($row['date']) }}</td>
                    <td>{{ $row['description'] }}</td>
                    <td class="num">{{ $row['in'] > 0 ? Format::number($row['in']) : '' }}</td>
                    <td class="num">{{ $row['out'] > 0 ? Format::number($row['out']) : '' }}</td>
                    <td class="num">{{ $row['balance'] === null ? '' : Format::number($row['balance']) }}</td>
                </tr>
            @endforeach
            @if (count($report['rows']) === 0)
                <tr><td colspan="5" class="muted" style="text-align: center; padding: 16px">Belum ada transaksi kas di bulan ini.</td></tr>
            @endif
        </tbody>
    </table>

    <table style="margin-top: 14px; page-break-inside: avoid"><tr>
        <td style="width: 49%; vertical-align: top">
            <table class="box">
                <tr><td colspan="2" class="label">Ringkasan</td></tr>
                <tr><td>Saldo awal</td><td class="num"><b>{{ Format::rupiah($report['summary']['opening']) }}</b></td></tr>
                <tr><td>Total masuk</td><td class="num green"><b>{{ Format::rupiah($report['summary']['in']) }}</b></td></tr>
                <tr><td>Total keluar</td><td class="num red"><b>{{ Format::rupiah($report['summary']['out']) }}</b></td></tr>
                <tr class="total-line"><td>Saldo akhir</td><td class="num">{{ Format::rupiah($report['summary']['closing']) }}</td></tr>
                @foreach ($report['loans'] as $loan)
                    <tr class="warn"><td>Sisa pinjaman ke {{ $loan['lender'] }}</td><td class="num"><b>{{ Format::rupiah($loan['outstanding']) }}</b></td></tr>
                @endforeach
            </table>
        </td>
        <td style="width: 2%"></td>
        <td style="width: 49%; vertical-align: top">
            <table class="box">
                <tr><td colspan="2" class="label">Penggunaan dana</td></tr>
                @foreach ($report['usage'] as $item)
                    <tr><td>{{ $item['name'] }}</td><td class="num"><b>{{ Format::number($item['amount']) }} · {{ $item['percent'] }}%</b></td></tr>
                @endforeach
                @if (count($report['usage']) === 0)
                    <tr><td colspan="2" class="muted">Belum ada pengeluaran bulan ini.</td></tr>
                @endif
                <tr><td colspan="2" class="small muted" style="border-top: 1px dashed #D3D8D0; padding-top: 6px; line-height: 1.5">
                    Cicilan pinjaman dihitung ke keperluannya.
                    @if (count($report['policy_notes']) > 0) Kebijakan: {{ $report['policy_notes'][0]['body'] }} @endif
                    Malam ada setoran {{ $report['income_nights']['with'] }}/{{ $report['income_nights']['of'] }}.
                </td></tr>
            </table>
        </td>
    </tr></table>

    <table class="sign"><tr>
        <td><span class="muted">Bendahara</span><br><span class="name">{{ $treasurer ?? ' ' }}</span></td>
        <td><span class="muted">Ketua RT</span><br><span class="name">&nbsp;</span></td>
    </tr></table>
@endsection
