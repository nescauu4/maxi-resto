from dataclasses import dataclass
from datetime import datetime, timedelta


@dataclass(frozen=True)
class ComandaCozinha:
    pedido_id: int
    mesa: int
    criado_em: datetime
    tempo_estimado_minutos: int
    estado: str
    tem_prioridade: bool = False

    @property
    def prazo(self):
        return self.criado_em + timedelta(minutes=self.tempo_estimado_minutos)


def ordenar_fila(comandas):
    estados_ativos = {'aberto', 'em_preparo'}
    ativas = (comanda for comanda in comandas if comanda.estado in estados_ativos)
    return sorted(
        ativas,
        key=lambda comanda: (not comanda.tem_prioridade, comanda.prazo, comanda.pedido_id),
    )


def identificar_atrasos(comandas, agora):
    return [
        comanda.pedido_id
        for comanda in ordenar_fila(comandas)
        if agora > comanda.prazo
    ]
