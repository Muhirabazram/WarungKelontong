@extends('layouts.app')
@section('judul', 'Transaksi '.$kode)

@section('isi')
    <p><a href="{{ route('buku.index') }}">← Kembali ke buku transaksi</a></p>
    <h1>Transaksi {{ $kode }}</h1>

    @include('partials.masalah', ['masalah' => $masalah])

    @if ($transaksi)
        <p class="sub">@waktu($transaksi['terjadi_pada']) · dicatat oleh {{ $transaksi['dicatat_oleh'] ?? '—' }}</p>
        <div class="grid-2" style="margin-bottom:18px">
            <div class="kartu">
                <table>
                    <tr><td>Sumber</td><td>{{ $transaksi['sumber'] }}</td></tr>
                    <tr><td>Metode bayar</td><td><span class="chip {{ $transaksi['metode_bayar'] }}">{{ $transaksi['metode_bayar'] }}</span></td></tr>
                    <tr><td>Pelanggan</td><td>{{ $transaksi['pelanggan'] ?? '—' }}</td></tr>
                    <tr><td>ID event</td><td class="teknis">{{ $transaksi['id_event'] }}</td></tr>
                </table>
            </div>
        </div>
        <div class="kartu" style="padding:0">
            <table class="angka">
                <thead><tr><th>SKU</th><th class="kanan">Jumlah</th><th class="kanan">Harga satuan</th><th class="kanan">Subtotal</th></tr></thead>
                <tbody>
                @foreach ($transaksi['items'] as $i)
                    <tr><td>{{ $i['sku'] }}</td><td class="kanan">{{ $i['jumlah'] }}</td><td class="kanan">@rupiah($i['harga_satuan'])</td><td class="kanan">@rupiah($i['subtotal'])</td></tr>
                @endforeach
                <tr><td colspan="3"><b>Total</b></td><td class="kanan"><b>@rupiah($transaksi['total'])</b></td></tr>
                </tbody>
            </table>
        </div>
    @endif
@endsection
