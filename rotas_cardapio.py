from flask import Blueprint, jsonify, request

from banco import obter_banco

cardapio = Blueprint('cardapio', __name__)


@cardapio.get('/categorias')
def listar_categorias():
    linhas = obter_banco().execute('SELECT id, nome FROM categorias ORDER BY nome')
    return jsonify([dict(linha) for linha in linhas])


@cardapio.get('/menu')
def listar_menu():
    categoria = request.args.get('categoria')
    linhas = obter_banco().execute(
        '''SELECT p.id, p.nome, p.descricao, c.nome AS categoria, p.preco_centavos
           FROM pratos p JOIN categorias c ON c.id = p.categoria_id
           WHERE p.disponivel = 1 AND (? IS NULL OR c.nome = ?)
           ORDER BY c.nome, p.nome''',
        (categoria, categoria),
    )
    return jsonify([dict(linha) for linha in linhas])
