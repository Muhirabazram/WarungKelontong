{{--
    Menampilkan Problem Details (RFC 9457) dari API dengan bahasa yang jelas.
    $masalah: array berisi type, title, status, detail, dan medan perluasan (sisa_stok, errors).
--}}
@if (! empty($masalah))
    <div class="pesan galat" role="alert">
        <strong>{{ $masalah['title'] ?? 'Permintaan gagal' }}</strong>
        {{ $masalah['detail'] ?? '' }}

        @if (! empty($masalah['sisa_stok']))
            <ul>
                @foreach ($masalah['sisa_stok'] as $s)
                    <li>
                        <b>{{ $s['sku'] }}</b>: diminta {{ $s['diminta'] ?? '?' }},
                        tersedia {{ $s['stok_kasir'] ?? $s['stok_gudang'] ?? 0 }}
                    </li>
                @endforeach
            </ul>
        @endif

        @if (! empty($masalah['errors']))
            <ul>
                @foreach ($masalah['errors'] as $medan => $daftar)
                    @foreach ((array) $daftar as $teks)
                        <li>{{ $teks }}</li>
                    @endforeach
                @endforeach
            </ul>
        @endif

        @isset($masalah['status'])
            <div class="teknis">HTTP {{ $masalah['status'] }} · {{ $masalah['type'] ?? '' }}</div>
        @endisset
    </div>
@endif
