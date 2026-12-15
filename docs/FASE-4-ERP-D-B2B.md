# Fase 4 — ERP-D: clientes, crédito, cotações e encomendas B2B (15/12/2026)

Autorizado em DEC-012 («Avançar para ERP-D»). Implementa PR-10 e TS-45 a TS-47. Não inclui finanças/contas a receber completas (ERP-E), tabelas de preços por volume, reservas de stock nem documentos fiscais.

Migration aditiva `2026_12_15_070802_create_erp_b2b`. Aplicar com `artisan migrate` (nunca `migrate:fresh` numa base existente). Testada migrate → rollback → migrate.

## Clientes e crédito (`/erp/clientes`)

| Regra | Implementação |
| --- | --- |
| Registo | Código único, pessoa ou empresa, nome, contacto, NUIT e morada facultativos (`customers.manage`: caixa, financeiro, gerente) |
| Crédito desativado por omissão (PR-10) | Só o gerente (`credit.approve`) define limite em MZN e prazo (1–365 dias), confirmando com a própria palavra-passe; fica registado quem e quando aprovou |
| Exposição (RN-17) | Saldo das vendas a crédito por receber + valor por entregar das encomendas a crédito abertas, menos o sinal disponível de cada uma |
| Verificação do limite (TS-47) | Repete-se em cada compromisso: aceite de cotação a crédito e cada entrega a crédito. Se a exposição ficar acima do limite, a operação é recusada sem efeitos e a mensagem mostra o valor e o limite |

## Cotações (`/erp/b2b`, `b2b.manage`: gerente e financeiro)

| Passo | Regra |
| --- | --- |
| Rascunho | Cliente, pagamento (antes da entrega ou a crédito), validade, previsão de entrega, condições e linhas. Sem preço usa o preço do catálogo em vigor, que fica registado na linha |
| Emitir | Validade obrigatória e não anterior a hoje. Cotação a crédito exige crédito autorizado. Preço abaixo do catálogo exige autorização de quem pode alterar preços (`prices.change`), salvo se quem emite já o tiver |
| Versões | Emitida não muda: «Nova versão» cria o rascunho seguinte (COT-série/versão) e a emitida passa a «Substituída». Só se cria nova versão a partir da mais recente, para nunca haver duas versões vivas da mesma cotação. Depois de aceite não há novas versões |
| Aceite (TS-45) | Só uma versão emitida e dentro da validade, e só se nenhuma outra versão da série foi aceite; cria a encomenda uma única vez com as quantidades, preços e condições dessa versão. Uma segunda tentativa é recusada. Expirada → nova versão |
| Recusa | Regista o motivo; pode seguir-se nova versão |

## Encomendas (`/erp/b2b/encomendas/{id}`)

- Produção: ação explícita por linha (`production.manage`), nunca automática ao aceitar. Cria uma ordem de produção ERP-C para o que falta entregar menos o que já está planeado/produzido; só para produtos com «Controla stock» e receita em vigor.
- Cancelar o remanescente: só as quantidades ainda não entregues, com autorização do gerente (`sales.reverse.approve`). Estado final «Concluída» se algo foi entregue, senão «Cancelada». O sinal não alocado fica como crédito do cliente e é usado automaticamente na próxima entrega desse cliente.

## No POS (`/pos/b2b`, com caixa aberta no terminal)

| Operação | Regra |
| --- | --- |
| Receber sinal | Dinheiro entra na sessão de caixa como «recebimento de cliente»; digital fica pendente até confirmação com fonte independente (como os pagamentos). Um sinal digital ainda pendente aparece nas pendências do caixa e o fecho exige que o gerente o aceite; o resumo do fecho regista os sinais digitais confirmados e os pendentes. O sinal é crédito do cliente na encomenda, não receita (RN-16). Não pode exceder o valor por entregar menos o sinal já recebido |
| Registar entrega (TS-46) | Quantidades por linha (parciais permitidas). Gera uma venda interna ao preço da encomenda com arredondamento acumulado; aloca primeiro o sinal da encomenda e depois o crédito livre do cliente, uma só vez. Se não houver saldo, ou se a encomenda for a crédito (dentro do limite), a mercadoria sai logo; senão aguarda pagamento |
| Entregar após pagamento | O saldo recebe-se na página da venda (pagamentos normais); depois «Entregar mercadoria» com o nome de quem recebe |
| Stock | Na saída da mercadoria, se o stock automático estiver ativo: produtos com stock saem eles próprios, pratos com receita consomem ingredientes; faltas só com autorização do gerente (ERP-C) |

A venda a crédito mostra o vencimento (data da entrega + prazo do cliente) na página da venda e no cliente; vencidas aparecem destacadas.

## Verificação

Testes: `ErpB2bTest` (6 testes: série de versões aceite uma só vez; sinal digital pendente no fecho do caixa; aceite único, expiração, versões e preço especial autorizado; sinal em dinheiro alocado uma vez a entrega parcial, saldo pago e entrega, sinal digital pendente/confirmado, cancelamento do remanescente com sinal como crédito livre usado depois; limite de crédito verificado no aceite e em cada entrega; produção explícita e acesso às páginas).

## Revisão (15/12/2026)

A revisão do código encontrou e corrigiu dois problemas, cada um com teste:

1. Uma versão recusada antiga podia gerar nova versão enquanto outra estava emitida, deixando duas versões aceitáveis da mesma cotação, e portanto duas encomendas (violava TS-45). Agora só a versão mais recente gera nova versão, e o aceite confirma que nenhuma versão da série foi aceite.
2. Sinais digitais pendentes não entravam nas pendências do fecho do caixa. Agora entram, como os pagamentos digitais.

Percurso no navegador (cliente → crédito → cotação → aceite → sinal de 1000 MZN → entrega de 4 pratos → saldo de 400 MZN → saída da mercadoria) sem erros.

## Limites

- Sinal não alocado fica como crédito do cliente; desde o ERP-E pode ser devolvido no POS → «Saídas de caixa» com autorização do gerente.
- Correções/reembolsos de vendas B2B estão bloqueados (o sinal alocado não tem reembolso automático).
- Sem reservas de stock para encomendas (CT-03): o saldo continua disponível para outras vendas até à saída.
- Sem tabelas de preço por volume nem descontos por cliente: o preço especial é por linha de cotação, autorizado.
- Recebimentos de vendas a crédito usam os pagamentos normais do POS; contas a receber, lembretes e juros de mora não existem.
- Cancelar o remanescente não cancela as ordens de produção já geradas para a encomenda: o produzido entra em stock; a ordem cancela-se na Produção se já não for precisa.
