from dataclasses import dataclass
from datetime import datetime


@dataclass(frozen=True)
class MesaSala:
    id: int
    numero: int
    lugares: int
    ocupada: bool = False


@dataclass(frozen=True)
class ReservaSala:
    mesa_id: int
    inicio: datetime
    fim: datetime


def sugerir_mesa(mesas, reservas, pessoas, inicio, fim):
    if pessoas < 1 or inicio >= fim:
        raise ValueError('Indica um número de pessoas e um intervalo válido.')

    reservadas = {
        reserva.mesa_id
        for reserva in reservas
        if reserva.inicio < fim and inicio < reserva.fim
    }
    opcoes = (
        mesa for mesa in mesas
        if mesa.lugares >= pessoas and not mesa.ocupada and mesa.id not in reservadas
    )
    return min(opcoes, key=lambda mesa: (mesa.lugares, mesa.numero), default=None)
