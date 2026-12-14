@extends('layouts.app')
@section('judul', 'Layanan tidak tersedia')

@section('isi')
    <h1>Layanan sedang tidak tersedia</h1>
    <div class="pesan galat" role="alert">
        <strong>{{ $e->getMessage() }}</strong>
        Pastikan layanan {{ $e->layanan }} sudah dijalankan (sail up -d), lalu muat ulang halaman ini.
    </div>
    <a class="tombol biasa" href="{{ url()->current() }}">Coba lagi</a>
@endsection
