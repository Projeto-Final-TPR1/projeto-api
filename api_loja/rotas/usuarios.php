<?php
    $pdo = conectar();
    $id  = $partes[1] ?? null;   // o {id} da URL, se existir
    $sub = $partes[2] ?? null;   // algo depois do id (ex.: "pedidos"), se existir

    if ($id === null) {
        // GET /usuarios -> lista todos os usuários
        if ($metodo === 'GET') {
            $linhas = $pdo->query('SELECT ' . colunas_usuario() . ' FROM usuarios ORDER BY id')->fetchAll();
            responder(array_map('usuario_para_json', $linhas));
        }

        // POST /usuarios -> cadastra um usuário
        if ($metodo === 'POST') {
            $dados = ler_json();

            $nome  = texto_obrigatorio($dados, 'nome', 'nome', 100);
            $email = strtolower(texto_obrigatorio($dados, 'email', 'email', 150));

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                erro('O campo "email" é inválido.', 400);
            }

            // Senha: mínimo de 8 caracteres, com letras e números.
            $senha = $dados['senha'] ?? null;

            if (!is_string($senha) || $senha === '') {
                erro('O campo "senha" é obrigatório.', 400);
            }

            $temTamanhoMinimo = strlen($senha) >= 8;
            $temLetra = preg_match('/[A-Za-z]/', $senha);
            $temNumero = preg_match('/[0-9]/', $senha);

            if (!$temTamanhoMinimo || !$temLetra || !$temNumero) {
                erro('A senha deve ter no mínimo 8 caracteres, com letras e números.', 400);
            }

            if (strlen($senha) > 72) {
                erro('A senha deve ter no máximo 72 caracteres.', 400);
            }

            // CPF: aceita com ou sem pontos e traço, mas precisa ter 11 dígitos
            $cpf = apenas_digitos($dados['cpf'] ?? null);

            if (strlen($cpf) !== 11) {
                erro('Informe os 11 dígitos do CPF.', 400);
            }

            // Data de nascimento: AAAA-MM-DD, real, não pode ser futura
            $nascimento = $dados['data_nascimento'] ?? null;

            if (!data_valida($nascimento)) {
                erro('O campo "data_nascimento" é obrigatório e deve estar no formato AAAA-MM-DD (ex.: 2001-03-14).', 400);
            }

            if ($nascimento > hoje() || $nascimento < '1900-01-01') {
                erro('O campo "data_nascimento" é inválido.', 400);
            }

            // Telefone: 10 ou 11 dígitos (com DDD)
            $telefone = texto_obrigatorio($dados, 'telefone', 'telefone', 20);
            $qtdDigitos = strlen(apenas_digitos($telefone));

            if ($qtdDigitos < 10 || $qtdDigitos > 11) {
                erro('O campo "telefone" deve ter 10 ou 11 dígitos (com DDD).', 400);
            }

            // Endereço (objeto)
            $end = $dados['endereco'] ?? null;

            if (!is_array($end)) {
                erro('O campo "endereco" é obrigatório (objeto com cep, estado, cidade, bairro, rua e numero).', 400);
            }

            $cep = apenas_digitos($end['cep'] ?? null);

            if (strlen($cep) !== 8) {
                erro('Informe os 8 dígitos do CEP em "endereco.cep".', 400);
            }

            $estado = strtoupper(texto_obrigatorio($end, 'estado', 'endereco.estado', 2));

            if (!in_array($estado, ufs(), true)) {
                erro('O campo "endereco.estado" deve ser uma sigla de estado válida (ex.: SP).', 400);
            }

            $cidade      = texto_obrigatorio($end, 'cidade', 'endereco.cidade', 100);
            $bairro      = texto_obrigatorio($end, 'bairro', 'endereco.bairro', 100);
            $rua         = texto_obrigatorio($end, 'rua', 'endereco.rua', 150);
            $numero      = texto_obrigatorio($end, 'numero', 'endereco.numero', 10);
            $complemento = texto_opcional($end, 'complemento', 'endereco.complemento', 100);

            // E-mail e CPF não podem se repetir
            $busca = $pdo->prepare('SELECT id FROM usuarios WHERE email = :email');
            $busca->execute([
                ':email' => $email
            ]);

            if ($busca->fetch()) {
                erro('Já existe um usuário cadastrado com este e-mail.', 409);
            }

            $busca = $pdo->prepare('SELECT id FROM usuarios WHERE cpf = :cpf');
            $busca->execute([
                ':cpf' => $cpf
            ]);

            if ($busca->fetch()) {
                erro('Já existe um usuário cadastrado com este CPF.', 409);
            }

            $insere = $pdo->prepare(
                'INSERT INTO usuarios (nome, email, senha_hash, cpf, data_nascimento, telefone, cep, estado, cidade, bairro, rua, numero, complemento)
                VALUES (:nome, :email, :senhaHash, :cpf, :dataNasc, :telefone, :cep, :estado, :cidade, :bairro, :rua, :numero, :complemento)'
            );

            try {
                $insere->execute([
                    ':nome' => $nome,
                    ':email' => $email,
                    ':senhaHash' => password_hash($senha, PASSWORD_DEFAULT),
                    ':cpf' => $cpf,
                    ':dataNasc' => $nascimento,
                    ':telefone' => $telefone,
                    ':cep' => $cep,
                    ':estado' => $estado,
                    ':cidade' => $cidade,
                    ':bairro' => $bairro,
                    ':rua' => $rua,
                    ':numero' => $numero,
                    ':complemento' => $complemento,
                ]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    erro('Já existe um usuário com este e-mail ou CPF.', 409);
                }

                throw $e;
            }

            // Busca o registo recém-criado para devolver completo (sem a senha)
            $idBusca = (int) $pdo->lastInsertId();

            $busca = $pdo->prepare('SELECT ' . colunas_usuario() . ' FROM usuarios WHERE id = :id');
            $busca->execute([':id' => $idBusca]);

            responder(usuario_para_json($busca->fetch()), 201);
        }

        erro('Método não permitido.', 405);
    }

    // /usuarios/{id}
    if ($sub === null) {
        // GET /usuarios/{id} -> busca um usuário
        if ($metodo === 'GET') {
            $idUsuario = validar_id($id);

            $busca = $pdo->prepare('SELECT ' . colunas_usuario() . ' FROM usuarios WHERE id = :id');
            $busca->execute([
                ':id' => $idUsuario
            ]);
            $usuario = $busca->fetch();

            if (!$usuario) {
                erro('Usuário não encontrado.', 404);
            }

            responder(usuario_para_json($usuario));
        }

        erro('Método não permitido.', 405);
    }

    // GET /usuarios/{id}/pedidos -> histórico de compras do usuário
    if ($sub === 'pedidos' && !isset($partes[3])) {
        if ($metodo === 'GET') {
            $idUsuario = validar_id($id);

            $busca = $pdo->prepare('SELECT id FROM usuarios WHERE id = :id');
            $busca->execute([
                ':id' => $idUsuario
            ]);

            if (!$busca->fetch()) {
                erro('Usuário não encontrado.', 404);
            }

            $busca = $pdo->prepare('SELECT id FROM pedidos WHERE usuario_id = :usuarioId ORDER BY id DESC');
            $busca->execute([
                ':usuarioId' => $idUsuario
            ]);

            $historico = [];
            
            foreach ($busca->fetchAll() as $linha) {
                $historico[] = montar_pedido($pdo, (int)$linha['id']);
            }

            responder($historico);
        }

        erro('Método não permitido.', 405);
    }
?>