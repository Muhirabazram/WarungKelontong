@extends('layouts.app')
@section('judul', 'Buku Transaksi')

@push('gaya')
<style>
    .saring { display: grid; grid-template-columns: repeat(3, minmax(0, 180px)) auto; gap: 12px; align-items: end; margin-bottom: 18px; }
    .ringkas { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 18px; }
    .ringkas .kartu { padding: 14px 16px; }
    .ringkas .lbl { font-size: 12px; color: var(--redup); text-transform: uppercase; letter-spacing: .5px; }
    .ringkas .nilai { font-size: 22px; font-weight: 700; }
    @media (max-width: 860px) { .saring, .ringkas { grid-template-columns: 1fr 1fr; } }
</style>
@endpush

@section('isi')
    <h1>Buku Transaksi</h1>
    <p class="sub">Dicatat otomatis oleh layanan pembukuan dari setiap transaksi POS (lewat RabbitMQ). Tanggal menurut jam warung (WIB).</p>

    <form class="saring" method="GET" action="{{ route('buku.index') }}">
        <div><label for="dari">Dari tanggal</label><input type="date" id="dari" name="dari" value="{{ $filter['dari'] }}"></div>
        <div><label for="sampai">Sampai tanggal</label><input type="date" id="sampai" name="sampai" value="{{ $filter['sampai'] }}"></div>
        <div>
            <label for="metode_bayar">Metode bayar</label>
            <select id="metode_bayar" name="metode_bayar">
                <option value="">Semua</option>
                <option value="tunai" @selected($filter['metode_bayar'] === 'tunai')>Tunai</option>
                <option value="utang" @selected($filter['metode_bayar'] === 'utang')>Utang</option>
            </select>
        </div>
        <div><button class="tombol utama" type="submit">Tampilkan</button></div>
    </form>

    @include('partials.masalah', ['masalah' => $masalah])

    @if ($ringkasan)
        <div class="ringkas angka">
            <div class="kartu"><div class="lbl">Transaksi</div><div class="nilai">{{ $ringkasan['jumlah_transaksi'] }}</div></div>
            <div class="kartu"><div class="lbl">Total</div><div class="nilai">@rupiah($ringkasan['total'])</div></div>
            <div class="kartu"><div class="lbl">Tunai</div><div class="nilai">@rupiah($ringkasan['total_tunai'])</div></div>
            <div class="kartu"><div class="lbl">Utang</div><div class="nilai">@rupiah($ringkasan['total_utang'])</div></div>
        </div>
    @endif

    <div class="kartu" style="padding:0; overflow-x:auto">
        <table>
            <thead><tr><th>Waktu</th><th>Kode</th><th>Sumber</th><th>Bayar</th><th>Pelanggan</th><th>Kasir</th><th class="kanan">Item</th><th class="kanan">Total</th><th></th></tr></thead>
            <tbody>
            @forelse ($transaksi as $t)
                <tr>
                    <td>@waktu($t['terjadi_pada'])</td>
                    <td><b>{{ $t['kode'] }}</b></td>
                    <td>{{ $t['sumber'] }}</td>
                    <td><span class="chip {{ $t['metode_bayar'] }}">{{ $t['metode_bayar'] }}</span></td>
                    <td>{{ $t['pelanggan'] ?? '—' }}</td>
                    <td>{{ $t['dicatat_oleh'] ?? '—' }}</td>
                    <td class="kanan angka">{{ $t['jumlah_item'] }}</td>
                    <td class="kanan angka"><b>@rupiah($t['total'])</b></td>
                    <td><a href="{{ route('buku.show', $t['kode']) }}">Detail</a></td>
                </tr>
            @empty
                <tr><td colspan="9" class="kosong-isi">Belum ada transaksi pada rentang ini. Transaksi yang baru disimpan di POS muncul dalam beberapa detik.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
