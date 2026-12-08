import sqlite3
from contextlib import contextmanager
from pathlib import Path

from flask import g

FICHEIRO_BANCO = Path(__file__).with_name('restaurante.db')


def obter_banco():
    if 'banco' not in g:
        g.banco = sqlite3.connect(FICHEIRO_BANCO)
        g.banco.row_factory = sqlite3.Row
        g.banco.execute('PRAGMA foreign_keys = ON')
    return g.banco


def fechar_banco(_erro=None):
    banco = g.pop('banco', None)
    if banco is not None:
        banco.close()


@contextmanager
def transacao():
    banco = obter_banco()
    with banco:
        banco.execute('BEGIN IMMEDIATE')
        yield banco
