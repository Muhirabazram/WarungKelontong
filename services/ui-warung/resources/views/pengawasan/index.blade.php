@extends('layouts.app')
@section('judul', 'Pengawasan')

@section('isi')
    <h1>Pengawasan</h1>
    <p class="sub">Stock Opname: memeriksa apakah catatan stok sama dengan hitungan fisik di warung. Stok baru berubah setelah pemilik menyetujui.</p>

    @include('partials.masalah', ['masalah' => session('masalah')])

    @php
        $labelOpname = ['draf' => 'Draft', 'dihitung' => 'Dihitung', 'menunggu' => 'Menunggu Persetujuan', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak'];
        $daftarBarang = collect($stok)->keyBy('sku')->sortBy('sku');
    @endphp

    <section class="kartu" style="margin-bottom:22px">
        <div style="display:flex; justify-content:space-between; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:12px">
            <h2 style="font-size:18px; margin:0">Stock Opname</h2>
            @if ($pemilik)
                <form method="POST" action="{{ route('pengawasan.opname.buat') }}" style="display:flex; gap:8px; align-items:end; flex-wrap:wrap">
                    @csrf
                    <div>
                        <label for="o-lokasi">Lokasi diperiksa</label>
                        <select id="o-lokasi" name="lokasi" required>
                            <option value="gudang">Gudang</option>
                            <option value="rak">Rak</option>
                        </select>
                    </div>
                    <button class="tombol utama" type="submit">Buat Sesi</button>
                    <span style="font-size:13px; color:var(--redup)">Kode berikutnya: <b>{{ $kode['opn'] ?? 'OPN-…' }}</b></span>
                </form>
            @endif
        </div>

        <div style="overflow-x:auto">
            <table class="angka">
                <thead><tr><th>Nomor</th><th>Lokasi</th><th>Status</th><th class="kanan">Jumlah Barang</th><th>Keterangan / Aksi</th></tr></thead>
                <tbody>
                @forelse ($opname as $o)
                    <tr>
                        <td><b>{{ $o['nomor'] }}</b></td>
                        <td><span class="chip">{{ $o['lokasi'] }}</span></td>
                        <td>
                            <span class="chip {{ $o['status'] === 'disetujui' ? 'tunai' : ($o['status'] === 'ditolak' ? 'utang' : '') }}">
                                {{ $labelOpname[$o['status']] ?? $o['status'] }}
                            </span>
                        </td>
                        <td class="kanan">{{ $o['items_count'] ?? '—' }}</td>
                        <td>
                            @if ($pemilik && $o['status'] === 'menunggu')
                                <div style="display:flex; gap:6px; flex-wrap:wrap">
                                    <form method="POST" action="{{ route('pengawasan.opname.setujui', $o['nomor']) }}" onsubmit="return confirm('Setujui opname {{ $o['nomor'] }} ({{ $o['lokasi'] }})? Stok akan langsung disesuaikan dengan hasil hitung fisik.')">
                                        @csrf
                                        <button class="tombol utama kecil" type="submit">Setujui</button>
                                    </form>
                                    <form method="POST" action="{{ route('pengawasan.opname.tolak', $o['nomor']) }}" onsubmit="return confirm('Tolak opname {{ $o['nomor'] }}? Stok tidak akan berubah.')" style="display:flex; gap:4px">
                                        @csrf
                                        <input name="catatan" placeholder="Alasan tolak" maxlength="255" required style="width:130px">
                                        <button class="tombol biasa kecil" type="submit">Tolak</button>
                                    </form>
                                </div>
                            @elseif (! empty($o['catatan_penolakan']))
                                <span class="teknis">Ditolak: {{ $o['catatan_penolakan'] }}</span>
                            @else
                                <span class="teknis">{{ $o['disetujui_oleh'] ?? '' }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="kosong-isi">Belum ada sesi opname.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @foreach ($detailOpname as $nomor => $sesi)
            <div class="kartu" style="margin-top:16px; background:#fbfaf6">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:10px">
                    <b>{{ $nomor }} · {{ strtoupper($sesi['lokasi']) }} · {{ $labelOpname[$sesi['status']] ?? $sesi['status'] }}</b>
                    @if (in_array($sesi['status'], ['draf', 'dihitung'], true))
                        <form method="POST" action="{{ route('pengawasan.opname.kirim', $nomor) }}">
                            @csrf
                            <button class="tombol biasa kecil" type="submit">Kirim untuk Persetujuan</button>
                        </form>
                    @endif
                </div>

                @if (in_array($sesi['status'], ['draf', 'dihitung'], true))
                    <form method="POST" action="{{ route('pengawasan.opname.hitung', $nomor) }}">
                        @csrf @method('PUT')
                        <div style="overflow-x:auto">
                            <table class="angka">
                                <thead><tr><th>SKU</th><th>Nama</th><th class="kanan">Stok Aplikasi</th><th class="kanan">Stok Fisik</th><th class="kanan">Selisih</th><th>Alasan (wajib bila selisih)</th></tr></thead>
                                <tbody>
                                @foreach ($sesi['items'] as $i => $it)
                                    <tr>
                                        <td><b>{{ $it['sku'] }}</b><input type="hidden" name="items[{{ $i }}][sku]" value="{{ $it['sku'] }}"></td>
                                        <td>{{ $daftarBarang[$it['sku']]['nama'] ?? '' }}</td>
                                        <td class="kanan data-sistem" data-nilai="{{ $it['stok_sistem'] }}">{{ $it['stok_sistem'] }}</td>
                                        <td class="kanan"><input name="items[{{ $i }}][stok_fisik]" class="input-fisik" type="number" min="0" value="{{ $it['stok_fisik'] }}" style="width:90px" required></td>
                                        <td class="kanan selisih">—</td>
                                        <td><input name="items[{{ $i }}][alasan]" class="input-alasan" value="{{ $it['alasan'] }}" maxlength="255" placeholder="Contoh: pecah / salah catat"></td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        <button class="tombol utama" type="submit" style="margin-top:10px">Simpan Hitungan</button>
                    </form>
                @else
                    <div style="overflow-x:auto">
                        <table class="angka">
                            <thead><tr><th>SKU</th><th class="kanan">Stok Aplikasi</th><th class="kanan">Stok Fisik</th><th class="kanan">Selisih</th><th>Alasan</th></tr></thead>
                            <tbody>
                            @foreach ($sesi['items'] as $it)
                                <tr>
                                    <td><b>{{ $it['sku'] }}</b></td>
                                    <td class="kanan">{{ $it['stok_sistem'] }}</td>
                                    <td class="kanan">{{ $it['stok_fisik'] }}</td>
                                    <td class="kanan">{{ $it['selisih'] }}</td>
                                    <td>{{ $it['alasan'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endforeach
    </section>
@endsection

@push('skrip')
<script>
// Hitung selisih opname dan wajibkan alasan bila berbeda.
document.querySelectorAll('.input-fisik').forEach(input => {
    const hitung = () => {
        const baris = input.closest('tr');
        const sistem = +baris.querySelector('.data-sistem').dataset.nilai;
        const sel = baris.querySelector('.selisih');
        const alasan = baris.querySelector('.input-alasan');
        const beda = input.value === '' ? 0 : (+input.value - sistem);
        sel.textContent = input.value === '' ? '—' : (beda > 0 ? '+' + beda : beda);
        sel.style.color = beda === 0 ? '' : 'var(--merah)';
        sel.style.fontWeight = beda === 0 ? '' : '700';
        alasan.required = beda !== 0;
    };
    input.addEventListener('input', hitung);
    hitung();
});
</script>
@endpush
