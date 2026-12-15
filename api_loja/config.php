<?php
    // Arquivo que NÃO vai para o GitHub).
    $local = file_exists(__DIR__ . '/config.local.php') ? require __DIR__ . '/config.local.php' : [];

    $pegar = function ($chave, $padrao) use ($local) {
        $valor = getenv($chave);

        if ($valor !== false && $valor !== '') {
            return $valor;
        }

        return $local[$chave] ?? $padrao;
    };

    return [
        'db_host' => $pegar('DB_HOST', '127.0.0.1'),
        'db_port' => $pegar('DB_PORT', '3306'),
        'db_name' => $pegar('DB_NAME', 'loja_api'),
        'db_user' => $pegar('DB_USER', 'root'),
        'db_pass' => $pegar('DB_PASS', ''),
        'db_ssl'  => $pegar('DB_SSL', '0'), // "1" será usado só na hospedagem (conexão segura)
    ];
?>