<?php

namespace App\Whatsapp;

/** Format webhook WhatsApp Cloud API (Meta). */
class AdapterMeta implements Adapter
{
    public function urai(array $payload): array
    {
        $hasil = [];

        foreach ($payload['entry'] ?? [] as $entri) {
            foreach ($entri['changes'] ?? [] as $perubahan) {
                foreach ($perubahan['value']['messages'] ?? [] as $pesan) {
                    if (($pesan['type'] ?? null) !== 'text' || ! isset($pesan['id'], $pesan['from'])) {
                        continue;
                    }

                    $hasil[] = new PesanMasuk(
                        (string) $pesan['id'],
                        (string) $pesan['from'],
                        (string) ($pesan['text']['body'] ?? ''),
                    );
                }
            }
        }

        return $hasil;
    }
}
