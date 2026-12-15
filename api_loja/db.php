<?php
    function conectar() {
        static $pdo = null;

        if ($pdo !== null) {
            return $pdo;
        }

        $c = require __DIR__ . '/config.php';

        $dsn = "mysql:host={$c['db_host']};port={$c['db_port']};dbname={$c['db_name']};charset=utf8mb4";

        $opcoes = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // erros viram exceções
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // resultados como arrays nomeados
            PDO::ATTR_EMULATE_PREPARES   => false,                  // prepared statements reais
        ];

        // Só usado na hospedagem (o banco remoto exige conexão segura).
        if ($c['db_ssl'] === '1') {
            $opcoes[PDO::MYSQL_ATTR_SSL_CA] = '/etc/ssl/certs/ca-certificates.crt';
        }

        try {
            $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], $opcoes);
        } catch (PDOException $e) {
            error_log($e->getMessage());
            erro('Não foi possível conectar ao banco de dados.', 500);
        }

        return $pdo;
    }
?>