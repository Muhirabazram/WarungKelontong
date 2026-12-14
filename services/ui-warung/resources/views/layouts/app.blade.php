@php
    $pengguna = \App\Support\Pengguna::data();

    // Perbaikan Desember: bila menu lebih dari 4, sisanya masuk dropdown.
    $menuAtas = collect(\App\Support\Pengguna::menu());
    $menuUtama = $menuAtas->take(4);
    $menuSisa = $menuAtas->slice(4);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('judul', 'Warung Kelontong') · Warung Kelontong</title>
    <style>
        :root {
            --kertas: #f7f4ee; --kartu: #ffffff; --tinta: #1d2420; --redup: #5f6b64; --garis: #e3ddd2;
            --hijau: #1d6b4f; --hijau-tua: #134a37; --hijau-muda: #e4f1ea;
            --merah: #b42318; --merah-muda: #fdecea; --kuning: #8a5a00; --kuning-muda: #fff4d6;
            --radius: 10px;
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--kertas); color: var(--tinta);
               font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        a { color: var(--hijau); }
        .angka { font-variant-numeric: tabular-nums; }
        header.atas { background: var(--hijau-tua); color: #fff; }
        header.atas .isi { max-width: 1180px; margin: 0 auto; padding: 0 20px; display: flex; align-items: center; gap: 24px; min-height: 60px; }
        .merek { font-weight: 700; letter-spacing: .2px; color: #fff; text-decoration: none; display: flex; align-items: center; gap: 10px; }
        .merek span.ikon { background: #f2c14e; color: var(--hijau-tua); width: 30px; height: 30px; border-radius: 7px; display: grid; place-items: center; font-weight: 800; }
        nav.menu { display: flex; gap: 4px; flex: 1; flex-wrap: wrap; }
        nav.menu a { color: #d6eadf; text-decoration: none; padding: 8px 12px; border-radius: 8px; }
        nav.menu a:hover { background: rgba(255,255,255,.08); color: #fff; }
        nav.menu a.aktif { background: rgba(255,255,255,.15); color: #fff; font-weight: 600; }
        nav.menu details.dropdown { position: relative; }        nav.menu details.dropdown > summary { color: #d6eadf; padding: 8px 12px; border-radius: 8px; cursor: pointer; list-style: none; }
        nav.menu details.dropdown > summary::-webkit-details-marker { display: none; }
        nav.menu details.dropdown > summary:hover, nav.menu details.dropdown[open] > summary { background: rgba(255,255,255,.08); color: #fff; }
        .dropdown-isi { position: absolute; top: calc(100% + 6px); left: 0; background: #fff; border: 1px solid var(--garis);
                         border-radius: 10px; min-width: 210px; padding: 6px; box-shadow: 0 8px 24px rgba(0,0,0,.14); z-index: 50; display: grid; }
        .dropdown-isi a { color: var(--tinta) !important; padding: 8px 12px; border-radius: 6px; text-decoration: none; }
        .dropdown-isi a:hover, .dropdown-isi a.aktif { background: var(--hijau-muda); color: var(--hijau-tua) !important; }
        .pengguna { display: flex; align-items: center; gap: 12px; font-size: 14px; }
        .lencana { background: #f2c14e; color: var(--hijau-tua); border-radius: 999px; padding: 2px 10px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; }
        .lencana.kosong { background: #d5d9d7; color: #39423e; }
        main { max-width: 1180px; margin: 0 auto; padding: 28px 20px 60px; }
        h1 { font-size: 24px; margin: 0 0 4px; }
        .sub { color: var(--redup); margin: 0 0 22px; }
        .kartu { background: var(--kartu); border: 1px solid var(--garis); border-radius: var(--radius); padding: 18px; }
        .tombol { display: inline-flex; align-items: center; justify-content: center; gap: 6px; border: 1px solid transparent; border-radius: 8px;
                  padding: 9px 16px; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
        .tombol.utama { background: var(--hijau); color: #fff; }
        .tombol.utama:hover { background: var(--hijau-tua); }
        .tombol.utama:disabled { background: #9db3a9; cursor: not-allowed; }
        .tombol.biasa { background: #fff; border-color: var(--garis); color: var(--tinta); }
        .tombol.hantu { background: transparent; color: #fff; border-color: rgba(255,255,255,.35); padding: 6px 12px; }
        .tombol.kecil { padding: 4px 10px; font-size: 13px; }
        label { display: block; font-size: 13px; font-weight: 600; color: var(--redup); margin-bottom: 4px; }
        input, select { font: inherit; padding: 8px 10px; border: 1px solid var(--garis); border-radius: 8px; background: #fff; width: 100%; }
        input:focus, select:focus { outline: 2px solid var(--hijau-muda); border-color: var(--hijau); }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 12px; text-transform: uppercase; letter-spacing: .5px; color: var(--redup); font-weight: 600; padding: 10px 12px; border-bottom: 1px solid var(--garis); }
        td { padding: 10px 12px; border-bottom: 1px solid #efeae1; vertical-align: top; }
        tr:last-child td { border-bottom: 0; }
        td.kanan, th.kanan { text-align: right; }
        .pesan { border-radius: var(--radius); padding: 12px 16px; margin-bottom: 18px; border: 1px solid; }
        .pesan.galat { background: var(--merah-muda); border-color: #f4c7c3; color: #7a1a12; }
        .pesan.sukses { background: var(--hijau-muda); border-color: #bfdccd; color: var(--hijau-tua); }
        .pesan.info { background: #eef3f8; border-color: #cfdbe7; color: #23415f; }
        .pesan strong { display: block; margin-bottom: 2px; }
        .pesan ul { margin: 6px 0 0; padding-left: 20px; }
        .teknis { font: 12px/1.4 ui-monospace, SFMono-Regular, Menlo, monospace; opacity: .8; margin-top: 6px; }
        .chip { display: inline-block; font-size: 12px; padding: 1px 8px; border-radius: 999px; background: #eef0ee; color: #3d4742; }
        .chip.tunai { background: var(--hijau-muda); color: var(--hijau-tua); }
        .chip.utang { background: var(--kuning-muda); color: var(--kuning); }
        .kosong-isi { text-align: center; color: var(--redup); padding: 36px 12px; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        /* Tabel yang dapat digulir: header tetap terlihat. */
        table.tabel-gulir thead th { position: sticky; top: 0; background: var(--kartu); z-index: 1; }
        @media (max-width: 860px) { header.atas .isi { flex-wrap: wrap; padding: 10px 20px; } .grid-2 { grid-template-columns: 1fr; } }
    </style>
    @stack('gaya')
</head>
<body>
<header class="atas">
    <div class="isi">
        <a class="merek" href="{{ route('beranda') }}"><span class="ikon">W</span> Warung Kelontong</a>
        <nav class="menu" aria-label="Menu utama">
            @foreach ($menuUtama as $m)
                <a href="{{ route($m['rute']) }}" @class(['aktif' => request()->routeIs($m['rute'], $m['rute'].'.*', str_replace('.index', '', $m['rute']).'.*')])>{{ $m['label'] }}</a>
            @endforeach
            @if ($menuSisa->isNotEmpty())
                <details class="dropdown">
                    <summary>Lainnya ▾</summary>
                    <div class="dropdown-isi">
                        @foreach ($menuSisa as $m)
                            <a href="{{ route($m['rute']) }}" @class(['aktif' => request()->routeIs($m['rute'], $m['rute'].'.*', str_replace('.index', '', $m['rute']).'.*')])>{{ $m['label'] }}</a>
                        @endforeach
                    </div>
                </details>
            @endif
        </nav>
        <div class="pengguna">
            <span>{{ $pengguna['nama'] ?? $pengguna['username'] }}</span>
            @forelse ($pengguna['peran'] ?? [] as $p)
                <span class="lencana">{{ $p }}</span>
            @empty
                <span class="lencana kosong">tanpa peran</span>
            @endforelse
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="tombol hantu" type="submit">Keluar</button>
            </form>
        </div>
    </div>
</header>
<main>
    @if (session('sukses'))
        <div class="pesan sukses" role="status">{{ session('sukses') }}</div>
    @endif
    @if ($errors->any())
        <div class="pesan galat" role="alert">
            <strong>Isian belum valid</strong>
            <ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif
    @yield('isi')
</main>
@stack('skrip')
<script>
// Kotak isian uang: tampilkan format ribuan, simpan angka asli di hidden input.
(() => {
    const format = el => {
        const angka = el.value.replace(/\D/g, '');
        el.value = angka ? Number(angka).toLocaleString('id-ID') : '';
        const raw = document.getElementById(el.dataset.raw);
        if (raw) raw.value = angka === '' ? 0 : angka;
    };
    document.addEventListener('input', e => {
        if (e.target.classList?.contains('input-uang')) format(e.target);
    });
    document.querySelectorAll('.input-uang').forEach(format);
    window.pasangInputUang = akar => akar.querySelectorAll('.input-uang').forEach(format);

    // Tutup dropdown menu saat klik di luar.
    document.addEventListener('click', e => {
        document.querySelectorAll('details.dropdown[open]').forEach(d => {
            if (!d.contains(e.target)) d.removeAttribute('open');
        });
    });

    // Semua tabel: bila lebih dari 10 baris, wadahnya dibuat dapat digulir.
    document.querySelectorAll('table').forEach(t => {
        const jumlah = t.querySelectorAll('tbody tr').length;
        const wadah = t.closest('.kartu');
        if (jumlah > 10 && wadah && !wadah.style.maxHeight) {
            wadah.style.maxHeight = '470px';
            wadah.style.overflowY = 'auto';
            wadah.style.overflowX = 'auto';
            t.classList.add('tabel-gulir');
        }
    });
})();
</script>
</body>
</html>
