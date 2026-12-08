# Backend de restaurante

API em Python com Flask e SQLite para gerir o menu, as mesas, as reservas, os pedidos e o registo de pagamentos.

| Ficheiro | Conteúdo |
| --- | --- |
| `app.py` | Configuração e registo das rotas da API |
| `banco.py` | Ligação ao SQLite e transações |
| `rotas_cardapio.py` | Consulta do menu e das categorias |
| `rotas_sala.py` | Consulta de mesas e gestão de reservas |
| `rotas_pedidos.py` | Pedidos, fila da cozinha e pagamentos |
| `servico_pedidos.py` | Validação dos pedidos, cálculo de totais e fecho da conta |
| `schema.sql` | Tabelas, relações, índices e vista da cozinha |
| `dados_iniciais.sql` | Dados iniciais da base de dados |
| `requisicoes.http` | Corpos JSON e rotas das requisições |

Cada mesa pode ter um pedido ativo. As reservas usam blocos de uma hora. Os preços são guardados em centavos, e cada item do pedido guarda o nome e o preço do prato à data do registo.
