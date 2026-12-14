@extends('layouts.app')
@section('judul', 'Penerimaan Kulakan')

@section('isi')
    <h1>Penerimaan Kulakan</h1>
    <p class="sub">Stok gudang baru bertambah setelah nota disahkan. Barang rusak tidak dihitung sebagai stok layak jual.</p>

    @include('partials.masalah', ['masalah' => session('masalah')])

    @php($daftarSku = collect($stok)->where('lokasi', 'gudang')->map(fn ($s) => ['sku' => $s['sku'], 'nama' => $s['nama']])->values())

    <div class="kartu" style="padding:0; overflow-x:auto; margin-bottom:20px">
        <table class="angka">
            <thead><tr><th>Nomor</th><th>Pemasok</th><th>Tanggal</th><th>Faktur</th><th>Nota</th><th class="kanan">Total</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
            @forelse ($kulakan as $k)
                <tr>
                    <td>
                        <b>{{ $k['nomor'] }}</b>
                        <details style="margin-top:2px">
                            <summary class="teknis" style="cursor:pointer">detail</summary>
                            <div class="teknis" style="line-height:1.7">
                                Dicatat oleh: {{ $k['dicatat_oleh'] ?? '—' }}<br>
                                Disahkan oleh: {{ $k['disahkan_oleh'] ?? 'belum' }}<br>
                                Bukti nota: {{ $k['bukti_nota'] ?? 'tidak ada' }}<br>
                                @foreach (($k['items'] ?? []) as $it)
                                    · {{ $it['sku'] }} · diterima {{ $it['jumlah_diterima'] }}, rusak {{ $it['jumlah_rusak'] }},
                                    harga @rupiah($it['harga_beli']) = @rupiah($it['subtotal'])<br>
                                @endforeach
                            </div>
                        </details>
                    </td>
                    <td>{{ $k['pemasok'] }}</td>
                    <td>{{ \Illuminate\Support\Carbon::parse($k['tanggal'])->format('d/m/Y') }}</td>
                    <td>{{ $k['nomor_faktur'] ?? '—' }}</td>
                    <td>
                        @if (! empty($k['bukti_nota']))
                            <a href="{{ rtrim(config('warung.layanan.gudang'), '/').'/'.$k['bukti_nota'] }}" target="_blank" rel="noopener">Lihat nota</a>
                        @else
                            —
                        @endif
                    </td>
                    <td class="kanan">@rupiah($k['total'])</td>
                    <td><span class="chip {{ $k['status'] === 'disahkan' ? 'tunai' : 'utang' }}">{{ $k['status'] }}</span></td>
                    <td>
                        @if ($k['status'] === 'draft')
                            @if (\App\Support\Pengguna::punyaPeran('pemilik'))
                                <form method="POST" action="{{ route('kulakan.sahkan', $k['nomor']) }}" onsubmit="return confirm('Sahkan nota {{ $k['nomor'] }}? Stok gudang akan bertambah sesuai barang layak.')">
                                    @csrf
                                    <button class="tombol utama kecil" type="submit">Sahkan</button>
                                </form>
                            @else
                                <span class="chip utang">menunggu pemilik</span>
                            @endif
                        @else
                            <span class="chip tunai">stok masuk</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="kosong-isi">Belum ada nota kulakan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <form class="kartu" method="POST" action="{{ route('kulakan.simpan') }}" enctype="multipart/form-data">
        @csrf
        <h2 style="font-size:17px; margin:0 0 12px">Nota kulakan baru <span style="font-size:13px; font-weight:400; color:var(--redup)">· kode berikutnya: <b>{{ $kode['kul'] ?? 'KUL-…' }}</b></span></h2>
        <div class="grid-2" style="margin-bottom:10px">
            <div><label for="pemasok">Pemasok / distributor</label><input id="pemasok" name="pemasok" value="{{ old('pemasok') }}" maxlength="100" required></div>
            <div><label for="tanggal">Tanggal</label><input id="tanggal" name="tanggal" type="date" value="{{ old('tanggal', now()->toDateString()) }}" required></div>
        </div>
        <div class="grid-2" style="margin-bottom:14px">
            <div><label for="faktur">Nomor faktur (opsional)</label><input id="faktur" name="nomor_faktur" value="{{ old('nomor_faktur') }}" maxlength="64"></div>
            <div><label for="nota">Bukti nota / foto (jpg, png, webp, pdf · maks 5 MB)</label><input id="nota" name="bukti_nota" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf"></div>
        </div>

        <table class="angka" style="margin-bottom:12px">
            <thead><tr><th>SKU / Barang</th><th class="kanan">Dipesan</th><th class="kanan">Diterima</th><th class="kanan">Rusak</th><th class="kanan">Harga beli/unit</th></tr></thead>
            <tbody id="baris-item">
            @for ($i = 0; $i < max(1, count(old('items', [0]))); $i++)
                <tr>
                    <td>
                        <select name="items[{{ $i }}][sku]" required style="min-width:220px">
                            <option value="">— pilih barang —</option>
                            @foreach ($daftarSku as $s)
                                <option value="{{ $s['sku'] }}" @selected(old("items.$i.sku") === $s['sku'])>{{ $s['sku'] }} · {{ $s['nama'] }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td><input name="items[{{ $i }}][jumlah_dipesan]" type="number" min="0" value="{{ old("items.$i.jumlah_dipesan", 0) }}" required></td>
                    <td><input name="items[{{ $i }}][jumlah_diterima]" type="number" min="0" value="{{ old("items.$i.jumlah_diterima", 0) }}" required></td>
                    <td><input name="items[{{ $i }}][jumlah_rusak]" type="number" min="0" value="{{ old("items.$i.jumlah_rusak", 0) }}"></td>
                    <td>@include('partials.uang', ['name' => "items[$i][harga_beli]", 'value' => old("items.$i.harga_beli", 0)])</td>
                </tr>
            @endfor
            </tbody>
        </table>
        <button class="tombol biasa" type="button" id="tambah-baris">+ Baris barang</button>
        <button class="tombol utama" type="submit" style="margin-left:8px">Simpan Draft</button>
    </form>
@endsection

@push('skrip')
<script>
(() => {
    const daftar = @json($daftarSku);
    const opsi = daftar.map(s => `<option value="${s.sku}">${s.sku} · ${s.nama.replace(/</g, '&lt;')}</option>`).join('');
    let i = {{ max(1, count(old('items', [0]))) }};

    document.getElementById('tambah-baris').addEventListener('click', () => {
        document.getElementById('baris-item').insertAdjacentHTML('beforeend', `
            <tr>
                <td><select name="items[${i}][sku]" required style="min-width:220px"><option value="">— pilih barang —</option>${opsi}</select></td>
                <td><input name="items[${i}][jumlah_dipesan]" type="number" min="0" value="0" required></td>
                <td><input name="items[${i}][jumlah_diterima]" type="number" min="0" value="0" required></td>
                <td><input name="items[${i}][jumlah_rusak]" type="number" min="0" value="0"></td>
                <td><input type="text" inputmode="numeric" class="input-uang" data-raw="uang-items-${i}-harga_beli-raw" value="0"><input id="uang-items-${i}-harga_beli-raw" type="hidden" name="items[${i}][harga_beli]" value="0"></td>
            </tr>`);
        pasangInputUang(document.getElementById('baris-item'));
        i++;
    });
})();
</script>
@endpush
