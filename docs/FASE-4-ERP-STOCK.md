# Fase 4 — ERP-B: stock, compras, lotes e contagens (14/12/2026)

Autorizado em DEC-010 («continua com o ERP-B stock»). Primeiro incremento do ERP sobre o núcleo partilhado em `restaurante-core/`. Não inclui receitas, produção nem consumo de ingredientes (ERP-C), B2B, despesas ou relatórios financeiros.

Migration aditiva `2026_12_14_152916_create_erp_stock_tables`. Aplicar com `artisan migrate` (nunca `migrate:fresh` numa base existente). Testada migrate → rollback → migrate.

## Pré-requisitos mínimos do ERP-A incluídos

| Área | Implementação |
| --- | --- |
| Produto | Novas opções no catálogo: «Controla stock», «Controla lote», «Exige validade» (lote exige stock; validade exige lote; restrição também na base). Depois da primeira compra ou movimento, a unidade e estas regras ficam fixas |
| Locais de stock | ADM → «Locais de stock»: armazém, cozinha, bar, câmara. Não se desativa um local com stock ou compras abertas |
| Fornecedores | ERP → «Fornecedores»: código, nome, contacto, NUIT, condições; desativar mantém o histórico |

Unidades: quantidades na unidade base (kg, L, un) com até seis casas; «un» exige inteiros. Conversões g/ml e unidades de compra (caixa/pacote) ainda não existem.

## O que está disponível (`/erp`)

| Área | Regra aplicada |
| --- | --- |
| Compras (ST-08, ERP-03) | Stock cria e submete; o gerente aprova (com a sua palavra-passe) ou devolve. A aprovação não faz entrar stock. Reabrir uma compra aprovada cria nova revisão que exige nova aprovação; as linhas das revisões anteriores ficam no histórico. O gerente pode cancelar antes da receção |
| Receção integral (PR-09, RN-13, TS-33/34) | Conferência de todas as linhas com documento do fornecedor, lote e validade. Só uma entrega igual a todas as quantidades aprovadas é confirmada; qualquer diferença fica registada como divergência, sem entrada de stock. Lote/validade em falta ou lote vencido recusam tudo |
| Lotes e custo (PR-08, TS-42) | Cada receção cria lotes próprios com o custo unitário da compra, mesmo que o código de lote do fornecedor se repita. O valor do stock é quantidade × custo de cada lote |
| Livro de movimentos (ERP-04) | Movimentos com sinal, nunca editados; saldo por produto/local/lote reconciliável. Um lote nunca fica negativo (restrição na base) |
| Transferências (CT-01, TS-40) | Saída e entrada na mesma transação, pelos lotes de validade mais próxima, com o mesmo custo. Lotes vencidos não são transferidos |
| Desperdício e ajuste (ST-09) | Por lote, com motivo e autorização do gerente. Lotes vencidos só saem por desperdício |
| Entrada sem compra | Inventário de abertura ou mercadoria encontrada: lote próprio, com custo conhecido ou provisório, autorização do gerente |
| Contagens (ST-10, ERP-05, TS-41) | Por local (ou um produto). O âmbito fica bloqueado desde o corte; o contador não vê o esperado; o gerente aprova (ajustes com motivo), pede recontagem ou cancela. Uma contagem aprovada não volta a ser aprovada |
| Validade (ST-07, RN-12) | Lotes a vencer em 7 dias e vencidos assinalados; vencidos bloqueados e fora do stock utilizável. O dia é o de Maputo: o lote serve até às 23:59 da data de validade e fica bloqueado às 00:00 |
| Saída por lotes e faltas (PR-07, TS-38/39) | Motor de saída pronto para o consumo do ERP-C: validade mais próxima primeiro; sem stock suficiente recusa, salvo falta autorizada pelo gerente, que vai para um saldo de exceção sem lote, com custo provisório e caso de regularização. Regularização com stock que entretanto entrou (custo real) ou por ajuste aprovado |

Permissões existentes (AccessSeeder): stock cria compras, recebe, transfere e conta; gerente aprova compras, ajustes, contagens e faltas; cozinha e gerente consultam o stock.

## Verificação

Testes: `ErpStockTest` (7 testes: receção integral e idempotente, permissões e revisões, recusa atómica sem lote/validade, custo por lote/transferências com valor conservado, vencidos e faltas com custo provisório e regularização, contagem às cegas e aprovada, regras fixas no catálogo e locais com stock). Suíte: 125 testes / 1 422 asserções em MySQL (Linux: 124/125; só a verificação de MySQL 8.4 falha em MySQL 8.0).

Navegador: fornecedor, compra com duas linhas, aprovação pelo gerente, conferência com 4 de 5 kg (divergência sem stock), conferência completa, transferência para o bar, desperdício aprovado, contagem às cegas com aprovação do gerente, valor de stock 1 936,50 MZN; sem erros nem respostas 5xx.

## Limites

- **O POS e a cozinha ainda não descontam stock.** «Confirmar preparação» continua a só mudar o estado; o consumo por receita é o ERP-C (receitas versionadas, PR-06, TS-35 a TS-37, TS-43/44). A venda de bebidas/produtos revendidos também não dá saída ainda.
- Antes de ativar o consumo real: fazer o inventário de abertura (entradas sem compra) e um corte explícito; não lançar consumos retroativos.
- Sem devoluções a fornecedor, obrigações/pagamentos a fornecedor, custos adicionais de compra, transferências com etapa «em trânsito», quarentena manual, reservas, importação de contagens nem conversões de unidade.
- O primeiro produto com stock precisa de ser marcado no catálogo antes da primeira compra.

Atualização 23/12/2026: a validade dos lotes contava o dia UTC, por isso entre as 00:00 e as 02:00 de Maputo um lote vencido na véspera ainda saía como bom e ainda era aceite na receção, nas entradas e na produção. Agora saída, bloqueio, filtros, aviso «Vence em N dia(s)» e as três validações usam `App\Support\LocalDate`. Coberto em `ErpStockTest` (agora 9 testes) e `ErpRecipesTest` com o relógio às 23:30 UTC.

Atualização 15/12/2026: o ERP-C (DEC-011) ligou o KDS, o balcão e as entregas ao stock; ver [FASE-4-ERP-C-RECEITAS.md](FASE-4-ERP-C-RECEITAS.md). O primeiro limite acima deixou de se aplicar depois da ativação do stock automático.
