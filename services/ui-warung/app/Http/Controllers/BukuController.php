<?php

namespace App\Http\Controllers;

use App\Services\WarungApi;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Buku transaksi untuk pemilik, dibaca dari API layanan-pembukuan. */
class BukuController extends Controller
{
    public function __construct(private WarungApi $api) {}

    public function index(Request $request): View
    {
        $hariIni = now('Asia/Jakarta')->toDateString();
        $filter = [
            'dari' => $request->query('dari', $hariIni),
            'sampai' => $request->query('sampai', $hariIni),
            'metode_bayar' => $request->query('metode_bayar'),
        ];

        $respons = $this->api->get('pembukuan', '/api/v1/transaksi', array_filter($filter));

        return view('buku.index', [
            'filter' => $filter,
            'transaksi' => $respons->successful() ? $respons->json('data', []) : [],
            'ringkasan' => $respons->successful() ? $respons->json('ringkasan') : null,
            'masalah' => $respons->successful() ? null : $respons->json(),
        ]);
    }

    public function show(string $kode): View
    {
        $respons = $this->api->get('pembukuan', '/api/v1/transaksi/'.rawurlencode($kode));

        return view('buku.show', [
            'kode' => $kode,
            'transaksi' => $respons->successful() ? $respons->json('data') : null,
            'masalah' => $respons->successful() ? null : $respons->json(),
        ]);
    }
}
