<?php
    require __DIR__ . '/helpers.php';
    require __DIR__ . '/db.php';

    date_default_timezone_set('America/Sao_Paulo');
    header('Content-Type: application/json; charset=utf-8');

    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');

    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(204);
        exit;
    }

    // Ex.: método "GET" e caminho "/usuarios/5"
    $metodo  = $_SERVER['REQUEST_METHOD'];
    $caminho = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

    // "/usuarios/5" -> ['usuarios', '5']
    $partes = [];

    foreach (explode('/', $caminho) as $parte) {
        if ($parte !== '') {
            $partes[] = $parte;
        }
    }

    $recurso = $partes[0] ?? '';

    try {
        switch ($recurso) {
            case '':
                responder(['mensagem' => 'API da loja funcionando!']);
                break;
            case 'usuarios':
                require __DIR__ . '/rotas/usuarios.php';
                break;
            case 'pacotes':
                require __DIR__ . '/rotas/pacotes.php';
                break;
            case 'carrinhos':
                require __DIR__ . '/rotas/carrinhos.php';
                break;
            case 'pedidos':
                require __DIR__ . '/rotas/pedidos.php';
                break;
        }

        erro('Rota não encontrada.', 404);
    } catch (PDOException $e) {
        error_log('Erro de banco: ' . $e->getMessage());
        erro('Erro interno no banco de dados.', 500);
    }
?>