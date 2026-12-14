<?php

namespace App\Whatsapp;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mengirim balasan ke provider WhatsApp.
 *
 * - driver `meta`: WhatsApp Cloud API resmi (Graph API).
 * - driver lain : gateway generik, POST {to, text} ke WHATSAPP_KIRIM_URL.
 *
 * Bila WHATSAPP_KIRIM_URL kosong, balasan hanya ditulis ke log (mode uji).
 * Kegagalan provider tidak boleh menggagalkan proses transaksi.
 */
class Pengirim
{
    public function kirim(string $nomor, string $teks): void
    {
        $url = config('whatsapp.kirim_url');

        if (blank($url)) {
            Log::info('WhatsApp (mode log)', ['nomor' => $nomor, 'teks' => $teks]);

            return;
        }

        try {
            $driver = config('whatsapp.driver');
            $token = (string) config('whatsapp.token');

            $respons = match ($driver) {
                'meta' => Http::withToken($token)->timeout(5)->post($url, [
                    'messaging_product' => 'whatsapp',
                    'to' => $nomor,
                    'type' => 'text',
                    'text' => ['body' => $teks],
                ]),
                // Fonnte: header Authorization berisi token apa adanya, field target/message.
                'fonnte' => Http::withHeaders(['Authorization' => $token])->timeout(5)->asForm()->post($url, [
                    'target' => $nomor,
                    'message' => $teks,
                ]),
                default => Http::withToken($token)->timeout(5)->post($url, ['to' => $nomor, 'text' => $teks]),
            };

            if ($respons->failed()) {
                Log::error('WhatsApp gagal mengirim balasan', ['status' => $respons->status(), 'nomor' => $nomor]);
            }
        } catch (Throwable $e) {
            Log::error('WhatsApp provider tidak terjangkau: '.$e->getMessage(), ['nomor' => $nomor]);
        }
    }
}
