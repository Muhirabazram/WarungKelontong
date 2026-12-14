@extends('layouts.app')
@section('judul', 'Laporan')

@push('gaya')
<style>
    .laporan-kertas { max-width: 780px; background: #fff; padding: 30px 36px; border: 1px solid var(--garis); }
    .laporan-kertas h2 { font-size: 14px; text-transform: uppercase; letter-spacing: .6px; color: var(--hijau-tua);
        border-bottom: 1px solid var(--garis); padding-bottom: 4px; margin: 24px 0 8px; }
    .laporan-kertas h2:first-of-type { margin-top: 10px; }
    .laporan-kertas .baris { display: flex; align-items: baseline; gap: 8px; padding: 3px 0; }
    .laporan-kertas .baris .isi { flex: 1; border-bottom: 1px dotted #cfc8bb; height: 1em; }
    .laporan-kertas .baris .nilai { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .laporan-kertas .baris.tebal { font-weight: 700; }
    .laporan-kertas .baris.sub { padding-left: 18px; color: var(--redup); }
    .laporan-kertas .kepala { text-align: center; border-bottom: 2px solid var(--hijau-tua); padding-bottom: 12px; }
    .laporan-kertas .kepala h1 { margin: 0; font-size: 20px; letter-spacing: .5px; }
    .laporan-kertas .kaki { margin-top: 26px; font-size: 12px; color: var(--redup); display: flex; justify-content: space-between; }
    @media print {
        header.atas, nav.menu, .pengguna, form, .tombol, .tanpa-cetak { display: none !important; }
        body { background: #fff; }
        main { max-width: 100%; padding: 0; }
        .laporan-kertas { border: 0; padding: 0; max-width: 100%; }
    }
</style>
@endpush

@section('isi')
    <h1>Laporan</h1>
    <p class="sub">Ringkasan hasil akhir pada rentang tanggal. Tombol Cetak tidak ikut tercetak.</p>

    <form class="kartu tanpa-cetak" method="GET" action="{{ route('laporan.index') }}" style="margin-bottom:20px; display:flex; gap:8px; align-items:end; flex-wrap:wrap">
        <div><label for="dari">Dari</label><input id="dari" name="dari" type="date" value="{{ $filter['dari'] ?? '' }}"></div>
        <div><label for="sampai">Sampai</label><input id="sampai" name="sampai" type="date" value="{{ $filter['sampai'] ?? '' }}"></div>
        <button class="tombol utama" type="submit">Terapkan</button>
        <button class="tombol biasa" type="button" onclick="window.print()">Cetak Laporan</button>
    </form>

    @php($periode = (($filter['dari'] ?? null) ?: 'awal').' s.d. '.(($filter['sampai'] ?? null) ?: 'sekarang'))

    <div class="laporan-kertas">
        <div class="kepala">
            <h1>WARUNG KELONTONG</h1>
            <div>Laporan Keuangan &amp; Persediaan</div>
            <div style="font-size:13px; color:var(--redup)">Periode: {{ $periode }}</div>
        </div>

        <h2>Penjualan</h2>
        <div class="baris"><span>Jumlah transaksi</span><span class="isi"></span><span class="nilai">{{ $keuangan['penjualan']['jumlah_transaksi'] ?? 0 }}</span></div>
        <div class="baris"><span>Total penjualan</span><span class="isi"></span><span class="nilai">@rupiah($keuangan['penjualan']['total'] ?? 0)</span></div>
        <div class="baris sub"><span>Penjualan tunai</span><span class="isi"></span><span class="nilai">@rupiah($keuangan['penjualan']['tunai'] ?? 0)</span></div>
        <div class="baris sub"><span>Penjualan utang (kasbon)</span><span class="isi"></span><span class="nilai">@rupiah($keuangan['penjualan']['utang'] ?? 0)</span></div>

        <h2>Penerimaan Kas</h2>
        <div class="baris"><span>Pembayaran piutang</span><span class="isi"></span><span class="nilai">@rupiah($keuangan['pembayaran_piutang']['total'] ?? 0)</span></div>
        <div class="baris"><span>Jumlah pembayaran</span><span class="isi"></span><span class="nilai">{{ $keuangan['pembayaran_piutang']['jumlah_pembayaran'] ?? 0 }} kali</span></div>
        <div class="baris tebal"><span>Perkiraan kas masuk (tunai + pembayaran)</span><span class="isi"></span><span class="nilai">@rupiah($keuangan['kas_masuk_estimasi'] ?? 0)</span></div>

        <h2>Persediaan</h2>
        <div class="baris"><span>Nilai persediaan (harga modal)</span><span class="isi"></span><span class="nilai">@rupiah($persediaan['total_nilai_persediaan'] ?? 0)</span></div>
        <div class="baris"><span>Barang perlu kulakan</span><span class="isi"></span><span class="nilai">{{ implode(', ', $persediaan['item_di_bawah_minimum'] ?? []) ?: 'tidak ada' }}</span></div>

        <h2>Pembelian</h2>
        <div class="baris"><span>Jumlah nota disahkan</span><span class="isi"></span><span class="nilai">{{ $pembelian['jumlah_nota'] ?? 0 }}</span></div>
        <div class="baris tebal"><span>Total pembelian</span><span class="isi"></span><span class="nilai">@rupiah($pembelian['total_pembelian'] ?? 0)</span></div>

        @if (! empty($pembelian['pembelian']))
            @foreach ($pembelian['pembelian'] as $p)
                <div class="baris sub"><span>{{ $p['nomor'] }} · {{ $p['tanggal'] }} · {{ $p['pemasok'] }}</span><span class="isi"></span><span class="nilai">@rupiah($p['total'])</span></div>
            @endforeach
        @endif

        <div class="kaki">
            <span>Dicetak: {{ now()->format('d/m/Y H:i') }}</span>
            <span>Warung Kelontong · Kelompok Firewall</span>
        </div>
    </div>
@endsection
