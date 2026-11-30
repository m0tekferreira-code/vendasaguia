<?php
require_once __DIR__ . '/../auth.php';
header('Content-Type: application/json');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../src/SuasVendasApi.php';

$api = new SuasVendasApi(SV_TOKEN, SV_CLIENTE_HEADER);

// --- Logger para debug ---
function debugLog($msg) {
    try {
        $file = __DIR__ . '/../logs/debug.log';
        $date = date('d/m/Y H:i:s');
        if (is_array($msg) || is_object($msg)) {
            $msg = print_r($msg, true);
        }
        file_put_contents($file, "[$date] $msg" . PHP_EOL, FILE_APPEND);
    } catch (Exception $e) {
        // Ignora erro de log
    }
}
// -------------------------

$action = $_POST['action'] ?? '';
debugLog(">>> Nova requisição: Action = '$action'");

try {
    switch ($action) {
        case 'search_clients':
            // Busca clientes. Se vazio, pega a primeira pagina para evitar o erro 500
            $term = $_POST['term'] ?? '';
            $params = ['pagina' => 1];
            if (!empty($term)) {
                // Verifica se é um CNPJ/CPF (caracteres numéricos e pontuação)
                // Exemplo user: 01.713.958/0003-54
                if (preg_match('/[0-9]/', $term) && preg_match('/^[0-9.\-\/]+$/', $term)) {
                    $params['cont_cnpj_cpf'] = $term;
                } else {
                    $params['cont_nome_fantasia'] = $term; // Alterado de 'nome' para 'cont_nome_fantasia'
                }
            }
            
            debugLog("Buscando clientes: " . json_encode($params));
            $result = $api->getClientes($params);
            
            if (isset($result['error'])) {
                debugLog("Erro ao buscar clientes: " . print_r($result, true));
            } else {
                debugLog("Clientes encontrados: " . (is_countable($result) ? count($result) : 'retorno não contável'));
            }
            
            echo json_encode($result);
            break;

        case 'search_products':
            // Busca produtos LOCALMENTE no MySQL (para permitir busca parcial)
            $term = $_POST['term'] ?? '';
            $result = [];

            // Conexão DB via config.php
            require_once 'config.php';
            $conn = getDbConnection();
            
            if (!empty($term)) {
                // Busca Inteligente: "furadeira 800w" -> (codigo LIKE '%furadeira 800w%') OR (descricao LIKE '%furadeira%' AND descricao LIKE '%800w%')
                
                $words = explode(' ', $term);
                $words = array_filter($words, function($w) { return !empty(trim($w)); }); // Remover espaços extras
                
                $types = "";
                $params = [];
                
                // Parte 1: Código (busca termo completo)
                $whereCodigo = "codigo LIKE ?";
                $types .= "s";
                $params[] = "%" . $term . "%";

                // Parte 2: Descrição (busca palavra por palavra, todas devem dar match)
                $whereDescArray = [];
                foreach($words as $word) {
                    $whereDescArray[] = "descricao LIKE ?";
                    $types .= "s";
                    $params[] = "%" . $word . "%";
                }
                
                $sql = "SELECT id as prod_id, codigo as prod_codigo, descricao as prod_descricao, preco as prod_preco, unidade as prod_unidade 
                        FROM produtos 
                        WHERE $whereCodigo OR (" . implode(" AND ", $whereDescArray) . ")
                        LIMIT 50";

                $stmt = $conn->prepare($sql);
                
                // Uso do operador ... (Splat) para passar array como argumentos (PHP 5.6+)
                $stmt->bind_param($types, ...$params);
                
                $stmt->execute();
                $dbResult = $stmt->get_result();
                $result = $dbResult->fetch_all(MYSQLI_ASSOC);
                $stmt->close();
            } else {
                // Lista geral (Limitada)
                $sql = "SELECT id as prod_id, codigo as prod_codigo, descricao as prod_descricao, preco as prod_preco, unidade as prod_unidade 
                        FROM produtos LIMIT 50";
                $res = $conn->query($sql);
                $result = $res->fetch_all(MYSQLI_ASSOC);
            }
            $conn->close();

            // Debug log
            debugLog("Busca local por '$term' retornou " . count($result) . " itens.");
            
            echo json_encode($result);
            break;

        case 'save_order':
            debugLog("--- INICIANDO PROCESSO DE CRIAÇÃO DE PEDIDO (MULTIPLOS ENDPOINTS) ---");
            debugLog("Raw POST Order: " . ($_POST['order'] ?? 'null'));
            $orderData = json_decode($_POST['order'], true);
            
            if (!$orderData) {
                throw new Exception("Dados inválidos");
            }

            // 1. Criar Cabeçalho do Pedido (POST /Pedido)
            $pedidoHeader = [
                'pedi_cont_id' => $orderData['cliente_id'],
                'pedi_data_cadastro' => date('Y-m-d\TH:i:s'), // Data Emissão (Obrigatório)
                'pedi_data' => date('Y-m-d'), // Compatibilidade
                'pedi_status' => 'AB', // Aberto
                'pedi_observacao' => 'Criado pela Interface Web Integrada',
                'pedi_comissao' => 0.0, // Obrigatório
                'pedi_comissao_padrao' => 0.0, // Obrigatório segundo erro 500
                'pedi_tipo' => 'Pedido' // Padrão
            ];
            
            debugLog("1. Criando Pedido (Header)...");
            $resPedido = $api->createPedido($pedidoHeader);
            debugLog($resPedido);

            // Verificar sucesso. Chaves prováveis: 'pedi_id', 'id' ou 'code'
            // O debug anterior de produto mostrou retorno do objeto criado.
            $pediId = $resPedido['pedi_id'] ?? $resPedido['id'] ?? null;

            if (!$pediId) {
                // Erro ao criar pedido
                throw new Exception("Erro ao criar pedido (Sem ID retornado): " . json_encode($resPedido));
            }

            debugLog(">>> Pedido Criado com Sucesso! ID: " . $pediId);
            
            // 2. Inserir Itens (POST /PedidoItem)
            $itensCriados = 0;
            $errosItens = [];
            $valorTotalCalculado = 0;

            foreach ($orderData['items'] as $item) {
                $itemPayload = [
                    'peit_pedi_id' => $pediId,
                    'peit_prod_id' => $item['id'],
                    'peit_qtde' => (float) $item['qty'],
                    'peit_preco' => (float) $item['price'],
                    // 'peit_preco_real' => (float) $item['price'], // Opcional, mas boa prática
                ];
                
                // Calcular total para a parcela
                $valorTotalCalculado += ((float) $item['qty'] * (float) $item['price']);

                debugLog("2. Adicionando Item (Prod {$item['id']})...");
                $resItem = $api->createPedidoItem($itemPayload);
                
                if (isset($resItem['error']) || (!isset($resItem['peit_id']) && !isset($resItem['id']))) {
                    $msg = "Falha ao add item {$item['id']}: " . json_encode($resItem);
                    debugLog($msg);
                    $errosItens[] = $msg;
                } else {
                    $itensCriados++;
                }
            }
            debugLog(">>> Itens processados. Sucesso: $itensCriados. Falhas: " . count($errosItens));

            // 3. Criar Parcela (POST /PedidoParcela) - Exemplo da documentação
            // Criar uma parcela única para o valor total
            if ($valorTotalCalculado > 0) {
                $dataHojeInfo = date('Y-m-d\T00:00:00');
                $dataVencimentoInfo = date('Y-m-d\T00:00:00', strtotime('+30 days'));

                $parcelaPayload = [
                    'pepa_pedi_id' => $pediId,
                    // Usando ambos os formatos (Tabela e Exemplo) para garantir compatibilidade
                    'pepa_valor' => $valorTotalCalculado,
                    'pepa_valor_previsto' => $valorTotalCalculado,
                    
                    'pepa_numero_documento' => '1/1',
                    
                    'pepa_data' => $dataVencimentoInfo, // Supomos que seja o Vencimento/Previsão
                    'pepa_data_prevista' => $dataVencimentoInfo,
                    
                    // Se estiver em aberto, não tem data de recebimento real
                    // 'pepa_data_recebimento' => ...
                    
                    'pepa_status' => '0' // 0 = Não Pago (conforme tabela INTEIRO)
                ];
                
                debugLog("3. Gerando Parcela Financeira...");
                $resParcela = $api->createPedidoParcela($parcelaPayload);
                if (isset($resParcela['error'])) {
                    debugLog("Erro ao criar parcela: " . json_encode($resParcela));
                    $parcelaCriada = false;
                } else {
                    debugLog(">>> Parcela criada com sucesso.");
                    $parcelaCriada = true;
                }
            }

            // Retorno final
            $response = [
                'success' => true,
                'id' => $pediId,
                'message' => "Pedido $pediId criado com $itensCriados itens.",
                'item_errors' => $errosItens,
                'parcela_created' => $parcelaCriada ?? false,
                'total_items' => count($orderData['items'])
            ];
            
            echo json_encode($response);
            break;

        case 'get_logs':
            require_once 'config.php';
            $conn = getDbConnection();
            
            // Limit to last 50 logs, ordered by date desc
            $sql = "SELECT * FROM pedidos_logs ORDER BY id DESC LIMIT 50";
            
            try {
                $result = $conn->query($sql);
                $logs = [];
                if ($result) {
                    while($row = $result->fetch_assoc()) {
                        $logs[] = $row;
                    }
                }
                echo json_encode($logs);
            } catch (Exception $e) {
                // Se a tabela nao existe ou erro de conexao, retorna vazio para não quebrar a interface
                echo json_encode([]);
            }
            
            $conn->close();
            break;

        default:
            debugLog("Ação inválida/desconhecida");
            echo json_encode(['error' => true, 'message' => 'Ação inválida']);
    }
} catch (Exception $e) {
    debugLog("!!! EXCEPTION: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => true, 'message' => $e->getMessage()]);
}
