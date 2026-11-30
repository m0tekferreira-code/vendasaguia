<?php
// GeminiClient.php
require_once __DIR__ . '/AiTools.php';

class GeminiClient {
    private $apiKey;
    private $systemPrompt;
    private $tools;
    private $modelUrl;
    private $logFile;
    private $chatRepo;
    private $currentJid;

    // Modelos disponíveis
    const MODEL_DEFAULT = 'gemini-2.0-flash';
    const API_BASE      = 'https://generativelanguage.googleapis.com/v1beta/models/';

    public function __construct($apiKey, $systemPrompt, AiTools $aiTools, $chatRepo = null, $currentJid = null, $model = null) {
        $this->apiKey       = $apiKey;
        $this->systemPrompt = $systemPrompt;
        $this->tools        = $aiTools;
        $this->chatRepo     = $chatRepo;
        $this->currentJid   = $currentJid;
        $this->logFile      = __DIR__ . '/../logs/ai_events.jsonl';

        $modelId        = $model ?: self::MODEL_DEFAULT;
        $this->modelUrl = self::API_BASE . $modelId . ':generateContent';
    }
    
    private function logEvent($type, $data) {
        $entry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'type' => $type,
            'data' => $data
        ];
        file_put_contents($this->logFile, json_encode($entry) . "\n", FILE_APPEND);
    }

    public function generateResponse($userMessage, $history = []) { // Mantém assinatura mas history agora vem do DB
        $this->logEvent('USER_MESSAGE', $userMessage);

        // Se tiver repositório, salvar mensagem do usuário antes de processar
        if ($this->chatRepo && $this->currentJid) {
            // Nota: O caller (webhook) já pode ter salvo, mas por segurança garantimos aqui ou lá.
            // Para evitar duplicação, vamos assumir que o Webhook carrega o histórico E salva a nova msg.
            // Mas para "functionCalls", o Client precisa salvar os passos intermediários.
        }

        // 1. Preparar Payload e Sanitizar Histórico
        // Nota: O $history passado já deve conter a mensagem atual do usuário?
        // Depende da implementação do Webhook. Vamos assumir que $history APENAS contem o passado,
        // e nós adicionamos a msg atual.
        
        // --- SANITIZAÇÃO ROBUSTA DE HISTÓRICO ---
        // Objetivo: Garantir conformidade estrita com a API do Gemini (User -> Model -> Function -> Model)
        
        $tempHistory = [];
        
        foreach ($history as $msg) {
            
            // Validar estrutura básica da mensagem
            if (!isset($msg['role']) || !isset($msg['parts'])) {
                continue;
            }
            
            // --- Regra 0: Limpeza Retroativa de Calls Interrompidas ---
            // Se a msg anterior foi um Model Call, e a atual NÃO é resposta, apaga a anterior.
            $lastIdx = count($tempHistory) - 1;
            if ($lastIdx >= 0 && $tempHistory[$lastIdx]['role'] === 'model') {
                  $hasCall = false;
                  foreach ($tempHistory[$lastIdx]['parts'] as $p) {
                       if (isset($p['functionCall'])) { $hasCall = true; break; }
                  }
                  
                  if ($hasCall && $msg['role'] !== 'function') {
                      array_pop($tempHistory);
                      $lastIdx = count($tempHistory) - 1; // Atualiza ponteiro após remoção
                      $this->logEvent('WARNING', "Sanitizer: Removendo Model Call incompleto (fluxo quebrado).");
                  }
            }
            // -----------------------------------------------------------

            // Regra 1: Merge de mensagens consecutivas do mesmo papel (User+User, Model+Model)
            // Isso previne erros de sequência como Model -> Model
            if ($lastIdx >= 0 && $tempHistory[$lastIdx]['role'] === $msg['role']) {
                // Mescla as parts na mensagem anterior
                foreach ($msg['parts'] as $p) {
                    $tempHistory[$lastIdx]['parts'][] = $p;
                }
                continue;
            }
            
            // Regra 2: Tratamento estrito de FunctionResponse (role = 'function')
            if ($msg['role'] === 'function') {
                // Uma resposta de função SÓ é válida se o turno imediatamente anterior for um Model contendo FunctionCall.
                if ($lastIdx >= 0 && $tempHistory[$lastIdx]['role'] === 'model') {
                    $hasCall = false;
                    foreach ($tempHistory[$lastIdx]['parts'] as $p) {
                        if (isset($p['functionCall'])) { $hasCall = true; break; }
                    }
                    
                    if ($hasCall) {
                        // Sequência válida: Model(Call) -> Function(Response)
                        $tempHistory[] = $msg;
                        continue;
                    }
                }
                
                // Se chegou aqui, a FunctionResponse é inválida (órfã ou fora de sequência).
                // Ignoramos para não quebrar a API.
                $this->logEvent('WARNING', "Sanitizer: Removendo FunctionResponse órfã/deslocada.");
                continue;
            }
            
            // Regra 3: Adiciona turnos normais (User, Model)
            $tempHistory[] = $msg;
        }
        
        $history = $tempHistory;
        
        // --- 3. Correção de Final de Histórico (Fluxo interrompido ou pendente) ---
        
        if (!empty($history)) {
            $lastIdx = count($history) - 1;
            $lastMsg = $history[$lastIdx];
            
            // Caso A: O histórico termina com um Model pedindo FunctionCall?
            // Se sim, e agora estamos inserindo um USER, significa que o fluxo quebrou.
            // TEMOS que remover esse Model Call, senão a API rejeita o User seguinte (esperava function response).
            if ($lastMsg['role'] === 'model') {
                $hasCall = false;
                foreach ($lastMsg['parts'] as $p) {
                     if (isset($p['functionCall'])) { $hasCall = true; break; }
                }
                
                if ($hasCall) {
                    array_pop($history); // Remove o último turno
                    $this->logEvent('WARNING', "Sanitizer: Removendo Model turn com FunctionCall pendente no final (Interrupção/Novo User).");
                }
            } 
            // Caso B: O histórico termina com FunctionResponse?
            // Se sim, PRECISAMOS de um Model turn para fechar o ciclo antes de novo User.
            else if ($lastMsg['role'] === 'function') {
                 $history[] = [
                     'role' => 'model',
                     'parts' => [['text' => 'Processamento da ferramenta concluído.']] 
                 ];
                 $this->logEvent('WARNING', "Sanitizer: Inserindo Model dummy após FunctionResponse final.");
            }
        }
        
        // --------------------------------

        $contents = $history;
        $userParts = [["text" => $userMessage]];
        
        $contents[] = [
            "role" => "user",
            "parts" => $userParts
        ];

        // Definição das Ferramentas
        $toolsDecl = $this->tools->getToolsDeclarations();
        $toolsPayload = [
            "function_declarations" => $toolsDecl
        ];

        // Montar JSON
        $payload = [
            "contents" => $contents,
            "system_instruction" => [
                "parts" => [["text" => $this->systemPrompt]]
            ],
            "tools" => [ $toolsPayload ]
        ];

        $this->logEvent('AI_THINKING', 'Enviando requisição inicial para o Gemini...');
        $response = $this->callApi($payload);

        // Analisar resposta
        if (isset($response['candidates'][0]['content']['parts'])) {
            $parts = $response['candidates'][0]['content']['parts'];
            
            // Se tiver repositório, salvar a resposta da Model (seja texto ou functionCall)
            if ($this->chatRepo && $this->currentJid) {
                $this->chatRepo->saveMessage($this->currentJid, 'model', 'Resposta IA', $parts);
            }

            // Coletar TODAS as function calls da resposta (Gemini pode retornar várias)
            $functionCalls = [];
            foreach ($parts as $part) {
                if (isset($part['functionCall'])) {
                    $functionCalls[] = $part['functionCall'];
                }
            }

            if (!empty($functionCalls)) {
                $names = implode(', ', array_column($functionCalls, 'name'));
                $this->logEvent('TOOL_CALL_DETECTED', count($functionCalls) . " chamada(s): $names");
                return $this->handleFunctionCallLoop($contents, $parts, $functionCalls);
            }

            // Se for apenas texto
            $text = $parts[0]['text'] ?? '';
            $this->logEvent('AI_RESPONSE', $text);
            return $text;
        }

        $errorMsg = "Erro: Não foi possível obter resposta da IA. Raw: " . json_encode($response);
        $this->logEvent('ERROR', $errorMsg);
        return "Desculpe, tive um problema técnico.";
    }

    // $functionCalls: array de ['name'=>..., 'args'=>...]
    private function handleFunctionCallLoop($currentHistory, $originalParts, array $functionCalls, $depth = 0) {
        if ($depth > 5) {
            return "Erro: Limite de chamadas de função excedido.";
        }

        // Turno da model (contém os functionCall parts)
        $currentHistory[] = ["role" => "model", "parts" => $originalParts];

        // Executar TODAS as function calls e coletar as respostas
        $functionResponseParts = [];
        foreach ($functionCalls as $fc) {
            $fname = $fc['name'];
            $args  = $fc['args'] ?? [];

            $this->logEvent('EXECUTING_TOOL', "Executando $fname com args: " . json_encode($args));
            $toolResult = $this->tools->executeTool($fname, $args);
            $this->logEvent('TOOL_RESULT', $toolResult);

            $functionResponseParts[] = [
                "functionResponse" => [
                    "name"     => $fname,
                    "response" => ["content" => $toolResult]
                ]
            ];
        }

        $currentHistory[] = ["role" => "function", "parts" => $functionResponseParts];

        if ($this->chatRepo && $this->currentJid) {
            $this->chatRepo->saveMessage(
                $this->currentJid, 'function',
                json_encode($functionResponseParts), $functionResponseParts
            );
        }

        // system_instruction DEVE estar em toda chamada ao Gemini
        $payload = [
            "contents"           => $currentHistory,
            "system_instruction" => ["parts" => [["text" => $this->systemPrompt]]],
            "tools"              => [["function_declarations" => $this->tools->getToolsDeclarations()]]
        ];

        $this->logEvent('AI_THINKING', 'Enviando resultados das ferramentas (Depth: ' . ($depth + 1) . ')...');
        $finalResponse = $this->callApi($payload);

        if (isset($finalResponse['candidates'][0]['content']['parts'])) {
            $newParts = $finalResponse['candidates'][0]['content']['parts'];

            if ($this->chatRepo && $this->currentJid) {
                $txt = $newParts[0]['text'] ?? 'Nova chamada de função';
                $this->chatRepo->saveMessage($this->currentJid, 'model', $txt, $newParts);
            }

            // Verificar se há novas function calls
            $newFunctionCalls = [];
            foreach ($newParts as $part) {
                if (isset($part['functionCall'])) {
                    $newFunctionCalls[] = $part['functionCall'];
                }
            }

            if (!empty($newFunctionCalls)) {
                return $this->handleFunctionCallLoop($currentHistory, $newParts, $newFunctionCalls, $depth + 1);
            }

            if (isset($newParts[0]['text'])) {
                $finalText = $newParts[0]['text'];

                if (trim($finalText) === '') {
                    $fReason = $finalResponse['candidates'][0]['finishReason'] ?? 'UNKNOWN';
                    $this->logEvent('WARNING', "Texto vazio recebido. FinishReason: $fReason");

                    if ($fReason === 'SAFETY')     return "Desculpe, minha resposta foi bloqueada por filtros de segurança.";
                    if ($fReason === 'RECITATION') return "Desculpe, não posso reproduzir este conteúdo devido a direitos autorais.";
                    return "";
                }

                $this->logEvent('AI_RESPONSE', $finalText);
                return $finalText;
            }
        }

        $this->logEvent('ERROR', "Erro processando resultado da ferramenta. Raw: " . json_encode($finalResponse));
        return "Erro processando resultado da ferramenta. (Resposta vazia ou inválida)";
    }

    private function callApi($jsonPayload) {
        $ch = curl_init($this->modelUrl . "?key=" . $this->apiKey);
        
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($jsonPayload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json'
        ]);
        
        if (defined('SSL_VERIFY')) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, SSL_VERIFY);
        } else {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        }

        $result = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err) {
            return ["error" => $err];
        }

        return json_decode($result, true);
    }
}
?>