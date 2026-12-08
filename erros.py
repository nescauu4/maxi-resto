from flask import request


class ErroAPI(Exception):
    def __init__(self, mensagem, status=400):
        super().__init__(mensagem)
        self.mensagem = mensagem
        self.status = status


def ler_json():
    dados = request.get_json(silent=True)
    if not isinstance(dados, dict):
        raise ErroAPI('Envia um objeto JSON.')
    return dados


def ler_inteiro(valor, campo, maximo=2**63 - 1):
    if type(valor) is not int or not 1 <= valor <= maximo:
        raise ErroAPI(f'{campo} deve ser um inteiro entre 1 e {maximo}.')
    return valor
