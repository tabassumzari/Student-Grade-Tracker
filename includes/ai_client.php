<?php
/** Thin Claude API client. Key stays on the server; see config.php. */
require_once __DIR__ . '/config.php';

function aiConfigured(): bool { return ANTHROPIC_API_KEY !== '' && function_exists('curl_init'); }

function aiAsk(string $system, string $prompt, int $maxTokens = 700): array {
    if (!aiConfigured()) return ['ok' => false, 'error' => 'No API key set in includes/config.php (or cURL is disabled).'];
    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40,
        CURLOPT_HTTPHEADER => ['content-type: application/json', 'x-api-key: ' . ANTHROPIC_API_KEY, 'anthropic-version: 2023-06-01'],
        CURLOPT_POSTFIELDS => json_encode(['model' => AI_MODEL, 'max_tokens' => $maxTokens, 'system' => $system,
            'messages' => [['role' => 'user', 'content' => $prompt]]]),
    ]);
    $raw = curl_exec($ch); $err = curl_error($ch); $errno = curl_errno($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($raw === false) {
        $hint = $errno === 60 ? ' (XAMPP: set curl.cainfo in php.ini to a cacert.pem file)' : '';
        return ['ok' => false, 'error' => "Network error: $err$hint"];
    }
    $j = json_decode($raw, true);
    if ($code >= 400 || !isset($j['content'][0]['text']))
        return ['ok' => false, 'error' => $j['error']['message'] ?? "API error (HTTP $code)"];
    return ['ok' => true, 'text' => trim($j['content'][0]['text'])];
}
