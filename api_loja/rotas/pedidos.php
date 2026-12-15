<?php
    $pdo = conectar();
    $id  = $partes[1] ?? null;
    $sub = $partes[2] ?? null;

    // POST /pedidos -> finaliza a compra de um carrinho
    if ($id === null) {
        if ($metodo !== 'POST') {
            erro('Método não permitido.', 405);
        }

        $dados = ler_json();

        if (!array_key_exists('carrinho_id', $dados) || !eh_inteiro($dados['carrinho_id']) || (int)$dados['carrinho_id'] < 1) {
            erro('O campo "carrinho_id" é obrigatório e deve ser um número inteiro válido.', 400);
        }

        $carrinhoId = (int)$dados['carrinho_id'];

        $pdo->beginTransaction();

        try {
            // 1) Trava o carrinho e confere se pode ser finalizado
            $busca = $pdo->prepare('SELECT id, usuario_id, status FROM carrinhos WHERE id = :id FOR UPDATE');
            $busca->execute([':id' => $carrinhoId]);
            $carrinho = $busca->fetch();

            if (!$carrinho) {
                $pdo->rollBack();
                erro('Carrinho não encontrado.', 404);
            }

            if ($carrinho['status'] !== 'aberto') {
                $pdo->rollBack();
                erro('Este carrinho já foi finalizado.', 409);
            }

            // 2) Busca as viagens do carrinho com os dados ATUAIS, travando as saídas
            //    (ordenado por id para evitar impasses entre compras simultâneas)
            $busca = $pdo->prepare(
                'SELECT s.id AS saida_id, s.data_saida, s.vagas,
                        p.destino, p.dias, p.preco_pessoa, p.ativo,
                        ic.viajantes
                FROM itens_carrinho ic
                JOIN saidas s  ON s.id = ic.saida_id
                JOIN pacotes p ON p.id = s.pacote_id
                WHERE ic.carrinho_id = :carrinhoId
                ORDER BY s.id
                FOR UPDATE'
            );
            $busca->execute([':carrinhoId' => $carrinhoId]);
            $itens = $busca->fetchAll();

            // 3) Carrinho vazio não pode ser finalizado
            if (count($itens) === 0) {
                $pdo->rollBack();
                erro('Não é possível finalizar um carrinho vazio.', 400);
            }

            // 4) Verifica a disponibilidade de novo (pacote ativo, data futura, vagas) e calcula o total em centavos
            $problemas     = [];
            $totalCentavos = 0;

            foreach ($itens as $item) {
                $viajantes = (int)$item['viajantes'];
                $vagas     = (int)$item['vagas'];
                $rotulo    = '"' . $item['destino'] . '" (' . date('d/m/Y', strtotime($item['data_saida'])) . ')';

                if ((int)$item['ativo'] !== 1) {
                    $problemas[] = $rotulo . ': pacote indisponível';
                } elseif ($item['data_saida'] <= hoje()) {
                    $problemas[] = $rotulo . ': a saída não está mais disponível';
                } elseif ($viajantes > $vagas) {
                    $problemas[] = $rotulo . ': vagas insuficientes (disponíveis: ' . $vagas . ', no carrinho: ' . $viajantes . ')';
                }

                $totalCentavos += (int)round((float)$item['preco_pessoa'] * 100) * $viajantes;
            }

            if (count($problemas) > 0) {
                $pdo->rollBack();
                erro('Não foi possível finalizar a compra. ' . implode('; ', $problemas) . '.', 409);
            }

            // 5) Cria o pedido. Ele nasce "pendente".
            //    (A data é gravada pelo PHP para ficar no horário de Brasília.)
            $insere = $pdo->prepare(
                "INSERT INTO pedidos (usuario_id, carrinho_id, status, total, criado_em) VALUES (:usuarioId, :carrinhoId, 'pendente', :total, :criadoEm)"
            );
            $insere->execute([
                ':usuarioId' => (int)$carrinho['usuario_id'],
                ':carrinhoId' => $carrinhoId,
                ':total' => number_format($totalCentavos / 100, 2, '.', ''),
                ':criadoEm' => date('Y-m-d H:i:s'),
            ]);

            $pedidoId = (int)$pdo->lastInsertId();

            // 6) Copia as viagens (com nome, datas e preço praticados) e baixa as vagas
            $insereItem = $pdo->prepare(
                'INSERT INTO itens_pedido (pedido_id, saida_id, nome_pacote, data_saida, data_retorno, viajantes, preco_pessoa, subtotal)
                VALUES (:pedidoId, :saidaId, :nomePacote, :dataSaida, :dataRetorno, :viajantes, :precoPessoa, :subtotal)'
            );

            $baixaVagas = $pdo->prepare('UPDATE saidas SET vagas = vagas - :viajantes WHERE id = :id AND vagas >= :viajantes2');

            foreach ($itens as $item) {
                $viajantes        = (int)$item['viajantes'];
                $precoCentavos    = (int)round((float)$item['preco_pessoa'] * 100);
                $subtotalCentavos = $precoCentavos * $viajantes;

                $insereItem->execute([
                    ':pedidoId' => $pedidoId,
                    ':saidaId' => (int)$item['saida_id'],
                    ':nomePacote' => $item['destino'],
                    ':dataSaida' => $item['data_saida'],
                    ':dataRetorno' => data_retorno($item['data_saida'], (int)$item['dias']),
                    ':viajantes' => $viajantes,
                    ':precoPessoa' => number_format($precoCentavos / 100, 2, '.', ''),
                    ':subtotal' => number_format($subtotalCentavos / 100, 2, '.', ''),
                ]);

                $baixaVagas->execute([
                    ':viajantes' => $viajantes,
                    ':id' => (int)$item['saida_id'],
                    ':viajantes2' => $viajantes
                ]);

                if ($baixaVagas->rowCount() !== 1) {
                    $pdo->rollBack();
                    erro('Vagas insuficientes para "' . $item['destino'] . '".', 409);
                }
            }

            // 7) Aqui, num sistema real, entraria o pagamento. Como não há pagamento,
            //    consideramos o pedido pago e passamos de "pendente" para "confirmado".
            $confirma = $pdo->prepare("UPDATE pedidos SET status = 'confirmado' WHERE id = :id");
            $confirma->execute([':id' => $pedidoId]);

            // 8) Fecha o carrinho
            $fecha = $pdo->prepare("UPDATE carrinhos SET status = 'finalizado' WHERE id = :id");
            $fecha->execute([':id' => $carrinhoId]);

            // 9) Confirma tudo
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        responder(montar_pedido($pdo, $pedidoId), 201);
    }
    
    // GET /pedidos/previa/{carrinho_id} -> mostra o "pré-pedido" (como ficaria a compra).
    if ($id === 'previa') {
        if ($metodo !== 'GET') {
            erro('Método não permitido.', 405);
        }

        if ($sub === null) {
            erro('Informe o carrinho na URL: /pedidos/previa/{carrinho_id}.', 400);
        }

        if (isset($partes[3])) {
            erro('Rota não encontrada.', 404);
        }

        $carrinhoId = validar_id($sub);

        // O carrinho precisa existir e estar aberto
        $busca = $pdo->prepare('SELECT id, usuario_id, status FROM carrinhos WHERE id = :id');
        $busca->execute([':id' => $carrinhoId]);
        $carrinho = $busca->fetch();

        if (!$carrinho) {
            erro('Carrinho não encontrado.', 404);
        }

        if ($carrinho['status'] !== 'aberto') {
            erro('Este carrinho já foi finalizado.', 409);
        }

        $busca = $pdo->prepare(
            'SELECT s.id AS saida_id, s.data_saida, s.vagas,
                    p.destino, p.dias, p.preco_pessoa, p.ativo,
                    ic.viajantes
            FROM itens_carrinho ic
            JOIN saidas s  ON s.id = ic.saida_id
            JOIN pacotes p ON p.id = s.pacote_id
            WHERE ic.carrinho_id = :carrinhoId
            ORDER BY ic.id'
        );
        $busca->execute([':carrinhoId' => $carrinhoId]);

        $itens          = [];
        $problemas      = [];
        $totalCentavos  = 0;
        $totalViajantes = 0;

        foreach ($busca->fetchAll() as $linha) {
            $viajantes = (int)$linha['viajantes'];
            $vagas     = (int)$linha['vagas'];
            $rotulo    = '"' . $linha['destino'] . '" (' . date('d/m/Y', strtotime($linha['data_saida'])) . ')';

            $problema = null;

            if ((int)$linha['ativo'] !== 1) {
                $problema = 'pacote indisponível';
            } elseif ($linha['data_saida'] <= hoje()) {
                $problema = 'a saída não está mais disponível';
            } elseif ($viajantes > $vagas) {
                $problema = 'vagas insuficientes (disponíveis: ' . $vagas . ', no carrinho: ' . $viajantes . ')';
            }

            if ($problema !== null) {
                $problemas[] = $rotulo . ': ' . $problema;
            }

            $precoCentavos    = (int)round((float)$linha['preco_pessoa'] * 100);
            $subtotalCentavos = $precoCentavos * $viajantes;
            $totalCentavos   += $subtotalCentavos;
            $totalViajantes  += $viajantes;

            $itens[] = [
                'saida_id'     => (int)$linha['saida_id'],
                'destino'      => $linha['destino'],
                'data_saida'   => $linha['data_saida'],
                'data_retorno' => data_retorno($linha['data_saida'], (int)$linha['dias']),
                'viajantes'    => $viajantes,
                'preco_pessoa' => $precoCentavos / 100,
                'subtotal'     => $subtotalCentavos / 100,
                'disponivel'   => $problema === null,
                'problema'     => $problema,
            ];
        }

        if (count($itens) === 0) {
            $problemas[] = 'O carrinho está vazio.';
        }

        responder([
            'carrinho_id'     => $carrinhoId,
            'usuario_id'      => (int)$carrinho['usuario_id'],
            'status'          => 'previa',
            'total_viajantes' => $totalViajantes,
            'total'           => $totalCentavos / 100,
            'itens'           => $itens,
            'pode_finalizar'  => count($problemas) === 0,
            'problemas'       => $problemas,
        ]);
    }

    $idPedido = validar_id($id);

    // GET /pedidos/{id} -> consulta um pedido
    if ($sub === null) {
        if ($metodo === 'GET') {
            $pedido = montar_pedido($pdo, $idPedido);

            if ($pedido === null) {
                erro('Pedido não encontrado.', 404);
            }

            responder($pedido);
        }

        erro('Método não permitido.', 405);
    }
?>