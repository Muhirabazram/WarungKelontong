@extends('layouts.app')
@section('judul', 'Pesanan')

@section('isi')
    <h1>Pesanan WhatsApp</h1>
    <p class="sub">Hanya pesanan yang masuk lewat WhatsApp. Konfirmasi di sini bila pelanggan sudah mengambil barang: reservasi stok diselesaikan saat diserahkan, atau dilepas bila dibatalkan.</p>

    @include('partials.masalah', ['masalah' => session('masalah')])

    <div style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:14px">
        <span class="chip">Total: {{ $ringkasan['jumlah'] }}</span>
        <span class="chip utang">Menunggu diambil: {{ $ringkasan['dikonfirmasi'] }}</span>
        <span class="chip tunai">Diserahkan: {{ $ringkasan['diserahkan'] }}</span>
        <span class="chip">Dibatalkan: {{ $ringkasan['dibatalkan'] }}</span>
    </div>

    <form method="GET" action="{{ route('pesanan.index') }}" style="margin-bottom:14px; display:flex; gap:8px; align-items:end">
        <div style="min-width:180px">
            <label for="f-status">Status</label>
            <select id="f-status" name="status">
                <option value="">Semua</option>
                <option value="dikonfirmasi" @selected($status === 'dikonfirmasi')>Dikonfirmasi (menunggu diambil)</option>
                <option value="diserahkan" @selected($status === 'diserahkan')>Diserahkan</option>
                <option value="dibatalkan" @selected($status === 'dibatalkan')>Dibatalkan</option>
            </select>
        </div>
        <button class="tombol utama" type="submit">Terapkan</button>
        <a class="tombol biasa" href="{{ route('pesanan.index') }}">Reset</a>
    </form>

    <div class="kartu" style="padding:0; overflow-x:auto">
        <table class="angka">
            <thead><tr><th>Kode</th><th>Sumber</th><th>Pelanggan</th><th>Metode</th><th class="kanan">Total</th><th>Status</th><th>Waktu</th><th>Aksi</th></tr></thead>
            <tbody>
            @forelse ($pesanan as $p)
                <tr>
                    <td>
                        <b>{{ $p['kode'] }}</b>
                        <details style="margin-top:2px">
                            <summary class="teknis" style="cursor:pointer">detail</summary>
                            <div class="teknis" style="line-height:1.7">
                                Dicatat oleh: {{ $p['dicatat_oleh'] ?? '—' }}<br>
                                @foreach (($p['items'] ?? []) as $it)
                                    · {{ $it['sku'] }} × {{ $it['jumlah'] }} @ @rupiah($it['harga_satuan']) = @rupiah($it['subtotal'])<br>
                                @endforeach
                                @if (! empty($p['diserahkan_pada'])) Diserahkan: {{ \Illuminate\Support\Carbon::parse($p['diserahkan_pada'])->format('d/m/Y H:i') }}<br>@endif
                                @if (! empty($p['dibatalkan_pada'])) Dibatalkan: {{ \Illuminate\Support\Carbon::parse($p['dibatalkan_pada'])->format('d/m/Y H:i') }} · {{ $p['alasan_batal'] ?? '' }}@endif
                            </div>
                        </details>
                    </td>
                    <td><span class="chip">{{ $p['sumber'] }}</span></td>
                    <td>{{ $p['pelanggan'] ?? '—' }}</td>
                    <td><span class="chip {{ $p['metode_bayar'] === 'utang' ? 'utang' : 'tunai' }}">{{ $p['metode_bayar'] }}</span></td>
                    <td class="kanan">@rupiah($p['total'])</td>
                    <td>
                        <span class="chip {{ $p['status'] === 'diserahkan' ? 'tunai' : ($p['status'] === 'dibatalkan' ? 'utang' : '') }}">{{ $p['status'] }}</span>
                    </td>
                    <td>{{ \Illuminate\Support\Carbon::parse($p['terjadi_pada'])->format('d/m H:i') }}</td>
                    <td style="min-width:190px">
                        @if ($p['status'] === 'dikonfirmasi')
                            <form method="POST" action="{{ route('pesanan.serahkan', $p['kode']) }}" onsubmit="return confirm('Konfirmasi pelanggan sudah mengambil pesanan {{ $p['kode'] }}? Pesanan dicatat tunai dan stok fisik disesuaikan.')" style="margin-bottom:6px">
                                @csrf
                                <button class="tombol utama kecil" type="submit">Serahkan / Sudah Diambil</button>
                            </form>
                            <form method="POST" action="{{ route('pesanan.batalkan', $p['kode']) }}" onsubmit="return confirm('Batalkan pesanan {{ $p['kode'] }}? Reservasi stok akan dilepas.')" style="display:flex; gap:4px">
                                @csrf
                                <input name="alasan" placeholder="Alasan batal" maxlength="255" style="width:110px">
                                <button class="tombol biasa kecil" type="submit">Batalkan</button>
                            </form>
                        @else
                            <span class="teknis">selesai</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="kosong-isi">Belum ada pesanan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
