<?php
declare(strict_types=1);

/**
 * Klien OmniRoute (kompatibel OpenAI chat completions).
 * API key hanya dibaca di server dan tidak pernah dimasukkan ke pesan galat.
 */

const PESAN_AI_TIDAK_ADA = 'AI sedang tidak bisa dipakai. Penjualan tetap jalan, silakan cari barang secara manual.';

function ai_chat(array $messages): string
{
    $c = config()['ai'];
    if (trim((string)$c['api_key']) === '' || trim((string)$c['model']) === '') {
        throw new ApiError(503, 'ai_belum_diatur', PESAN_AI_TIDAK_ADA . ' (API key/model belum diatur.)');
    }
    if (!function_exists('curl_init')) {
        error_log('[koperasi] ekstensi curl PHP tidak aktif');
        throw new ApiError(503, 'ai_tidak_tersedia', PESAN_AI_TIDAK_ADA);
    }

    $payload = json_encode([
        'model'       => $c['model'],
        'messages'    => $messages,
        'temperature' => 0.2,
        'max_tokens'  => 1200,
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init($c['url']);
    $opts = [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => (int)$c['timeout'],
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $c['api_key'],
        ],
    ];
    if (!empty($c['ca_bundle'])) {
        $opts[CURLOPT_CAINFO] = $c['ca_bundle'];
    }
    curl_setopt_array($ch, $opts);
    $resp = curl_exec($ch);
    $errno = curl_errno($ch);
    $err = curl_error($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($errno !== 0 || $resp === false) {
        error_log("[koperasi] AI curl error $errno: $err");
        if ($errno === 28) { // timeout
            throw new ApiError(504, 'ai_lambat', 'AI terlalu lama merespons. Penjualan tetap jalan, silakan cari barang secara manual.');
        }
        throw new ApiError(503, 'ai_tidak_tersedia', PESAN_AI_TIDAK_ADA);
    }
    if ($http < 200 || $http >= 300) {
        error_log("[koperasi] AI HTTP $http");
        throw new ApiError(502, 'ai_galat', PESAN_AI_TIDAK_ADA);
    }
    $json = json_decode($resp, true);
    $content = $json['choices'][0]['message']['content'] ?? null;
    if (!is_string($content) || trim($content) === '') {
        error_log('[koperasi] AI jawaban kosong/format tak dikenal');
        throw new ApiError(502, 'ai_jawaban_kosong', PESAN_AI_TIDAK_ADA);
    }
    return $content;
}

/** Ambil objek JSON pertama dari teks AI (menoleransi ```json ... ``` dan teks tambahan). */
function ai_extract_json(string $text): ?array
{
    $text = trim($text);
    $text = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text) ?? $text;
    $d = json_decode($text, true);
    if (is_array($d)) {
        return $d;
    }
    $start = strpos($text, '{');
    $end = strrpos($text, '}');
    if ($start === false || $end === false || $end <= $start) {
        return null;
    }
    $d = json_decode(substr($text, $start, $end - $start + 1), true);
    return is_array($d) ? $d : null;
}
