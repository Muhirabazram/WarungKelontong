@extends('layouts.app')
@section('judul', 'POS Kasir')

@push('gaya')
<style>
    .pos { display: grid; grid-template-columns: minmax(0, 1fr) 380px; gap: 20px; align-items: start; }
    .daftar-produk { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 12px; }
    .produk { text-align: left; background: #fff; border: 1px solid var(--garis); border-radius: var(--radius); padding: 0; overflow: hidden; cursor: pointer; font: inherit; color: inherit; }
    .produk:hover { border-color: var(--hijau); box-shadow: 0 2px 0 var(--hijau-muda); }
    .produk:disabled { opacity: .5; cursor: not-allowed; }
    .produk .nama { font-weight: 600; margin-bottom: 6px; min-height: 42px; }
    .produk .ikon-produk { display: flex; justify-content: center; align-items: center; width: 100%; height: 120px; background: #fbfaf6; border-bottom: 1px solid var(--garis); overflow: hidden; }
    .produk .ikon-produk img { width: 100%; height: 120px; object-fit: cover; border-radius: 0; }
    .produk .ikon-produk svg { width: 100%; height: 100%; padding: 24px; box-sizing: border-box; }
    .produk .isi-produk { padding: 10px 12px 12px; }
    .produk .harga { font-weight: 700; color: var(--hijau-tua); }
    .produk .meta { display: flex; justify-content: space-between; font-size: 12px; color: var(--redup); margin-top: 6px; }
    .produk .meta .tipis { color: var(--merah); font-weight: 600; }
    .keranjang { position: sticky; top: 16px; }
    .keranjang h2 { font-size: 17px; margin: 0 0 12px; }
    .baris-keranjang { display: grid; grid-template-columns: 1fr auto; gap: 4px 10px; padding: 10px 0; border-bottom: 1px solid #efeae1; }
    .baris-keranjang .nm { font-weight: 600; }
    .baris-keranjang .rinci { font-size: 13px; color: var(--redup); }
    .jumlah { display: flex; align-items: center; gap: 6px; }
    .jumlah button { width: 28px; height: 28px; border-radius: 6px; border: 1px solid var(--garis); background: #fff; cursor: pointer; font-weight: 700; }
    .jumlah span { min-width: 22px; text-align: center; font-weight: 600; }
    .total { display: flex; justify-content: space-between; align-items: baseline; padding: 14px 0; font-size: 15px; }
    .total b { font-size: 26px; color: var(--hijau-tua); }
    .metode { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 12px; }
    .metode label { margin: 0; border: 1px solid var(--garis); border-radius: 8px; padding: 9px; text-align: center; cursor: pointer; color: var(--tinta); font-size: 14px; }
    .metode input { display: none; }
    .metode input:checked + span { font-weight: 700; color: var(--hijau-tua); }
    .metode label:has(input:checked) { border-color: var(--hijau); background: var(--hijau-muda); }
    .cari { margin-bottom: 14px; }
    .struk { border-style: dashed; margin-bottom: 18px; }
    .struk table td { padding: 4px 0; border: 0; }
    .pelanggan-panel { margin-bottom: 18px; }
    .pelanggan-panel h2 { font-size: 17px; margin: 0 0 10px; }
    .daftar-pelanggan { display: grid; gap: 8px; }
    .baris-pelanggan { display: flex; justify-content: space-between; align-items: center; gap: 10px; border: 1px solid var(--garis); border-radius: 8px; padding: 8px 12px; }
    .terpilih { background: var(--hijau-muda); border: 1px solid #bfdccd; border-radius: 8px; padding: 10px 12px; }
    @media (max-width: 960px) { .pos { grid-template-columns: 1fr; } .keranjang { position: static; } }
</style>
@endpush

@section('isi')
    <h1>POS Kasir</h1>
    <p class="sub">Pilih barang, periksa total, lalu simpan. Untuk kasbon, cari pelanggan dulu.</p>

    @include('partials.masalah', ['masalah' => session('masalah')])

    {{-- Perbaikan C2: pencarian pelanggan sebelum transaksi kasbon. --}}
    <section class="kartu pelanggan-panel">
        <h2>Cari Pelanggan <span style="font-weight:400; color:var(--redup); font-size:13px">(wajib untuk kasbon)</span></h2>

        @if ($terpilih)
            <div class="terpilih" style="margin-bottom:10px">
                <div style="display:flex; justify-content:space-between; gap:10px; flex-wrap:wrap">
                    <div>
                        <b>{{ $terpilih['nama'] }}</b> · {{ $terpilih['kode'] }} · {{ $terpilih['telepon'] ?: 'tanpa telepon' }}
                        <div class="teknis">Total hutang: @rupiah($terpilih['total_piutang'] ?? 0)</div>
                    </div>
                    <form method="POST" action="{{ route('pos.lupakan') }}">
                        @csrf
                        <button class="tombol biasa kecil" type="submit">Ganti pelanggan</button>
                    </form>
                </div>
                <form method="POST" action="{{ route('pos.pelanggan') }}" style="display:flex; gap:6px; margin-top:10px; flex-wrap:wrap; align-items:end">
                    @csrf
                    <input type="hidden" name="kode" value="{{ $terpilih['kode'] }}">
                    <div style="flex:1; min-width:140px"><label>Nama (bila berubah)</label><input name="nama" value="{{ $terpilih['nama'] }}" maxlength="100"></div>
                    <div style="flex:1; min-width:120px"><label>Telepon</label><input name="telepon" value="{{ $terpilih['telepon'] }}" maxlength="20"></div>
                    <button class="tombol biasa kecil" type="submit">Perbarui Data</button>
                </form>
            </div>
        @endif

        <form method="GET" action="{{ route('pos') }}" style="display:flex; gap:8px; flex-wrap:wrap; align-items:end">
            <div style="flex:1; min-width:150px"><label for="c-nama">Nama pelanggan</label><input id="c-nama" name="nama" value="{{ $namaCari }}" maxlength="100"></div>
            <div style="flex:1; min-width:130px"><label for="c-telp">Nomor telepon</label><input id="c-telp" name="telepon" value="{{ $teleponCari }}" maxlength="20"></div>
            <button class="tombol utama" type="submit">Cari Pelanggan</button>
        </form>

        @if ($sudahCari)
            <div style="margin-top:14px">
                @if (count($hasilCari) > 0)
                    <div class="pesan info" style="margin-bottom:10px">
                        Ditemukan {{ count($hasilCari) }} data yang mirip. Pastikan ini memang orangnya sebelum memilih.
                    </div>
                    <div class="daftar-pelanggan">
                        @foreach ($hasilCari as $h)
                            <div class="baris-pelanggan">
                                <div>
                                    <b>{{ $h['nama'] }}</b> · {{ $h['kode'] }} · {{ $h['telepon'] ?: 'tanpa telepon' }}
                                    <div class="teknis">Total hutang: @rupiah($h['total_piutang'])@if (($h['nama'] ?? '') === $namaCari && ($h['telepon'] ?? '') === $teleponCari) · nama & nomor cocok persis @endif</div>
                                </div>
                                <form method="POST" action="{{ route('pos.pelanggan') }}">
                                    @csrf
                                    <input type="hidden" name="kode" value="{{ $h['kode'] }}">
                                    <button class="tombol utama kecil" type="submit">Pilih</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="pesan info" style="margin-bottom:10px">
                        Pelanggan baru — data dengan nama/nomor ini belum ada. Daftarkan untuk mendapat Customer ID.
                    </div>
                    <form method="POST" action="{{ route('pos.pelanggan') }}" style="display:flex; gap:8px; flex-wrap:wrap; align-items:end">
                        @csrf
                        <div style="flex:1; min-width:150px"><label>Nama</label><input name="nama" value="{{ $namaCari }}" maxlength="100" required></div>
                        <div style="flex:1; min-width:130px"><label>Telepon</label><input name="telepon" value="{{ $teleponCari }}" maxlength="20"></div>
                        <button class="tombol utama" type="submit">Daftarkan Pelanggan</button>
                    </form>
                @endif
            </div>
        @endif
    </section>

    @if ($struk = session('struk'))
        <div class="kartu struk" role="status">
            <div class="pesan sukses" style="margin-bottom:10px">
                <strong>Transaksi {{ $struk['kode'] }} tersimpan.</strong>
                Buku transaksi diperbarui otomatis dalam beberapa detik (dikirim lewat antrean pesan).
            </div>
            <table class="angka">
                @foreach ($struk['items'] as $i)
                    <tr><td>{{ $i['sku'] }} × {{ $i['jumlah'] }}</td><td class="kanan">@rupiah($i['subtotal'])</td></tr>
                @endforeach
                <tr><td><b>Total ({{ $struk['metode_bayar'] }}{{ $struk['pelanggan'] ? ' · '.$struk['pelanggan'] : '' }})</b></td><td class="kanan"><b>@rupiah($struk['total'])</b></td></tr>
            </table>
            <div class="teknis">Dicatat oleh {{ $struk['dicatat_oleh'] ?? '—' }}</div>
        </div>
    @endif

    <div class="pos">
        <section>
            <div class="cari"><input type="search" id="cari" placeholder="Cari nama barang atau SKU…" aria-label="Cari barang"></div>
            @if (empty($produk))
                <div class="kartu kosong-isi">Belum ada barang di katalog. Minta pemilik menambahkannya di menu Kelola Barang.</div>
            @else
                <div class="daftar-produk" id="daftar-produk">
                    @foreach ($produk as $p)
                        <button type="button" class="produk" data-sku="{{ $p['sku'] }}" data-nama="{{ $p['nama'] }}"
                                data-harga="{{ $p['harga'] }}" data-stok="{{ $p['stok'] }}" @disabled($p['stok'] < 1)>
                            <div class="ikon-produk">
                                @if (! empty($p['gambar']))
                                    <img src="{{ rtrim(config('warung.publik.kasir'), '/').'/'.$p['gambar'] }}" alt="{{ $p['nama'] }}">
                                @else
                                    @include('partials.ikon-produk', ['nama' => $p['nama']])
                                @endif
                            </div>
                            <div class="isi-produk">
                                <div class="nama">{{ $p['nama'] }}</div>
                                <div class="harga angka">@rupiah($p['harga'])</div>
                                <div class="meta"><span>{{ $p['sku'] }}</span><span @class(['tipis' => $p['stok'] <= 5]) title="Stok tersedia untuk dijual">stok {{ $p['stok'] }}@if (isset($p['stok_fisik']) && $p['stok_fisik'] !== $p['stok']) · fisik {{ $p['stok_fisik'] }}@endif</span></div>
                            </div>
                        </button>
                    @endforeach
                </div>
            @endif
        </section>

        <aside class="kartu keranjang">
            <h2>Keranjang</h2>
            <form method="POST" action="{{ route('pos.simpan') }}" id="form-transaksi" data-punya-pelanggan="{{ $terpilih ? 1 : 0 }}">
                @csrf
                <div id="isi-keranjang"><p class="kosong-isi" style="padding:18px 0">Belum ada barang.</p></div>
                <div id="input-item"></div>

                <div class="total"><span>Total</span><b class="angka" id="total">Rp0</b></div>

                <div class="metode" role="radiogroup" aria-label="Metode bayar">
                    <label><input type="radio" name="metode_bayar" value="tunai" @checked(old('metode_bayar', 'tunai') === 'tunai')><span>Tunai</span></label>
                    <label><input type="radio" name="metode_bayar" value="utang" @checked(old('metode_bayar') === 'utang')><span>Utang (kasbon)</span></label>
                </div>

                <div id="catatan-pelanggan" class="pesan info" style="display:none; padding:8px 10px; font-size:13px; margin-bottom:12px">
                    Untuk kasbon, cari dan pilih pelanggan terlebih dahulu di panel atas.
                </div>

                <button class="tombol utama" style="width:100%" type="submit" id="tombol-simpan" disabled>Simpan Transaksi</button>
            </form>
        </aside>
    </div>
@endsection

@push('skrip')
<script>
(() => {
    const rupiah = n => 'Rp' + Number(n).toLocaleString('id-ID');
    const katalog = {};
    document.querySelectorAll('.produk').forEach(el => {
        katalog[el.dataset.sku] = { sku: el.dataset.sku, nama: el.dataset.nama, harga: +el.dataset.harga, stok: +el.dataset.stok };
    });

    // Keranjang disimpan di sessionStorage agar tidak hilang saat mencari/memilih pelanggan.
    // Diisi ulang dari isian lama bila penyimpanan transaksi sebelumnya gagal (mis. stok kurang).
    const kunciSimpan = 'pos-keranjang';
    const strukTampil = !!document.querySelector('.struk');
    if (strukTampil) sessionStorage.removeItem(kunciSimpan);

    const keranjang = new Map();
    const isianLama = (@json(old('items', [])) || []);
    if (isianLama.length) {
        isianLama.forEach(i => { if (katalog[i.sku]) keranjang.set(i.sku, +i.jumlah); });
    } else if (!strukTampil) {
        try {
            JSON.parse(sessionStorage.getItem(kunciSimpan) || '[]')
                .forEach(([sku, jumlah]) => { if (katalog[sku]) keranjang.set(sku, jumlah); });
        } catch (e) { /* abaikan data rusak */ }
    }
    const simpanKeranjang = () => sessionStorage.setItem(kunciSimpan, JSON.stringify([...keranjang]));

    const isi = document.getElementById('isi-keranjang');
    const input = document.getElementById('input-item');
    const totalEl = document.getElementById('total');
    const simpan = document.getElementById('tombol-simpan');
    const form = document.getElementById('form-transaksi');
    const punyaPelanggan = form.dataset.punyaPelanggan === '1';

    function metodeUtang() {
        return document.querySelector('input[name=metode_bayar]:checked')?.value === 'utang';
    }

    function aturTombol() {
        simpan.disabled = keranjang.size === 0 || (metodeUtang() && !punyaPelanggan);
        document.getElementById('catatan-pelanggan').style.display = metodeUtang() && !punyaPelanggan ? 'block' : 'none';
    }

    function gambar() {
        isi.innerHTML = ''; input.innerHTML = '';
        let total = 0, i = 0;
        if (keranjang.size === 0) {
            isi.innerHTML = '<p class="kosong-isi" style="padding:18px 0">Belum ada barang.</p>';
        }
        keranjang.forEach((jumlah, sku) => {
            const p = katalog[sku];
            const subtotal = p.harga * jumlah;
            total += subtotal;
            const baris = document.createElement('div');
            baris.className = 'baris-keranjang';
            const lebih = jumlah > p.stok
                ? `<div class="rinci" style="color:var(--merah)">Melebihi stok rak (${p.stok}) — kemungkinan ditolak layanan kasir</div>` : '';
            baris.innerHTML = `<div><div class="nm"></div><div class="rinci angka">${rupiah(p.harga)} × ${jumlah} = ${rupiah(subtotal)}</div>${lebih}</div>
                <div class="jumlah"><button type="button" aria-label="Kurangi">−</button><span class="angka">${jumlah}</span><button type="button" aria-label="Tambah">+</button></div>`;
            baris.querySelector('.nm').textContent = p.nama;
            const [kurang, tambah] = baris.querySelectorAll('button');
            kurang.onclick = () => { jumlah > 1 ? keranjang.set(sku, jumlah - 1) : keranjang.delete(sku); gambar(); };
            // Jumlah boleh melebihi stok rak yang tampil: stok bisa berubah sejak halaman dibuka,
            // jadi keputusan akhir ada di API, bukan di browser.
            tambah.onclick = () => { keranjang.set(sku, jumlah + 1); gambar(); };
            isi.appendChild(baris);
            input.insertAdjacentHTML('beforeend',
                `<input type="hidden" name="items[${i}][sku]" value="${sku.replace(/"/g, '&quot;')}"><input type="hidden" name="items[${i}][jumlah]" value="${jumlah}">`);
            i++;
        });
        totalEl.textContent = rupiah(total);
        simpanKeranjang();
        aturTombol();
    }

    document.querySelectorAll('.produk').forEach(el => el.addEventListener('click', () => {
        const p = katalog[el.dataset.sku];
        keranjang.set(p.sku, (keranjang.get(p.sku) || 0) + 1);
        gambar();
    }));

    document.getElementById('cari')?.addEventListener('input', e => {
        const q = e.target.value.toLowerCase();
        document.querySelectorAll('.produk').forEach(el => {
            el.style.display = (el.dataset.nama + ' ' + el.dataset.sku).toLowerCase().includes(q) ? '' : 'none';
        });
    });

    document.querySelectorAll('input[name=metode_bayar]').forEach(r => r.addEventListener('change', aturTombol));

    document.getElementById('form-transaksi').addEventListener('submit', () => { simpan.disabled = true; simpan.textContent = 'Menyimpan…'; });
    gambar();
})();
</script>
@endpush
