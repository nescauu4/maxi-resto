from flask import Flask

from banco import fechar_banco
from erros import ErroAPI
from rotas_cardapio import cardapio
from rotas_pedidos import pedidos
from rotas_sala import sala


def criar_aplicacao():
    app = Flask(__name__)
    app.register_blueprint(cardapio)
    app.register_blueprint(sala)
    app.register_blueprint(pedidos)
    app.teardown_appcontext(fechar_banco)

    @app.errorhandler(ErroAPI)
    def responder_erro(erro):
        return {'erro': erro.mensagem}, erro.status

    return app
