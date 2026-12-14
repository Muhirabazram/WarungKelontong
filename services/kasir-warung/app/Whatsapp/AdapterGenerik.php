<?php

namespace App\Whatsapp;

/**
 * Format generik untuk banyak gateway lokal.
 *
 * Menerima kunci umum seperti:
 * - id pesan : id, message_id, messageId, msgid
 * - nomor    : from, sender, phone, nomor
 * - teks     : text, message, pesan, body, content (atau text.body)
 *
 * Bentuk yang didukung: satu objek pesan, {messages:[...]}, atau {data:{...}}.
 * Bila gateway tidak mengirim ID pesan, dibuat ID stabil dari isi pesan agar
 * pesan yang dikirim ulang tetap terdeduplikasi.
 */
class AdapterGenerik implements Adapter
{
    public function urai(array $payload): array
    {
        $daftar = $payload['messages'] ?? ($payload['data'] ?? $payload);

        if (isset($daftar['messages']) && is_array($daftar['messages'])) {
            $daftar = $daftar['messages'];
        }

        if (! is_array($daftar) || ! array_is_list($daftar)) {
            $daftar = [$daftar];
        }

        $hasil = [];

        foreach ($daftar as $pesan) {
            if (! is_array($pesan)) {
                continue;
            }

            $nomor = $pesan['from'] ?? $pesan['sender'] ?? $pesan['phone'] ?? $pesan['nomor'] ?? null;

            if ($nomor === null || $nomor === '') {
                continue;
            }

            $teks = $pesan['message'] ?? $pesan['pesan'] ?? $pesan['body'] ?? $pesan['content'] ?? $pesan['text'] ?? '';

            if (is_array($teks)) {
                $teks = $teks['body'] ?? $teks['text'] ?? '';
            }

            $id = $pesan['id'] ?? $pesan['message_id'] ?? $pesan['messageId'] ?? $pesan['msgid'] ?? null;

            if ($id === null || $id === '') {
                $id = 'auto-'.substr(sha1($nomor.'|'.$teks.'|'.($pesan['timestamp'] ?? '')), 0, 24);
            }

            $hasil[] = new PesanMasuk((string) $id, (string) $nomor, (string) $teks);
        }

        return $hasil;
    }
}
