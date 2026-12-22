# Catálogo de regras de negócio

Atualização DEC-006. As políticas de custeio por lote, receção integral das compras e consulta dos próprios pedidos QR estão confirmadas. Os identificadores das regras e os cenários associados foram preservados.

Versão 0.2. Estado: regras herdadas confirmadas; propostas detalhadas para os restantes comportamentos. Fonte das confirmações: [contexto](CONTEXTO.md), PRD Etapas 1–4 e pedido de manter as decisões anteriores. As propostas PR estão no [registo](11-DECISOES-E-PENDENCIAS.md).

## Operação

| ID | Estado | Regra verificável |
| --- | --- | --- |
| OP-01 | Confirmado | Configuração inicial: 20 mesas num único salão. |
| OP-02 | Confirmado | Pedido de cliente por QR não chega à cozinha antes de aprovação de garçom ou caixa. |
| OP-03 | Confirmado | Cliente pode chamar o garçom pelo telemóvel. |
| OP-04 | Confirmado | Um KDS serve toda a cozinha; impressão automática é configurável. A cozinha e o snack bar podem ter impressoras separadas (DEC-027). |
| OP-05 | Confirmado | Cada uma das duas TVs tem configuração e conteúdos independentes. |
| OP-06 | Confirmado | Dividir por produtos/quantidades ou por montante/pessoas, conforme PR-01 aprovada. |

## Pagamentos e caixa

| ID | Estado | Regra verificável |
| --- | --- | --- |
| PG-01 | Confirmado | Disponibilizar dinheiro, M-Pesa, e-Mola e cartão na primeira versão de pagamentos. |
| PG-02 | Confirmado | O operador de caixa confirma pagamentos digitais no POS após verificar o recebimento. Até à confirmação, o pagamento fica pendente. API futura. |
| PG-03 | Confirmado | Permitir pagamentos mistos e parciais, conservando saldo por liquidar. |
| PG-04 | Confirmado | Identificar terminal e operador nas operações de caixa. |
| PG-05 | Confirmado | Abertura e fecho de caixa exigem autorização do gerente. |
| PG-06 | Confirmado | Na primeira versão, pagamentos são concluídos apenas no caixa. |
| PG-07 | Confirmado | Descontos e alterações de preço só podem ser feitos por gerente ou administrador. |
| PG-08 | Confirmado | Cancelamentos e devoluções exigem aprovação do gerente e motivo. |
| PG-09 | Confirmado | Registo manual digital durante falha de Internet fica pendente de verificação; não liquida a conta até ser confirmado. |
| PG-10 | Confirmado (DEC-026), validação externa pendente | O sistema emite faturas e notas de crédito numeradas; em ensaio saem marcadas e em série própria. A emissão real só se liga com a referência da autorização da AT, e o regime e as taxas têm de ser confirmados pelo contabilista (D-16). Detalhe em [FATURACAO.md](FATURACAO.md). |

PG-05 e PG-08 não concedem automaticamente ao administrador a competência de gerente. Resolver a acumulação de perfis em D-12. Confirmação manual não significa assumir sucesso de qualquer pagamento digital.

## Inventário, compras e produção

| ID | Estado | Regra verificável |
| --- | --- | --- |
| ST-01 | Confirmado | Controlar produtos, ingredientes, bebidas, embalagens e materiais. |
| ST-02 | Confirmado | Stock separado entre armazém, cozinha, bar e câmaras. |
| ST-03 | Confirmado | Receita inclui composição, quantidades, unidades, perdas e custo. |
| ST-04 | Confirmado | Confirmar preparação/produção desconta ingredientes uma vez. Ao cancelar, a cozinha indica «Ainda não usado» ou «Já usado». Só a perda física efetiva pode dar origem a desperdício com motivo e aprovação do gerente. |
| ST-05 | Confirmado | Suportar produção sob pedido e programada. |
| ST-06 | Confirmado | Avisar falta de stock; exceção exige autorização do gerente. |
| ST-07 | Confirmado | Controlar lotes, validade e alertas de vencimento. |
| ST-08 | Confirmado | Compra segue pedido → aprovação do gerente → receção. |
| ST-09 | Confirmado | Desperdícios e ajustes exigem motivo e aprovação do gerente. |
| ST-10 | Confirmado | Inventário físico inclui contagem, comparação, diferenças e aprovação dos ajustes. |

## Controlos propostos para a especificação

| ID | Estado | Regra proposta | Impacto |
| --- | --- | --- | --- |
| CT-01 | Proposto | Uma operação repetida com a mesma referência não repete os efeitos. | Pedidos, pagamentos, produção e compras |
| CT-02 | Proposto | Ingrediente consumido em produção não é consumido de novo na venda do produto resultante. | ST-04; stock e receitas |
| CT-03 | Proposto | Reserva e consumo são movimentos distintos e rastreáveis. | B2B e produção |
| CT-04 | Proposto | Financeiro recebe os efeitos da operação original sem redigitar recebimentos. | POS e ERP |
| CT-05 | Proposto | Aprovação identifica solicitante, aprovador, motivo, alvo e valores aprovados; alteração relevante exige nova aprovação. | Todas as exceções |
| CT-06 | Proposto | Não apagar operações concluídas; corrigir com registos vinculados e autorizados. | Auditoria e reconciliação |
| CT-07 | Proposto | Guardar preço e condições aplicados à operação para que mudança de catálogo não altere histórico. | Vendas, QR e B2B |
| CT-08 | Proposto | Validar acessos no servidor; ocultar um botão não é suficiente. | Todas as interfaces |

CT-02 a CT-04 já eram salvaguardas propostas no planeamento; mantêm-se como propostas técnicas. Parâmetros numéricos da versão 0.2 são hipóteses de ensaio identificadas, nunca decisões comerciais ou taxas legais presumidas.

## Como acrescentar ou alterar uma regra

Registar ID, estado, descrição, origem da decisão, atores, condição de aplicação, exceções, efeitos em dados e cenário de aceitação. Ligar à pendência resolvida e aos módulos afetados. Exemplos numéricos são exemplos, não limites comerciais por defeito.

## Regras complementares da especificação

Todas as RN são propostas para revisão, derivadas das PR correspondentes. São formuladas como requisitos para permitir implementação futura coerente se forem aceites.

| ID | Condição e comportamento proposto | Exceção/controlo | Origem |
| --- | --- | --- | --- |
| RN-01 | Quantidade de item só pode integrar vendas confirmadas até ao total pedido não cancelado. | Divisão de quantidade rastreável; nunca copiar a mesma quantidade para duas vendas. | PR-01, PR-05 |
| RN-02 | Venda confirmada preserva linhas, preços, descontos e total. | Correção por documento interno compensatório vinculado e aprovação; fiscal independente. | PR-05 |
| RN-03 | Pagamento pendente não é saldo liquidado nem dinheiro esperado em caixa. | Confirmação futura gera efeitos uma vez e referencia sessão original. | PR-02, PR-03 |
| RN-04 | Sobrepagamento só é permitido como dinheiro entregue com troco explícito. | Meio digital superior ao saldo fica em divergência; resolver como crédito identificado ou reembolso autorizado. | PR-05 |
| RN-05 | Abrir sessão exige terminal ativo, operador autorizado e ausência de sessão aberta concorrente. | Troca exige fecho; operação repetida devolve sessão existente. | PR-02 |
| RN-06 | Fecho congela os movimentos em dinheiro e regista esperado, contado e diferença. | Reconciliação digital posterior é evento separado, não edição do fecho. | PR-02 |
| RN-07 | Aprovação vincula operação, versão, valores e motivo, sendo consumida no mesmo ato da operação. | Alteração, revogação de competência ou uso anterior invalida. | PR-04 |
| RN-08 | Conta só encerra sem consumos por faturar internamente, sem saldo exigível e sem preparação por tratar. | Crédito aprovado pode transferir saldo para contas a receber identificadas. | PR-05 |
| RN-09 | Item enviado à cozinha não pode ser apagado do histórico. | Cancelamento aprovado produz evento visível e tratamento físico separado. | PR-06 |
| RN-10 | Confirmar preparação consome a quantidade da parcela uma única vez. | Pronto/entregue não repetem ingredientes; fabrico dá entrada em produto bom na conclusão. | PR-06 |
| RN-11 | Reserva reduz disponibilidade, não quantidade física. | Expiração/libertação/cancelamento não são entradas de stock. | PR-10 |
| RN-12 | Produtos vencidos/quarentena não são stock disponível para consumo. | Exceção por falta não desbloqueia lote vencido. | PR-07 |
| RN-13 | Confirmar receção exige todas as linhas e quantidades da compra aprovada numa única entrega. | Entrega incompleta gera divergência por resolver, sem entrada parcial disponível. | PR-09 |
| RN-14 | Receita e conversões usadas são preservadas por versão na produção. | Alteração futura não recalcula consumos já confirmados. | PR-06, PR-07 |
| RN-15 | Custos desconhecidos/negativos são provisórios e identificados nos relatórios. | Não converter ausência de custo em custo zero nem margem definitiva. | PR-08 |
| RN-16 | Adiantamento B2B não é uma segunda venda nem receita de venda por si só. | Aplicação posterior reduz saldo do crédito e da venda de forma atómica. | PR-10 |
| RN-17 | Crédito exige cliente identificado, aprovação, vencimento e limite suficiente. | Limite é verificado de novo na confirmação concorrente. | PR-10 |
| RN-18 | Pagamento de despesa não volta a criar despesa já aprovada. | Anulação e reembolso mantêm origem e histórico. | PR-11 |
| RN-19 | Negação individual, conta desativada ou âmbito incompatível impedem acesso. | Não há bypass global de administrador para operações de gerente. | PR-12 |
| RN-20 | QR não concede acesso a dados de outros clientes nem a operações de staff. | Sessão expirada/revogada exige novo contexto autorizado. | PR-19 |
| RN-21 | Alteração de preço durante aprovação QR é comunicada antes da aceitação do cliente. | Não aprovar silenciosamente por valor superior ao enviado. | PR-19 |
| RN-22 | Reimpressão referencia a operação original e é identificada. | Resultado de impressão incerto exige consulta/reimpressão controlada, sem nova venda. | PR-15 |
| RN-23 | Publicação de playlist é por TV, em versão completa e validada. | Falha de transferência preserva última versão válida. | PR-15 |
| RN-24 | Relatórios explicitam período, fuso, filtro e significado do indicador. | Pendentes, cancelados e custos provisórios não se misturam silenciosamente. | PR-18 |

## Efeitos por evento

| Evento | Comercial/financeiro | Caixa | Stock |
| --- | --- | --- | --- |
| Pedido aprovado | Consumo em atendimento; ainda não é pagamento | Nenhum | Pode reservar; não consome ingredientes |
| Venda interna confirmada | Valor comercial e saldo a receber | Nenhum | Não consome ingredientes |
| Pagamento confirmado | Liquida saldo/apura crédito | Dinheiro: entrada líquida de troco; digital: registo separado | Nenhum |
| Confirmar preparação | Custo ligado à preparação | Nenhum | Consumo de ingredientes da parcela |
| Concluir fabrico para stock | Custo da produção atribuível ao produto bom | Nenhum | Entrada de produto bom, uma vez |
| Entregar produto stockável sem preparação | Expedição ligada à origem | Nenhum | Saída do produto acabado/bebida, não de ingredientes |
| Receber compra | Receção pode originar obrigação operacional | Nenhum | Entrada aceite |
| Desconto/devolução após venda | Ajustamento comercial autorizado | Só se existir reembolso efetivo | Só com decisão física de recuperação/entrada |

Entrega direta de bebida/produto acabado é uma ação de expedição, mesmo quando executada automaticamente no mesmo fluxo de checkout. A cadeia de origem deve impedir que o checkout e o KDS lancem a mesma saída.
