from dataclasses import dataclass


@dataclass(frozen=True)
class Consumo:
    nome: str
    quantidade: int
    preco_unitario_centavos: int

    @property
    def subtotal_centavos(self):
        return self.quantidade * self.preco_unitario_centavos


def somar_comanda(consumos):
    return sum(consumo.subtotal_centavos for consumo in consumos)


def dividir_conta(total_centavos, pessoas):
    if pessoas < 1 or total_centavos < 0:
        raise ValueError('Indica um total e um número de pessoas válidos.')

    quota, resto = divmod(total_centavos, pessoas)
    return [quota + 1] * resto + [quota] * (pessoas - resto)
