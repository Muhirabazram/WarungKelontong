<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · Warung Kelontong</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 20px;
               background: #134a37; color: #1d2420; font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .papan { width: 100%; max-width: 400px; background: #fff; border-radius: 14px; overflow: hidden; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
        .kepala { background: #f2c14e; padding: 22px 26px; }
        .kepala h1 { margin: 0; font-size: 22px; color: #134a37; }
        .kepala p { margin: 2px 0 0; color: #5c4a14; font-size: 14px; }
        .badan { padding: 24px 26px 26px; }
        button { width: 100%; border: 0; border-radius: 9px; padding: 12px; font: inherit; font-weight: 700; background: #1d6b4f; color: #fff; cursor: pointer; }
        button:hover { background: #134a37; }
        .pesan { border-radius: 9px; padding: 11px 14px; margin-bottom: 16px; font-size: 14px; border: 1px solid; }
        .pesan.galat { background: #fdecea; border-color: #f4c7c3; color: #7a1a12; }
        .pesan.info { background: #eef3f8; border-color: #cfdbe7; color: #23415f; }
        .teknis { font: 12px/1.4 ui-monospace, Menlo, monospace; opacity: .8; margin-top: 4px; }
        .catatan { color: #5f6b64; font-size: 13px; margin: 16px 0 0; }
    </style>
</head>
<body>
<main class="papan">
    <div class="kepala">
        <h1>Warung Kelontong</h1>
        <p>Kasir digital &amp; buku transaksi</p>
    </div>
    <div class="badan">
        @if (session('galat'))
            <div class="pesan galat" role="alert">
                {{ session('galat') }}
                @if (session('galat_teknis'))
                    <div class="teknis">{{ session('galat_teknis') }}</div>
                @endif
            </div>
        @endif
        @if (session('info'))
            <div class="pesan info" role="status">{{ session('info') }}</div>
        @endif

        <form method="POST" action="{{ route('login.mulai') }}">
            @csrf
            <button type="submit">Masuk dengan akun pegawai</button>
        </form>
        <p class="catatan">
            Anda akan diarahkan ke halaman login Keycloak. Kata sandi hanya diketik di sana
            dan tidak pernah disimpan oleh aplikasi ini.
        </p>
    </div>
</main>
</body>
</html>
