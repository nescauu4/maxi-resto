from flask import Blueprint, jsonify

from banco import obter_banco, transacao
from erros import ler_inteiro, ler_json
from servico_pedidos import abrir_pedido, alterar_estado, buscar_pedido, fechar_pedido

pedidos = Blueprint('pedidos', __name__, url_prefix='/pedidos')


@pedidos.get('')
def listar():
    linhas = obter_banco().execute(
        'SELECT id, mesa_id, estado, criado_em FROM pedidos ORDER BY id DESC'
    )
    return jsonify([dict(linha) for linha in linhas])


@pedidos.get('/cozinha')
def fila_da_cozinha():
    linhas = obter_banco().execute('SELECT * FROM fila_cozinha ORDER BY pedido_id, item_id')
    return jsonify([dict(linha) for linha in linhas])


@pedidos.get('/<int:pedido_id>')
def detalhe(pedido_id):
    return buscar_pedido(obter_banco(), ler_inteiro(pedido_id, 'pedido_id'))


@pedidos.post('')
def criar():
    dados = ler_json()
    with transacao() as banco:
        return abrir_pedido(banco, dados), 201


@pedidos.patch('/<int:pedido_id>/estado')
def mudar_estado(pedido_id):
    dados = ler_json()
    pedido_id = ler_inteiro(pedido_id, 'pedido_id')
    with transacao() as banco:
        return alterar_estado(banco, pedido_id, dados.get('estado'))


@pedidos.post('/<int:pedido_id>/pagamento')
def pagar(pedido_id):
    dados = ler_json()
    pedido_id = ler_inteiro(pedido_id, 'pedido_id')
    with transacao() as banco:
        return fechar_pedido(banco, pedido_id, dados.get('metodo')), 201
