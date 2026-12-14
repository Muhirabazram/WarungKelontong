@extends('layouts.app')
@section('judul', 'Stok Gudang & Rak')

@section('isi')
    <h1>Stok Gudang &amp; Rak</h1>
    <p class="sub">Sumber kebenaran stok ada di layanan inventori. Penjualan memakai stok rak; kulakan menambah stok gudang. Kasir dapat memindahkan barang dari gudang ke rak.</p>

    @include('partials.masalah', ['masalah' => session('masalah')])

    @php
        $perSku = collect($stokSemua)->groupBy('sku')->map(function ($baris) {
            $g = $baris->firstWhere('lokasi', 'gudang');
            $r = $baris->firstWhere('lokasi', 'rak');

            return [
                'nama' => $baris->first()['nama'] ?? '',
                'gudang' => $g['jumlah'] ?? 0,
                'rak' => $r['jumlah'] ?? 0,
                'kapasitas' => $r['kapasitas'] ?? null,
                'kapasitas_gudang' => $g['kapasitas'] ?? null,
                'batas_gudang' => $g['stok_minimum'] ?? 0,
                'batas_rak' => $r['stok_minimum'] ?? 0,
            ];
        })->sortKeys();
    @endphp

    {{-- Filter stok & mutasi --}}
    <form class="kartu" method="GET" action="{{ route('stok.index') }}" style="margin-bottom:18px; display:flex; gap:8px; align-items:end; flex-wrap:wrap">
        <div style="flex:2; min-width:180px"><label for="f-cari">Cari barang (SKU / nama)</label><input id="f-cari" name="cari" value="{{ $filter['cari'] ?? '' }}" maxlength="100" placeholder="khusus stok gudang &amp; rak"></div>
        <div style="min-width:120px"><label for="f-lokasi">Lokasi stok</label>
            <select id="f-lokasi" name="lokasi">
                <option value="">Semua</option>
                <option value="gudang" @selected(($filter['lokasi'] ?? '') === 'gudang')>Gudang</option>
                <option value="rak" @selected(($filter['lokasi'] ?? '') === 'rak')>Rak</option>
            </select>
        </div>
        <div style="min-width:120px"><label for="f-kritis">Status stok</label>
            <select id="f-kritis" name="kritis">
                <option value="">Semua</option>
                <option value="1" @selected(($filter['kritis'] ?? '') === '1')>Di bawah batas aman</option>
            </select>
        </div>
        <div style="min-width:130px"><label for="f-jenis">Jenis mutasi</label>
            <select id="f-jenis" name="jenis">
                <option value="">Semua</option>
                @foreach (['masuk', 'transfer-keluar', 'transfer-masuk', 'penjualan', 'penyesuaian', 'kompensasi', 'retur', 'retur-keluar'] as $jenis)
                    <option value="{{ $jenis }}" @selected(($filterMutasi['jenis'] ?? '') === $jenis)>{{ $jenis }}</option>
                @endforeach
            </select>
        </div>
        <div><label for="f-dari">Mutasi dari</label><input id="f-dari" name="dari" type="date" value="{{ $filterMutasi['dari'] ?? '' }}"></div>
        <div><label for="f-sampai">Sampai</label><input id="f-sampai" name="sampai" type="date" value="{{ $filterMutasi['sampai'] ?? '' }}"></div>
        <button class="tombol utama" type="submit">Terapkan</button>
        <a class="tombol biasa" href="{{ route('stok.index') }}">Reset</a>
    </form>

    <h2 style="font-size:18px; margin:0 0 10px">Stok Gudang &amp; Rak</h2>
    <div class="kartu" style="padding:0; overflow-x:auto; margin-bottom:22px">
        <table class="angka tabel-gulir">
            <thead><tr><th>SKU</th><th>Nama</th><th>Lokasi</th><th class="kanan">Fisik</th><th class="kanan">Direservasi</th><th class="kanan">Tersedia</th><th class="kanan">Kapasitas</th><th class="kanan">Batas aman</th><th>Status</th></tr></thead>
            <tbody>
            @forelse ($stok as $s)
                <tr>
                    <td><b>{{ $s['sku'] }}</b></td>
                    <td>{{ $s['nama'] }}</td>
                    <td><span class="chip {{ $s['lokasi'] === 'rak' ? 'tunai' : '' }}">{{ $s['lokasi'] }}</span></td>
                    <td class="kanan">{{ $s['jumlah'] }}</td>
                    <td class="kanan">{{ $s['direservasi'] }}</td>
                    <td class="kanan">{{ $s['tersedia'] ?? $s['jumlah'] }}</td>
                    <td class="kanan">{{ $s['kapasitas'] ?? '∞' }}</td>
                    <td class="kanan">{{ $s['batas_aman'] ?? $s['stok_minimum'] }}</td>
                    <td>
                        @if ($s['kritis'] ?? false)
                            <span class="chip utang">{{ $s['lokasi'] === 'rak' ? 'rak menipis' : 'perlu kulakan' }}</span>
                        @else
                            <span class="chip tunai">aman</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="kosong-isi">Tidak ada data stok yang cocok.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(320px, 1fr)); gap:18px; margin-bottom:26px">
        <div>
            <h2 style="font-size:18px; margin:0 0 10px">Pindahkan Stok ke Rak</h2>
            <form class="kartu" method="POST" action="{{ route('stok.transfer') }}">
                @csrf
                <div class="pesan info" style="padding:8px 10px; margin-bottom:10px; font-size:13px">
                    Kode transfer berikutnya: <b>{{ $kode['trf'] ?? 'TRF-…' }}</b> (dibuat otomatis saat disimpan)
                </div>
                <div style="margin-bottom:8px">
                    <label for="t-sku">SKU</label>
                    <select id="t-sku" name="sku" required onchange="pilihBarang(this)">
                        <option value="">— pilih barang —</option>
                        @foreach ($perSku as $sku => $d)
                            <option value="{{ $sku }}" data-nama="{{ $d['nama'] }}" data-gudang="{{ $d['gudang'] }}"
                                    data-rak="{{ $d['rak'] }}" data-kapasitas="{{ $d['kapasitas'] }}"
                                    @selected(old('sku') === $sku)>{{ $sku }} · {{ $d['nama'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div id="t-info" style="font-size:13px; color:var(--redup); margin-bottom:8px"></div>
                <div style="margin-bottom:12px"><label for="t-jumlah">Jumlah</label><input id="t-jumlah" name="jumlah" type="number" min="1" value="{{ old('jumlah') }}" required></div>
                <button class="tombol utama" type="submit">Pindahkan ke Rak</button>
            </form>
        </div>

        @if (\App\Support\Pengguna::punyaPeran('pemilik'))
            <div>
                <h2 style="font-size:18px; margin:0 0 10px">Atur Batas Aman</h2>
                <form class="kartu" method="POST" id="form-batas" action="#">
                    @csrf @method('PUT')
                    <div style="margin-bottom:8px">
                        <label for="b-sku">SKU</label>
                        <select id="b-sku" required onchange="pilihBatas(this)">
                            <option value="">— pilih barang —</option>
                            @foreach ($perSku as $sku => $d)
                                <option value="{{ $sku }}" data-gudang="{{ $d['batas_gudang'] }}" data-rak="{{ $d['batas_rak'] }}">{{ $sku }} · {{ $d['nama'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid-2" style="margin-bottom:12px">
                        <div><label for="b-gudang">Batas aman gudang</label><input id="b-gudang" name="gudang" type="number" min="0" required></div>
                        <div><label for="b-rak">Batas aman rak</label><input id="b-rak" name="rak" type="number" min="0" required></div>
                    </div>
                    <button class="tombol utama" type="submit">Simpan Batas Aman</button>
                </form>
            </div>

            <div>
                <h2 style="font-size:18px; margin:0 0 10px">Atur Kapasitas</h2>
                <form class="kartu" method="POST" id="form-kapasitas" action="#">
                    @csrf @method('PUT')
                    <div style="margin-bottom:8px">
                        <label for="k-sku">SKU</label>
                        <select id="k-sku" required onchange="pilihKapasitas(this)">
                            <option value="">— pilih barang —</option>
                            @foreach ($perSku as $sku => $d)
                                <option value="{{ $sku }}" data-gudang="{{ $d['kapasitas_gudang'] ?? '' }}" data-rak="{{ $d['kapasitas'] ?? '' }}">{{ $sku }} · {{ $d['nama'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid-2" style="margin-bottom:12px">
                        <div><label for="k-gudang">Kapasitas gudang</label><input id="k-gudang" name="gudang" type="number" min="1" placeholder="kosong = tanpa batas"></div>
                        <div><label for="k-rak">Kapasitas rak</label><input id="k-rak" name="rak" type="number" min="1" placeholder="kosong = tanpa batas"></div>
                    </div>
                    <button class="tombol utama" type="submit">Simpan Kapasitas</button>
                </form>
            </div>
        @endif
    </div>

    <h2 style="font-size:18px; margin:0 0 10px">Mutasi Terakhir</h2>
    <div class="kartu" style="padding:0; overflow-x:auto">
        <table class="angka">
            <thead><tr><th>Waktu</th><th>SKU</th><th>Lokasi</th><th>Jenis</th><th>Arah</th><th class="kanan">Jumlah</th><th class="kanan">Saldo</th><th>Referensi</th><th>Oleh</th></tr></thead>
            <tbody>
            @forelse ($mutasi as $m)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($m['terjadi_pada'])->format('d/m H:i') }}</td>
                    <td>{{ $m['sku'] }}</td>
                    <td>{{ $m['lokasi'] }}</td>
                    <td>{{ $m['jenis'] }}</td>
                    <td>{{ $m['arah'] }}</td>
                    <td class="kanan">{{ $m['jumlah'] }}</td>
                    <td class="kanan">{{ $m['saldo_sesudah'] ?? '—' }}</td>
                    <td>
                        {{ $m['referensi'] ?? $m['sumber'] }}
                        <details style="margin-top:2px">
                            <summary class="teknis" style="cursor:pointer">detail</summary>
                            <div class="teknis" style="line-height:1.7">
                                Saldo: {{ $m['saldo_sebelum'] ?? '—' }} → {{ $m['saldo_sesudah'] ?? '—' }}<br>
                                Arah: {{ $m['arah'] }} · jenis: {{ $m['jenis'] }}<br>
                                Referensi: {{ $m['referensi'] ?? '—' }}<br>
                                Keterangan: {{ $m['keterangan'] ?? '—' }}<br>
                                Dicatat oleh: {{ $m['dicatat_oleh'] ?? '—' }}<br>
                                Waktu: {{ $m['terjadi_pada'] }}
                            </div>
                        </details>
                    </td>
                    <td>{{ $m['dicatat_oleh'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="kosong-isi">Belum ada mutasi stok.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection

@push('skrip')
<script>
function pilihBarang(select) {
    const o = select.options[select.selectedIndex];
    const info = document.getElementById('t-info');
    const jumlah = document.getElementById('t-jumlah');

    if (!o.value) {
        info.textContent = '';
        jumlah.removeAttribute('max');
        return;
    }

    const gudang = +o.dataset.gudang;
    const rak = +o.dataset.rak;
    const kapasitas = o.dataset.kapasitas === '' ? null : +o.dataset.kapasitas;
    const sisa = kapasitas === null ? null : Math.max(0, kapasitas - rak);
    const maksimal = sisa === null ? gudang : Math.min(gudang, sisa);

    jumlah.max = maksimal;
    info.textContent = `Gudang: ${gudang} · Rak: ${rak}${kapasitas === null ? '' : ' / kapasitas ' + kapasitas} · maksimal dipindah: ${maksimal}`;
}

function pilihBatas(select) {
    const o = select.options[select.selectedIndex];
    const form = document.getElementById('form-batas');

    if (!o.value) {
        form.action = '#';
        document.getElementById('b-gudang').value = '';
        document.getElementById('b-rak').value = '';
        return;
    }

    form.action = '/stok-gudang/' + encodeURIComponent(o.value) + '/batas-aman';
    document.getElementById('b-gudang').value = o.dataset.gudang;
    document.getElementById('b-rak').value = o.dataset.rak;
}

function pilihKapasitas(select) {
    const o = select.options[select.selectedIndex];
    const form = document.getElementById('form-kapasitas');

    if (!o.value) {
        form.action = '#';
        document.getElementById('k-gudang').value = '';
        document.getElementById('k-rak').value = '';
        return;
    }

    form.action = '/stok-gudang/' + encodeURIComponent(o.value) + '/kapasitas';
    document.getElementById('k-gudang').value = o.dataset.gudang;
    document.getElementById('k-rak').value = o.dataset.rak;
}

document.getElementById('t-sku')?.dispatchEvent(new Event('change'));
</script>
@endpush
