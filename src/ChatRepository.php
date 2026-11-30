<?php
// ChatRepository.php
require_once __DIR__ . '/../config.php';

class ChatRepository {
    private $conn;

    public function __construct() {
        $this->conn = getDbConnection();
    }

    public function saveMessage($remoteJid, $role, $messageOrContent, $fullParts = null) {
        // Se fullParts não for passado, tenta criar um parts básico
        if ($fullParts === null) {
            $fullParts = [
                ['text' => $messageOrContent]
            ];
        }

        $partsJson = json_encode($fullParts, JSON_UNESCAPED_UNICODE);
        $msgContent = is_string($messageOrContent) ? $messageOrContent : json_encode($messageOrContent);

        $stmt = $this->conn->prepare("INSERT INTO chat_history (remote_jid, role, message, parts_json) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $remoteJid, $role, $msgContent, $partsJson);
        $stmt->execute();
    }

    public function getHistory($remoteJid, $limit = 10) {
        // Pega as últimas X mensagens
        $stmt = $this->conn->prepare("SELECT role, parts_json FROM chat_history WHERE remote_jid = ? ORDER BY id DESC LIMIT ?");
        $stmt->bind_param("si", $remoteJid, $limit);
        $stmt->execute();
        $res = $stmt->get_result();

        $history = [];
        while ($row = $res->fetch_assoc()) {
            // Decodifica o JSON das parts para retornar estrutura correta pro Gemini
            $parts = json_decode($row['parts_json'], true);
            if ($parts) {
                $history[] = [
                    'role' => $row['role'],
                    'parts' => $parts
                ];
            }
        }

        // O DB retorna na ordem DESC (mais recente primeiro), mas a API quer ASC (antigo -> novo)
        return array_reverse($history);
    }
}
?>