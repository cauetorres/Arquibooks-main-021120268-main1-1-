<?php
// Ponto de entrada do servidor embutido do PHP:
//   php -S localhost:8000 -t dist server/router.php
// - /api/...  -> API (server/api.php)
// - arquivos do site compilado (pasta dist/) -> o próprio PHP entrega
// - qualquer outro endereço (rotas do Vue Router) -> dist/index.html
require_once __DIR__ . '/api.php';

ini_set('display_errors', '0');
error_reporting(E_ALL);

$caminho = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if (preg_match('#^/api(/|$)#', $caminho)) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        $db = conectarBanco();
        prepararUmaVez($db);
        $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        [$status, $dados] = tratarRequisicao(
            $db,
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            $caminho,
            $_GET,
            (string) file_get_contents('php://input'),
            (string) $auth
        );
    } catch (Throwable $e) {
        error_log('[ArquiBooks] Banco indisponível: ' . $e->getMessage());
        $status = 503;
        $dados = ['erro' => 'Banco de dados indisponível. Verifique se o MySQL do XAMPP está ligado e o arquivo .env.'];
    }
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    return true;
}

// Capas dos livros: /capas/<arquivo> (pasta uploads/capas). Só aceita nomes simples, sem caminho.
if (preg_match('#^/capas/([A-Za-z0-9._-]+)$#', $caminho, $m) && is_file(DIR_CAPAS . '/' . $m[1])) {
    $tipos = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
    $ext = strtolower(pathinfo($m[1], PATHINFO_EXTENSION));
    if (isset($tipos[$ext])) {
        header('Content-Type: ' . $tipos[$ext]);
        header('Cache-Control: public, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        readfile(DIR_CAPAS . '/' . $m[1]);
        return true;
    }
}

$dist = realpath(__DIR__ . '/../dist');
if ($dist === false || !is_file($dist . '/index.html')) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo "O site ainda não foi compilado (pasta dist/ ausente).\nRode:  npm install  e depois  npm run build\n(ou use o INICIAR.bat, que faz isso sozinho).";
    return true;
}

$arquivo = realpath($dist . $caminho);
if ($arquivo !== false && is_file($arquivo) && str_starts_with($arquivo, $dist . DIRECTORY_SEPARATOR)) {
    return false; // deixa o servidor entregar o arquivo (js, css, imagens, fontes...)
}

header('Content-Type: text/html; charset=utf-8');
readfile($dist . '/index.html');
return true;
