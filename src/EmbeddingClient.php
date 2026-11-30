<?php
// EmbeddingClient.php — Busca semântica (RAG) usando Google text-embedding-004
// Cada produto recebe um vetor de 768 dimensões. Na busca, o termo do cliente também
// é vetorizado e comparamos via cosine similarity — resultado: ranking por relevância
// semântica, não só por palavras-chave.

class EmbeddingClient {
    const API_URL     = 'https://generativelanguage.googleapis.com/v1beta/models/text-embedding-004:embedContent';
    const DIMENSIONS  = 768;

    private $apiKey;

    public function __construct(string $apiKey) {
        $this->apiKey = $apiKey;
    }

    // ── Gera embedding para um texto ─────────────────────────────────────────────
    // Retorna array de 768 floats ou null em caso de erro.
    public function embed(string $text): ?array {
        $payload = [
            'model'   => 'models/text-embedding-004',
            'content' => ['parts' => [['text' => substr($text, 0, 2048)]]] // limite seguro
        ];

        $ch = curl_init(self::API_URL . '?key=' . $this->apiKey);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => defined('SSL_VERIFY') ? SSL_VERIFY : true,
        ]);

        $result = curl_exec($ch);
        $err    = curl_error($ch);
        curl_close($ch);

        if ($err) return null;

        $data = json_decode($result, true);
        return $data['embedding']['values'] ?? null;
    }

    // ── Serializa vetor para MEDIUMBLOB (binário compacto: 768×4 bytes = 3 KB) ──
    public static function pack(array $vector): string {
        return call_user_func_array('pack', array_merge(['f*'], $vector));
    }

    // ── Desserializa MEDIUMBLOB de volta para array de floats ────────────────────
    public static function unpack(string $blob): array {
        return array_values(unpack('f*', $blob));
    }

    // ── Cosine Similarity ────────────────────────────────────────────────────────
    // Retorna valor entre -1 (oposto) e 1 (idêntico). Para buscas, > 0.6 é relevante.
    public static function cosineSimilarity(array $a, array $b): float {
        $dot   = 0.0;
        $normA = 0.0;
        $normB = 0.0;
        $n     = min(count($a), count($b));

        for ($i = 0; $i < $n; $i++) {
            $dot   += $a[$i] * $b[$i];
            $normA += $a[$i] * $a[$i];
            $normB += $b[$i] * $b[$i];
        }

        if ($normA === 0.0 || $normB === 0.0) return 0.0;
        return $dot / (sqrt($normA) * sqrt($normB));
    }
}
?>
