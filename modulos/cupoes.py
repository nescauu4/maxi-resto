from dataclasses import dataclass
from datetime import date
from typing import Literal


@dataclass(frozen=True)
class Cupao:
    codigo: str
    modalidade: Literal['fixo', 'percentagem']
    valor: int
    validade: date
    subtotal_minimo_centavos: int = 0


def calcular_desconto(subtotal_centavos, cupao, hoje):
    if subtotal_centavos < 0:
        raise ValueError('O subtotal deve ser positivo ou zero.')
    if hoje > cupao.validade or subtotal_centavos < cupao.subtotal_minimo_centavos:
        return 0
    if cupao.modalidade == 'percentagem' and 0 <= cupao.valor <= 100:
        return subtotal_centavos * cupao.valor // 100
    if cupao.modalidade == 'fixo' and cupao.valor >= 0:
        return min(cupao.valor, subtotal_centavos)
    raise ValueError('Verifica o tipo e o valor do cupão.')
