<?php
    // Busca a saída junto com os dados do pacote. Devolve null se não existir.
    function buscar_saida($pdo, $saidaId) {
        $busca = $pdo->prepare('SELECT s.id, s.data_saida, s.vagas, p.destino, p.ativo FROM saidas s INNER JOIN pacotes p ON p.id = s.pacote_id WHERE s.id = :saidaId');
        $busca->execute([
            ':saidaId' => $saidaId
        ]);
        $saida = $busca->fetch();

        return $saida ? $saida : null;
    }

    // Confere se a saída pode receber o total de viajantes informado.
    function exigir_saida_disponivel($saida, $totalViajantes) {
        $data = date('d/m/Y', strtotime($saida['data_saida']));

        if ((int)$saida['ativo'] !== 1) {
            erro('O pacote "' . $saida['destino'] . '" não está disponível no momento.', 409);
        }

        if ($saida['data_saida'] <= hoje()) {
            erro('A saída de ' . $data . ' do pacote "' . $saida['destino'] . '" não está mais disponível para compra.', 409);
        }

        if ($totalViajantes > (int)$saida['vagas']) {
            $mensagem = 'Vagas insuficientes para ' . $saida['destino'] . ' em ' . $data . '. Disponíveis: ' . (int)$saida['vagas'] . '. Viajantes no carrinho após esta alteração: ' . $totalViajantes . '.';
            erro($mensagem, 409);
        }
    }

    $pdo       = conectar();
    $id        = $partes[1] ?? null;
    $sub       = $partes[2] ?? null;
    $saidaUrl  = $partes[3] ?? null;

    // POST /carrinhos -> cria um carrinho para um usuário
    if ($id === null) {
        if ($metodo === 'POST') {
            $dados = ler_json();

            if (!array_key_exists('usuario_id', $dados) || !eh_inteiro($dados['usuario_id']) || (int)$dados['usuario_id'] < 1) {
                erro('O campo "usuario_id" é obrigatório e deve ser um número inteiro válido.', 400);
            }
            
            $usuarioId = (int)$dados['usuario_id'];

            $busca = $pdo->prepare('SELECT id FROM usuarios WHERE id = :id');
            $busca->execute([
                ':id' => $usuarioId
            ]);

            if (!$busca->fetch()) {
                erro('Usuário não encontrado.', 404);
            }

            $insere = $pdo->prepare("INSERT INTO carrinhos (usuario_id, status) VALUES (:usuarioId, 'aberto')");
            $insere->execute([
                ':usuarioId' => $usuarioId
            ]);

            responder(montar_carrinho($pdo, (int)$pdo->lastInsertId()), 201);
        }

        erro('Método não permitido.', 405);
    }

    $idCarrinho = validar_id($id);

    // GET /carrinhos/{id} -> consulta o carrinho
    if ($sub === null) {
        if ($metodo === 'GET') {
            $carrinho = montar_carrinho($pdo, $idCarrinho);
            if ($carrinho === null) {
                erro('Carrinho não encontrado.', 404);
            }
            responder($carrinho);
        }

        erro('Método não permitido.', 405);
    }

    // /carrinhos/{id}/itens...
    if ($sub === 'itens') {
        // POST /carrinhos/{id}/itens -> adiciona uma saída (pacote + data) ao carrinho
        if ($saidaUrl === null) {
            if ($metodo !== 'POST') {
                erro('Método não permitido.', 405);
            }

            exigir_carrinho_aberto($pdo, $idCarrinho);

            $dados = ler_json();

            if (!array_key_exists('saida_id', $dados) || !eh_inteiro($dados['saida_id']) || (int)$dados['saida_id'] < 1) {
                erro('O campo "saida_id" é obrigatório e deve ser um número inteiro válido.', 400);
            }

            $saidaId   = (int)$dados['saida_id'];
            $viajantes = validar_viajantes($dados);

            $saida = buscar_saida($pdo, $saidaId);
            if ($saida === null) {
                erro('Saída não encontrada.', 404);
            }

            // Quantos viajantes dessa saída já estão no carrinho (se ela já foi adicionada antes)
            $busca = $pdo->prepare('SELECT viajantes FROM itens_carrinho WHERE carrinho_id = :carrinhoId AND saida_id = :saidaId');
            $busca->execute([
                'carrinhoId' => $idCarrinho, 
                ':saidaId' => $saidaId
            ]);
            $itemExistente = $busca->fetch();
            $jaNoCarrinho  = $itemExistente ? (int)$itemExistente['viajantes'] : 0;

            // Verifica pacote ativo, data futura e vagas, somando o que já está no carrinho
            $novoTotal = $jaNoCarrinho + $viajantes;
            exigir_saida_disponivel($saida, $novoTotal);

            if ($itemExistente) {
                $altera = $pdo->prepare('UPDATE itens_carrinho SET viajantes = :viajantes WHERE carrinho_id = :carrinhoId AND saida_id = :saidaId');
                $altera->execute([
                    ':viajantes' => $novoTotal, 
                    ':carrinhoId' => $idCarrinho, 
                    ':saidaId' => $saidaId
                ]);
                responder(montar_carrinho($pdo, $idCarrinho), 200);
            }

            $insere = $pdo->prepare('INSERT INTO itens_carrinho (carrinho_id, saida_id, viajantes) VALUES (:carrinhoId, :saidaId, :viajantes)');
            $insere->execute([
                ':carrinhoId' => $idCarrinho,
                ':saidaId' => $saidaId, 
                ':viajantes' => $viajantes
            ]);
            responder(montar_carrinho($pdo, $idCarrinho), 201);
        }

        // PUT e DELETE /carrinhos/{id}/itens/{saidaId}
        $saidaId = validar_id($saidaUrl);

        if ($metodo === 'PUT' || $metodo === 'DELETE') {
            exigir_carrinho_aberto($pdo, $idCarrinho);

            $busca = $pdo->prepare('SELECT id FROM itens_carrinho WHERE carrinho_id = :carrinhoId AND saida_id = :saidaId');
            $busca->execute([
                ':carrinhoId' => $idCarrinho, 
                ':saidaId' => $saidaId
            ]);

            if (!$busca->fetch()) {
                erro('Esta saída não está no carrinho.', 404);
            }

            // DELETE -> remove a saída do carrinho
            if ($metodo === 'DELETE') {
                $remove = $pdo->prepare('DELETE FROM itens_carrinho WHERE carrinho_id = :carrinhoId AND saida_id = :saidaId');
                $remove->execute([
                    ':carrinhoId' => $idCarrinho, 
                    ':saidaId' => $saidaId
                ]);

                responder(montar_carrinho($pdo, $idCarrinho));
            }

            // PUT -> troca o número de viajantes pelo novo valor
            $dados     = ler_json();
            $viajantes = validar_viajantes($dados);

            $saida = buscar_saida($pdo, $saidaId);
            exigir_saida_disponivel($saida, $viajantes);

            $altera = $pdo->prepare('UPDATE itens_carrinho SET viajantes = :viajantes WHERE carrinho_id = :carrinhoId AND saida_id = :saidaId');
            $altera->execute([
                ':viajantes' => $viajantes,
                ':carrinhoId' => $idCarrinho,
                ':saidaId' => $saidaId
            ]);

            responder(montar_carrinho($pdo, $idCarrinho));
        }

        erro('Método não permitido.', 405);
    }
?>