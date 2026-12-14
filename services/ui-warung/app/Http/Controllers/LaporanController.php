<?php

namespace App\Http\Controllers;

use App\Services\WarungApi;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Tahap 3: laporan keuangan (pembukuan) + persediaan/pembelian (gudang). */
class LaporanController extends Controller
{
    public function __construct(private WarungApi $api) {}

    public function index(Request $request): View
    {
        $filter = [
            'dari' => $request->query('dari'),
            'sampai' => $request->query('sampai'),
        ];
        $filter = array_filter($filter, fn ($v) => $v !== null && $v !== '');

        return view('laporan.index', [
            'keuangan' => $this->api->get('pembukuan', '/api/v1/laporan/keuangan', $filter)->json('data', []),
            'persediaan' => $this->api->get('gudang', '/api/v1/laporan/persediaan')->json('data', []),
            'pembelian' => $this->api->get('gudang', '/api/v1/laporan/pembelian', $filter)->json('data', []),
            'filter' => $filter,
        ]);
    }
}
