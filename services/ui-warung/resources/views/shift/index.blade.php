@extends('layouts.app')
@section('judul', 'Tutup Kasir')

@section('isi')
    <h1>Tutup Kasir</h1>
    <p class="sub">Kas yang diharapkan = modal awal + penjualan tunai + pembayaran piutang − pengeluaran kas.</p>

    @include('partials.masalah', ['masalah' => session('masalah')])

    @if ($aktif)
        <div class="kartu" style="margin-bottom:20px">
            <h2 style="font-size:17px; margin:0 0 10px">Shift berjalan · {{ $aktif['shift']['nomor'] }}</h2>
            <table class="angka" style="margin-bottom:12px">
                <tr><td>Modal awal</td><td class="kanan">@rupiah($aktif['shift']['modal_awal'])</td></tr>
                <tr><td>Penjualan tunai</td><td class="kanan">@rupiah($aktif['penjualan_tunai'])</td></tr>
                <tr><td>Pembayaran piutang</td><td class="kanan">@rupiah($aktif['pembayaran_piutang'])</td></tr>
                <tr><td>Pengeluaran</td><td class="kanan">− @rupiah($aktif['pengeluaran'])</td></tr>
                <tr><td><b>Kas diharapkan</b></td><td class="kanan"><b>@rupiah($aktif['kas_diharapkan'])</b></td></tr>
            </table>
            <form method="POST" action="{{ route('shift.tutup', $aktif['shift']['nomor']) }}" style="display:flex; gap:8px; flex-wrap:wrap; align-items:end">
                @csrf
                <div class="grid-2" style="width:100%; margin-bottom:4px">
                    <div><label>Penjualan tunai (otomatis)</label><input value="@rupiah($aktif['penjualan_tunai'])" readonly style="background:#f1efe9"></div>
                    <div><label>Pembayaran hutang (otomatis)</label><input value="@rupiah($aktif['pembayaran_piutang'])" readonly style="background:#f1efe9"></div>
                    <div><label>Pengeluaran kas</label><input value="@rupiah($aktif['pengeluaran'])" readonly style="background:#f1efe9"></div>
                    <div><label>Kas diharapkan</label><input value="@rupiah($aktif['kas_diharapkan'])" readonly style="background:#f1efe9"></div>
                </div>
                <div style="flex:1; min-width:160px"><label for="kas_fisik">Uang tunai fisik hasil hitung</label>@include('partials.uang', ['name' => 'kas_fisik'])</div>
                <div style="flex:2; min-width:200px"><label for="catatan">Catatan (opsional)</label><input id="catatan" name="catatan" maxlength="255"></div>
                <button class="tombol utama" type="submit">Tutup Shift</button>
            </form>
        </div>
    @else
        <form class="kartu" method="POST" action="{{ route('shift.buka') }}" style="margin-bottom:20px; display:flex; gap:8px; align-items:end">
            @csrf
            <div style="flex:1"><label for="modal_awal">Modal awal kas <span style="font-weight:400">· shift berikutnya: <b>{{ $kode['shift'] ?? 'SHIFT-…' }}</b></span></label>@include('partials.uang', ['name' => 'modal_awal', 'value' => old('modal_awal', 0)])</div>
            <button class="tombol utama" type="submit">Buka Shift</button>
        </form>
    @endif

    <form class="kartu" method="POST" action="{{ route('pengeluaran.simpan') }}" style="margin-bottom:20px; display:flex; gap:8px; align-items:end">
        @csrf
        <div style="flex:1"><label for="keluar_jumlah">Pengeluaran kas</label>@include('partials.uang', ['name' => 'jumlah'])</div>
        <div style="flex:2"><label for="keluar_ket">Keterangan</label><input id="keluar_ket" name="keterangan" maxlength="255" required></div>
        <button class="tombol biasa" type="submit">Catat Pengeluaran</button>
    </form>

    <h2 style="font-size:18px; margin:0 0 12px">Riwayat Shift</h2>
    <div class="kartu" style="padding:0; overflow-x:auto">
        <table class="angka">
            <thead><tr><th>Nomor</th><th>Status</th><th>Dibuka</th><th class="kanan">Modal</th><th class="kanan">Diharapkan</th><th class="kanan">Fisik</th><th class="kanan">Selisih</th><th>Aksi</th></tr></thead>
            <tbody>
            @forelse ($daftar as $s)
                <tr>
                    <td>
                        <b>{{ $s['nomor'] }}</b>
                        <details style="margin-top:2px">
                            <summary class="teknis" style="cursor:pointer">detail</summary>
                            <div class="teknis" style="line-height:1.7">
                                Dibuka: {{ \Illuminate\Support\Carbon::parse($s['dibuka_pada'])->format('d/m/Y H:i') }} oleh {{ $s['dibuka_oleh'] ?? '—' }}<br>
                                Modal awal: @rupiah($s['modal_awal'])<br>
                                Penjualan tunai: @rupiah($s['penjualan_tunai'] ?? 0)<br>
                                Pembayaran hutang: @rupiah($s['pembayaran_piutang'] ?? 0)<br>
                                Pengeluaran: @rupiah($s['pengeluaran'] ?? 0)<br>
                                Kas diharapkan: @rupiah($s['kas_diharapkan'])<br>
                                Kas fisik: {{ $s['kas_fisik'] !== null ? \App\Support\Format::rupiah($s['kas_fisik']) : '—' }}<br>
                                Selisih: {{ $s['selisih'] !== null ? \App\Support\Format::rupiah($s['selisih']) : '—' }}<br>
                                Catatan: {{ $s['catatan'] ?? '—' }}<br>
                                Disetujui: {{ $s['disetujui_oleh'] ?? 'belum' }}
                            </div>
                        </details>
                    </td>
                    <td><span class="chip {{ $s['status'] === 'terbuka' ? 'utang' : 'tunai' }}">{{ $s['status'] }}</span></td>
                    <td>{{ \Illuminate\Support\Carbon::parse($s['dibuka_pada'])->format('d/m/Y H:i') }}</td>
                    <td class="kanan">@rupiah($s['modal_awal'])</td>
                    <td class="kanan">@rupiah($s['kas_diharapkan'])</td>
                    <td class="kanan">{{ $s['kas_fisik'] !== null ? \App\Support\Format::rupiah($s['kas_fisik']) : '—' }}</td>
                    <td class="kanan">
                        @if ($s['selisih'] !== null)
                            <b style="color:{{ $s['selisih'] === 0 ? 'var(--hijau)' : 'var(--merah)' }}">{{ $s['selisih'] > 0 ? '+' : '' }}@rupiah($s['selisih'])</b>
                        @else
                            —
                        @endif
                    </td>
                    <td>
                        @if ($s['status'] === 'ditutup' && \App\Support\Pengguna::punyaPeran('pemilik'))
                            <form method="POST" action="{{ route('shift.setujui', $s['nomor']) }}" onsubmit="return confirm('Setujui tutup kasir {{ $s['nomor'] }}? Selisih kas: {{ $s['selisih'] !== null ? ($s['selisih'] > 0 ? '+' : '') . \App\Support\Format::rupiah($s['selisih']) : 'belum dihitung' }}.')">
                                @csrf
                                <button class="tombol utama kecil" type="submit">Setujui</button>
                            </form>
                        @else
                            {{ $s['disetujui_oleh'] ?? '—' }}
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="kosong-isi">Belum ada shift.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
