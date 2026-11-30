<?php
// stream_ai.php — Endpoint de streaming SSE para a interface web.
// Usa streamGenerateContent do Gemini para enviar tokens à medida que chegam.
// NÃO usa function calling (tools) — apenas respostas de texto puro.
// Para chat com tools, use o endpoint padrão via GeminiClient.
//
// Uso: GET /stream_ai.php?pergunta=<texto>&jid=<numero>
//      ou POST com body JSON {pergunta, jid}

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';

header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('X-Accel-Buffering: no'); // Nginx: desativa buffer

$conn   = getDbConnection();
$config = $conn->query("SELECT gemini_api_key, gemini_system_prompt, gemini_model FROM config_ai LIMIT 1")->fetch_assoc();

if (empty($config['gemini_api_key'])) {
    sseEvent('error', 'Gemini API key não configurada.');
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$pergunta = $input['pergunta'] ?? $_GET['pergunta'] ?? '';
$pergunta = trim(strip_tags($pergunta));

if (empty($pergunta)) {
    sseEvent('error', 'Pergunta vazia.');
    exit;
}

$model   = $config['gemini_model'] ?? 'gemini-2.0-flash';
$apiUrl  = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:streamGenerateContent?key={$config['gemini_api_key']}&alt=sse";

$payload = [
    'contents' => [
        ['role' => 'user', 'parts' => [['text' => $pergunta]]]
    ],
    'system_instruction' => [
        'parts' => [['text' => $config['gemini_system_prompt'] ?? '']]
    ],
];

// Chama API com streaming (cURL com CURLOPT_WRITEFUNCTION)
$buffer = '';

$ch = curl_init($apiUrl);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode($payload),
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_RETURNTRANSFER => false,
    CURLOPT_TIMEOUT        => 60,
    CURLOPT_SSL_VERIFYPEER => defined('SSL_VERIFY') ? SSL_VERIFY : true,
    CURLOPT_WRITEFUNCTION  => function($ch, $chunk) use (&$buffer) {
        $buffer .= $chunk;

        // Processa linhas completas (SSE usa \n\n como separador)
        while (($pos = strpos($buffer, "\n")) !== false) {
            $line   = substr($buffer, 0, $pos);
            $buffer = substr($buffer, $pos + 1);

            if (strpos($line, 'data: ') === 0) {
                $json = substr($line, 6);
                if ($json === '[DONE]') {
                    sseEvent('done', '');
                    continue;
                }
                $data = json_decode($json, true);
                $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
                if ($text !== null) {
                    sseEvent('token', $text);
                    @ob_flush(); @flush();
                }
            }
        }
        return strlen($chunk);
    },
]);

curl_exec($ch);
curl_close($ch);

sseEvent('done', '');

function sseEvent(string $type, string $data): void {
    echo "event: $type\n";
    echo 'data: ' . json_encode(['text' => $data]) . "\n\n";
    @ob_flush(); @flush();
}
?>
