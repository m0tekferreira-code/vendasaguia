<?php
// AiTools.php
require_once __DIR__ . '/SuasVendasApi.php';
require_once __DIR__ . '/EmbeddingClient.php';

class AiTools {
    private $conn;
    private $svApi;
    private $embedder; // EmbeddingClient — null quando não configurado
    // Evolution API context
    private $evoUrl;
    private $evoKey;
    private $evoInstance;
    private $currentJid;

    public function __construct($dbConnection, ?EmbeddingClient $embedder = null) {
        $this->conn    = $dbConnection;
        $this->embedder = $embedder;
        $this->svApi   = new SuasVendasApi(SV_TOKEN, SV_CLIENTE_HEADER);
    }
    
    /**
     * Configura o contexto do Evolution API para uso nas ferramentas (envio de mídia)
     */
    public function configureEvolution($url, $key, $instance, $jid) {
        $this->evoUrl = $url;
        $this->evoKey = $key;
        $this->evoInstance = $instance;
        $this->currentJid = $jid;
    }

    /**
     * Retorna a definição das ferramentas para o Gemini (JSON Schema)
     */
    public function getToolsDeclarations() {
        return [
            [
                "name" => "buscar_produtos",
                "description" => "Busca produtos no catálogo pelo nome ou código. Use para responder perguntas sobre preço, disponibilidade ou opções.",
                "parameters" => [
                    "type" => "OBJECT",
                    "properties" => [
                        "termo_busca" => [
                            "type" => "STRING",
                            "description" => "O nome do produto ou código para pesquisar. Ex: 'Cimento', 'Tijolo 8 furos'"
                        ]
                    ],
                    "required" => ["termo_busca"]
                ]
            ],
            [
                "name" => "buscar_cliente_por_cpf_cnpj",
                "description" => "Verifica se um cliente já existe na base de dados usando o CPF ou CNPJ.",
                "parameters" => [
                    "type" => "OBJECT",
                    "properties" => [
                        "documento" => [
                            "type" => "STRING",
                            "description" => "O número do documento CPF ou CNPJ (apenas números ou formatado)."
                        ]
                    ],
                    "required" => ["documento"]
                ]
            ],
            [
                "name" => "cadastrar_cliente",
                "description" => "Cadastra um novo cliente no sistema quando ele não for encontrado.",
                "parameters" => [
                    "type" => "OBJECT",
                    "properties" => [
                        "nome" => ["type" => "STRING", "description" => "Nome completo do cliente"],
                        "documento" => ["type" => "STRING", "description" => "CPF ou CNPJ"],
                        "telefone" => ["type" => "STRING", "description" => "Telefone/WhatsApp contato"],
                        "email" => ["type" => "STRING", "description" => "Email do cliente (opcional)"],
                        "endereco" => ["type" => "STRING", "description" => "Endereço completo (Rua, numero, bairro, cidade)"]
                    ],
                    "required" => ["nome", "documento", "telefone"]
                ]
            ],
            // Futuro: criar_pedido
            [
                "name" => "criar_pedido",
                "description" => "Cria um novo pedido para o cliente, adicionando os itens solicitados.",
                "parameters" => [
                    "type" => "OBJECT",
                    "properties" => [
                        "id_cliente" => ["type" => "INTEGER", "description" => "O ID interno do cliente no SuasVendas (retornado pela busca)"],
                        "itens" => [
                            "type" => "ARRAY",
                            "description" => "Lista de produtos para adicionar",
                            "items" => [
                                "type" => "OBJECT",
                                "properties" => [
                                    "codigo_produto" => ["type" => "STRING", "description" => "Código do produto (ex: WS2500)"],
                                    "quantidade" => ["type" => "NUMBER", "description" => "Quantidade do item"]
                                ],
                                "required" => ["codigo_produto", "quantidade"]
                            ]
                        ],
                        "observacao" => ["type" => "STRING", "description" => "Observações do pedido (opcional)"]
                    ],
                    "required" => ["id_cliente", "itens"]
                ]
            ]
        ];
    }

    /**
     * Executa a função solicitada pela IA
     */
    public function executeTool($functionName, $args) {
        switch ($functionName) {
            case 'buscar_produtos':
                return $this->tool_buscar_produtos($args['termo_busca'] ?? '');
            
            case 'buscar_cliente_por_cpf_cnpj':
                return $this->tool_buscar_cliente($args['documento'] ?? '');

            case 'cadastrar_cliente':
                return $this->tool_cadastrar_cliente($args);

            case 'criar_pedido':
                return $this->tool_criar_pedido($args);

            default:
                return ["error" => "Ferramenta não encontrada: $functionName"];
        }
    }

    // --- Implementação das Ferramentas ---

    private function tool_buscar_produtos($termo) {
        // ── Busca Híbrida: FULLTEXT candidates → re-rank por cosine similarity ──
        // Se o EmbeddingClient estiver disponível (produtos já têm vetores), re-rank
        // semântico transforma "cimento pra laje" em resultado relevante mesmo sem
        // as palavras exatas. Caso contrário, cai na busca por palavras-chave pura.

        if ($this->embedder !== null) {
            return $this->busca_hibrida($termo);
        }
        return $this->busca_fulltext($termo);
    }

    // ── Busca semântica híbrida ───────────────────────────────────────────────────
    // Passo 1: FULLTEXT traz até 50 candidatos (rápido, cobre termos exatos)
    // Passo 2: embed o termo e re-rank por cosine similarity
    // Resultado: top 10 mais semânticamente próximos, em ordem de relevância
    private function busca_hibrida(string $termo): array {
        $termoEsc = $this->conn->real_escape_string($termo);

        // Candidatos via FULLTEXT (eficiente no MySQL)
        $sql = "SELECT codigo, descricao, preco, unidade, imagem_url, embedding
                FROM produtos
                WHERE MATCH(descricao, codigo, marca) AGAINST ('$termoEsc' IN BOOLEAN MODE)
                   OR descricao LIKE '%$termoEsc%'
                LIMIT 50";

        $res = $this->conn->query($sql);
        $candidatos = [];
        while ($row = $res->fetch_assoc()) $candidatos[] = $row;

        if (empty($candidatos)) {
            // FULLTEXT não achou nada — tenta busca semântica pura contra todos os produtos com vetor
            return $this->busca_semantica_pura($termo);
        }

        // Embedding do termo de busca
        $queryVec = $this->embedder->embed($termo);

        if ($queryVec !== null) {
            // Re-rank por cosine similarity
            foreach ($candidatos as &$p) {
                if (!empty($p['embedding'])) {
                    $prodVec    = EmbeddingClient::unpack($p['embedding']);
                    $p['score'] = EmbeddingClient::cosineSimilarity($queryVec, $prodVec);
                } else {
                    $p['score'] = 0.5; // sem vetor: score neutro, não descarta
                }
                unset($p['embedding']); // não envia blob para a IA
            }
            unset($p);

            usort($candidatos, fn($a, $b) => $b['score'] <=> $a['score']);
            $candidatos = array_slice($candidatos, 0, 10);
        } else {
            // Falhou ao gerar embedding: usa candidatos como estão
            foreach ($candidatos as &$p) unset($p['embedding']);
            unset($p);
            $candidatos = array_slice($candidatos, 0, 10);
        }

        return $this->formatar_resultado_busca($candidatos);
    }

    // ── Busca semântica pura — varre TODOS os produtos com embedding ─────────────
    // Usada quando FULLTEXT retorna 0 resultados (ex: "material pra laje" sem "cimento")
    private function busca_semantica_pura(string $termo): array {
        $queryVec = $this->embedder->embed($termo);

        if ($queryVec === null) {
            return ['resultados' => [], 'mensagem' => 'Nenhum produto encontrado com esse termo.'];
        }

        $res = $this->conn->query(
            "SELECT codigo, descricao, preco, unidade, imagem_url, embedding
             FROM produtos WHERE embedding IS NOT NULL LIMIT 2000"
        );

        $candidatos = [];
        while ($row = $res->fetch_assoc()) {
            $prodVec = EmbeddingClient::unpack($row['embedding']);
            unset($row['embedding']);
            $row['score'] = EmbeddingClient::cosineSimilarity($queryVec, $prodVec);
            $candidatos[] = $row;
        }

        if (empty($candidatos)) {
            return ['resultados' => [], 'mensagem' => 'Nenhum produto encontrado com esse termo.'];
        }

        usort($candidatos, fn($a, $b) => $b['score'] <=> $a['score']);
        $candidatos = array_slice($candidatos, 0, 10);

        return $this->formatar_resultado_busca($candidatos);
    }

    // ── Busca por palavras-chave pura (fallback sem embeddings) ──────────────────
    private function busca_fulltext(string $termo): array {
        $termoEsc = $this->conn->real_escape_string($termo);

        $palavras = array_filter(explode(' ', $termoEsc), fn($w) => strlen($w) > 2);
        if (!empty($palavras)) {
            $conditions = array_map(fn($p) => "(descricao LIKE '%$p%' OR codigo LIKE '%$p%')", $palavras);
            $where = implode(' AND ', $conditions);
        } else {
            $where = "descricao LIKE '%$termoEsc%'";
        }

        $res      = $this->conn->query("SELECT codigo, descricao, preco, unidade, imagem_url FROM produtos WHERE $where LIMIT 20");
        $produtos = [];
        while ($row = $res->fetch_assoc()) $produtos[] = $row;

        if (empty($produtos)) {
            return ['resultados' => [], 'mensagem' => 'Nenhum produto encontrado com esse termo.'];
        }

        return $this->formatar_resultado_busca($produtos);
    }

    // ── Formata resultado e envia fotos ──────────────────────────────────────────
    private function formatar_resultado_busca(array $produtos): array {
        $count = count($produtos);

        if ($count > 10) {
            $exemplos = array_slice($produtos, 0, 3);
            $this->enviarImagensProdutos($exemplos);
            $listaExemplos = array_map(fn($p) => " - {$p['descricao']} (Cód: {$p['codigo']}) - R$ {$p['preco']}", $exemplos);
            return [
                'encontrou_muitos'       => true,
                'total_encontrado_aprox' => $count,
                'mensagem_sistema'       => "MUITOS RESULTADOS ($count). Imagens dos 3 primeiros enviadas. Mostre nomes/preços e peça mais especificidade.",
                'exemplos_para_mostrar'  => $listaExemplos,
            ];
        }

        $this->enviarImagensProdutos(array_slice($produtos, 0, 5));
        return [
            'encontrou_muitos' => false,
            'resultados'       => $produtos,
            'mensagem_sistema' => 'Produtos encontrados. Imagens de até 5 enviadas ao WhatsApp. Liste produtos (Nome, Código, Valor).',
        ];
    }

    private function enviarImagensProdutos($listaProdutos) {
        if (!$this->evoUrl || !$this->currentJid) return; // Se não estiver configurado, ignora

        foreach ($listaProdutos as $p) {
            if (!empty($p['imagem_url'])) {
                $caption = $p['descricao'] . "\nCódigo: " . $p['codigo'] . "\nPreço: R$ " . number_format($p['preco'], 2, ',', '.');
                $this->sendImage($p['imagem_url'], $caption);
                // Pequeno delay para garantir ordem no recebimento pode ser feito no endpoint (delay field), mas aqui no loop o PHP vai sequencial.
                // O loop é rápido.
            }
        }
    }

    private function sendImage($mediaUrl, $caption) {
        // Endpoint: /message/sendMedia/{instance}
        $url = rtrim($this->evoUrl, '/') . "/message/sendMedia/" . $this->evoInstance;
        
        $ext = strtolower(pathinfo($mediaUrl, PATHINFO_EXTENSION));
        // Fallback mime se necessário, mas geralmente image/jpeg é aceito
        $mime = ($ext === 'png') ? 'image/png' : 'image/jpeg';
        
        $number = str_replace('@s.whatsapp.net', '', $this->currentJid);

        $payload = [
            "number" => $number,
            "mediatype" => "image",
            "mimetype" => $mime,
            "caption" => $caption,
            "media" => $mediaUrl,
            "fileName" => "produto_" . basename($mediaUrl) // Nome do arquivo aparente
        ];

        /* Exemplo de payload do doc:
        {
            "number": "5511...",
            "mediatype": "image",
            "mimetype": "image/png",
            "caption": "...",
            "media": "url",
            "fileName": "..."
        }
        */
        
        $headers = [
            "Content-Type: application/json",
            "apikey: " . $this->evoKey
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10); // Timeout curto para não travar muito a resposta da IA
        
        $res = curl_exec($ch);
        curl_close($ch);
        
        // Opcional: Logar envio de imagem
        // file_put_contents('webhook_out.log', date('Y-m-d H:i:s') . " - Image sent to $number\n", FILE_APPEND);
    }

    private function tool_buscar_cliente($doc) {
        // Limpa documento
        $docClean = preg_replace('/[^0-9]/', '', $doc);
        
        // 1. Tenta buscar LOCALMENTE (Mais rápido)
        $sql = "SELECT id, nome, cnpj_cpf FROM clientes WHERE cnpj_cpf = '$docClean' LIMIT 1";
        $res = $this->conn->query($sql);
        
        if ($res && $res->num_rows > 0) {
            $cliente = $res->fetch_assoc();
            return ["encontrado" => true, "origem" => "local", "cliente" => $cliente];
        }

        // 2. Tenta buscar na API SUASVENDAS (Estratégia Múltipla)
        $candidato = null;
        $tentativas = [];

        // Estratégia 1: Busca pelo campo 'pesquisa' com documento LIMPO
        // Estratégia 2: Busca pelo campo 'pesquisa' com documento FORMATADO (se for diferente)
        // Estratégia 3: Tenta campos específicos 'cnpj' ou 'cpf' (algumas APIs suportam)
        
        $termos = [$docClean];
        if ($doc !== $docClean && strlen($doc) > strlen($docClean)) {
            $termos[] = $doc; // Adiciona formatado
        }

        // Adicionando a chave 'cont_cnpj_cpf' que é usada no interface.php e parece ser o padrão correto
        $filtros = ['cont_cnpj_cpf', 'cpf_cnpj', 'cnpj', 'cpf', 'pesquisa']; 

        foreach ($filtros as $chaveFiltro) {
            foreach ($termos as $termo) {
                // Pequena validação: não pedir CPF se for CNPJ e vice versa
                if ($chaveFiltro === 'cpf' && strlen($docClean) > 11) continue;
                if ($chaveFiltro === 'cnpj' && strlen($docClean) <= 11) continue;

                // Debug: para chaves especificas como cont_cnpj_cpf, enviar o termo exato
                // Observação: Se cont_cnpj_cpf espera formatado, o loop de $termos já garante que tentaremos ambos
                
                $resApi = $this->svApi->getClientes([$chaveFiltro => $termo, 'limite' => 5]);
                
                // Normaliza lista
                $lista = [];
                if (isset($resApi['items'])) $lista = $resApi['items'];
                else if (isset($resApi['data'])) $lista = $resApi['data'];
                else if (is_array($resApi) && !isset($resApi['error'])) $lista = $resApi;

                foreach ($lista as $c) {
                    // Verifica manualmente se o documento bate
                    // O campo retornado pode ser 'cont_cnpj_cpf' ou 'cnpj' ou 'cpf'
                    $docApiFormatted = $c['cont_cnpj_cpf'] ?? $c['cnpj'] ?? $c['cpf'] ?? '';
                    $docApi = preg_replace('/[^0-9]/', '', $docApiFormatted);
                    
                    if ($docApi === $docClean) {
                        $candidato = $c;
                        break 3; // Encontrou! Quebra todos os loops
                    }
                }
            }
        }

        if ($candidato) {
            // Se achou na API, salva no banco local
            // Mapeia campos possiveis
            $id = $candidato['cont_id'] ?? $candidato['id'];
            $nome = $this->conn->real_escape_string($candidato['cont_nome_fantasia'] ?? $candidato['cont_razao_social'] ?? $candidato['nome'] ?? $candidato['razaoSocial'] ?? 'Cliente API');
            $razaoSocial = $this->conn->real_escape_string($candidato['cont_razao_social'] ?? $candidato['razaoSocial'] ?? $nome);
            $fantasia = $this->conn->real_escape_string($candidato['cont_nome_fantasia'] ?? $candidato['fantasia'] ?? $nome);

            // Campos adicionais
            $endereco = $this->conn->real_escape_string($candidato['cont_endereco'] ?? '');
            $numero = $this->conn->real_escape_string($candidato['cont_numero'] ?? '');
            $bairro = $this->conn->real_escape_string($candidato['cont_bairro'] ?? '');
            $cidade = $this->conn->real_escape_string($candidato['cont_cidade'] ?? '');
            $uf = $this->conn->real_escape_string($candidato['cont_uf'] ?? '');
            $cep = $this->conn->real_escape_string($candidato['cont_cep'] ?? '');
            $inscEst = $this->conn->real_escape_string($candidato['cont_inscricao_estadual'] ?? '');
            $email = $this->conn->real_escape_string($candidato['cont_email'] ?? '');

            // Correcao abaixo:
            $sqlInsert = "INSERT INTO clientes (id, nome, razao_social, fantasia, cnpj_cpf, endereco, numero, bairro, cidade, uf, cep, inscricao_estadual, email) 
                          VALUES ($id, '$nome', '$razaoSocial', '$fantasia', '$docClean', '$endereco', '$numero', '$bairro', '$cidade', '$uf', '$cep', '$inscEst', '$email')
                          ON DUPLICATE KEY UPDATE 
                            nome='$nome', razao_social='$razaoSocial', fantasia='$fantasia', cnpj_cpf='$docClean', endereco='$endereco', numero='$numero', bairro='$bairro', cidade='$cidade', uf='$uf', cep='$cep', inscricao_estadual='$inscEst', email='$email'";

            $this->conn->query($sqlInsert);

            return [
                "encontrado" => true, 
                "origem" => "api_live",
                "cliente" => [
                    "id" => $id,
                    "nome" => $nome,
                    "razao_social" => $razaoSocial,
                    "cnpj_cpf" => $docClean,
                    "endereco_completo" => "$endereco, $numero, $bairro, $cidade-$uf",
                    "cidade" => $cidade,
                    "uf" => $uf,
                    "email" => $email
                ]
            ];
        }

        // Se falhar
        return ["encontrado" => false, "mensagem" => "Cliente não encontrado na base local nem na API. Pergunte se deseja cadastrar."];
    }

    private function tool_cadastrar_cliente($args) {
        // Mapear campos para o formato SuasVendas
        $novoCliente = [
            "nome" => $args['nome'],
            "razaoSocial" => $args['nome'], // Simplificação
            "cnpj" => preg_replace('/[^0-9]/', '', $args['documento']), // API usa 'cnpj' ou 'cpf'? Geralmente campo unico.
            "email" => $args['email'] ?? '',
            "telefones" => [
                ["numero" => $args['telefone'], "tipo" => "Celular"]
            ],
            // Endereço seria estrutura complexa, simplificando para Observação ou campos de rua se soubermos a estrutura exata
            "observacao" => "Endereço: " . ($args['endereco'] ?? 'Não informado') . ". Cadastrado via WhatsApp IA."
        ];

        // Chamada API
        $resp = $this->svApi->createCliente($novoCliente);

        if (isset($resp['id']) || isset($resp['cont_id'])) {
            // Sucesso! Vamos salvar localmente também para cache
            $id = $resp['id'] ?? $resp['cont_id'];
            $nome = $this->conn->real_escape_string($args['nome']);
            $doc = $this->conn->real_escape_string($novoCliente['cnpj']);
            
            $sqlLocal = "INSERT INTO clientes (id, nome, fantasia, cnpj_cpf) VALUES ($id, '$nome', '$nome', '$doc')
                         ON DUPLICATE KEY UPDATE nome='$nome'";
            $this->conn->query($sqlLocal);

            return ["sucesso" => true, "mensagem" => "Cliente cadastrado com sucesso! ID: $id"];
        } else {
            return ["sucesso" => false, "erro" => $resp, "mensagem" => "Erro ao cadastrar na API SuasVendas."];
        }
    }

    private function tool_criar_pedido($args) {
        $idCliente = $args['id_cliente'];
        $itensSolicitados = $args['itens']; // Array de {codigo_produto, quantidade}
        $obs = $args['observacao'] ?? 'Pedido via WhatsApp IA';

        // Log tentativa
        $this->logPedidoIA('TENTATIVA', null, "Cliente ID: $idCliente. Obs: $obs");

        // 1. Criar o Cabeçalho do Pedido
        // Seguir estrutura do interface.php que funciona
        $dadosPedido = [
            "pedi_cont_id" => $idCliente, // Cliente
            "pedi_data_cadastro" => date('Y-m-d\TH:i:s'),
            "pedi_data" => date('Y-m-d'), // Compatibilidade
            // "pedi_origem" => "Pedido", // REMOVIDO para evitar erro "Origem invÃ¡lida"
            "pedi_observacao" => $obs, // Alterado de pedi_obs para pedi_observacao (padrao interface)
            "pedi_status" => "AB", // Alterado de ABERTO para AB (padrao interface)
            "pedi_tipo" => "Pedido", // Adicionado (padrao interface)
            
            // Campos adicionais solicitados pelo usuario (Forçar zerar comissão)
            "pedi_comissao" => 0.0,
            "pedi_comissao_padrao" => 0.0,
            "pedi_desconto" => 0.0,
            "pedi_frete_valor" => 0.0
            // , "pedi_condicao" => "A vista" // Comentado para evitar validacao extra
        ];

        $resPedido = $this->svApi->createPedido($dadosPedido);

        if (isset($resPedido['error']) || (!isset($resPedido['id']) && !isset($resPedido['pedi_id']))) {
            $this->logPedidoIA('ERRO', null, "Falha cabeçalho: " . json_encode($resPedido));
            return ["sucesso" => false, "mensagem" => "Erro ao criar cabeçalho do pedido.", "detalhes" => $resPedido];
        }

        $idPedido = $resPedido['id'] ?? $resPedido['pedi_id'];
        
        // 2. Adicionar Itens
        $itensAdicionados = [];
        $itensFalhos = [];
        $totalPedido = 0;

        foreach ($itensSolicitados as $item) {
            $codProd = $this->conn->real_escape_string($item['codigo_produto']);
            $qtd = $item['quantidade'];

            $produto = null;

            // 2a. Busca Local
            $sqlProd = "SELECT id, preco, codigo, descricao FROM produtos WHERE codigo = '$codProd' LIMIT 1";
            $resProd = $this->conn->query($sqlProd);
            
            if ($resProd && $resProd->num_rows > 0) {
                $produto = $resProd->fetch_assoc();
            } else {
                // 2b. Fallback API
                 $resApiProd = $this->svApi->getProdutos(['pesquisa' => $codProd]);
                 
                 // Normaliza a lista de retorno (alguns endpoints retornam array direto, outros {items: []})
                 $listaProdutos = isset($resApiProd['items']) ? $resApiProd['items'] : $resApiProd;

                 if(is_array($listaProdutos) && !empty($listaProdutos)) {
                     $target = null; // reset obrigatório entre itens
                     foreach($listaProdutos as $p) {
                         $pCodigo = $p['prod_codigo'] ?? $p['codigo'] ?? '';
                         if ($pCodigo == $codProd) {
                             $target = $p;
                             break;
                         }
                     }
                     if ($target !== null) {
                         $produto = [
                             'id'        => $target['prod_id'] ?? $target['id'],
                             'preco'     => $target['prod_precoVenda'] ?? $target['precoVenda'] ?? 0,
                             'codigo'    => $target['prod_codigo'] ?? $target['codigo'] ?? $codProd,
                             'descricao' => $target['prod_descricao'] ?? $target['descricao'] ?? 'Produto API'
                         ];
                     }
                     // $target === null: API não achou código exato — $produto permanece null
                     // e cai em $itensFalhos; não usa o primeiro resultado para evitar
                     // adicionar produto errado ao pedido
                 }
            }
            
            if ($produto) {
                $dadosItem = [
                    "peit_pedi_id" => $idPedido,
                    "peit_prod_id" => $produto['id'],
                    "peit_qtde" => $qtd,
                    "peit_preco" => $produto['preco'], 
                    "peit_preco_real" => $produto['preco'], // Pode ter validação de desconto
                    "peit_comissao" => 0 // Define comissão como 0 por padrão, conforme solicitado
                ];

                $resItem = $this->svApi->createPedidoItem($dadosItem);
                
                if (!isset($resItem['error'])) {
                    $itensAdicionados[] = "{$qtd}x {$produto['descricao']}";
                    $totalPedido += ($produto['preco'] * $qtd);
                } else {
                    $itensFalhos[] = "{$item['codigo_produto']} (Erro API: " . json_encode($resItem) . ")";
                }
            } else {
                $itensFalhos[] = "$codProd (Produto não encontrado na base)";
            }
        }

        // Se nenhum item foi adicionado, cancela o cabeçalho vazio no ERP
        if (empty($itensAdicionados)) {
            // Tenta DELETE; se a API não permitir, muda o status para "CA" (cancelado)
            $del = $this->svApi->deletePedido($idPedido);
            if (isset($del['error'])) {
                $this->svApi->updatePedido($idPedido, ['pedi_status' => 'CA']);
            }
            $this->logPedidoIA('ERRO', $idPedido, "Nenhum item adicionado — pedido cancelado/excluído no ERP. Falhas: " . json_encode($itensFalhos));
            return [
                "sucesso"    => false,
                "mensagem"   => "Não foi possível adicionar nenhum produto ao pedido. O pedido foi cancelado no sistema. Verifique os códigos informados.",
                "itens_erro" => $itensFalhos
            ];
        }

        $detalhesLog = [
            "total_estimado" => $totalPedido,
            "itens_ok"       => $itensAdicionados,
            "itens_falha"    => $itensFalhos
        ];
        $this->logPedidoIA('SUCESSO', $idPedido, json_encode($detalhesLog));

        return [
            "sucesso"         => true,
            "mensagem"        => "Pedido criado com sucesso!",
            "id_pedido"       => $idPedido,
            "itens_ok"        => $itensAdicionados,
            "itens_erro"      => $itensFalhos,
            "total_estimado"  => $totalPedido
        ];
    }
    
    // Helper para logar
    private function logPedidoIA($status, $pedidoId = null, $detalhes = '') {
        try {
            if (!$this->currentJid) return;
            
            $remoteJid = $this->conn->real_escape_string($this->currentJid);
            $status = $this->conn->real_escape_string($status);
            $pedidoId = $pedidoId ? intval($pedidoId) : 'NULL';
            $detalhes = $this->conn->real_escape_string($detalhes);
            
            // Tenta pegar nome do cliente da sessao ou string genérica
            $nomeCliente = 'Cliente WhatsApp'; 
            
            $sql = "INSERT INTO pedidos_logs (remote_jid, status, pedido_id_erp, detalhes, cliente_nome) VALUES ('$remoteJid', '$status', $pedidoId, '$detalhes', '$nomeCliente')";
            $this->conn->query($sql);
        } catch (Exception $e) {
            // Silencia erro de log para não parar fluxo principal
            // Ignorar
        }
    }
}
?>