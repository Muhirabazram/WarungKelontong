<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WhatsappPesan;
use App\Whatsapp\Adapter;
use App\Whatsapp\AdapterGenerik;
use App\Whatsapp\AdapterMeta;
use App\Whatsapp\BotWarung;
use App\Whatsapp\Pengirim;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tahap 4 Roadmap: webhook WhatsApp.
 * - GET dipakai Meta untuk verifikasi hub.challenge.
 * - POST menerima pesan, dideduplikasi berdasarkan ID pesan provider,
 *   dibalas bot, dan balasan dikirim ke gateway.
 */
class WebhookWhatsappController extends Controller
{
    public function __construct(private BotWarung $bot, private Pengirim $pengirim) {}

    /** Verifikasi webhook Meta (hub.mode=subscribe). */
    public function verifikasi(Request $request): mixed
    {
        // PHP mengubah titik pada nama parameter query menjadi garis bawah,
        // jadi keduanya diperiksa agar cocok dengan format Meta (hub.mode, ...).
        $mode = $request->query('hub.mode', $request->query('hub_mode'));
        $token = $request->query('hub.verify_token', $request->query('hub_verify_token'));
        $challenge = $request->query('hub.challenge', $request->query('hub_challenge'));

        if ($mode === 'subscribe' && hash_equals((string) config('whatsapp.verify_token'), (string) $token)) {
            return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
        }

        return response('Verifikasi webhook gagal.', 403);
    }

    public function terima(Request $request): JsonResponse
    {
        $this->periksaTandaTangan($request);

        $pesan = $this->adapter()->urai($request->all());

        foreach ($pesan as $p) {
            $tercatat = WhatsappPesan::firstOrCreate(
                ['provider_message_id' => $p->id],
                ['nomor' => $p->nomor, 'teks' => $p->teks, 'status' => 'diterima'],
            );

            // Pesan yang sama (retry provider) tidak diproses dua kali.
            if (! $tercatat->wasRecentlyCreated) {
                if ($tercatat->balasan) {
                    $this->pengirim->kirim($p->nomor, $tercatat->balasan);
                }

                continue;
            }

            $balasan = $this->bot->tangani($p);
            $tercatat->update(['balasan' => $balasan, 'status' => 'dibalas']);
            $this->pengirim->kirim($p->nomor, $balasan);
        }

        return response()->json(['status' => 'ok']);
    }

    private function adapter(): Adapter
    {
        return config('whatsapp.driver') === 'meta' ? new AdapterMeta : new AdapterGenerik;
    }

    private function periksaTandaTangan(Request $request): void
    {
        $rahasia = config('whatsapp.webhook_secret');

        if (blank($rahasia)) {
            return;
        }

        $tanda = (string) ($request->header('X-Hub-Signature-256') ?? $request->header('X-Webhook-Signature') ?? '');
        $harapan = 'sha256='.hash_hmac('sha256', $request->getContent(), $rahasia);

        abort_unless($tanda !== '' && hash_equals($harapan, $tanda), 401, 'Tanda tangan webhook tidak valid.');
    }
}
