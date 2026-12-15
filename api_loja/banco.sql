-- =====================================================
-- Banco da API de pacotes de viagem
-- (As 2 primeiras linhas só são usadas no computador local.
--  Na hospedagem, o banco já virá criado.)
-- =====================================================
CREATE DATABASE IF NOT EXISTS loja_api CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE loja_api;

-- Apaga as tabelas (ordem inversa das dependências), inclusive a antiga "produtos".
DROP TABLE IF EXISTS itens_pedido;
DROP TABLE IF EXISTS pedidos;
DROP TABLE IF EXISTS itens_carrinho;
DROP TABLE IF EXISTS carrinhos;
DROP TABLE IF EXISTS roteiro_dias;
DROP TABLE IF EXISTS pacote_fotos;
DROP TABLE IF EXISTS saidas;
DROP TABLE IF EXISTS pacotes;
DROP TABLE IF EXISTS produtos;
DROP TABLE IF EXISTS usuarios;

-- -----------------------------------------------------
-- Usuários
-- -----------------------------------------------------
CREATE TABLE usuarios (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    nome            VARCHAR(100) NOT NULL,
    email           VARCHAR(150) NOT NULL UNIQUE,
    senha_hash      VARCHAR(255) NOT NULL,         -- senha embaralhada (nunca a senha real)
    cpf             CHAR(11) NOT NULL UNIQUE,      -- só os 11 dígitos
    data_nascimento DATE NOT NULL,
    telefone        VARCHAR(20) NOT NULL,
    cep             CHAR(8) NOT NULL,              -- só os 8 dígitos
    estado          CHAR(2) NOT NULL,
    cidade          VARCHAR(100) NOT NULL,
    bairro          VARCHAR(100) NOT NULL,
    rua             VARCHAR(150) NOT NULL,
    numero          VARCHAR(10) NOT NULL,
    complemento     VARCHAR(100) NULL,
    criado_em       TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- Pacotes (a viagem em si)
-- Os campos inclui_*: 1 = está incluso, 0 = não está incluso
-- -----------------------------------------------------
CREATE TABLE pacotes (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    destino           VARCHAR(100) NOT NULL,
    estado_pais       VARCHAR(100) NOT NULL,
    categoria         VARCHAR(20) NOT NULL,        -- praia, serra, internacional, cruzeiro, fim_de_semana
    dias              INT NOT NULL,
    noites            INT NOT NULL,
    cidade_saida      VARCHAR(100) NOT NULL,
    hospedagem        VARCHAR(150) NOT NULL,
    descricao         VARCHAR(1000) NULL,
    preco_pessoa      DECIMAL(10,2) NOT NULL,
    inclui_aereo      TINYINT(1) NOT NULL DEFAULT 0,
    inclui_hospedagem TINYINT(1) NOT NULL DEFAULT 0,
    inclui_cafe       TINYINT(1) NOT NULL DEFAULT 0,
    inclui_traslado   TINYINT(1) NOT NULL DEFAULT 0,
    inclui_passeios   TINYINT(1) NOT NULL DEFAULT 0,
    inclui_seguro     TINYINT(1) NOT NULL DEFAULT 0,
    ativo             TINYINT(1) NOT NULL DEFAULT 1,  -- 0 = não aparece no catálogo
    criado_em         TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- Saídas: cada data de um pacote, com suas vagas
-- -----------------------------------------------------
CREATE TABLE saidas (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    pacote_id  INT NOT NULL,
    data_saida DATE NOT NULL,
    vagas      INT NOT NULL,                        -- vagas disponíveis nesta data
    UNIQUE (pacote_id, data_saida),                 -- não repete a mesma data no mesmo pacote
    FOREIGN KEY (pacote_id) REFERENCES pacotes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- Fotos (guardamos só o link da imagem)
-- -----------------------------------------------------
CREATE TABLE pacote_fotos (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    pacote_id INT NOT NULL,
    url       VARCHAR(500) NOT NULL,
    ordem     INT NOT NULL DEFAULT 1,               -- a primeira é a capa
    FOREIGN KEY (pacote_id) REFERENCES pacotes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- Roteiro dia a dia
-- -----------------------------------------------------
CREATE TABLE roteiro_dias (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    pacote_id INT NOT NULL,
    dia       INT NOT NULL,
    titulo    VARCHAR(150) NOT NULL,
    descricao VARCHAR(500) NULL,
    FOREIGN KEY (pacote_id) REFERENCES pacotes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- Carrinhos
-- -----------------------------------------------------
CREATE TABLE carrinhos (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    status     VARCHAR(20) NOT NULL DEFAULT 'aberto',   -- 'aberto' ou 'finalizado'
    criado_em  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- Itens do carrinho (uma saída aparece só uma vez por carrinho)
-- -----------------------------------------------------
CREATE TABLE itens_carrinho (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    carrinho_id INT NOT NULL,
    saida_id    INT NOT NULL,
    viajantes   INT NOT NULL,
    UNIQUE (carrinho_id, saida_id),
    FOREIGN KEY (carrinho_id) REFERENCES carrinhos(id) ON DELETE CASCADE,
    FOREIGN KEY (saida_id)    REFERENCES saidas(id)
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- Pedidos (já nascem 'pendente'; podem virar 'cancelado')
-- -----------------------------------------------------
CREATE TABLE pedidos (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id   INT NOT NULL,
    carrinho_id  INT NOT NULL UNIQUE,               -- um carrinho só gera um pedido
    status       VARCHAR(20) NOT NULL DEFAULT 'pendente',
    total        DECIMAL(10,2) NOT NULL,
    criado_em    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    cancelado_em DATETIME NULL,
    FOREIGN KEY (usuario_id)  REFERENCES usuarios(id),
    FOREIGN KEY (carrinho_id) REFERENCES carrinhos(id)
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- Itens do pedido (cópia do que foi comprado: o histórico não muda se o pacote mudar)
-- -----------------------------------------------------
CREATE TABLE itens_pedido (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    pedido_id    INT NOT NULL,
    saida_id     INT NOT NULL,
    nome_pacote  VARCHAR(100) NOT NULL,
    data_saida   DATE NOT NULL,
    data_retorno DATE NOT NULL,
    viajantes    INT NOT NULL,
    preco_pessoa DECIMAL(10,2) NOT NULL,
    subtotal     DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (pedido_id) REFERENCES pedidos(id),
    FOREIGN KEY (saida_id)  REFERENCES saidas(id)
) ENGINE=InnoDB;

-- =====================================================
-- Dados de exemplo (todos fictícios)
-- A senha dos 3 usuários de exemplo é: senha1234
-- =====================================================
INSERT INTO usuarios (nome, email, senha_hash, cpf, data_nascimento, telefone, cep, estado, cidade, bairro, rua, numero, complemento) VALUES
    ('Mariana Alves',  'mariana.alves@email.com',  '$2y$10$er2ME1.lLxl34vMzKLb2FOCGMfmI1IpsorrRgojMcWQGw9Mdu1Yru', '12345678909', '2001-03-14', '(15) 99812-3456', '18010000', 'SP', 'Sorocaba',       'Centro',     'Rua das Flores',    '120',  'Apto 32'),
    ('Bruna Nogueira', 'bruna.nogueira@email.com', '$2y$10$er2ME1.lLxl34vMzKLb2FOCGMfmI1IpsorrRgojMcWQGw9Mdu1Yru', '98765432100', '1995-07-22', '(11) 98877-6655', '01310100', 'SP', 'São Paulo',      'Bela Vista', 'Avenida Paulista',  '1000', NULL),
    ('Rafael Souza',   'rafael.souza@email.com',   '$2y$10$er2ME1.lLxl34vMzKLb2FOCGMfmI1IpsorrRgojMcWQGw9Mdu1Yru', '11122233344', '1988-11-05', '(21) 97766-5544', '20040020', 'RJ', 'Rio de Janeiro', 'Centro',     'Rua da Assembleia', '50',   'Sala 2');

INSERT INTO pacotes (destino, estado_pais, categoria, dias, noites, cidade_saida, hospedagem, descricao, preco_pessoa, inclui_aereo, inclui_hospedagem, inclui_cafe, inclui_traslado, inclui_passeios, inclui_seguro, ativo) VALUES
    ('Jericoacoara',        'Ceará, Brasil',             'praia',         6,  5, 'São Paulo (GRU)', 'Pousada pé na areia',        'Cinco noites na vila mais charmosa do litoral cearense, com passeio de buggy pelas lagoas, tempo livre para o kitesurf e o pôr do sol na duna. Pacote de demonstração com dados fictícios para o projeto acadêmico.', 3290.00,  1,1,1,1,1,0, 1),
    ('Florianópolis',       'Santa Catarina, Brasil',    'fim_de_semana', 2,  1, 'São Paulo (GRU)', 'Hotel',                      'Fim de semana nas praias da Ilha da Magia, com café da manhã incluso.',                                                                                                                                          4160.00,  1,1,1,0,0,0, 1),
    ('Fernando de Noronha', 'Pernambuco, Brasil',        'praia',         5,  4, 'São Paulo (GRU)', 'Pousada',                    'Cinco dias no arquipélago, com traslados e tempo livre para mergulho e trilhas.',                                                                                                                              6950.00,  1,1,0,1,0,0, 1),
    ('Buenos Aires',        'Argentina',                 'internacional', 5,  4, 'São Paulo (GRU)', 'Hotel',                      'Cinco dias na capital argentina, com city tour e boa gastronomia.',                                                                                                                                              3890.00,  1,1,0,0,1,0, 1),
    ('Lisboa e Porto',      'Portugal',                  'internacional', 10, 9, 'São Paulo (GRU)', 'Hotéis em Lisboa e Porto',   'Dez dias entre Lisboa e Porto, com trajeto de trem entre as duas cidades.',                                                                                                                                     12400.00, 1,1,0,0,0,0, 1),
    ('Bariloche',           'Argentina',                 'internacional', 7,  6, 'São Paulo (GRU)', 'Hotel',                      'Sete dias na Patagônia argentina, com neve, chocolate e traslados.',                                                                                                                                             5760.00,  1,1,0,1,0,0, 1),
    ('Gramado',            'Rio Grande do Sul, Brasil', 'serra',         5,  4, 'São Paulo (GRU)', 'Hotel',                      'Cinco dias na serra gaúcha, com café da manhã e muito chocolate.',                                                                                                                                              2480.00,  1,1,1,0,0,0, 1),
    ('Salar de Uyuni',      'Bolívia',                   'internacional', 7,  6, 'São Paulo (GRU)', 'Hotel 4 estrelas no centro', 'Roteiro completo pelo Salar de Uyuni, com hotel e traslados garantidos. Pacote INATIVO, usado para testar o catálogo.',                                                                                           4890.00,  1,1,1,1,0,0, 0);

-- Saídas (ids de 1 a 11). Algumas servem para testar erros:
--   saída 1  = data que já passou
--   saída 6  = esgotada (0 vagas)
--   saída 8  = poucas vagas (3)
--   saída 11 = de um pacote inativo
INSERT INTO saidas (pacote_id, data_saida, vagas) VALUES
    (1, DATE_SUB(CURDATE(), INTERVAL 15 DAY), 20),
    (1, DATE_ADD(CURDATE(), INTERVAL 15 DAY), 20),
    (1, DATE_ADD(CURDATE(), INTERVAL 29 DAY), 20),
    (2, DATE_ADD(CURDATE(), INTERVAL 17 DAY), 10),
    (3, DATE_ADD(CURDATE(), INTERVAL 10 DAY), 12),
    (4, DATE_ADD(CURDATE(), INTERVAL 20 DAY), 0),
    (4, DATE_ADD(CURDATE(), INTERVAL 45 DAY), 15),
    (5, DATE_ADD(CURDATE(), INTERVAL 50 DAY), 3),
    (6, DATE_ADD(CURDATE(), INTERVAL 25 DAY), 8),
    (7, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 10),
    (8, DATE_ADD(CURDATE(), INTERVAL 20 DAY), 20);

-- Fotos (links de exemplo; você pode trocar por links reais depois)
INSERT INTO pacote_fotos (pacote_id, url, ordem) VALUES
    (1, 'https://picsum.photos/seed/jericoacoara-1/800/600', 1),
    (1, 'https://picsum.photos/seed/jericoacoara-2/800/600', 2),
    (2, 'https://picsum.photos/seed/florianopolis-1/800/600', 1),
    (3, 'https://picsum.photos/seed/noronha-1/800/600', 1),
    (4, 'https://picsum.photos/seed/buenosaires-1/800/600', 1),
    (5, 'https://picsum.photos/seed/lisboa-1/800/600', 1),
    (6, 'https://picsum.photos/seed/bariloche-1/800/600', 1),
    (7, 'https://picsum.photos/seed/gramado-1/800/600', 1),
    (8, 'https://picsum.photos/seed/uyuni-1/800/600', 1);

-- Roteiro (só o de Jericoacoara, os demais pacotes ficam sem roteiro)
INSERT INTO roteiro_dias (pacote_id, dia, titulo, descricao) VALUES
    (1, 1, 'Chegada em Jericoacoara',     'Voo até Fortaleza, traslado 4x4 até a vila e check-in na pousada.'),
    (1, 2, 'Lagoas do Paraíso e Azul',    'Passeio de buggy com redes dentro da água e almoço livre.'),
    (1, 3, 'Pedra Furada e dia livre',    'Caminhada pela praia na maré baixa; tarde livre para kitesurf.'),
    (1, 4, 'Tatajuba e mangue seco',      'Travessia de balsa, duna de Tatajuba e passeio pelo mangue.'),
    (1, 5, 'Pôr do sol na duna',          'Manhã livre e fim de tarde na Duna do Pôr do Sol.'),
    (1, 6, 'Retorno',                     'Café da manhã, traslado até Fortaleza e voo de volta.');