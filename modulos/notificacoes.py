MENSAGENS_PEDIDO = {
    'em_preparo': 'O pedido {pedido_id} entrou em preparação.',
    'pronto': 'O pedido {pedido_id} está pronto.',
    'servido': 'O pedido {pedido_id} foi servido.',
    'fechado': 'O pagamento do pedido {pedido_id} foi registado.',
    'cancelado': 'O pedido {pedido_id} foi cancelado.',
}


def mensagem_de_estado(pedido_id, estado, destinatario):
    modelo = MENSAGENS_PEDIDO.get(estado)
    if modelo is None:
        return None
    return {
        'destinatario': destinatario,
        'assunto': f'Pedido {pedido_id}',
        'mensagem': modelo.format(pedido_id=pedido_id),
        'pedido_id': pedido_id,
    }
