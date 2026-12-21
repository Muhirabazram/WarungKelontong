@extends('layouts.app')
@section('judul', 'Piutang Pelanggan')

@section('isi')
    <h1>Piutang Pelanggan</h1>
    <p class="sub">Sisa piutang = total transaksi utang − seluruh pembayaran sah. Pembayaran bukan penjualan baru.</p>

    @include('partials.masalah', ['masalah' => session('masalah')])

    <form class="kartu" method="GET" action="{{ route('piutang.index') }}" style="margin-bottom:18px; display:flex; gap:8px; align-items:end; flex-wrap:wrap">
        <div style="flex:2; min-width:200px"><label for="f-cari">Cari pelanggan / kode</label><input id="f-cari" name="cari" value="{{ $filter['cari'] ?? '' }}" maxlength="100" placeholder="Nama pelanggan atau kode pesanan"></div>
        <div style="flex:1; min-width:140px"><label for="f-pelanggan">Nama pelanggan</label><input id="f-pelanggan" name="pelanggan" value="{{ $filter['pelanggan'] ?? '' }}" maxlength="100"></div>
        <div style="flex:1; min-width:140px"><label for="f-kode">Kode pesanan / pembayaran</label><input id="f-kode" name="kode" value="{{ $filter['kode'] ?? '' }}" maxlength="40"></div>
        <div><label for="f-dari">Dari</label><input id="f-dari" name="dari" type="date" value="{{ $filter['dari'] ?? '' }}"></div>
        <div><label for="f-sampai">Sampai</label><input id="f-sampai" name="sampai" type="date" value="{{ $filter['sampai'] ?? '' }}"></div>
        <button class="tombol utama" type="submit">Cari / Terapkan</button>
        <a class="tombol biasa" href="{{ route('piutang.index') }}">Reset</a>
    </form>

    <h2 style="font-size:18px; margin:0 0 12px">Ringkasan Hutang per Pelanggan</h2>
    <p class="sub" style="margin-top:-6px">Semua hutang pelanggan yang sama diakumulasi pada satu Customer ID, meskipun beda hari atau beda barang. Angka di bawah adalah total keseluruhan, bukan jumlah pesanan.</p>

    <div class="kartu" style="padding:0; overflow-x:auto; margin-bottom:24px">
        <table class="angka">
            <thead><tr><th>Customer ID</th><th>Nama pelanggan</th><th>Telepon</th><th class="kanan">Total hutang</th><th class="kanan">Sudah dibayar</th><th class="kanan">Sisa hutang</th></tr></thead>
            <tbody>
            @forelse ($perPelanggan as $pp)
                <tr>
                    <td><b>{{ $pp['pelanggan_kode'] ?? '—' }}</b></td>
                    <td>{{ $pp['pelanggan'] }}</td>
                    <td>{{ $pp['telepon'] ?? '—' }}</td>
                    <td class="kanan">@rupiah($pp['total_hutang'])</td>
                    <td class="kanan">@rupiah($pp['total_dibayar'])</td>
                    <td class="kanan"><b>@rupiah($pp['sisa'])</b></td>
                </tr>
            @empty
                <tr><td colspan="6" class="kosong-isi">Belum ada hutang pelanggan.</td></tr>
            @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5"><b>{{ $ringkasanHutang['jumlah_pelanggan'] }} pelanggan berhutang</b></td>
                    <td class="kanan"><b>@rupiah($ringkasanHutang['total_sisa_hutang'])</b></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <h2 style="font-size:18px; margin:0 0 12px">Daftar Piutang Pelanggan</h2>

    <div class="kartu" style="padding:0; overflow-x:auto; margin-bottom:24px">
        <table class="angka">
            <thead><tr><th>Kode</th><th>Pelanggan</th><th>Tanggal</th><th class="kanan">Total</th><th class="kanan">Dibayar</th><th class="kanan">Sisa</th><th>Status</th><th>Bayar</th></tr></thead>
            <tbody>
            @forelse ($piutang as $p)
                <tr>
                    <td>
                        <b>{{ $p['kode'] }}</b>
                        <details style="margin-top:2px">
                            <summary class="teknis" style="cursor:pointer">detail</summary>
                            <div class="teknis" style="line-height:1.7">
                                Pelanggan: {{ $p['pelanggan'] ?? '—' }} ({{ $p['pelanggan_kode'] ?? 'tanpa kode' }})<br>
                                Total transaksi: @rupiah($p['total_transaksi'])<br>
                                Sudah dibayar: @rupiah($p['total_dibayar'])<br>
                                Sisa: @rupiah($p['sisa'])<br>
                                Status: {{ $p['status'] }}
                                @if (! empty($p['items']))
                                    <br>Barang:
                                    @foreach ($p['items'] as $it)
                                        <br>· {{ $it['sku'] }} × {{ $it['jumlah'] }} = @rupiah($it['subtotal'])
                                    @endforeach
                                @endif
                            </div>
                        </details>
                    </td>
                    <td>{{ $p['pelanggan'] ?? '—' }}<div class="teknis">{{ $p['pelanggan_kode'] ?? '' }}</div></td>
                    <td>{{ $p['tanggal'] ? \Illuminate\Support\Carbon::parse($p['tanggal'])->format('d/m/Y H:i') : '—' }}</td>
                    <td class="kanan">@rupiah($p['total_transaksi'])</td>
                    <td class="kanan">@rupiah($p['total_dibayar'])</td>
                    <td class="kanan"><b>@rupiah($p['sisa'])</b></td>
                    <td><span class="chip {{ $p['status'] === 'lunas' ? 'tunai' : 'utang' }}">{{ $p['status'] }}</span></td>
                    <td>
                        @if ($p['sisa'] > 0)
                        <form method="POST" action="{{ route('piutang.bayar', $p['kode']) }}" style="display:flex; gap:6px; align-items:center">
                            @csrf
                            <div style="width:130px">@include('partials.uang', ['name' => 'jumlah', 'id' => 'uang-jumlah-'.$p['kode'], 'placeholder' => 'Jumlah'])</div>
                            <input name="catatan" placeholder="Catatan" maxlength="255" style="width:120px">
                            <button class="tombol utama kecil" type="submit">Bayar</button>
                        </form>
                        @else
                            <span class="chip tunai">lunas</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="kosong-isi">Belum ada piutang.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <h2 style="font-size:18px; margin:0 0 12px">Mutasi Pembayaran Hutang</h2>
    <p class="sub" style="margin-top:-6px">Kode pembayaran berikutnya: <b>{{ $kode['pay'] ?? '—' }}</b> (dipakai saat pembayaran disimpan)</p>

    <div class="kartu" style="padding:0; overflow-x:auto">
        <table class="angka">
            <thead><tr><th>Tanggal</th><th>Kode Bayar</th><th>Pesanan</th><th>Pelanggan</th><th class="kanan">Jumlah</th><th>Diterima</th><th>Detail</th></tr></thead>
            <tbody>
            @forelse ($pembayaran as $b)
                <tr>
                    <td>{{ $b['tanggal'] ? \Illuminate\Support\Carbon::parse($b['tanggal'])->format('d/m/Y H:i') : '—' }}</td>
                    <td><b>{{ $b['kode'] }}</b></td>
                    <td>{{ $b['pesanan_kode'] ?? '—' }}</td>
                    <td>{{ $b['pelanggan'] ?? '—' }}<div class="teknis">{{ $b['pelanggan_kode'] ?? '' }}</div></td>
                    <td class="kanan">@rupiah($b['jumlah'])</td>
                    <td>{{ $b['diterima_oleh'] }}</td>
                    <td>
                        <details>
                            <summary class="teknis" style="cursor:pointer">detail</summary>
                            <div class="teknis" style="line-height:1.7">
                                Kode pembayaran: {{ $b['kode'] }}<br>
                                Pesanan: {{ $b['pesanan_kode'] ?? '—' }}<br>
                                Pelanggan: {{ $b['pelanggan'] ?? '—' }} ({{ $b['pelanggan_kode'] ?? '—' }})<br>
                                Jumlah: @rupiah($b['jumlah'])<br>
                                Diterima oleh: {{ $b['diterima_oleh'] }}<br>
                                Waktu: {{ $b['tanggal'] ? \Illuminate\Support\Carbon::parse($b['tanggal'])->format('d/m/Y H:i') : '—' }}<br>
                                Catatan: {{ $b['catatan'] ?? 'tidak ada catatan' }}
                            </div>
                        </details>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="kosong-isi">Belum ada pembayaran hutang pada filter ini.</td></tr>
            @endforelse
            </tbody>
            <tfoot>
                <tr><td colspan="4"><b>{{ $ringkasan['jumlah_pembayaran'] }} pembayaran</b></td><td class="kanan"><b>@rupiah($ringkasan['total'])</b></td><td colspan="2"></td></tr>
            </tfoot>
        </table>
    </div>
@endsection
