# ERP — gestão comercial e operacional

Versão 0.2. Âmbito e regras ST confirmados; pormenores redigidos como especificação proposta segundo PR-06 a PR-11 e PR-18. Pendências nas secções introdutórias referem-se à ratificação das soluções abaixo.

## Organização

| Área | Entradas | Resultado esperado | Dependências |
| --- | --- | --- | --- |
| Catálogo | Produtos, categorias, unidades e preços | Catálogo único para todas as interfaces | D-07 |
| Clientes e fornecedores | Identificação e contactos necessários | Cadastro partilhado e histórico | D-10, D-16 |
| Compras | Necessidade e pedido aprovado | Receção e movimentos rastreáveis | ST-08; D-09 |
| Inventário | Receções, transferências, consumos, contagens | Quantidade por local/lote e diferenças | ST-01 a ST-10 |
| Produção | Receita e quantidade planeada | Consumo e produto resultante | ST-03 a ST-06; D-06 |
| B2B | Cotação/encomenda por volume | Entrega e recebimento acompanhados | D-10 |
| Finanças | Vendas, recebimentos e despesas | Caixa, contas a receber e reconciliação | D-11 |
| Relatórios | Dados operacionais coerentes | Indicadores consultáveis | D-18 |

## Catálogo partilhado

Proposta: produto com código, nome, categoria, estado ativo/inativo, unidade e indicação de venda/stock/produção. Ingredientes e embalagens podem existir sem aparecer no menu. Produtos desativados deixam de ser oferecidos, preservando históricos.

Variantes, extras, unidades/conversões e preços por canal têm desenho proposto em ERP-01; condições B2B em ERP-08. Não associar automaticamente todo produto vendido a uma receita. Configuração comercial concreta será feita no cadastro autorizado.

## Compras

Confirmado ST-08: criar pedido, obter aprovação do gerente, receber mercadoria. Proposta: receção referencia o pedido e regista quantidade efetiva, local, lote e validade quando aplicável. Compra aprovada não aumenta stock antes da receção.

PR-09 aprovada com alteração em DEC-006. Cada compra é recebida integralmente, de uma vez. A receção incompleta aguarda resolução, sem confirmação parcial do stock disponível.

## Inventário

Locais separados: armazém, cozinha, bar e câmaras. Lotes e validade são requisitos. Ajustes e desperdícios exigem motivo e gerente. Inventário físico compara contagem e sistema antes de aprovar diferenças.

Proposta: livro de movimentos com item, quantidade/unidade, local de origem/destino, lote, responsável, data e referência à operação. A transferência deve conservar a quantidade global; ajustamentos não devem ocultar consumos ou receções.

PR-07 aprovada para unidades, lotes e exceções de falta. PR-08 aprovada com alteração em DEC-006. O custo usa o preço de compra do lote efetivamente consumido.

## Receitas e produção

Confirmados: composição completa, quantidades, unidades, perdas e custos; produção sob pedido ou programada; consumo na confirmação da preparação/produção.

Proposta: identificar a versão da receita usada, quantidade prevista/real, ingredientes e rendimentos. A venda de produto já produzido não repete o consumo dos seus ingredientes (CT-02). Preparação sob pedido e fabrico para stock precisam de fluxos próprios.

PR-06 aprovada com a distinção entre ingrediente já usado e ainda não usado no cancelamento. Aplicam-se ST-04 e ST-09.

## B2B

Objetivo confirmado: gerir encomendas por volume para empresas e particulares. Exemplo de dimensão: 1.000 pães ou 200 hambúrgueres; não são limites do sistema.

PR-10 aprovada. A cotação fixa as condições, a produção é criada explicitamente e o sinal é alocado às vendas por entregar, sem percentagem obrigatória.

## Finanças e relatórios

Proposta: registos operacionais alimentam recebimentos e saldos, sem lançamento duplicado (CT-04). Separar receita comercial, entrada de dinheiro, pagamento pendente e crédito. Registar despesas com categoria, motivo, autor e comprovativo quando exigido.

PR-11 e PR-18 aprovadas para o financeiro operacional e relatórios. O custo usado na margem segue os lotes efetivamente consumidos, conforme PR-08.

Aceitação: AC-07 a AC-09 e AC-14 a AC-16. Pendências principais: D-06 a D-11 e D-18.

## ERP-01 — Catálogo e unidades

Campos do produto: código único por estabelecimento, nome, descrição, categoria, unidade base, tipo operacional, ativo, vendável, preço/canal, controla stock, controla lote, exige validade, preparado sob pedido, produzido para stock, imagem e disponibilidade por canal. Flags devem ser validadas como combinação, não escolhidas livremente sem coerência.

Tipos propostos: serviço sem stock; produto acabado revendido; ingrediente/material; produto preparado sob pedido; produto fabricado para stock. Um produto preparado sob pedido consome receita, não reduz simultaneamente um saldo fictício do mesmo prato. Produto fabricado para stock tem saída do produto acabado na entrega; ingredientes já foram consumidos na produção.

Unidades: kg, L e un como bases; g e ml como conversões exatas; caixa/pacote só com fator específico do produto. Conversão kg→L depende de regra específica validada, não usar fator universal. Fator é positivo e versionado quando usado em operação. Quantidades até seis casas; un indivisível rejeita fração.

Extras: opção de grupo, quantidade mínima/máxima, obrigatoriedade, preço e efeito de ingredientes. Exemplo conceptual: extra de queijo acrescenta preço e componente; «sem cebola» remove componente se receita permitir, sem desconto implícito. Texto livre não é instrução automática de stock. Alteração de composição deve existir na versão produzida.

Categorias desativadas não apagam produtos. Código de barras opcional e único quando usado. Preços alterados por gerente/administrador, com vigência e histórico. Pedidos já aceites preservam preço; itens novos usam preço vigente; QR pendente com preço alterado volta ao cliente para revisão.

## ERP-02 — Clientes e fornecedores

Cliente: tipo particular/empresa, nome, código, contactos necessários, morada quando delivery, identificação fiscal se exigida, estado, responsável comercial e condições de crédito explícitas. Consumidor não identificado pode comprar no POS se permitido pelo processo fiscal; não pode receber crédito na proposta.

Fornecedor: nome, código, contacto, identificação fiscal quando aplicável, moeda suportada, condições de pagamento e ativo. Versão inicial financeira em MZN; outras moedas não são implicitamente convertidas.

Duplicados: avisar por identificador fiscal/contacto normalizado, mas não fundir automaticamente. Fusão, se posteriormente suportada, preserva referências e auditoria. Desativar impede novas operações, mantendo consulta e liquidação de operações anteriores autorizadas.

## ERP-03 — Pedido de compra e receção integral

Pedido: fornecedor, local previsto, itens, unidade de compra, fator de conversão, quantidades, custo unitário, descontos, custos adicionais, previsão, motivo e responsável. Estados: rascunho, submetido, aprovado, recebido ou cancelado. Divergências de entrega ficam registadas para resolução.

Stock cria o pedido e submete. O gerente aprova a versão. Receber exige todas as quantidades dessa versão numa única entrega. Alterar um pedido aprovado exige nova aprovação antes de confirmar a receção.

A receção regista documento de origem, quantidades conferidas, custo, lote, validade e local. A confirmação exige igualdade entre as quantidades aceites e todas as linhas aprovadas. Falta, excesso ou alteração de custo gera divergência. Receção, lotes, custos e movimentos são confirmados atomicamente após resolução.

Uma entrega incompleta fica por resolver. O responsável regista o que chegou e contacta o fornecedor. A compra só é marcada como recebida após conferência integral da entrega autorizada. O registo da divergência não disponibiliza quantidades parciais para consumo.

Pagamento ao fornecedor é independente da receção. A obrigação identifica o fornecedor, o documento e a compra. A referência do documento evita obrigações duplicadas. Uma correção ou devolução referencia a receção integral original.

Devolução: selecionar receção/lote e quantidade recuperável, motivo e gerente. Saída física e crédito do fornecedor são eventos separados. Limitar devolução ao recebido líquido de devoluções, e à quantidade física recuperável; matéria-prima já consumida não reaparece para ser devolvida.

## ERP-04 — Livro de stock, locais e lotes

Movimento contém item, local, lote quando aplicável, quantidade com sinal, unidade base, custo aplicado/provisório, origem, versão, autor, instante e eventual reversão. Saldo materializado deve ser reconciliável com a soma dos movimentos; não permitir edição direta de saldo.

Disponível = físico utilizável − reservas ativas. Quarentena/vencido não entram no utilizável. A regra de seleção é validade mais próxima primeiro, com desempate pela receção; lote sem validade permitida fica depois dos lotes datados. Esta seleção é proposta operacional, não método de custeio.

Transferência imediata no mesmo estabelecimento: débito origem e crédito destino na mesma transação, pelo mesmo custo de origem. Se houver etapa de transporte, usar local «em trânsito» com expedição e receção separadas, mantendo responsabilidade; não fingir receção no destino.

Stock negativo autorizado: tentar alocar lotes utilizáveis; falta residual vai para saldo de exceção, explicitamente negativo e com origem/gerente. Não inventar lote físico ou validade. O consumo fica registado, mas custo é provisório. Responsável de stock regulariza por receção omitida, erro de contagem ou ajuste aprovado; regularização explica causa e resolve custo, não apaga a falta histórica.

Lote vencido: bloquear expedição/consumo normal; gerar alerta e encaminhar avaliação/desperdício. Autorização de stock insuficiente não transforma produto vencido em consumível. Relatório lista quantidade bloqueada separada da disponível.

## ERP-05 — Inventário físico e ajustes

Criar contagem por local e âmbito de produtos/lotes. Proposta: congelar movimentos apenas do âmbito contado durante uma janela curta autorizada; operações fora desse âmbito continuam. Mostrar «em contagem» nos fluxos afetados. Não comparar contagem antiga a saldo novo sem conciliar movimentos.

Contador introduz quantidades sem ver saldo esperado; submete. Sistema calcula diferenças contra snapshot de corte. Gerente solicita recontagem ou aprova ajustes com motivo. Ajuste cria movimento e custo conforme política, nunca substitui a tabela de saldos.

Um ciclo aprovado não pode ser aprovado novamente. Reabrir exige nova contagem vinculada. Exportação inclui âmbito, corte, contado, diferença, responsável e aprovação. Importação de contagem faz pré-visualização/validação antes de gravar.

## ERP-06 — Receitas, preparação e produção

Receita: produto resultante, versão, rendimento base, unidade, componentes, quantidade bruta/útil e perda, opções/substituições permitidas, vigência e estado. Não permitir ciclos de composição. Sub-receita pode ser componente preparado para stock ou cálculo expandido, mas a estratégia deve ser explícita por produto para evitar consumir ambos.

Convenção proposta: se receita informa quantidade útil e perda percentual p, bruto = útil / (1 − p), com 0 ≤ p < 1. Se já informa bruto, não aplicar perda outra vez. Quantidade necessária = bruto por lote × quantidade a produzir / rendimento base. Arredondar ao nível permitido pela unidade, registando resíduo/perda.

Preparação sob pedido: parcela com quantidade, versão de receita, extras e responsável. «Confirmar preparação» aloca lotes e lança ingredientes. «Pronto» marca resultado; entrega não volta a consumir. Quantidade parcialmente pronta pode produzir estados derivados; cada parcela tem identificador único.

Produção programada para stock: planear ordem → validar disponibilidade/reservar → confirmar parcela/consumir → concluir parcela com quantidade boa e perdas → dar entrada de produto acabado/lote/validade. A etapa de trabalho em curso mantém custo consumido até conclusão ou desperdício aprovado. Custos não desaparecem se ordem for cancelada.

Substituição de ingrediente exige componente alternativo aprovado na receita ou gerente com motivo; guardar composição efetiva e custo. Não alterar receita mestra retroativamente. Produto estragado após fabrico é desperdício de produto acabado, não novo desperdício dos mesmos ingredientes.

No cancelamento, registar por parcela os ingredientes ainda intactos e os já utilizados. Sem baixa prévia, libertar apenas as reservas. Uma baixa já lançada para material intacto exige correção vinculada e aprovada. Para o material usado, conservar o consumo e indicar o destino real. A classificação como desperdício exige perda efetiva, motivo e gerente.

## ERP-07 — Custeio pelo lote consumido

PR-08 aprovada com alteração em DEC-006. Cada lote conserva o preço de compra da sua origem. Uma saída identifica lote e quantidade e aplica esse custo. Se utilizar vários lotes, o custo total é a soma de quantidade utilizada × custo unitário de cada lote. Transferências preservam essas origens e custos.

Detalhe técnico proposto para preservar essa regra: quando duas compras usam o mesmo código de lote do fornecedor com preços diferentes, guardar origens de custo por linha de receção. A saída identifica a origem utilizada. Para produto fabricado, o custo do lote resulta dos ingredientes efetivamente consumidos e dos custos adicionais autorizados.

Exemplo de ensaio: lote A com 10 unidades a 100,00 MZN e lote B com 10 a 120,00 MZN. Consumir 2 unidades de A e 1 de B custa 320,00 MZN. Restam 8 de A e 9 de B, com valor total de 1.880,00 MZN.

Custos adicionais são alocados explicitamente por valor/quantidade conforme configuração escolhida e registada na compra; não alternar método silenciosamente. Custo de produção inclui componentes consumidos e custos adicionais autorizados; mão de obra/energia não são inferidas.

Uma saída sem lote/custo conhecido fica provisória e vinculada a um caso de regularização. Quando a origem é comprovada, a correção identifica o lote e o custo aplicável e mantém histórico. Ajustes em períodos fechados seguem autorização financeira explícita.

## ERP-08 — B2B, cotações e crédito

Cotação: cliente identificado, versão, produtos/quantidades, tabela ou preço negociado, desconto autorizado, condições, validade, previsão de entrega e observações. Totais calculados no servidor. Guardar aceite e versão; aceite de versão expirada exige renovação explícita.

Ao aceitar, criar encomenda uma vez, com quantidades e condições. Gerar ordem de produção é ação explícita que mostra quantidades ainda não planeadas e produção existente. Nova execução só gera o remanescente. Reserva compromete disponível; não consome ingredientes nem entrega produtos.

Sinal: valor definido por encomenda, sem percentagem automática. Recebimento confirmado gera crédito do cliente ligado à encomenda. Quando uma venda de parcela é confirmada, alocar parte desse crédito; não lançar novo recebimento. Cliente pode ter crédito não alocado, apresentado separadamente de receita de venda.

Crédito: por cliente, limite em MZN, vencimento por documento e aprovador. Exposição proposta = saldos de vendas a crédito + encomendas autorizadas a crédito ainda não convertidas em venda. Ao converter encomenda em venda, substituir compromisso por saldo, não somar ambos. Bloquear concorrência na atualização da exposição. Adiantamento só reduz exposição da encomenda se reservado/alocado a ela.

Entrega parcial: selecionar quantidade pronta ainda não entregue; confirmar venda das quantidades quando aplicável, alocar sinal, receber saldo ou validar crédito, expedir com comprovativo interno. Registar quem entregou e recebedor/instante. Não transformar «produção pronta» em entrega realizada.

Cancelamento reduz só o remanescente não entregue; quantidades produzidas exigem destino, e sinal remanescente exige crédito/reembolso decidido. Não assumir que um sinal é perdido ou reembolsável por defeito; contrato específico precisa ser registado.

## ERP-09 — Financeiro operacional

Separar: venda interna, recebimento, alocação, reembolso, crédito/adiantamento, obrigação a fornecedor, despesa e pagamento de despesa. Cada linha tem origem e referência; reconciliação une evidência externa a recebimento já existente, sem criar outro.

Despesa: categoria, descrição, beneficiário, valor, vencimento, comprovativo quando disponível, solicitante e gerente aprovador. Aprovar despesa não a paga. Pagamento parcial reduz saldo da obrigação; se em dinheiro, exige sessão de caixa e movimento vinculado. Despesa aprovada não altera receita de vendas.

Reconciliação digital: importar/introduzir referência, conta recebedora, data e valor; comparar com pendentes e confirmados. Casos: correspondência exata, recebido sem venda, venda sem evidência, valor divergente e referência duplicada. Gerente resolve; nunca conciliar por igualdade de montante apenas.

Pagamento/reembolso efetivo tem estado próprio. Período fechado não aceita edição de registos; ajuste posterior referencia o original. Este módulo não apresenta balancete, lucro tributável ou conformidade contabilística sem uma fase própria validada.

Recebimentos/reembolsos de clientes são executados na interface de caixa por utilizador habilitado, em conformidade com PG-06; financeiro prepara reconciliação e consulta. Pagamento de fornecedor/despesa é uma saída operacional distinta: financeiro pode preparar/executar meio não monetário quando autorizado, mas saída física de dinheiro passa por caixa aberto. Esta distinção de âmbito é proposta e deve ser ratificada em PR-11.

## ERP-10 — Dicionário de indicadores

| Indicador | Fórmula/base proposta | Data de referência | Exclusões e alerta |
| --- | --- | --- | --- |
| Vendas líquidas | Soma de vendas internas confirmadas menos ajustes comerciais confirmados | Confirmação comercial/ajuste no período | Não contar rascunhos nem sinais como vendas |
| Recebimentos líquidos | Recebimentos confirmados menos reembolsos confirmados | Confirmação efetiva | Mostrar adiantamentos separados; excluir pendentes |
| Saldo por receber | Valor comercial líquido menos pagamentos líquidos alocados | Posição no instante/fim do período | Não deduzir pagamento pendente |
| Pendências digitais | Tentativas pendentes/indeterminadas com idade e responsável | Criação da tentativa | Não misturar com recebido |
| Diferença de caixa | Contado menos esperado | Fecho | Não ocultar com ajuste automático |
| Stock físico/disponível | Soma de movimentos; disponível desconta reservas/bloqueios | Posição com corte | Exibir negativo/quarentena/vencido separadamente |
| Valor de stock | Soma da quantidade remanescente × custo de cada origem de lote, conforme PR-08 | Corte | Identificar quantidades/custos provisórios separadamente |
| Compras recebidas | Valor das receções aceites líquido de devoluções | Receção/devolução | Separado de pedidos e pagamentos a fornecedor |
| Produção | Quantidade boa, perdas e consumos por ordem | Confirmação/conclusão | Distinguir planeado, em curso e concluído |
| Desperdício | Quantidade/custo de movimentos de desperdício | Movimento | Não contar duas vezes ingrediente e produto acabado |
| Margem de contribuição de produto | Venda líquida sem impostos parametrizados menos custo atribuível | Venda/ajuste | Não chamar lucro; indicar custo/imposto não validado |
| B2B em aberto | Quantidade encomendada menos entregue/cancelada, valor e vencimento | Posição | Não somar encomenda e venda correspondente como receita |

Filtros comuns: intervalo explícito, canal, operador, terminal, produto/categoria, local e cliente conforme permissão. Intervalos usam início inclusivo/fim exclusivo, apresentados em Maputo. Exportações refletem exatamente filtros e instante de geração; distinguir movimentos do período de posição acumulada.
