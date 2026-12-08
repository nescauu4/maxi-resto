from dataclasses import dataclass
from datetime import datetime, timedelta


@dataclass(frozen=True)
class JanelaLevantamento:
    inicio: datetime
    fim: datetime
    vagas: int


def sugerir_janela(janelas, criado_em, preparo_minutos):
    if preparo_minutos < 0:
        raise ValueError('O tempo de preparação não pode ser negativo.')

    pronto_a_partir = criado_em + timedelta(minutes=preparo_minutos)
    candidatas = (
        janela for janela in janelas
        if janela.vagas > 0 and pronto_a_partir < janela.fim
    )
    janela = min(candidatas, key=lambda item: item.inicio, default=None)
    if janela is None:
        return None
    return {
        'levantar_a_partir': max(janela.inicio, pronto_a_partir),
        'levantar_ate': janela.fim,
    }
