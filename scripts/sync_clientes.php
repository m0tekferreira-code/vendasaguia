<?php
// Permitir execução via CLI sem autenticação
if (php_sapi_name() !== 'cli') {
    require_once __DIR__ . '/../auth.php';
}
// sync_clientes.php
// Script para baixar clientes do SuasVendas e salvar no banco local (MySQL)

set_time_limit(0);
ini_set('memory_limit', '-1');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../src/SuasVendasApi.php';

$conn = getDbConnection();

echo "<h3>1. Verificando Tabela de Clientes...</h3>";

$sqlClientes = "CREATE TABLE IF NOT EXISTS clientes (
    id INT(11) NOT NULL PRIMARY KEY,
    nome VARCHAR(255),
    fantasia VARCHAR(255),
    cnpj_cpf VARCHAR(20),
    data_sincronizacao DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FULLTEXT(nome, fantasia),
    INDEX(cnpj_cpf)
)";

if ($conn->query($sqlClientes) === TRUE) {
    echo "Tabela 'clientes' verificada com sucesso.<br>";
} else {
    die("Erro ao criar tabela clientes: " . $conn->error);
}

$api = new SuasVendasApi(SV_TOKEN, SV_CLIENTE_HEADER);

echo "<h1>Sincronização de Clientes</h1>";
ob_flush(); flush();

$pagina = 1;
$totalImportados = 0;
// Observação: Ajuste o limite conforme necessidade. A API geralmente retorna 50 por página por padrão.
$params = [
    'pagina' => 1,
    'limit' => 50
    // 'campos' => 'id,nome,fantasia,razaoSocial,cnpj,cpf' // Comentado pois pode causar erro 500
];

// O loop depende de como a API suporta paginação. 
// Assumindo paginação simples. Se a API retornar vazio, paramos.
$maxPaginas = 1000; // Trava de segurança

for ($i = 0; $i < $maxPaginas; $i++) {
    echo "Baixando página $pagina... ";
    ob_flush(); flush();

    $params['pagina'] = $pagina;
    $clientes = $api->getClientes($params);

    if (isset($clientes['error']) || !is_array($clientes) || count($clientes) == 0) {
        // Fim dos resultados ou erro
        if (isset($clientes['error'])) echo "(Erro API: " . json_encode($clientes) . ") ";
        echo "Fim da importação (Página vazia).<br>";
        break;
    }

    // SuasVendas v2: às vezes retorna array direto, ou objeto com 'data' ou 'items'
    // Vamos normalizar
    $lista = $clientes;
    if (isset($clientes['items'])) $lista = $clientes['items'];
    if (isset($clientes['data'])) $lista = $clientes['data'];

    if (empty($lista)) {
        echo "0 clientes na página. Encerrando.<br>";
        break;
    }

    $inseridosLote = 0;
    foreach ($lista as $c) {
        $id = $c['id'];

        // --- FILTRO DE EXCLUSÃO ---
        // Se excluido == 1, removemos do banco local se existir e pulamos a importação
        $isExcluido = ($c['excluido'] ?? $c['cont_excluido'] ?? 0) == 1;
        
        if ($isExcluido) {
            if ($id > 0) {
                $conn->query("DELETE FROM clientes WHERE id = $id");
            }
            continue; // Pula para o próximo
        }
        // --------------------------

        $nome = $conn->real_escape_string($c['nome'] ?? $c['razaoSocial'] ?? 'Sem Nome');
        $fantasia = $conn->real_escape_string($c['fantasia'] ?? $nome);
        
        // Normaliza documento
        $doc = $c['cnpj'] ?? $c['cpf'] ?? '';
        $doc = preg_replace('/[^0-9]/', '', $doc);

        $sql = "INSERT INTO clientes (id, nome, fantasia, cnpj_cpf) 
                VALUES ($id, '$nome', '$fantasia', '$doc')
                ON DUPLICATE KEY UPDATE 
                nome='$nome', fantasia='$fantasia', cnpj_cpf='$doc'";

        if ($conn->query($sql)) {
            $inseridosLote++;
        }
    }

    echo "Processados: $inseridosLote<br>";
    $totalImportados += $inseridosLote;
    $pagina++;
    
    ob_flush(); flush();
    
    // Pequena pausa para não floodar API
    usleep(200000); // 0.2s
}

echo "<hr><h3>Total: $totalImportados clientes sincronizados!</h3>";
?>