<?php
// Permitir execução via CLI sem autenticação
if (php_sapi_name() !== 'cli') {
    require_once __DIR__ . '/../auth.php';
}

// sync_products.php
// Script robusto para baixar produtos do SuasVendas e salvar no banco local (MySQL)
// Executar via navegador ou CLI

// --- CONFIGURAÇÃO DE AMBIENTE PARA EXECUÇÃO LONGA ---
set_time_limit(0); // Script pode demorar
ini_set('memory_limit', '-1'); // Sem limite de memória para este script
ini_set('max_execution_time', 0); // Infinito

// Desabilitar buffer de saída para mostrar progresso em tempo real
if (function_exists('apache_setenv')) {
    @apache_setenv('no-gzip', 1);
}
@ini_set('zlib.output_compression', 0);
@ini_set('implicit_flush', 1);
while (ob_get_level() > 0) {
    ob_end_flush();
}
ob_implicit_flush(1);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
// Enviar 1kb de espaços para forçar o navegador a renderizar
echo str_repeat(' ', 1024); 
// ----------------------------------------------------

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../src/SuasVendasApi.php';

// Configuração MySQL
$conn = getDbConnection();

// --- 1. Verificar/Criar Tabela (Automático) ---
echo "<h3>1. Verificando Banco de Dados...</h3>";
flush();
// Nota: Em produção, o banco já deve existir conforme config.php


$sqlUsers = "CREATE TABLE IF NOT EXISTS produtos (
    id INT(11) NOT NULL PRIMARY KEY,
    codigo VARCHAR(255),  -- Aumentado para prevenir erros
    descricao TEXT,
    marca VARCHAR(255), -- Novo campo
    preco DECIMAL(10,2),
    unidade VARCHAR(50),  -- Aumentado
    imagem_url TEXT,
    data_sincronizacao DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FULLTEXT(descricao, codigo, marca)
)";
if ($conn->query($sqlUsers)) {
    // Garantir que alterações de estrutura sejam aplicadas
    try { $conn->query("ALTER TABLE produtos MODIFY codigo VARCHAR(255)"); } catch(Exception $e) {}
    try { $conn->query("ALTER TABLE produtos MODIFY unidade VARCHAR(50)"); } catch(Exception $e) {}
    
    // Adicionar colunas se não existirem (forma compatível MySQL antigo)
    try { $conn->query("ALTER TABLE produtos ADD imagem_url TEXT"); } catch(Exception $e) {}
    try { $conn->query("ALTER TABLE produtos ADD marca VARCHAR(255)"); } catch(Exception $e) {}
    
    // Atualiza índice FULLTEXT para incluir marca se necessário (comando pode falhar se já existir, mas ok)
    // $conn->query("ALTER TABLE produtos DROP INDEX ft_descricao_codigo");
    // $conn->query("CREATE FULLTEXT INDEX ft_descricao_codigo ON produtos(descricao, codigo, marca)");
    
    echo "Tabela 'produtos' OK (Estrutura verificada).<br>";
    flush(); 
} else {
    die("Erro Tabela: " . $conn->error);
}
// ---------------------------------------------------------------

// Configuração API usando constantes do config.php
$api = new SuasVendasApi(SV_TOKEN, SV_CLIENTE_HEADER);

echo "<h1>Sincronização de Produtos</h1>";
echo "<p>Obs: A API parece retornar todos os produtos de uma vez. Processaremos em lotes locais para segurança.</p>";
flush();

$pagina = 1;
$totalImportados = 0;
// A API não parece respeitar paginação padrão ou retorna tudo na pág 1.
// Vamos processar o que vier.

$continuar = true;

// Prepara o Insert/Update.
// Novo schema: id, codigo, descricao, marca, preco, unidade, imagem_url
$stmt = $conn->prepare("INSERT INTO produtos (id, codigo, descricao, marca, preco, unidade, imagem_url) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE codigo=?, descricao=?, marca=?, preco=?, unidade=?, imagem_url=?");

while ($continuar) {
    echo "Baixando dados da API (Página $pagina)... (Isso pode levar alguns segundos)<br>";
    flush();

    $params = ['pagina' => $pagina, 'limit' => 50]; 
    $produtos = $api->getProdutos($params);

    if (isset($produtos['error'])) {
        echo "<span style='color:red'>Erro na API: " . ($produtos['message'] ?? 'Desconhecido') . "</span><br>";
        break;
    }

    if (!is_array($produtos) || count($produtos) == 0) {
        echo "Nenhum resultado nesta página. Fim.<br>";
        break;
    }

    $qtdTotal = count($produtos);
    echo "Recebidos $qtdTotal itens. <br>Processando em lotes de 50 para o banco...<br>";
    echo "<div style='font-family: monospace; word-break: break-all;'>"; // Area de progresso
    flush();
    
    // Processamento em Lotes Locais (Batch Processing)
    $lote = 0;
    $batchSize = 50;
    
    for ($i = 0; $i < $qtdTotal; $i += $batchSize) {
        $conn->begin_transaction();
        try {
            for ($j = 0; $j < $batchSize; $j++) {
                if (!isset($produtos[$i + $j])) break;
                
                $prod = $produtos[$i + $j];
                
                // Mapeamento conforme estrutura fornecida
                $id = $prod['prod_id'] ?? $prod['id'] ?? 0;

                // --- FILTROS DE IMPORTAÇÃO ---
                
                // 1. Filtro de Contrato: Apenas ID 6530
                $prodContId = $prod['prod_cont_id'] ?? 0;
                $isContaInvalida = ($prodContId != 6530);

                // 2. Filtro de Exclusão: Apenas 'excluido' != 1
                $isExcluido = ($prod['prod_excluido'] ?? $prod['excluido'] ?? 0) == 1;
                
                if ($isExcluido || $isContaInvalida) {
                    // Limpeza: Se não atende aos critérios, remove do banco local para evitar sujeira
                    if ($id > 0) {
                        $conn->query("DELETE FROM produtos WHERE id = $id");
                    }
                    continue; // Pula para o próximo registro
                }
                // ----------------------------------------------------

                $codigo = substr($prod['prod_codigo'] ?? '', 0, 255); 
                $descricao = $prod['prod_descricao'] ?? $prod['prod_nome'] ?? '';
                $marca = $prod['prod_marca'] ?? ''; // Campo Marca
                $preco = $prod['prod_preco'] ?? $prod['prod_precoVenda'] ?? 0; // Prioridade para prod_preco (405.15)
                $unidade = substr($prod['prod_unidade_medida'] ?? $prod['prod_unidade'] ?? '', 0, 50);
                
                // Mapeia Imagem complexa
                $img = '';
                if (isset($prod['prod_fotos']) && is_array($prod['prod_fotos']) && count($prod['prod_fotos']) > 0) {
                    $primeiraFoto = $prod['prod_fotos'][0];
                    $img = $primeiraFoto['prfo_url'] ?? '';
                } else {
                    // Fallback para campos antigos caso a estrutura varie
                    $img = $prod['imagem_url'] ?? $prod['urlImagem'] ?? $prod['foto'] ?? '';
                }

                if ($id == 0) continue;

                $stmt->bind_param("isssds" . "s" . "sssdss", 
                    $id, $codigo, $descricao, $marca, $preco, $unidade, $img,
                    $codigo, $descricao, $marca, $preco, $unidade, $img
                );
                $stmt->execute();
            }
            $conn->commit();
            $totalImportados += $batchSize;
            
            // Feedback visual simples (pontinho a cada lote)
            echo ". "; 
            flush();
            $lote++;
            if ($lote % 100 == 0) {
                echo "<br>Processados: " . ($i + $batchSize) . "<br>";
                flush();
            }

        } catch (Exception $e) {
            $conn->rollback();
            echo "<span style='color:red'>[Erro batch] " . $e->getMessage() . "</span>";
        }
    }
    
    echo "<br><span style='color:green'>Página $pagina processada com sucesso.</span><br>";
    
    // Se recebemos MUITOS itens (ex: > 5000), assumimos que a API mandou tudo e paramos.
    if ($qtdTotal > 5000) {
        echo "Grande volume recebido na pág 1. Assumindo carga completa.<br>";
        $continuar = false; 
    } else {
        $pagina++;
        usleep(500000); 
    }
}

$stmt->close();
$conn->close();

echo "<h2>Finalizado! Total de produtos sincronizados: $totalImportados</h2>";
echo "<a href='interface.php'>Voltar para o Pedido</a>";
