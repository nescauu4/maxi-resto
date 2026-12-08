from dataclasses import dataclass
from datetime import datetime


@dataclass(frozen=True)
class LinhaRecibo:
    descricao: str
    quantidade: int
    preco_unitario_centavos: int


def formatar_valor(centavos):
    inteiro, fracao = divmod(abs(centavos), 100)
    sinal = '-' if centavos < 0 else ''
    return f'{sinal}{inteiro},{fracao:02d}'


def montar_recibo(pedido_id, mesa, linhas, metodo, emitido_em: datetime):
    consumos = [
        (linha, linha.quantidade * linha.preco_unitario_centavos)
        for linha in linhas
    ]
    itens = [
        f'{linha.quantidade} × {linha.descricao}   {formatar_valor(subtotal)}'
        for linha, subtotal in consumos
    ]
    total = sum(subtotal for _, subtotal in consumos)
    return '\n'.join([
        f'Pedido {pedido_id} | Mesa {mesa}',
        emitido_em.strftime('%d/%m/%Y %H:%M'),
        '',
        *itens,
        '',
        f'Total   {formatar_valor(total)}',
        f'Pagamento   {metodo}',
    ])
