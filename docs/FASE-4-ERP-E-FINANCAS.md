# Fase 4 — ERP-E: financeiro operacional (15/12/2026)

Autorizado em DEC-013 («Avançar para ERP-E»). Implementa PR-11, ERP-09, TS-48 e TS-49. É **financeiro operacional, não contabilidade**: sem diário, balancete, lucro tributável nem submissão fiscal.

Migration aditiva `2026_12_15_080956_create_erp_finance`. Aplicar com `artisan migrate` (nunca `migrate:fresh` numa base existente). Testada migrate → rollback → migrate.

## Contas a pagar (`/erp/contas-a-pagar`)

| Regra | Implementação |
| --- | --- |
| Despesa | O financeiro (`expenses.manage`) regista categoria, beneficiário, descrição/motivo, valor, vencimento, n.º do documento e onde está o comprovativo. Fica «Por aprovar» e pode ser corrigida até à decisão |
| Aprovação | Só o gerente (`expenses.approve`), com a própria palavra-passe; rejeitar exige motivo. **Aprovar não paga** |
| Fatura de fornecedor | A partir de uma compra **recebida**: o valor é o da compra aprovada e recebida (receção integral, PR-09), por isso nasce aprovada. Uma conta por compra e um registo por documento do fornecedor |
| Pagamentos (TS-48) | Parciais até ao saldo; a conta passa a «Paga» quando o saldo chega a zero. Um pagamento nunca cria outra despesa (RN-18) |
| Sem dinheiro físico | Transferência, M-Pesa, e-Mola, cartão ou cheque já executados: o financeiro regista no ERP o meio, a data, a conta de saída e a referência (única por meio entre os pagamentos válidos; depois de uma anulação a mesma referência pode ser registada de novo com os valores certos) |
| Dinheiro | Só pelo caixa: POS → «Saídas de caixa», com sessão aberta (`refunds.execute`, perfil Caixa). Sai como movimento da sessão ligado à conta e não pode exceder o dinheiro esperado |
| Anular pagamento | Com autorização do gerente. Fica no histórico como «Anulado» e o saldo volta a ficar por pagar. Os pagamentos em dinheiro anulam-se no caixa, para o dinheiro voltar a uma sessão aberta |
| Cancelar | Só sem pagamentos (ex.: fatura duplicada), pelo gerente com motivo e palavra-passe |

As categorias de despesa (Renda, Água/energia/comunicações, Pessoal, Manutenção, Consumíveis, Transporte, Taxas e licenças, Serviços externos, Outras) são uma proposta para o piloto.

## Crédito de clientes (sinais) — devolução

O sinal que sobra de uma encomenda terminada ou cancelada continua como crédito do cliente e é usado na próxima entrega. Agora também se pode devolver no POS → «Saídas de caixa», com autorização do gerente (`sales.reverse.approve`): em dinheiro (sai da sessão) ou por M-Pesa/e-Mola/cartão (com conta e referência). Não se devolve o sinal de uma encomenda ainda aberta: cancela-se primeiro o remanescente. O crédito disponível desce e nunca é usado duas vezes.

## Reconciliação digital (`/erp/reconciliacao`, `payments.reconcile`)

O financeiro introduz cada linha do extrato (conta recebedora, data, referência, valor). O sistema procura o pagamento ou sinal já registado no caixa **pela conta e pela referência**, nunca só pelo valor, e não cria recebimentos nem confirma pagamentos:

| Caso | Resultado |
| --- | --- |
| Mesma referência e mesmo valor | «Corresponde». Se o registo ainda está pendente, a mensagem lembra que a confirmação é feita no caixa |
| Mesma referência, valor diferente | «Valor divergente», caso aberto |
| Referência desconhecida | «Recebido sem registo», caso aberto |
| Referência já reconciliada | Recusada («referência duplicada») |
| Registado no caixa sem linha no extrato | Lista «Registados no caixa sem evidência no extrato» por período |

Os casos abertos resolvem-se com autorização do gerente e uma nota (o efeito sobre pagamentos, se houver, faz-se no caixa).

## Resumo (`/erp/financas`, TS-49, RN-24)

Período explícito (de/até inclusive, hora de Maputo). Mostra à parte, sem somar: vendas líquidas (vendas confirmadas − correções), recebido líquido (pagamentos confirmados − reembolsos), saldo por receber das vendas do período (não desconta pendentes), digitais pendentes, sinais recebidos/aplicados/devolvidos, crédito de clientes por usar, vendas a crédito por receber e vencidas, contas a pagar em aberto e vencidas, despesas por aprovar e pagamentos do período (dinheiro e outros meios). A página explica cada fórmula.

## Permissões e navegação

| Perfil | Acesso |
| --- | --- |
| Financeiro | Regista despesas e faturas, paga por meios não monetários, reconcilia, vê o resumo. Abre o ERP em «Finanças» |
| Gerente | Aprova/rejeita/cancela despesas, autoriza anulações, devoluções de sinal e resoluções de reconciliação; vê tudo |
| Caixa | Paga contas aprovadas em dinheiro e executa devoluções autorizadas em «Saídas de caixa» |

## Verificação

Testes: `ErpFinanceTest` (6 testes: despesa aprovada paga em duas partes com movimento de caixa só no dinheiro, repetição idempotente, anulação com histórico; fatura única por compra e documento; devolução de crédito do cliente com gerente; reconciliação por referência com os casos; resumo TS-49; referência anulada registada de novo e datas no dia de Maputo). Suíte: 144 testes / 1 873 asserções em MySQL (Linux: 143/144; só a verificação de MySQL 8.4 falha em MySQL 8.0).

Navegador: despesa de 500,00 registada pelo financeiro, aprovada pelo gerente, 200,00 pagos em dinheiro no caixa e 300,00 por transferência (estado «Paga»); linha de extrato sem registo aberta como caso; resumo com 200,00 pagos em dinheiro e 300,00 por outros meios. Sem erros.

## Revisão (15/12/2026)

Correções após revisão do código, com teste de regressão:

- **Referência anulada bloqueava o registo correto.** Depois de anular um pagamento por transferência (valor errado), a mesma referência bancária era recusada para sempre. Agora a referência é única só entre pagamentos confirmados (coluna gerada `active_reference_key`; décima sétima migration `2026_12_15_090357_finance_payment_reference_active_only`).
- **Datas de negócio em UTC.** Entre as 00:00 e as 02:00 de Maputo, um pagamento com a data de hoje era recusado como «futuro», e o vencimento (contas a pagar, crédito de clientes), a validade das cotações e o prazo de crédito B2B contavam o dia anterior. Agora usam o dia de Africa/Maputo (`App\Support\LocalDate`).
- **Autoaprovação não registada.** Quando quem aprova uma despesa é quem a registou (gerente com as duas permissões), a auditoria indica `self_approved`.
- **Período do resumo.** Indicar só a data «até» dava erro de validação; corrigido.

Fora do ERP-E fica por corrigir: a validade dos lotes de stock (ERP-B) ainda usa o dia UTC.

## Limites

- Sem períodos fechados: os registos não se editam, mas não há fecho mensal que bloqueie lançamentos com data antiga.
- Sem contas bancárias geridas nem saldos bancários; «conta de saída» é texto livre.
- Sem importação de extratos (introdução linha a linha) nem anexos de comprovativos (só a indicação de onde estão).
- Sem pagamentos agendados, retenções na fonte, IVA ou outros impostos.
- Devoluções de mercadoria a fornecedores e notas de crédito de fornecedor não existem; a conta a pagar é sempre o valor recebido.
- Recebimento de vendas a crédito continua pelos pagamentos normais do POS; sem lembretes nem juros de mora.
