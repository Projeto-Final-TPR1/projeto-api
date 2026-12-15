<?php
    // Categorias aceitas
    const CATEGORIAS = ['praia', 'serra', 'internacional', 'cruzeiro', 'fim_de_semana'];

    // Itens que um pacote pode incluir
    const ITENS_PACOTE = [
        'aereo'      => 'Passagem aérea',
        'hospedagem' => 'Hospedagem',
        'cafe'       => 'Café da manhã',
        'traslado'   => 'Traslados',
        'passeios'   => 'Passeios guiados',
        'seguro'     => 'Seguro viagem',
    ];

    // Separa os itens em duas listas: o que está incluso (campo = 1) e o que não está (campo = 0).
    function separar_itens($p) {
        $incluso    = [];
        $naoIncluso = [];

        foreach (ITENS_PACOTE as $chave => $texto) {
            if ((int)$p['inclui_' . $chave] === 1) {
                $incluso[] = $texto;
            } else {
                $naoIncluso[] = $texto;
            }
        }

        return [$incluso, $naoIncluso];
    }

    // Monta a condição das saídas (data futura, vagas e, se informado, mês) e os parâmetros dela.
    function condicao_saida($sufixo, $viajantes, $mes) {
        $cond   = "s.pacote_id = p.id AND s.data_saida > :dataSaida$sufixo AND s.vagas >= :vagas$sufixo";
        $params = [":dataSaida$sufixo" => hoje(), ":vagas$sufixo" => $viajantes];

        if ($mes !== null) {
            $cond .= " AND MONTH(s.data_saida) = :mes$sufixo";
            $params[":mes$sufixo"] = $mes;
        }

        return [$cond, $params];
    }

    // Monta o pacote completo (fotos, roteiro e saídas futuras). Devolve null se não existir
    function montar_pacote($pdo, $id, $incluirInativo = false) {
        $busca = $pdo->prepare('SELECT * FROM pacotes WHERE id = ?');
        $busca->execute([$id]);
        $p = $busca->fetch();

        if (!$p || ((int)$p['ativo'] !== 1 && !$incluirInativo)) {
            return null;
        }

        [$incluso, $naoIncluso] = separar_itens($p);

        $busca = $pdo->prepare('SELECT url FROM pacote_fotos WHERE pacote_id = ? ORDER BY ordem, id');
        $busca->execute([$id]);
        $fotos = $busca->fetchAll(PDO::FETCH_COLUMN);

        $busca = $pdo->prepare('SELECT dia, titulo, descricao FROM roteiro_dias WHERE pacote_id = ? ORDER BY dia');
        $busca->execute([$id]);
        $roteiro = [];

        foreach ($busca->fetchAll() as $r) {
            $roteiro[] = ['dia' => (int)$r['dia'], 'titulo' => $r['titulo'], 'descricao' => $r['descricao']];
        }

        // Só as saídas futuras (a data precisa ser depois de hoje)
        $busca = $pdo->prepare('SELECT id, data_saida, vagas FROM saidas WHERE pacote_id = ? AND data_saida > ? ORDER BY data_saida');
        $busca->execute([$id, hoje()]);

        $saidas = [];
        
        foreach ($busca->fetchAll() as $s) {
            $saidas[] = [
                'id'           => (int)$s['id'],
                'data_saida'   => $s['data_saida'],
                'data_retorno' => data_retorno($s['data_saida'], (int)$p['dias']),
                'vagas'        => (int)$s['vagas'],
            ];
        }

        return [
            'id'           => (int)$p['id'],
            'destino'      => $p['destino'],
            'estado_pais'  => $p['estado_pais'],
            'categoria'    => $p['categoria'],
            'dias'         => (int)$p['dias'],
            'noites'       => (int)$p['noites'],
            'cidade_saida' => $p['cidade_saida'],
            'hospedagem'   => $p['hospedagem'],
            'descricao'    => $p['descricao'],
            'preco_pessoa' => (float)$p['preco_pessoa'],
            'ativo'        => (int)$p['ativo'] === 1,
            'incluso'      => $incluso,
            'nao_incluso'  => $naoIncluso,
            'fotos'        => $fotos,
            'roteiro'      => $roteiro,
            'saidas'       => $saidas,
        ];
    }

    $pdo = conectar();
    $id  = $partes[1] ?? null;
    $sub = $partes[2] ?? null;

    if ($id === null) {
        // GET /pacotes -> lista os pacotes do catálogo (com filtros opcionais na URL)
        if ($metodo === 'GET') {
            // Todos os filtros de texto precisam ser texto simples
            foreach (['categoria', 'destino', 'cidade_saida', 'duracao', 'inclui', 'ordem'] as $chave) {
                if (isset($_GET[$chave]) && !is_string($_GET[$chave])) {
                    erro('O filtro "' . $chave . '" deve ser um texto.', 400);
                }
            }

            // Filtros que dependem das SAÍDAS: o pacote só aparece se tiver pelo menos uma saída
            // futura com vagas para o número de viajantes (e, se pedido, no mês escolhido).
            $viajantes = 1;
            if (isset($_GET['viajantes'])) {
                if (!eh_inteiro($_GET['viajantes']) || (int)$_GET['viajantes'] < 1) {
                    erro('O filtro "viajantes" deve ser um número inteiro maior que zero.', 400);
                }

                $viajantes = (int)$_GET['viajantes'];
            }

            $mes = null;

            if (isset($_GET['mes'])) {
                if (!eh_inteiro($_GET['mes']) || (int)$_GET['mes'] < 1 || (int)$_GET['mes'] > 12) {
                    erro('O filtro "mes" deve ser um número de 1 a 12.', 400);
                }

                 $mes = (int)$_GET['mes'];
            }

            [$condProxima, $paramsProxima] = condicao_saida('Proxima', $viajantes, $mes);
            [$condExiste,  $paramsExiste]  = condicao_saida('Existe',  $viajantes, $mes);

            $where  = ['p.ativo = 1', "EXISTS (SELECT 1 FROM saidas s WHERE $condExiste)"];
            $params = array_merge($paramsProxima, $paramsExiste);

            // Categoria
            if (isset($_GET['categoria'])) {
                if (!in_array($_GET['categoria'], CATEGORIAS, true)) {
                    erro('Categoria inválida. Use: ' . implode(', ', CATEGORIAS) . '.', 400);
                }

                $where[]  = 'p.categoria = :categoria';
                $params[':categoria'] = $_GET['categoria'];
            }

            // Destino (procura no nome do destino e no estado/país)
            if (isset($_GET['destino']) && trim($_GET['destino']) !== '') {
                $termo    = '%' . trim($_GET['destino']) . '%';
                $where[]  = '(p.destino LIKE :destino OR p.estado_pais LIKE :estadoPais)';

                $params[':destino'] = $termo;
                $params[':estadoPais'] = $termo;
            }

            // Preço máximo por pessoa
            if (isset($_GET['preco_max'])) {
                if (!eh_numero($_GET['preco_max']) || (float)$_GET['preco_max'] <= 0) {
                    erro('O filtro "preco_max" deve ser um número maior que zero.', 400);
                }

                $where[]  = 'p.preco_pessoa <= :precoMax';
                $params[':precoMax'] = (float)$_GET['preco_max'];
            }

            // Duração
            if (isset($_GET['duracao'])) {
                $faixas = [
                    'ate-4'   => 'p.dias <= 4',
                    '5-7'     => 'p.dias BETWEEN 5 AND 7',
                    '8-12'    => 'p.dias BETWEEN 8 AND 12',
                    '13-mais' => 'p.dias >= 13',
                ];

                if (!isset($faixas[$_GET['duracao']])) {
                    erro('Duração inválida. Use: ' . implode(', ', array_keys($faixas)) . '.', 400);
                }

                $where[] = $faixas[$_GET['duracao']];
            }

            // Cidade de saída
            if (isset($_GET['cidade_saida']) && trim($_GET['cidade_saida']) !== '') {
                $where[]  = 'p.cidade_saida = :cidadeSaida';
                $params[':cidadeSaida'] = trim($_GET['cidade_saida']);
            }

            if (isset($_GET['inclui']) && $_GET['inclui'] !== '') {
                foreach (explode(',', $_GET['inclui']) as $item) {
                    $item = trim($item);

                    if (!isset(ITENS_PACOTE[$item])) {
                        erro('Item inválido em "inclui". Use: ' . implode(', ', array_keys(ITENS_PACOTE)) . '.', 400);
                    }
                    
                    $where[] = 'p.inclui_' . $item . ' = 1';
                }
            }

            // Ordenação
            $ordem = $_GET['ordem'] ?? 'menor_preco';

            if (!in_array($ordem, ['menor_preco', 'maior_preco'], true)) {
                erro('Ordem inválida. Use: menor_preco ou maior_preco.', 400);
            }

            $direcao = $ordem === 'menor_preco' ? 'ASC' : 'DESC';

            $sql = "SELECT p.id, p.destino, p.estado_pais, p.categoria, p.dias, p.noites, p.cidade_saida, p.preco_pessoa,
                        p.inclui_aereo, p.inclui_hospedagem, p.inclui_cafe, p.inclui_traslado, p.inclui_passeios, p.inclui_seguro,
                        (SELECT f.url FROM pacote_fotos f WHERE f.pacote_id = p.id ORDER BY f.ordem, f.id LIMIT 1) AS foto_capa,
                        (SELECT MIN(s.data_saida) FROM saidas s WHERE $condProxima) AS proxima_saida
                    FROM pacotes p
                    WHERE " . implode(' AND ', $where) . "
                    ORDER BY p.preco_pessoa $direcao, p.id";

            $busca = $pdo->prepare($sql);
            $busca->execute($params);

            $pacotes = [];

            foreach ($busca->fetchAll() as $p) {
                [$incluso] = separar_itens($p);

                $pacotes[] = [
                    'id'            => (int)$p['id'],
                    'destino'       => $p['destino'],
                    'estado_pais'   => $p['estado_pais'],
                    'categoria'     => $p['categoria'],
                    'dias'          => (int)$p['dias'],
                    'noites'        => (int)$p['noites'],
                    'cidade_saida'  => $p['cidade_saida'],
                    'preco_pessoa'  => (float)$p['preco_pessoa'],
                    'incluso'       => $incluso,
                    'proxima_saida' => $p['proxima_saida'],
                    'foto_capa'     => $p['foto_capa'],
                ];
            }

            responder($pacotes);
        }

        // POST /pacotes -> cadastra um pacote (com saídas, roteiro e fotos)
        if ($metodo === 'POST') {
            $dados = ler_json();

            $destino     = texto_obrigatorio($dados, 'destino', 'destino', 100);
            $estadoPais  = texto_obrigatorio($dados, 'estado_pais', 'estado_pais', 100);
            $cidadeSaida = texto_obrigatorio($dados, 'cidade_saida', 'cidade_saida', 100);
            $hospedagem  = texto_obrigatorio($dados, 'hospedagem', 'hospedagem', 150);
            $descricao   = texto_opcional($dados, 'descricao', 'descricao', 1000);

            $categoria = $dados['categoria'] ?? null;

            if (!is_string($categoria) || !in_array($categoria, CATEGORIAS, true)) {
                erro('O campo "categoria" é obrigatório. Use: ' . implode(', ', CATEGORIAS) . '.', 400);
            }

            // Dias e noites
            if (!array_key_exists('dias', $dados) || !eh_inteiro($dados['dias'])) {
                erro('O campo "dias" é obrigatório e deve ser um número inteiro.', 400);
            }

            $dias = (int)$dados['dias'];

            if ($dias < 1 || $dias > 60) {
                erro('O número de dias deve estar entre 1 e 60.', 400);
            }

            if (!array_key_exists('noites', $dados) || !eh_inteiro($dados['noites'])) {
                erro('O campo "noites" é obrigatório e deve ser um número inteiro.', 400);
            }

            $noites = (int)$dados['noites'];
            
            if ($noites < 0 || $noites > $dias) {
                erro('O número de noites deve estar entre 0 e o número de dias.', 400);
            }

            // Preço por pessoa
            $preco = ler_preco($dados, 'preco_pessoa');

            // O que inclui 
            $inclui = [];

            foreach (array_keys(ITENS_PACOTE) as $chave) {
                $inclui[$chave] = ler_booleano($dados, 'inclui_' . $chave, false);
            }

            // Publicado no catálogo?
            $ativo = ler_booleano($dados, 'ativo', true);

            // Saídas: pelo menos uma, com data futura e sem repetir a data
            $saidas = $dados['saidas'] ?? null;

            if (!is_array($saidas) || !array_is_list($saidas) || count($saidas) < 1) {
                erro('Informe ao menos uma saída em "saidas" (lista de objetos com data_saida e vagas).', 400);
            }

            if (count($saidas) > 50) {
                erro('O máximo é 50 saídas por pacote.', 400);
            }

            $saidasValidas = [];
            $datasVistas   = [];

            foreach ($saidas as $i => $s) {
                if (!is_array($s)) {
                    erro('A saída na posição ' . $i . ' é inválida.', 400);
                }

                $data = $s['data_saida'] ?? null;

                if (!data_valida($data)) {
                    erro('Em "saidas[' . $i . ']", "data_saida" deve estar no formato AAAA-MM-DD.', 400);
                }

                if ($data <= hoje()) {
                    erro('Em "saidas[' . $i . ']", a data de saída precisa ser futura.', 400);
                }

                if (in_array($data, $datasVistas, true)) {
                    erro('A data ' . $data . ' está repetida em "saidas".', 400);
                }

                $datasVistas[] = $data;

                if (!array_key_exists('vagas', $s) || !eh_inteiro($s['vagas'])) {
                    erro('Em "saidas[' . $i . ']", "vagas" é obrigatório e deve ser um número inteiro.', 400);
                }

                $vagas = (int)$s['vagas'];

                if ($vagas < 0 || $vagas > 100000) {
                    erro('Em "saidas[' . $i . ']", "vagas" deve estar entre 0 e 100000.', 400);
                }

                $saidasValidas[] = [$data, $vagas];
            }

            // Roteiro
            $roteiro = $dados['roteiro'] ?? [];

            if (!is_array($roteiro) || !array_is_list($roteiro)) {
                erro('O campo "roteiro" deve ser uma lista de objetos com titulo e descricao.', 400);
            }

            if (count($roteiro) > $dias) {
                erro('O roteiro não pode ter mais dias do que a duração do pacote.', 400);
            }

            $roteiroValido = [];

            foreach ($roteiro as $i => $r) {
                if (!is_array($r)) {
                    erro('O item "roteiro[' . $i . ']" é inválido.', 400);
                }

                $titulo = texto_obrigatorio($r, 'titulo', 'roteiro[' . $i . '].titulo', 150);
                $desc   = texto_opcional($r, 'descricao', 'roteiro[' . $i . '].descricao', 500);

                $roteiroValido[] = [$i + 1, $titulo, $desc];
            }

            // Fotos
            $fotos = $dados['fotos'] ?? [];

            if (!is_array($fotos) || !array_is_list($fotos)) {
                erro('O campo "fotos" deve ser uma lista de links.', 400);
            }

            if (count($fotos) > 10) {
                erro('O máximo é 10 fotos por pacote.', 400);
            }

            foreach ($fotos as $i => $url) {
                if (!is_string($url) || mb_strlen($url) > 500 || !preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
                    erro('Em "fotos[' . $i . ']", informe um link http(s) válido de até 500 caracteres.', 400);
                }
            }

            // Grava tudo numa transação: ou entra o pacote completo, ou nada entra.
            $pdo->beginTransaction();

            try {
                $insere = $pdo->prepare(
                    'INSERT INTO pacotes (destino, estado_pais, categoria, dias, noites, cidade_saida, hospedagem, descricao, preco_pessoa,
                                        inclui_aereo, inclui_hospedagem, inclui_cafe, inclui_traslado, inclui_passeios, inclui_seguro, ativo)
                    VALUES (:destino, :estadoPais, :categoria, :dias, :noites, :cidadeSaida, :hospedagem, :descricao, :precoPessoa, 
                    :incluiAereo, :incluiHospedagem, :incluiCafe, :incluiTraslado, :incluiPasseios, :incluiSeguro, :ativo)'
                );

                $insere->execute([
                    ':destino' => $destino,
                    ':estadoPais' => $estadoPais,
                    ':categoria' => $categoria,
                    ':dias' => $dias,
                    ':noites' => $noites,
                    ':cidadeSaida' => $cidadeSaida,
                    ':hospedagem' => $hospedagem,
                    ':descricao' => $descricao,
                    ':precoPessoa' => number_format($preco, 2, '.', ''),
                    ':incluiAereo' => $inclui['aereo'],
                    ':incluiHospedagem' => $inclui['hospedagem'],
                    ':incluiCafe' => $inclui['cafe'],
                    ':incluiTraslado' => $inclui['traslado'],
                    ':incluiPasseios' => $inclui['passeios'],
                    ':incluiSeguro' => $inclui['seguro'],
                    ':ativo' => $ativo
                ]);

                $pacoteId = (int)$pdo->lastInsertId();

                $insereSaida = $pdo->prepare('INSERT INTO saidas (pacote_id, data_saida, vagas) VALUES (:pacoteId, :dataSaida, :vagas)');
                foreach ($saidasValidas as [$data, $vagas]) {
                    $insereSaida->execute([
                        ':pacoteId' => $pacoteId, 
                        ':dataSaida' => $data, 
                        ':vagas' => $vagas
                    ]);
                }

                $insereDia = $pdo->prepare('INSERT INTO roteiro_dias (pacote_id, dia, titulo, descricao) VALUES (:pacoteId, :dia, :titulo, :descricao)');
                foreach ($roteiroValido as [$dia, $titulo, $desc]) {
                    $insereDia->execute([
                        ':pacoteId' => $pacoteId, 
                        ':dia' => $dia, 
                        ':titulo' => $titulo, 
                        ':descricao' => $desc
                    ]);
                }

                $insereFoto = $pdo->prepare('INSERT INTO pacote_fotos (pacote_id, url, ordem) VALUES (:pacoteId, :url, :ordem)');
                foreach ($fotos as $i => $url) {
                    $insereFoto->execute([
                        ':pacoteId' => $pacoteId, 
                        ':url' => $url, 
                        ':ordem' => $i + 1
                    ]);
                }

                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }

            responder(montar_pacote($pdo, $pacoteId, true), 201);
        }

        erro('Método não permitido.', 405);
    }

    // GET /pacotes/{id} -> detalhe de um pacote
    if ($sub === null) {
        if ($metodo === 'GET') {
            $pacote = montar_pacote($pdo, validar_id($id));

            if ($pacote === null) {
                erro('Pacote não encontrado.', 404);
            }

            responder($pacote);
        }

        erro('Método não permitido.', 405);
    }
?>