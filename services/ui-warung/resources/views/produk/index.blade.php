@extends('layouts.app')
@section('judul', 'Kelola Barang')

@section('isi')
    <h1>Kelola Barang</h1>
    <p class="sub">Katalog di layanan kasir. Stok awal tidak diisi di sini: stok masuk lewat penerimaan/penyesuaian di menu Stok Gudang atau Kulakan.</p>

    @include('partials.masalah', ['masalah' => session('masalah')])

    @include('partials.masalah', ['masalah' => session('masalah')])

    <div style="display:grid; grid-template-columns: minmax(0,1fr) 320px; gap:20px; align-items:start">
        <div class="kartu" style="padding:0; overflow-x:auto">
            <table class="angka">
                <thead><tr><th>Foto</th><th>SKU</th><th>Nama</th><th class="kanan">Harga</th><th class="kanan">Stok rak</th><th>Aksi</th></tr></thead>
                <tbody>
                @forelse ($produk as $p)
                    <tr>
                        <td style="min-width:180px">
                            @if (! empty($p['gambar']))
                                <img src="{{ rtrim(config('warung.publik.kasir'), '/').'/'.$p['gambar'] }}" alt="{{ $p['nama'] }}" style="width:44px; height:44px; object-fit:cover; border-radius:6px; border:1px solid var(--garis)">
                            @else
                                @include('partials.ikon-produk', ['nama' => $p['nama'], 'ukuran' => 44])
                            @endif
                            @if (\App\Support\Pengguna::punyaPeran('pemilik'))
                                <form method="POST" action="{{ route('produk.gambar', $p['sku']) }}" enctype="multipart/form-data" style="margin-top:4px; display:flex; gap:4px">
                                    @csrf
                                    <input type="file" name="gambar" accept=".jpg,.jpeg,.png,.webp" required style="width:130px; font-size:12px">
                                    <button class="tombol biasa kecil" type="submit">Unggah</button>
                                </form>
                                @if (! empty($p['gambar']))
                                    <form method="POST" action="{{ route('produk.gambar.hapus', $p['sku']) }}">
                                        @csrf @method('DELETE')
                                        <button class="tombol biasa kecil" type="submit">Hapus foto</button>
                                    </form>
                                @endif
                            @endif
                        </td>
                        <td><b>{{ $p['sku'] }}</b></td>
                        <td>{{ $p['nama'] }}</td>
                        <td class="kanan">@rupiah($p['harga'])</td>
                        <td class="kanan">{{ $p['stok'] }}</td>
                        <td>
                            @if (\App\Support\Pengguna::punyaPeran('pemilik'))
                                <form method="POST" action="{{ route('produk.arsip', $p['sku']) }}" onsubmit="return confirm('Arsipkan {{ $p['sku'] }}? Riwayat transaksi lama tetap tersimpan.')">
                                    @csrf @method('DELETE')
                                    <input type="hidden" name="alasan" value="Diarsipkan dari UI">
                                    <button class="tombol biasa kecil" type="submit">Arsipkan</button>
                                </form>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="kosong-isi">Katalog masih kosong.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if (\App\Support\Pengguna::punyaPeran('pemilik'))
            <div>
                <form class="kartu" method="POST" action="{{ route('produk.simpan') }}" style="margin-bottom:16px">
                    @csrf
                    <h2 style="font-size:17px; margin:0 0 12px">Tambah barang</h2>
                    <div class="pesan info" style="padding:8px 10px; margin-bottom:10px; font-size:13px">
                        Kode barang berikutnya: <b>{{ $kode['produk'] ?? 'BRG-…' }}</b> (dibuat otomatis oleh sistem)
                    </div>
                    <div style="margin-bottom:10px"><label for="nama">Nama barang</label><input id="nama" name="nama" value="{{ old('nama') }}" maxlength="100" required></div>
                    <div style="margin-bottom:10px"><label for="harga">Harga (Rp)</label>@include('partials.uang', ['name' => 'harga', 'value' => old('harga')])</div>
                    <div class="grid-2" style="margin-bottom:10px">
                        <div><label for="batas-gudang">Batas aman gudang</label><input id="batas-gudang" name="batas_aman_gudang" type="number" min="0" value="{{ old('batas_aman_gudang', 5) }}"></div>
                        <div><label for="batas-rak">Batas aman rak</label><input id="batas-rak" name="batas_aman_rak" type="number" min="0" value="{{ old('batas_aman_rak', 5) }}"></div>
                    </div>
                    <div style="margin-bottom:14px"><label for="kapasitas-rak">Kapasitas maksimum rak</label><input id="kapasitas-rak" name="kapasitas_rak" type="number" min="1" value="{{ old('kapasitas_rak', 100) }}"></div>
                    <button class="tombol utama" style="width:100%" type="submit">Simpan Barang</button>
                </form>

                <form class="kartu" method="POST" id="form-ubah" action="{{ old('sku_ubah') ? route('produk.ubah', old('sku_ubah')) : '#' }}">
                    @csrf @method('PUT')
                    <h2 style="font-size:17px; margin:0 0 12px">Ubah barang</h2>
                    <div style="margin-bottom:10px">
                        <label for="sku-ubah">Pilih SKU</label>
                        <select id="sku-ubah" name="sku_ubah" required onchange="isiDataProduk(this)">
                            <option value="">— pilih barang —</option>
                            @foreach ($produk as $p)
                                <option value="{{ $p['sku'] }}" data-nama="{{ $p['nama'] }}" data-harga="{{ $p['harga'] }}"
                                    @selected(old('sku_ubah') === $p['sku'])>{{ $p['sku'] }} · {{ $p['nama'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div id="info-produk" class="pesan info" style="display:none; padding:8px 10px; margin-bottom:10px; font-size:13px"></div>
                    <div style="margin-bottom:10px"><label for="nama-ubah">Nama baru</label><input id="nama-ubah" name="nama" value="{{ old('nama') }}" maxlength="100"></div>
                    <div style="margin-bottom:10px"><label for="harga-ubah">Harga baru</label>@include('partials.uang', ['name' => 'harga', 'id' => 'harga-ubah', 'value' => old('harga')])</div>
                    <div style="margin-bottom:14px"><label for="alasan-ubah">Alasan perubahan (opsional)</label><input id="alasan-ubah" name="alasan" value="{{ old('alasan') }}" maxlength="255"></div>
                    <button class="tombol utama" style="width:100%" type="submit">Simpan Perubahan</button>
                </form>
            </div>
        @else
            <div class="kartu">
                <h2 style="font-size:17px; margin:0 0 8px">Mode kasir</h2>
                <p style="margin:0; color:var(--redup)">Kasir hanya dapat melihat katalog dan stok. Perubahan barang dilakukan pemilik.</p>
            </div>
        @endif
    </div>
@endsection

@push('skrip')
<script>
function isiDataProduk(select) {
    const opsi = select.options[select.selectedIndex];
    const info = document.getElementById('info-produk');
    const form = document.getElementById('form-ubah');

    if (!opsi.value) {
        info.style.display = 'none';
        form.action = '#';
        return;
    }

    document.getElementById('nama-ubah').value = opsi.dataset.nama;
    const harga = document.getElementById('harga-ubah');
    const raw = document.getElementById('harga-ubah-raw');
    harga.value = Number(opsi.dataset.harga).toLocaleString('id-ID');
    raw.value = opsi.dataset.harga;
    info.textContent = `Data dari ${opsi.value}: ${opsi.dataset.nama} · Rp${Number(opsi.dataset.harga).toLocaleString('id-ID')}`;
    info.style.display = 'block';
    form.action = '/produk/' + encodeURIComponent(opsi.value);
}
document.getElementById('sku-ubah')?.dispatchEvent(new Event('change'));
</script>
@endpush
