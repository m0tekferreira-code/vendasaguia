<?php require_once __DIR__ . '/../auth.php'; ?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoramento IA - SuasVendas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <style>
        body { background-color: #1e1e2e; color: #cdd6f4; font-family: monospace; }
        .log-container { max-height: 80vh; overflow-y: auto; padding: 20px; background: #181825; border-radius: 8px; border: 1px solid #313244; }
        .log-entry { margin-bottom: 15px; border-bottom: 1px solid #313244; padding-bottom: 10px; }
        .timestamp { color: #6c7086; font-size: 0.8em; }
        .type-badge { display: inline-block; padding: 2px 8px; border-radius: 4px; font-weight: bold; font-size: 0.8em; margin-right: 10px; }
        
        .type-USER_MESSAGE { background-color: #f9e2af; color: #1e1e2e; }
        .type-AI_RESPONSE { background-color: #a6e3a1; color: #1e1e2e; }
        .type-AI_THINKING { background-color: #89b4fa; color: #1e1e2e; }
        .type-TOOL_CALL_DETECTED { background-color: #f38ba8; color: #1e1e2e; }
        .type-EXECUTING_TOOL { background-color: #fab387; color: #1e1e2e; }
        .type-TOOL_RESULT { background-color: #94e2d5; color: #1e1e2e; }
        .type-ERROR { background-color: #f38ba8; color: #181825; border: 1px solid red; }

        .content { white-space: pre-wrap; margin-top: 5px; }
        pre { background: #11111b; padding: 10px; border-radius: 4px; overflow-x: auto; color: #a6adc8; }
        .navbar { background-color: #11111b; border-bottom: 1px solid #313244; }
    </style>
</head>
<body>

<nav class="navbar navbar-dark mb-4">
    <div class="container-fluid">
        <span class="navbar-brand mb-0 h1">🤖 AI Monitor - SuasVendas</span>
        <div class="d-flex">
             <button class="btn btn-sm btn-outline-danger me-2" onclick="clearLogs()">Limpar Logs</button>
             <button class="btn btn-sm btn-success" onclick="refreshLogs()">Atualizar Agora</button>
        </div>
    </div>
</nav>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div id="log-display" class="log-container">
                <div class="text-center text-muted mt-5">Carregando logs...</div>
            </div>
            <div class="form-check form-switch mt-2">
                <input class="form-check-input" type="checkbox" id="autoRefresh" checked>
                <label class="form-check-label" for="autoRefresh">Auto-refresh (5s)</label>
            </div>
        </div>
    </div>
</div>

<script>
    function formatContent(content) {
        if (typeof content === 'object') {
            return '<pre>' + JSON.stringify(content, null, 2) + '</pre>';
        }
        try {
            // Tenta parsear se for string JSON
            const obj = JSON.parse(content);
            if (typeof obj === 'object' && obj !== null) {
                return '<pre>' + JSON.stringify(obj, null, 2) + '</pre>';
            }
        } catch (e) {}
        return '<div class="content">' + content + '</div>';
    }

    function loadLogs() {
        $.getJSON('get_ai_logs.php', function(data) {
            const container = $('#log-display');
            container.empty();
            if (data.length === 0) {
                container.html('<div class="text-center text-muted mt-5">Nenhum evento registrado ainda.</div>');
                return;
            }

            data.forEach(entry => {
                const html = `
                    <div class="log-entry">
                        <div>
                            <span class="timestamp">[${entry.timestamp}]</span>
                            <span class="type-badge type-${entry.type}">${entry.type}</span>
                        </div>
                        ${formatContent(entry.content)}
                    </div>
                `;
                container.prepend(html); // Novos no topo
            });
        });
    }
    
    function clearLogs() {
        if(confirm('Tem certeza?')) {
            $.post('get_ai_logs.php?action=clear', function() {
                loadLogs();
            });
        }
    }

    function refreshLogs() {
        loadLogs();
    }

    // Loop
    setInterval(() => {
        if($('#autoRefresh').is(':checked')) {
            loadLogs();
        }
    }, 5000);

    // Init
    loadLogs();
</script>

</body>
</html>
