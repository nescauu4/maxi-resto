INSERT INTO categorias (id, nome) VALUES
    (1, 'Entradas'), (2, 'Pratos principais'), (3, 'Bebidas'), (4, 'Sobremesas');

INSERT INTO pratos (id, categoria_id, nome, descricao, preco_centavos) VALUES
    (1, 1, 'Salada da casa', 'Alface, tomate e cebola roxa', 17000),
    (2, 2, 'Frango grelhado', 'Servido com arroz e legumes', 45000),
    (3, 2, 'Caril de legumes', 'Caril com arroz branco', 38000),
    (4, 3, 'Sumo de manga', 'Copo de 300 ml', 9500),
    (5, 4, 'Mousse de chocolate', 'Porção individual', 14000);

INSERT INTO mesas (id, numero, lugares) VALUES
    (1, 1, 2), (2, 2, 4), (3, 3, 6), (4, 4, 4);

INSERT INTO reservas (mesa_id, nome_cliente, pessoas, inicio) VALUES
    (3, 'Reserva de balcão', 5, '2026-12-12T19:00');

INSERT INTO pedidos (id, mesa_id, estado) VALUES
    (1, 4, 'em_preparo'),
    (2, 2, 'fechado');

INSERT INTO itens_pedido
    (pedido_id, prato_id, nome_prato, quantidade, preco_unitario_centavos, observacao) VALUES
    (1, 2, 'Frango grelhado', 2, 45000, ''),
    (1, 1, 'Salada da casa', 1, 17000, 'Sem cebola'),
    (2, 3, 'Caril de legumes', 1, 38000, ''),
    (2, 4, 'Sumo de manga', 2, 9500, 'Sem gelo');

INSERT INTO pagamentos (pedido_id, metodo, valor_centavos) VALUES
    (2, 'dinheiro', 57000);
