from dataclasses import dataclass
from datetime import datetime, time


@dataclass(frozen=True)
class HorarioAtendimento:
    dia_semana: int  # Segunda-feira é 0.
    abertura: time
    fecho: time

    def inclui(self, instante: datetime):
        dia = instante.weekday()
        hora = instante.time()
        if self.abertura < self.fecho:
            return dia == self.dia_semana and self.abertura <= hora < self.fecho
        if self.abertura == self.fecho:
            return False

        dia_seguinte = (self.dia_semana + 1) % 7
        return (
            (dia == self.dia_semana and hora >= self.abertura)
            or (dia == dia_seguinte and hora < self.fecho)
        )


def aceita_pedidos(instante, horarios):
    return any(horario.inclui(instante) for horario in horarios)
