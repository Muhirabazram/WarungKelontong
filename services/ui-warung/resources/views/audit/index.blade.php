@extends('layouts.app')
@section('judul', 'Audit Aktivitas')

@section('isi')
    <h1>Audit Aktivitas</h1>
    <p class="sub">Jejak tindakan penting di layanan kasir dan inventori. Tidak dapat dihapus dari aplikasi.</p>

    @include('partials.masalah', ['masalah' => session('masalah')])

    <form class="kartu" method="GET" action="{{ route('audit.index') }}" style="margin-bottom:18px; display:flex; gap:8px; align-items:end; flex-wrap:wrap">
        <div style="flex:1; min-width:150px">
            <label for="a-pengguna">Pengguna</label>
            <select id="a-pengguna" name="pengguna">
                <option value="">Semua pengguna</option>
                @foreach ($opsi['pengguna'] as $p)
                    <option value="{{ $p }}" @selected(($filter['pengguna'] ?? '') === $p)>{{ $p }}</option>
                @endforeach
            </select>
        </div>
        <div style="flex:1; min-width:170px">
            <label for="a-aktivitas">Aktivitas</label>
            <select id="a-aktivitas" name="aktivitas">
                <option value="">Semua aktivitas</option>
                @foreach ($opsi['aktivitas'] as $kode)
                    <option value="{{ $kode }}" @selected(($filter['aktivitas'] ?? '') === $kode)>{{ \App\Support\Aktivitas::label($kode) }}</option>
                @endforeach
            </select>
        </div>
        <div><label for="a-dari">Dari</label><input id="a-dari" name="dari" type="date" value="{{ $filter['dari'] ?? '' }}"></div>
        <div><label for="a-sampai">Sampai</label><input id="a-sampai" name="sampai" type="date" value="{{ $filter['sampai'] ?? '' }}"></div>
        <button class="tombol utama" type="submit">Terapkan</button>
        <a class="tombol biasa" href="{{ route('audit.index') }}">Reset</a>
    </form>

    @foreach ([['Audit Layanan Kasir', $auditKasir], ['Audit Layanan Inventori', $auditGudang]] as [$judul, $baris])
        <h2 style="font-size:17px; margin:0 0 10px">{{ $judul }}</h2>
        <div class="kartu" style="padding:0; overflow-x:auto; margin-bottom:20px">
            <table class="angka">
                <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aktivitas</th><th>Perubahan</th><th>Hasil</th></tr></thead>
                <tbody>
                @forelse ($baris as $a)
                    <tr>
                        <td style="white-space:nowrap">{{ \Illuminate\Support\Carbon::parse($a['terjadi_pada'])->format('d/m H:i') }}</td>
                        <td>{{ $a['pengguna'] ?? '—' }}</td>
                        <td>{{ \App\Support\Aktivitas::label($a['aktivitas'] ?? null) }}</td>
                        <td>
                            @php($rinci = \App\Support\Aktivitas::rincian($a['data_sebelum'] ?? null, $a['data_sesudah'] ?? null))
                            @if (count($rinci) > 0)
                                <details>
                                    <summary class="teknis" style="cursor:pointer">detail</summary>
                                    <table class="angka" style="font-size:12px; margin-top:4px">
                                        @foreach ($rinci as $x)
                                            <tr><td>{{ $x['kunci'] }}</td><td>{{ $x['sebelum'] }}</td><td>→</td><td>{{ $x['sesudah'] }}</td></tr>
                                        @endforeach
                                    </table>
                                    <div class="teknis">Referensi: {{ $a['referensi'] ?? '—' }} · IP: {{ $a['ip'] ?? '—' }}</div>
                                </details>
                            @else
                                <span class="teknis">{{ $a['referensi'] ?? '—' }}</span>
                            @endif
                        </td>
                        <td><span class="chip {{ $a['hasil'] === 'berhasil' ? 'tunai' : 'utang' }}">{{ $a['hasil'] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="kosong-isi">Belum ada audit.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endforeach
@endsection
