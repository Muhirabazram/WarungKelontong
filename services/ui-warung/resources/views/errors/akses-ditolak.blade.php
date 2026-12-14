@extends('layouts.app')
@section('judul', 'Akses ditolak')

@section('isi')
    <h1>Akses ditolak</h1>
    <p class="sub">Halaman ini memanggil layanan <b>{{ $e->layanan }}</b>, dan layanan tersebut menolak permintaan Anda.</p>
    <div class="pesan galat" role="alert">
        <strong>{{ $e->problem['title'] ?? 'Izin tidak cukup' }} (HTTP 403)</strong>
        {{ $e->problem['detail'] ?? 'Peran Anda tidak diizinkan melakukan operasi ini.' }}
        <div class="teknis">{{ $e->path }} · WWW-Authenticate: {{ $e->tantangan }}</div>
    </div>
    <a class="tombol biasa" href="{{ route('beranda') }}">Kembali ke halaman saya</a>
@endsection
