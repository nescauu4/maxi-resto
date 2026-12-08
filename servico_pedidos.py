from erros import ErroAPI, ler_inteiro

TRANSICOES = {
    'aberto': {'em_preparo', 'cancelado'},
    'em_preparo': {'pronto', 'cancelado'},
    'pronto': {'servido'},
    'servido': set(),  # O pagamento fecha o pedido.
    'fechado': set(),
    'cancelado': set(),
}


def obter_pedido(banco, pedido_id):
    pedido = banco.execute('SELECT * FROM pedidos WHERE id = ?', (pedido_id,)).fetchone()
    if pedido is None:
        raise ErroAPI('Pedido não encontrado.', 404)
    return dict(pedido)


def buscar_pedido(banco, pedido_id):
    pedido = obter_pedido(banco, pedido_id)
    linhas = banco.execute(
        '''SELECT prato_id, nome_prato, quantidade, preco_unitario_centavos, observacao,
                  quantidade * preco_unitario_centavos AS subtotal_centavos
           FROM itens_pedido WHERE pedido_id = ? ORDER BY id''',
        (pedido_id,),
    ).fetchall()
    pedido['itens'] = [dict(linha) for linha in linhas]
    pedido['total_centavos'] = sum(linha['subtotal_centavos'] for linha in linhas)
    return pedido


def preparar_item(banco, item):
    if not isinstance(item, dict):
        raise ErroAPI('Cada item do pedido deve ser um objeto JSON.')
    prato_id = ler_inteiro(item.get('prato_id'), 'prato_id')
    quantidade = ler_inteiro(item.get('quantidade'), 'quantidade', 99)
    observacao = item.get('observacao', '')
    if not isinstance(observacao, str) or len(observacao) > 150:
        raise ErroAPI('A observação pode ter até 150 caracteres.')
    prato = banco.execute(
        'SELECT nome, preco_centavos FROM pratos WHERE id = ? AND disponivel = 1',
        (prato_id,),
    ).fetchone()
    if prato is None:
        raise ErroAPI(f'Prato {prato_id} indisponível.', 422)
    return prato_id, prato['nome'], quantidade, prato['preco_centavos'], observacao.strip()


def abrir_pedido(banco, dados):
    mesa_id = ler_inteiro(dados.get('mesa_id'), 'mesa_id')
    itens = dados.get('itens')
    if not isinstance(itens, list) or not 1 <= len(itens) <= 50:
        raise ErroAPI('Envia entre 1 e 50 itens.')

    if banco.execute('SELECT id FROM mesas WHERE id = ?', (mesa_id,)).fetchone() is None:
        raise ErroAPI('Mesa não encontrada.', 404)
    ativo = banco.execute(
        "SELECT id FROM pedidos WHERE mesa_id = ? AND estado NOT IN ('fechado', 'cancelado')",
        (mesa_id,),
    ).fetchone()
    if ativo is not None:
        raise ErroAPI(f'A mesa já tem o pedido {ativo["id"]} em aberto.', 409)

    linhas = [preparar_item(banco, item) for item in itens]
    pedido_id = banco.execute('INSERT INTO pedidos (mesa_id) VALUES (?)', (mesa_id,)).lastrowid
    # O nome e o preço ficam guardados com o pedido para preservar o histórico.
    banco.executemany(
        '''INSERT INTO itens_pedido
           (pedido_id, prato_id, nome_prato, quantidade, preco_unitario_centavos, observacao)
           VALUES (?, ?, ?, ?, ?, ?)''',
        [(pedido_id, *linha) for linha in linhas],
    )
    return buscar_pedido(banco, pedido_id)


def alterar_estado(banco, pedido_id, estado):
    pedido = obter_pedido(banco, pedido_id)
    if not isinstance(estado, str) or estado not in TRANSICOES:
        raise ErroAPI('Estado inválido.')
    if estado == pedido['estado']:
        return pedido
    if estado not in TRANSICOES[pedido['estado']]:
        raise ErroAPI('Mudança de estado não permitida.', 409)

    banco.execute('UPDATE pedidos SET estado = ? WHERE id = ?', (estado, pedido_id))
    return obter_pedido(banco, pedido_id)


def fechar_pedido(banco, pedido_id, metodo):
    if metodo not in ('dinheiro', 'cartao', 'carteira_movel'):
        raise ErroAPI('Escolhe dinheiro, cartao ou carteira_movel.')
    pedido = buscar_pedido(banco, pedido_id)
    if pedido['estado'] != 'servido':
        raise ErroAPI('O pagamento requer um pedido servido.', 409)

    pagamento_id = banco.execute(
        '''INSERT INTO pagamentos (pedido_id, metodo, valor_centavos) VALUES (?, ?, ?)''',
        (pedido_id, metodo, pedido['total_centavos']),
    ).lastrowid
    banco.execute("UPDATE pedidos SET estado = 'fechado' WHERE id = ?", (pedido_id,))
    return {
        'id': pagamento_id,
        'pedido_id': pedido_id,
        'metodo': metodo,
        'valor_centavos': pedido['total_centavos'],
        'estado_pedido': 'fechado',
    }
