<?php
// clear_history.php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';

$conn = getDbConnection();

if (isset($_POST['jid'])) {
    $jid = $conn->real_escape_string($_POST['jid']);
    $sql = "DELETE FROM chat_history WHERE remote_jid = '$jid'";
    if ($conn->query($sql) === TRUE) {
        echo "Histórico limpo para $jid";
    } else {
        echo "Erro ao limpar: " . $conn->error;
    }
}
?>
<!DOCTYPE html>
<html>
<head><title>Limpar Histórico</title></head>
<body>
    <form method="POST">
        JID (Ex: 556199999999@s.whatsapp.net): <input type="text" name="jid" required>
        <button type="submit">Limpar</button>
    </form>
</body>
</html>