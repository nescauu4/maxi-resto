PRAGMA foreign_keys = ON;

CREATE TABLE categorias (
    id INTEGER PRIMARY KEY,
    nome TEXT NOT NULL UNIQUE
);

CREATE TABLE pratos (
    id INTEGER PRIMARY KEY,
    categoria_id INTEGER NOT NULL REFERENCES categorias(id),
    nome TEXT NOT NULL UNIQUE,
    descricao TEXT NOT NULL DEFAULT '',
    preco_centavos INTEGER NOT NULL CHECK (preco_centavos >= 0),
    disponivel INTEGER NOT NULL DEFAULT 1 CHECK (disponivel IN (0, 1))
);

CREATE TABLE mesas (
    id INTEGER PRIMARY KEY,
    numero INTEGER NOT NULL UNIQUE CHECK (numero > 0),
    lugares INTEGER NOT NULL CHECK (lugares BETWEEN 1 AND 20)
);

CREATE TABLE reservas (
    id INTEGER PRIMARY KEY,
    mesa_id INTEGER NOT NULL REFERENCES mesas(id),
    nome_cliente TEXT NOT NULL,
    pessoas INTEGER NOT NULL CHECK (pessoas BETWEEN 1 AND 20),
    inicio TEXT NOT NULL,
    estado TEXT NOT NULL DEFAULT 'confirmada'
        CHECK (estado IN ('confirmada', 'concluida', 'cancelada'))
);

CREATE UNIQUE INDEX reserva_por_hora ON reservas (mesa_id, inicio)
    WHERE estado = 'confirmada';

CREATE TABLE pedidos (
    id INTEGER PRIMARY KEY,
    mesa_id INTEGER NOT NULL REFERENCES mesas(id),
    estado TEXT NOT NULL DEFAULT 'aberto'
        CHECK (estado IN ('aberto', 'em_preparo', 'pronto', 'servido', 'fechado', 'cancelado')),
    criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX pedido_ativo_por_mesa ON pedidos (mesa_id)
    WHERE estado NOT IN ('fechado', 'cancelado');

CREATE TABLE itens_pedido (
    id INTEGER PRIMARY KEY,
    pedido_id INTEGER NOT NULL REFERENCES pedidos(id) ON DELETE CASCADE,
    prato_id INTEGER NOT NULL REFERENCES pratos(id),
    nome_prato TEXT NOT NULL,
    quantidade INTEGER NOT NULL CHECK (quantidade BETWEEN 1 AND 99),
    preco_unitario_centavos INTEGER NOT NULL CHECK (preco_unitario_centavos >= 0),
    observacao TEXT NOT NULL DEFAULT ''
);

CREATE INDEX itens_por_pedido ON itens_pedido(pedido_id);

CREATE TABLE pagamentos (
    id INTEGER PRIMARY KEY,
    pedido_id INTEGER NOT NULL UNIQUE REFERENCES pedidos(id),
    metodo TEXT NOT NULL CHECK (metodo IN ('dinheiro', 'cartao', 'carteira_movel')),
    valor_centavos INTEGER NOT NULL CHECK (valor_centavos >= 0),
    registado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE VIEW fila_cozinha AS
SELECT p.id AS pedido_id, m.numero AS mesa, p.estado, p.criado_em,
       i.id AS item_id, i.nome_prato AS prato, i.quantidade, i.observacao
FROM pedidos p
JOIN mesas m ON m.id = p.mesa_id
JOIN itens_pedido i ON i.pedido_id = p.id
WHERE p.estado IN ('aberto', 'em_preparo');
