import sqlite3
from datetime import datetime

from flask import Blueprint, jsonify

from banco import obter_banco, transacao
from erros import ErroAPI, ler_inteiro, ler_json

sala = Blueprint('sala', __name__)


@sala.get('/mesas')
def listar_mesas():
    linhas = obter_banco().execute(
        '''SELECT m.id, m.numero, m.lugares,
                  CASE WHEN p.id IS NULL THEN 'livre' ELSE 'ocupada' END AS estado
           FROM mesas m
           LEFT JOIN pedidos p ON p.mesa_id = m.id AND p.estado NOT IN ('fechado', 'cancelado')
           ORDER BY m.numero'''
    )
    return jsonify([dict(linha) for linha in linhas])


@sala.get('/reservas')
def listar_reservas():
    linhas = obter_banco().execute(
        '''SELECT r.id, m.numero AS mesa, r.nome_cliente, r.pessoas, r.inicio, r.estado
           FROM reservas r JOIN mesas m ON m.id = r.mesa_id
           ORDER BY r.inicio, m.numero'''
    )
    return jsonify([dict(linha) for linha in linhas])


@sala.post('/reservas')
def criar_reserva():
    dados = ler_json()
    mesa_id = ler_inteiro(dados.get('mesa_id'), 'mesa_id')
    pessoas = ler_inteiro(dados.get('pessoas'), 'pessoas', 20)
    nome = dados.get('nome_cliente')
    if not isinstance(nome, str) or not 1 <= len(nome.strip()) <= 80:
        raise ErroAPI('Indica um nome de cliente entre 1 e 80 caracteres.')

    # Cada reserva ocupa uma hora e começa numa hora certa, no horário local.
    try:
        horario = datetime.strptime(dados.get('inicio'), '%Y-%m-%dT%H:%M')
    except (TypeError, ValueError) as erro:
        raise ErroAPI('Usa o formato AAAA-MM-DDTHH:00 para a reserva.') from erro
    if horario.minute != 0:
        raise ErroAPI('As reservas começam numa hora certa.')
    inicio = horario.isoformat(timespec='minutes')

    with transacao() as banco:
        mesa = banco.execute('SELECT lugares FROM mesas WHERE id = ?', (mesa_id,)).fetchone()
        if mesa is None:
            raise ErroAPI('Mesa não encontrada.', 404)
        if pessoas > mesa['lugares']:
            raise ErroAPI('A mesa tem menos lugares do que o número de pessoas.')
        try:
            cursor = banco.execute(
                '''INSERT INTO reservas (mesa_id, nome_cliente, pessoas, inicio)
                   VALUES (?, ?, ?, ?)''',
                (mesa_id, nome.strip(), pessoas, inicio),
            )
        except sqlite3.IntegrityError as erro:
            raise ErroAPI('A mesa já está reservada para essa hora.', 409) from erro
        return {'id': cursor.lastrowid, 'inicio': inicio, 'estado': 'confirmada'}, 201
