<?php
require_once __DIR__ . '/../auth.php';
// admin_ai_config.php
require_once __DIR__ . '/../config.php';

// Conexão com DB
$conn = getDbConnection();

$message = "";

// ── CSRF Token ────────────────────────────────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validação CSRF
    if (!isset($_POST['csrf_token']) || !hash_equals($csrfToken, $_POST['csrf_token'])) {
        die("Requisição inválida.");
    }

    // Prepared statement — sem risco de SQL injection
    $stmt = $conn->prepare(
        "UPDATE config_ai SET
            evolution_api_url     = ?,
            evolution_api_key     = ?,
            evolution_instance_id = ?,
            gemini_api_key        = ?,
            gemini_model          = ?,
            gemini_system_prompt  = ?
         WHERE id = 1"
    );
    $stmt->bind_param(
        "ssssss",
        $_POST['evolution_api_url'],
        $_POST['evolution_api_key'],
        $_POST['evolution_instance_id'],
        $_POST['gemini_api_key'],
        $_POST['gemini_model'],
        $_POST['gemini_system_prompt']
    );

    if ($stmt->execute()) {
        $message = "<div class='alert alert-success'>Configurações salvas com sucesso!</div>";
    } else {
        $message = "<div class='alert alert-danger'>Erro ao salvar: " . $conn->error . "</div>";
    }
    $stmt->close();
}

// Carregar dados atuais
$current = $conn->query("SELECT * FROM config_ai LIMIT 1")->fetch_assoc();
$conn->close();
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuração da IA - SuasVendas</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-10">
            <div class="card shadow">
                <div class="card-header bg-primary text-white">
                    <h3 class="mb-0">Configuração da IA (WhatsApp + Gemini)</h3>
                </div>
                <div class="card-body">
                    <?php echo $message; ?>
                    
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">

                        <h5 class="mb-3 text-secondary">Configurações Evolution API (WhatsApp)</h5>
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="evolution_api_url" class="form-label">URL da API</label>
                                <input type="text" class="form-control" id="evolution_api_url" name="evolution_api_url" 
                                       value="<?php echo htmlspecialchars($current['evolution_api_url'] ?? ''); ?>" placeholder="http://localhost:8080">
                            </div>
                            <div class="col-md-6">
                                <label for="evolution_instance_id" class="form-label">Nome da Instância</label>
                                <input type="text" class="form-control" id="evolution_instance_id" name="evolution_instance_id" 
                                       value="<?php echo htmlspecialchars($current['evolution_instance_id'] ?? ''); ?>" placeholder="vendas-bot">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="evolution_api_key" class="form-label">API Key (Global/Instance)</label>
                            <input type="password" class="form-control" id="evolution_api_key" name="evolution_api_key" 
                                   value="<?php echo htmlspecialchars($current['evolution_api_key'] ?? ''); ?>">
                        </div>

                        <hr class="my-4">

                        <h5 class="mb-3 text-secondary">Configurações Gemini (Google AI)</h5>
                        <div class="mb-3">
                            <label for="gemini_api_key" class="form-label">Gemini API Key</label>
                            <input type="password" class="form-control" id="gemini_api_key" name="gemini_api_key"
                                   value="<?php echo htmlspecialchars($current['gemini_api_key'] ?? ''); ?>">
                        </div>
                        <div class="mb-3">
                            <label for="gemini_model" class="form-label">Modelo Gemini</label>
                            <select class="form-select" id="gemini_model" name="gemini_model">
                                <?php
                                $models = [
                                    'gemini-2.0-flash'          => 'Gemini 2.0 Flash (Rápido, recomendado)',
                                    'gemini-2.0-flash-thinking' => 'Gemini 2.0 Flash Thinking',
                                    'gemini-1.5-pro'            => 'Gemini 1.5 Pro (Alta qualidade)',
                                    'gemini-1.5-flash'          => 'Gemini 1.5 Flash',
                                ];
                                $selected = $current['gemini_model'] ?? 'gemini-2.0-flash';
                                foreach ($models as $val => $label) {
                                    $sel = ($val === $selected) ? 'selected' : '';
                                    echo "<option value=\"$val\" $sel>$label</option>";
                                }
                                ?>
                            </select>
                            <div class="form-text">O modelo define velocidade vs qualidade das respostas da IA.</div>
                        </div>
                        <div class="mb-3">
                            <label for="gemini_system_prompt" class="form-label">Prompt do Sistema (Personalidade da IA)</label>
                            <textarea class="form-control" id="gemini_system_prompt" name="gemini_system_prompt" rows="10" 
                                      placeholder="Defina como a IA deve se comportar, quais ferramentas ela tem, etc..."><?php echo htmlspecialchars($current['gemini_system_prompt'] ?? ''); ?></textarea>
                            <div class="form-text">Aqui você define as instruções mestre para o agente.</div>
                        </div>

                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary btn-lg">Salvar Configurações</button>
                            <a href="interface.php" class="btn btn-outline-secondary">Voltar</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

</body>
</html>
