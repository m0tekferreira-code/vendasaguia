<?php
// auth.php
require_once __DIR__ . '/config.php';
session_start();

// SYS_PASSWORD vem do config.local.php (nunca commitado)

// Logout
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit;
}

// Processa login
if (isset($_POST['sys_password'])) {
    if ($_POST['sys_password'] === SYS_PASSWORD) {
        $_SESSION['logged_in'] = true;
    } else {
        $error = "Senha incorreta.";
    }
}

// Se não estiver logado, exibe form e interrompe execução
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    ?>
    <!DOCTYPE html>
    <html lang="pt-br">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Acesso Restrito — Vendas Águia</title>
        <style>
            body { font-family: -apple-system, sans-serif; background: #fbfbfd; display: flex; align-items: center; justify-content: center; height: 100vh; margin: 0; }
            .login-card { background: white; padding: 40px; border-radius: 18px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); text-align: center; width: 300px; }
            h2 { margin-top: 0; color: #1d1d1f; }
            input { width: 100%; padding: 12px; margin: 15px 0; border: 1px solid #d2d2d7; border-radius: 8px; font-size: 16px; box-sizing: border-box; }
            button { background: #0071e3; color: white; border: none; padding: 12px 24px; border-radius: 980px; width: 100%; font-size: 17px; cursor: pointer; }
            button:hover { background: #0077ED; }
            .error { color: red; margin-bottom: 15px; font-size: 14px; }
        </style>
    </head>
    <body>
        <div class="login-card">
            <h2>Acesso Restrito</h2>
            <?php if (isset($error)) echo "<div class='error'>$error</div>"; ?>
            <form method="POST">
                <input type="password" name="sys_password" placeholder="Senha do Sistema" required autofocus>
                <button type="submit">Entrar</button>
            </form>
            <p style="margin-top: 20px; font-size: 12px; color: #86868b;"><a href="index.php" style="color: #86868b; text-decoration: none;">Voltar para Home</a></p>
        </div>
    </body>
    </html>
    <?php
    exit; // Impede execução do restante do arquivo protegido
}
?>
