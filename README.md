# rumo. — Loja de Pacotes de Viagem (Back-end / API)

> **Projeto Acadêmico** desenvolvido no curso de **Análise e Desenvolvimento de Sistemas (ADS)** do **IFSP**.

* **API online (status):** [https://projeto-api-0n85.onrender.com](https://projeto-api-0n85.onrender.com)
* **Exemplo de endpoint (catálogo):** [https://projeto-api-0n85.onrender.com/pacotes](https://projeto-api-0n85.onrender.com/pacotes)
* **Aplicação Web (Front-end):** [https://projeto-web-woad.vercel.app](https://projeto-web-woad.vercel.app)
* **Repositório do Front-end:** [Projeto-Final-TPR1/projeto-web](https://github.com/Projeto-Final-TPR1/projeto-web)

API REST em **PHP 8.2 + MySQL** responsável pelo catálogo de pacotes de viagem, validação de disponibilidade por data de saída, carrinho de compras, fechamento de pedidos com controle transacional de vagas e cadastro de usuários da loja **rumo.**.

---

## Endpoints

| Recurso | Método e Rota | Descrição |
| :--- | :--- | :--- |
| **Status** | `GET /` | Verifica se a API está ativa (`{"mensagem": "API da loja funcionando!"}`). |
| **Pacotes** | `GET /pacotes` | Lista pacotes ativos com saídas futuras disponíveis. Aceita os filtros `categoria`, `destino`, `cidade_saida`, `duracao`, `inclui`, `viajantes`, `mes`, `preco_max` e `ordem` (`menor_preco` ou `maior_preco`). |
| **Pacotes** | `GET /pacotes/{id}` | Retorna os detalhes completos de um pacote (fotos, roteiro dia a dia, itens inclusos/não inclusos e saídas futuras). |
| **Pacotes** | `POST /pacotes` | Cadastra um novo pacote com suas saídas, roteiro e fotos em uma única transação. |
| **Carrinhos** | `POST /carrinhos` | Cria um carrinho com status `aberto` para um `usuario_id`. |
| **Carrinhos** | `GET /carrinhos/{id}` | Consulta os itens e totais de um carrinho. |
| **Carrinhos** | `POST /carrinhos/{id}/itens` | Adiciona uma saída (`saida_id` + `viajantes`) ao carrinho ou soma viajantes caso ela já esteja presente, validando disponibilidade. |
| **Carrinhos** | `PUT /carrinhos/{id}/itens/{saidaId}` | Atualiza a quantidade de viajantes de uma saída no carrinho. |
| **Carrinhos** | `DELETE /carrinhos/{id}/itens/{saidaId}` | Remove uma saída do carrinho. |
| **Pedidos** | `GET /pedidos/previa/{carrinho_id}` | Gera uma prévia da compra com cálculo de subtotais e verificação de disponibilidade antes da finalização. |
| **Pedidos** | `POST /pedidos` | Finaliza a compra de um `carrinho_id` em transação com bloqueio de linhas (`FOR UPDATE`), registra os itens comprados, dá baixa nas vagas, confirma o pedido e fecha o carrinho. |
| **Pedidos** | `GET /pedidos/{id}` | Consulta os detalhes de um pedido específico. |
| **Usuários** | `GET /usuarios` | Lista todos os usuários cadastrados. |
| **Usuários** | `POST /usuarios` | Cadastra um novo usuário com validação de e-mail e CPF únicos, senha criptografada (`password_hash`) e endereço completo. |
| **Usuários** | `GET /usuarios/{id}` | Consulta os dados de um usuário (sem expor a senha). |
| **Usuários** | `GET /usuarios/{id}/pedidos` | Retorna o histórico de pedidos de um usuário em ordem decrescente. |

---

## Tecnologias e Infraestrutura

| Camada | Tecnologias | Hospedagem |
| :--- | :--- | :--- |
| **API** | PHP 8.2, PDO (`pdo_mysql`), Docker | **Render** |
| **Banco de Dados** | MySQL (conexão segura TLS) | **TiDB Cloud** |

### Estrutura do Banco (`banco.sql`)
* **Tabelas:** `usuarios`, `pacotes`, `saidas`, `pacote_fotos`, `roteiro_dias`, `carrinhos`, `itens_carrinho`, `pedidos` e `itens_pedido`.
* **Dados de exemplo:** 3 usuários fictícios (senha padrão `senha1234`), 8 pacotes (7 ativos e 1 inativo para testes) e 11 saídas com cenários de teste (data passada, esgotada e poucas vagas).

### Variáveis de Ambiente (Produção)
A conexão em `config.php` lê automaticamente as variáveis de ambiente (com fallback para `config.local.php` em ambiente local):
* `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` e `DB_SSL=1`.

---

## Observações

* **Hibernação no Render:** no plano gratuito, o servidor hiberna após 15 minutos de inatividade e pode levar de 30 a 50 segundos para responder na primeira requisição.
* **Região, fuso horário e CORS:** a API roda no Render (região Oregon, EUA), utiliza o fuso horário `America/Sao_Paulo` no PHP para registro de datas e libera requisições cross-origin (`Access-Control-Allow-Origin: *`).
* **Escopo acadêmico:** não há autenticação/sessão nem integração com gateway de pagamento real; ao finalizar um carrinho em `POST /pedidos`, o pedido passa automaticamente de `pendente` para `confirmado`.

---

## Equipe

* [@beatrizcampos25](https://github.com/beatrizcampos25)
* [@BidiBit](https://github.com/BidiBit)
* [@eduardasslemos](https://github.com/eduardasslemos)
* [@JenniferMorenoNunes](https://github.com/JenniferMorenoNunes)
* [@Rafael-lll](https://github.com/Rafael-lll)
