@extends('layouts.app')
@section('judul', 'Akun Saya')

@section('isi')
    <h1>Akun Saya</h1>
    <p class="sub">Identitas menurut layanan kasir (GET /api/v1/saya), dibaca dari access token Anda.</p>

    @include('partials.masalah', ['masalah' => session('masalah')])

    @if (empty($saya['peran']))
        <div class="pesan info">Akun Anda belum memiliki peran (kasir atau pemilik). Minta pemilik warung menetapkan peran di Keycloak.</div>
    @endif

    <div class="kartu" style="max-width:640px; margin-bottom:22px">
        <table>
            <tr><td>Username</td><td><b>{{ $saya['username'] ?? '—' }}</b></td></tr>
            <tr><td>Nama</td><td>{{ $saya['nama'] ?? '—' }}</td></tr>
            <tr><td>Peran</td><td>@forelse ($saya['peran'] ?? [] as $p)<span class="lencana">{{ $p }}</span> @empty — @endforelse</td></tr>
            <tr><td>Scope di token</td><td>@foreach ($saya['scope'] ?? [] as $s)<span class="chip">{{ $s }}</span> @endforeach</td></tr>
            <tr><td>Aplikasi (azp)</td><td>{{ $saya['klien'] ?? '—' }}</td></tr>
            <tr><td>Token berlaku sampai</td><td>{{ isset(session('pengguna')['kedaluwarsa']) ? \Illuminate\Support\Carbon::createFromTimestamp(session('pengguna')['kedaluwarsa'], 'Asia/Jakarta')->format('H.i.s').' WIB' : '—' }}</td></tr>
        </table>
    </div>

    @if (\App\Support\Pengguna::punyaPeran('pemilik'))
        <h2 style="font-size:18px; margin:0 0 10px">Kelola Akun Pegawai</h2>
        <p class="sub">Pemilik dapat mengubah data akun kasir maupun pemilik: nama, email, status aktif, peran, dan kata sandi.</p>

        <div style="display:grid; gap:14px">
            @forelse ($daftarAkun as $a)
                <form class="kartu" method="POST" action="{{ route('akun.ubah', $a['id']) }}">
                    @csrf @method('PUT')
                    <div style="display:flex; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:10px">
                        <b>{{ $a['username'] }}</b>
                        <span>
                            @forelse ($a['peran'] as $p)<span class="lencana">{{ $p }}</span> @empty <span class="lencana kosong">tanpa peran</span> @endforelse
                            <span class="chip {{ $a['aktif'] ? 'tunai' : 'utang' }}">{{ $a['aktif'] ? 'aktif' : 'nonaktif' }}</span>
                        </span>
                    </div>
                    <div class="grid-2" style="margin-bottom:8px">
                        <div><label>Nama depan</label><input name="nama_depan" value="{{ $a['nama_depan'] }}" maxlength="100" required></div>
                        <div><label>Nama belakang</label><input name="nama_belakang" value="{{ $a['nama_belakang'] }}" maxlength="100"></div>
                    </div>
                    <div class="grid-2" style="margin-bottom:8px">
                        <div><label>Email</label><input name="email" type="email" value="{{ $a['email'] }}" maxlength="150"></div>
                        <div><label>Peran</label>
                            <select name="peran">
                                <option value="">— tanpa peran —</option>
                                <option value="kasir" @selected(in_array('kasir', $a['peran'], true))>Kasir</option>
                                <option value="pemilik" @selected(in_array('pemilik', $a['peran'], true))>Pemilik</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid-2" style="margin-bottom:10px">
                        <div><label>Kata sandi baru (kosongkan bila tidak diubah)</label><input name="password" type="password" minlength="6" maxlength="100" autocomplete="new-password"></div>
                        <div style="display:flex; align-items:center; gap:8px; padding-top:18px">
                            <input type="checkbox" name="aktif" value="1" id="aktif-{{ $a['id'] }}" style="width:auto" @checked($a['aktif'])>
                            <label for="aktif-{{ $a['id'] }}" style="margin:0">Akun aktif</label>
                        </div>
                    </div>
                    <button class="tombol utama kecil" type="submit">Simpan Perubahan</button>
                </form>
            @empty
                <div class="kartu kosong-isi">Daftar akun tidak tersedia (Keycloak tidak terjangkau?).</div>
            @endforelse
        </div>
    @endif
@endsection
