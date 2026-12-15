<?php
    // Envia uma resposta em JSON com o código HTTP informado e encerra o script.
    function responder($dados, $status = 200) {
        http_response_code($status);
        echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Atalho para respostas de erro: {"erro": "mensagem"}
    function erro($mensagem, $status = 400) {
        responder(['erro' => $mensagem], $status);
    }

    // Lê o corpo da requisição (JSON) e devolve como array.
    function ler_json() {
        $texto = file_get_contents('php://input');

        if ($texto === false || trim($texto) === '') {
            return [];
        }

        $dados = json_decode($texto, true);

        if (!is_array($dados)) {
            erro('Corpo da requisição inválido. Envie um JSON válido.', 400);
        }

        return $dados;
    }

    // Valida um ID vindo da URL.
    function validar_id($valor) {
        if (!ctype_digit($valor) || (int)$valor < 1) {
            erro('ID inválido.', 400);
        }
        return (int)$valor;
    }

    // Verdadeiro se o valor é um número inteiro.
    function eh_inteiro($valor) {
        if (is_int($valor)) {
            return true;
        }
        return is_string($valor) && preg_match('/^-?\d+$/', $valor) === 1;
    }

    // Verdadeiro se o valor é um número.
    function eh_numero($valor) {
        if (is_int($valor) || is_float($valor)) {
            return true;
        }

        return is_string($valor) && preg_match('/^-?\d+(\.\d+)?$/', $valor) === 1;
    }

    // Valida o campo "viajantes" do corpo da requisição.
    function validar_viajantes($dados) {
        if (!array_key_exists('viajantes', $dados) || !eh_inteiro($dados['viajantes'])) {
            erro('O campo "viajantes" é obrigatório e deve ser um número inteiro.', 400);
        }

        $viajantes = (int)$dados['viajantes'];

        if ($viajantes <= 0) {
            erro('O número de viajantes deve ser maior que zero.', 400);
        }

        if ($viajantes > 1000) {
            erro('O número de viajantes informado é muito alto.', 400);
        }

        return $viajantes;
    }

    // Busca o carrinho e monta a resposta completa: itens (com dados da viagem), subtotais e total.
    function montar_carrinho($pdo, $id) {
        $busca = $pdo->prepare('SELECT id, usuario_id, status, criado_em FROM carrinhos WHERE id = :id');
        $busca->execute([
            ':id' => $id
        ]);

        $carrinho = $busca->fetch();

        if (!$carrinho) {
            return null;
        }

        $busca = $pdo->prepare(
            'SELECT s.id AS saida_id, s.data_saida,
                    p.id AS pacote_id, p.destino, p.estado_pais, p.dias, p.noites, p.cidade_saida, p.preco_pessoa,
                    ic.viajantes,
                    (SELECT f.url FROM pacote_fotos f WHERE f.pacote_id = p.id ORDER BY f.ordem, f.id LIMIT 1) AS foto_capa
            FROM itens_carrinho ic
            INNER JOIN saidas s  ON s.id = ic.saida_id
            INNER JOIN pacotes p ON p.id = s.pacote_id
            WHERE ic.carrinho_id = :carrinhoId
            ORDER BY ic.id'
        );
        $busca->execute([
            ':carrinhoId' => $id
        ]);

        $itens          = [];
        $totalCentavos  = 0;
        $totalViajantes = 0;

        foreach ($busca->fetchAll() as $linha) {
            $precoCentavos    = (int)round((float)$linha['preco_pessoa'] * 100);
            $viajantes        = (int)$linha['viajantes'];
            $subtotalCentavos = $precoCentavos * $viajantes;

            $totalCentavos  += $subtotalCentavos;
            $totalViajantes += $viajantes;

            $itens[] = [
                'saida_id'     => (int)$linha['saida_id'],
                'pacote_id'    => (int)$linha['pacote_id'],
                'destino'      => $linha['destino'],
                'estado_pais'  => $linha['estado_pais'],
                'dias'         => (int)$linha['dias'],
                'noites'       => (int)$linha['noites'],
                'cidade_saida' => $linha['cidade_saida'],
                'data_saida'   => $linha['data_saida'],
                'data_retorno' => data_retorno($linha['data_saida'], (int)$linha['dias']),
                'foto_capa'    => $linha['foto_capa'],
                'preco_pessoa' => $precoCentavos / 100,
                'viajantes'    => $viajantes,
                'subtotal'     => $subtotalCentavos / 100,
            ];
        }

        return [
            'id'              => (int)$carrinho['id'],
            'usuario_id'      => (int)$carrinho['usuario_id'],
            'status'          => $carrinho['status'],
            'criado_em'       => $carrinho['criado_em'],
            'itens'           => $itens,
            'total_pacotes'   => count($itens),
            'total_viajantes' => $totalViajantes,
            'total'           => $totalCentavos / 100,
        ];
    }

    // Garante que o carrinho existe e está aberto.
    function exigir_carrinho_aberto($pdo, $id) {
        $busca = $pdo->prepare('SELECT status FROM carrinhos WHERE id = :id');
        $busca->execute([
            ':id' => $id
        ]);
        $carrinho = $busca->fetch();

        if (!$carrinho) {
            erro('Carrinho não encontrado.', 404);
        }

        if ($carrinho['status'] !== 'aberto') {
            erro('Este carrinho já foi finalizado e não pode ser alterado.', 409);
        }
    }

    // Código do pedido: RUM-2026-0142 (ano + número do pedido com 4 dígitos).
    function codigo_pedido($id, $criadoEm) {
        return sprintf('RUM-%s-%04d', substr($criadoEm, 0, 4), $id);
    }

    // Busca o pedido e monta a resposta completa, com as viagens compradas.
    function montar_pedido($pdo, $id) {
        $busca = $pdo->prepare(
            'SELECT id, usuario_id, carrinho_id, status, total, criado_em, cancelado_em FROM pedidos WHERE id = :id'
        );
        $busca->execute([':id' => $id]);

        $pedido = $busca->fetch();

        if (!$pedido) {
            return null;
        }

        $busca = $pdo->prepare(
            'SELECT saida_id, nome_pacote, data_saida, data_retorno, viajantes, preco_pessoa, subtotal
            FROM itens_pedido
            WHERE pedido_id = :pedidoId
            ORDER BY id'
        );
        $busca->execute([':pedidoId' => $id]);

        $itens          = [];
        $totalViajantes = 0;

        foreach ($busca->fetchAll() as $linha) {
            $totalViajantes += (int)$linha['viajantes'];

            $itens[] = [
                'saida_id'     => (int)$linha['saida_id'],
                'destino'      => $linha['nome_pacote'],
                'data_saida'   => $linha['data_saida'],
                'data_retorno' => $linha['data_retorno'],
                'viajantes'    => (int)$linha['viajantes'],
                'preco_pessoa' => (float)$linha['preco_pessoa'],
                'subtotal'     => (float)$linha['subtotal'],
            ];
        }

        return [
            'id'              => (int)$pedido['id'],
            'codigo'          => codigo_pedido((int)$pedido['id'], $pedido['criado_em']),
            'status'          => $pedido['status'],
            'usuario_id'      => (int)$pedido['usuario_id'],
            'carrinho_id'     => (int)$pedido['carrinho_id'],
            'criado_em'       => $pedido['criado_em'],
            'cancelado_em'    => $pedido['cancelado_em'],
            'total_viajantes' => $totalViajantes,
            'total'           => (float)$pedido['total'],
            'itens'           => $itens,
        ];
    }

    // Data de hoje (AAAA-MM-DD), no fuso de Brasília.
    function hoje() {
        return date('Y-m-d');
    }

    // Mantém só os números de um texto.
    function apenas_digitos($valor) {
        return is_string($valor) ? preg_replace('/\D/', '', $valor) : '';
    }

    // Verdadeiro se for uma data real no formato AAAA-MM-DD.
    function data_valida($valor) {
        if (!is_string($valor)) {
            return false;
        }

        $d = DateTime::createFromFormat('Y-m-d', $valor);
        
        return $d !== false && $d->format('Y-m-d') === $valor;
    }

    // Data de retorno da viagem: saída + (dias - 1).
    function data_retorno($dataSaida, $dias) {
        $d = new DateTime($dataSaida);
        $d->modify('+' . ($dias - 1) . ' days');
        return $d->format('Y-m-d');
    }

    // Siglas dos estados brasileiros.
    function ufs() {
        return ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];
    }

    // Lê um texto obrigatório de $dados[$campo]: não pode faltar, estar vazio ou passar do tamanho máximo.
    function texto_obrigatorio($dados, $campo, $rotulo, $max) {
        $valor = $dados[$campo] ?? null;

        if ($valor === null || (is_string($valor) && trim($valor) === '')) {
            erro('O campo "' . $rotulo . '" é obrigatório.', 400);
        }

        if (!is_string($valor)) {
            erro('O campo "' . $rotulo . '" deve ser um texto.', 400);
        }

        $valor = trim($valor);

        if (mb_strlen($valor) > $max) {
            erro('O campo "' . $rotulo . '" deve ter no máximo ' . $max . ' caracteres.', 400);
        }

        return $valor;
    }

    // Igual ao anterior, mas o campo é opcional.
    function texto_opcional($dados, $campo, $rotulo, $max) {
        $valor = $dados[$campo] ?? null;

        if ($valor === null) {
            return null;
        }
        if (!is_string($valor)) {
            erro('O campo "' . $rotulo . '" deve ser um texto.', 400);
        }

        $valor = trim($valor);
        if (mb_strlen($valor) > $max) {
            erro('O campo "' . $rotulo . '" deve ter no máximo ' . $max . ' caracteres.', 400);
        }

        return $valor === '' ? null : $valor;
    }

    // Lê um campo verdadeiro/falso (true, false, 1 ou 0) e devolve 1 ou 0 para gravar no banco.
    function ler_booleano($dados, $campo, $padrao) {
        if (!array_key_exists($campo, $dados)) {
            return $padrao ? 1 : 0;
        }

        $v = $dados[$campo];

        if ($v === true || $v === 1 || $v === '1') {
            return 1;
        }

        if ($v === false || $v === 0 || $v === '0') {
            return 0;
        }

        erro('O campo "' . $campo . '" deve ser true ou false.', 400);
    }

    // Lê e valida um preço: número, maior que zero e com no máximo 2 casas decimais.
    function ler_preco($dados, $campo) {
        if (!array_key_exists($campo, $dados) || !eh_numero($dados[$campo])) {
            erro('O campo "' . $campo . '" é obrigatório e deve ser um número (ex.: 19.90).', 400);
        }

        $preco = (float)$dados[$campo];

        if ($preco <= 0) {
            erro('O preço deve ser maior que zero.', 400);
        }

        if (abs(round($preco, 2) - $preco) > 0.000001) {
            erro('O preço deve ter no máximo 2 casas decimais.', 400);
        }
        
        if ($preco > 99999999.99) {
            erro('O preço informado é muito alto.', 400);
        }

        return round($preco, 2);
    }

    // Colunas de usuário que podem ser mostradas (de propósito, NÃO inclui senha_hash).
    function colunas_usuario() {
        return 'id, nome, email, cpf, data_nascimento, telefone, cep, estado, cidade, bairro, rua, numero, complemento, criado_em';
    }

    // Monta o usuário no formato da resposta, com o endereço agrupado.
    function usuario_para_json($u) {
        return [
            'id'              => (int)$u['id'],
            'nome'            => $u['nome'],
            'email'           => $u['email'],
            'cpf'             => $u['cpf'],
            'data_nascimento' => $u['data_nascimento'],
            'telefone'        => $u['telefone'],
            'endereco'        => [
                'cep'         => $u['cep'],
                'estado'      => $u['estado'],
                'cidade'      => $u['cidade'],
                'bairro'      => $u['bairro'],
                'rua'         => $u['rua'],
                'numero'      => $u['numero'],
                'complemento' => $u['complemento'],
            ],
            'criado_em'       => $u['criado_em'],
        ];
    }
?>