@php
    // Ikon produk dipilih otomatis dari kata kunci nama barang.
    $n = strtolower($nama ?? '');
    $ikon = match (true) {
        str_contains($n, 'beras') => 'beras',
        str_contains($n, 'minyak') => 'minyak',
        str_contains($n, 'gula') => 'gula',
        str_contains($n, 'telur') => 'telur',
        str_contains($n, 'mie'), str_contains($n, 'mi instan'), str_contains($n, 'noodle') => 'mie',
        str_contains($n, 'sabun'), str_contains($n, 'deterjen') => 'sabun',
        default => 'barang',
    };
@endphp
<svg data-ikon="{{ $ikon }}" width="{{ $ukuran ?? 52 }}" height="{{ $ukuran ?? 52 }}" viewBox="0 0 64 64"
     role="img" aria-label="Ikon {{ $ikon }}" xmlns="http://www.w3.org/2000/svg">
    @switch($ikon)
        @case('beras')
            <path d="M20 22 L44 22 L48 56 L16 56 Z" fill="#f3ead7" stroke="#1d6b4f" stroke-width="2" stroke-linejoin="round"/>
            <path d="M20 22 Q32 13 44 22" fill="#e4d7b8" stroke="#1d6b4f" stroke-width="2"/>
            <path d="M24 30 h16" stroke="#c9b78e" stroke-width="1.5"/>
            <text x="32" y="46" text-anchor="middle" font-size="9" font-family="Segoe UI, sans-serif" fill="#1d6b4f" font-weight="700">BERAS</text>
            @break

        @case('minyak')
            <rect x="26" y="7" width="12" height="9" rx="2" fill="#f2c14e" stroke="#1d6b4f" stroke-width="2"/>
            <path d="M26 16 h12 l5 9 v27 a4 4 0 0 1 -4 4 h-14 a4 4 0 0 1 -4 -4 v-27 z" fill="#f6d97a" stroke="#1d6b4f" stroke-width="2" stroke-linejoin="round"/>
            <rect x="25" y="36" width="14" height="11" rx="1" fill="#fffdf2" stroke="#1d6b4f" stroke-width="1.5"/>
            <path d="M28 41 h8 M28 44 h6" stroke="#1d6b4f" stroke-width="1.2"/>
            @break

        @case('gula')
            <path d="M22 17 h20 l4 35 h-28 z" fill="#eef6f1" stroke="#1d6b4f" stroke-width="2" stroke-linejoin="round"/>
            <path d="M22 17 q10 -5 20 0" fill="#d9ebe0" stroke="#1d6b4f" stroke-width="2"/>
            <circle cx="27" cy="30" r="1.3" fill="#1d6b4f"/><circle cx="33" cy="28" r="1.3" fill="#1d6b4f"/>
            <circle cx="38" cy="31" r="1.3" fill="#1d6b4f"/><circle cx="30" cy="35" r="1.3" fill="#1d6b4f"/>
            <circle cx="36" cy="37" r="1.3" fill="#1d6b4f"/><circle cx="27" cy="40" r="1.3" fill="#1d6b4f"/>
            <text x="32" y="49" text-anchor="middle" font-size="8" font-family="Segoe UI, sans-serif" fill="#1d6b4f" font-weight="700">GULA</text>
            @break

        @case('telur')
            <ellipse cx="23" cy="41" rx="9" ry="12" fill="#f7efe2" stroke="#1d6b4f" stroke-width="2"/>
            <ellipse cx="41" cy="39" rx="9" ry="12" fill="#f7efe2" stroke="#1d6b4f" stroke-width="2"/>
            <ellipse cx="32" cy="25" rx="8" ry="11" fill="#fffaf1" stroke="#1d6b4f" stroke-width="2"/>
            @break

        @case('mie')
            <rect x="18" y="18" width="28" height="34" rx="3" fill="#f2c14e" stroke="#1d6b4f" stroke-width="2"/>
            <rect x="18" y="18" width="28" height="8" fill="#b42318" opacity=".85"/>
            <path d="M24 34 q8 -5 16 0 M24 39 q8 -5 16 0" stroke="#fff" stroke-width="2" fill="none"/>
            <text x="32" y="48" text-anchor="middle" font-size="8" font-family="Segoe UI, sans-serif" fill="#134a37" font-weight="700">MIE</text>
            @break

        @case('sabun')
            <rect x="22" y="19" width="20" height="33" rx="4" fill="#dff0f5" stroke="#1d6b4f" stroke-width="2"/>
            <rect x="28" y="12" width="8" height="7" rx="1" fill="#1d6b4f"/>
            <path d="M36 13 h5 v4" stroke="#1d6b4f" stroke-width="2" fill="none"/>
            <rect x="26" y="30" width="12" height="10" rx="1" fill="#fff" stroke="#1d6b4f" stroke-width="1.2"/>
            @break

        @default
            <path d="M18 24 L32 16 L46 24 V48 L32 56 L18 48 Z" fill="#e4f1ea" stroke="#1d6b4f" stroke-width="2" stroke-linejoin="round"/>
            <path d="M18 24 L32 32 L46 24 M32 32 V56" stroke="#1d6b4f" stroke-width="2" fill="none"/>
            <path d="M25 20 L39 28" stroke="#1d6b4f" stroke-width="1.5"/>
    @endswitch
</svg>
