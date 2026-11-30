<?php
// whatsapp_webhook.php
// Ponto de entrada para webhooks da Evolution API (WhatsApp)

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/src/GeminiClient.php';
require_once __DIR__ . '/src/AiTools.php';
require_once __DIR__ . '/src/ChatRepository.php';
require_once __DIR__ . '/src/EmbeddingClient.php';

ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/logs/webhook_errors.log');

// ── 1. Autenticação do Webhook ────────────────────────────────────────────────
// Configure WEBHOOK_SECRET no config.local.php para validar que a chamada vem
// mesmo da Evolution API e não de um terceiro.
if (defined('WEBHOOK_SECRET') && WEBHOOK_SECRET !== '') {
    $headerSecret = $_SERVER['HTTP_X_WEBHOOK_SECRET'] ?? '';
    if (!hash_equals(WEBHOOK_SECRET, $headerSecret)) {
        http_response_code(401);
        die("Unauthorized");
    }
}

// ── 2. Receber e Decodificar Payload ─────────────────────────────────────────
$input = file_get_contents('php://input');
$data  = json_decode($input, true);

// Salva o último webhook para debug (fora da raiz via config de log)
@file_put_contents(__DIR__ . '/logs/last_webhook.json', $input);

$msgData = $data['data'] ?? $data;

if (!isset($msgData['message'])) {
    echo "No message found"; exit;
}

$message   = $msgData['message'];
$remoteJid = $msgData['key']['remoteJid'] ?? '';
$fromMe    = $msgData['key']['fromMe']    ?? false;
$pushName  = $msgData['pushName']         ?? 'Cliente';

// ── 3. Filtros — ignora mensagens que não devem ser processadas ───────────────

// Ignorar mensagens próprias e status do WhatsApp
if ($fromMe || strpos($remoteJid, 'status') !== false) {
    echo "Ignored: fromMe/status"; exit;
}

// Ignorar mensagens de grupos (JID termina em @g.us)
if (str_ends_with($remoteJid, '@g.us')) {
    echo "Ignored: group message"; exit;
}

// Extrair texto (suporte a mensagens de texto simples, estendidas e legenda de imagem)
$userText = $message['conversation']
         ?? ($message['extendedTextMessage']['text']
         ?? ($message['imageMessage']['caption'] ?? null));

if (!$userText) {
    echo "Ignored: no text content"; exit;
}

// ── 4. Rate Limiting simples (anti-flood) ────────────────────────────────────
$conn = getDbConnection();

$jidEsc = $conn->real_escape_string($remoteJid);
$rl     = $conn->query("SELECT mensagens_minuto, janela_inicio FROM rate_limit WHERE remote_jid = '$jidEsc' LIMIT 1")->fetch_assoc();

if ($rl) {
    $segundosDesdeJanela = time() - strtotime($rl['janela_inicio']);
    if ($segundosDesdeJanela < 60 && $rl['mensagens_minuto'] >= 10) {
        echo "Rate limited"; exit;
    }
    if ($segundosDesdeJanela >= 60) {
        $conn->query("UPDATE rate_limit SET mensagens_minuto=1, janela_inicio=NOW() WHERE remote_jid='$jidEsc'");
    } else {
        $conn->query("UPDATE rate_limit SET mensagens_minuto=mensagens_minuto+1 WHERE remote_jid='$jidEsc'");
    }
} else {
    $conn->query("INSERT INTO rate_limit (remote_jid, mensagens_minuto, janela_inicio) VALUES ('$jidEsc', 1, NOW())");
}

// ── 5. Carregar Configuração da IA ────────────────────────────────────────────
$config = $conn->query("SELECT * FROM config_ai LIMIT 1")->fetch_assoc();

if (!$config || empty($config['evolution_api_url']) || empty($config['gemini_api_key'])) {
    @file_put_contents(__DIR__ . '/logs/webhook_log.txt', date('Y-m-d H:i:s') . " - Configuração AI incompleta.\n", FILE_APPEND);
    die("Configuração AI incompleta.");
}

// ── 6. Processar com IA ───────────────────────────────────────────────────────
@file_put_contents(__DIR__ . '/logs/conversation_log.txt', "\n[" . date('Y-m-d H:i:s') . "] $pushName: $userText\n", FILE_APPEND);

try {
    // ── Eval: detecta feedback do cliente (👍/👎) antes de processar com IA ─────
    detectarEval($conn, $remoteJid, $userText);

    $chatRepo = new ChatRepository();
    $history  = $chatRepo->getHistory($remoteJid, 10);
    $chatRepo->saveMessage($remoteJid, 'user', $userText);

    // EmbeddingClient ativado quando produtos já têm vetores (após generate_embeddings.php)
    $embedder = !empty($config['gemini_api_key']) ? new EmbeddingClient($config['gemini_api_key']) : null;

    $aiTools = new AiTools($conn, $embedder);
    $aiTools->configureEvolution(
        $config['evolution_api_url'],
        $config['evolution_api_key'],
        $config['evolution_instance_id'],
        $remoteJid
    );

    $gemini = new GeminiClient(
        $config['gemini_api_key'],
        $config['gemini_system_prompt'],
        $aiTools,
        $chatRepo,
        $remoteJid,
        $config['gemini_model'] ?? null
    );

    $responseText = $gemini->generateResponse($userText, $history);

    if (empty(trim($responseText))) {
        @file_put_contents(__DIR__ . '/logs/webhook_log.txt', date('Y-m-d H:i:s') . " - IA retornou vazio.\n", FILE_APPEND);
    } else {
        @file_put_contents(__DIR__ . '/logs/conversation_log.txt', "AI: $responseText\n", FILE_APPEND);
        sendEvolutionMessage(
            $config['evolution_api_url'],
            $config['evolution_api_key'],
            $config['evolution_instance_id'],
            $remoteJid,
            $responseText
        );
    }

} catch (Exception $e) {
    error_log("Erro AI: " . $e->getMessage());
    @file_put_contents(__DIR__ . '/logs/webhook_errors.log', date('Y-m-d H:i:s') . " " . $e->getMessage() . "\n", FILE_APPEND);

    // Fallback: avisa o cliente que houve problema técnico
    sendEvolutionMessage(
        $config['evolution_api_url'],
        $config['evolution_api_key'],
        $config['evolution_instance_id'],
        $remoteJid,
        "Desculpe, estou com uma instabilidade técnica no momento. Por favor, tente novamente em instantes. 🙏"
    );
}

// ── Evals: detecta sinal de qualidade na mensagem do cliente ─────────────────
// Registra avaliação automática na tabela avaliacoes_ia para análise de qualidade.
// Positivo: "obrigado", "perfeito", 👍, "ótimo", "exato", "isso mesmo"
// Negativo: "não era isso", "errado", 👎, "incorreto", "não é o que pedi"
function detectarEval($conn, string $remoteJid, string $texto): void {
    $lower = mb_strtolower($texto, 'UTF-8');

    $positivoPatterns = ['obrigado', 'obrigada', 'perfeito', 'ótimo', 'exato',
                         'isso mesmo', 'correto', 'certo', 'show', '👍', '✅'];
    $negativoPatterns = ['não era', 'nao era', 'errado', 'incorreto', '👎',
                         'não é o que', 'nao é o que', 'não quero isso', 'trocou'];

    $rating = null;
    foreach ($positivoPatterns as $p) {
        if (mb_strpos($lower, $p) !== false) { $rating = 'positive'; break; }
    }
    if ($rating === null) {
        foreach ($negativoPatterns as $p) {
            if (mb_strpos($lower, $p) !== false) { $rating = 'negative'; break; }
        }
    }

    if ($rating === null) return;

    $jidEsc  = $conn->real_escape_string($remoteJid);
    $txtEsc  = $conn->real_escape_string(substr($texto, 0, 500));
    $ratingEsc = $conn->real_escape_string($rating);
    $conn->query("INSERT INTO avaliacoes_ia (remote_jid, rating, mensagem_cliente) VALUES ('$jidEsc', '$ratingEsc', '$txtEsc')");
}

// ── Envio de Mensagem de Texto ────────────────────────────────────────────────
function sendEvolutionMessage($baseUrl, $apiKey, $instance, $to, $text) {
    // Delay proporcional ao tamanho da resposta (simula digitação, máx 4s)
    $palavras  = str_word_count($text);
    $delayMs   = min(500 + ($palavras * 60), 4000);

    $url = rtrim($baseUrl, '/') . "/message/sendText/$instance";
    $payload = [
        "number" => str_replace('@s.whatsapp.net', '', $to),
        "text"   => $text,
        "delay"  => $delayMs
    ];
    $headers = ["Content-Type: application/json", "apikey: $apiKey"];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);

    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    @file_put_contents(__DIR__ . '/logs/webhook_out.log', date('Y-m-d H:i:s') . " - Sent to $to ($code) delay:{$delayMs}ms\n", FILE_APPEND);
}
?>
