# Fase 3 — POS de balcão, primeiro incremento

Entrega local de **12/12/2026**, autorizada por «agora inicia a fase 3, POS» e pelos pedidos de continuação. DEC-009. **A fase 3 está em curso; este relatório não declara o POS completo.**

## Funcionalidades disponíveis

| Área | Implementação |
| --- | --- |
| Catálogo partilhado | Categorias; criação/edição/desativação de produtos; habilitação POS; unidades un/kg/L; preços versionados com permissão própria |
| Terminal | Vínculo do navegador autenticado com credencial POS emitida no ADM; revogação/rotação invalida o vínculo |
| Abertura | Fundo em MZN; gerente reautentica; uma sessão ativa por terminal e operador |
| Pedido de balcão | Criar/retomar rascunho; pesquisar produtos; adicionar, editar/remover linhas; observações; preços calculados no servidor |
| Venda interna | Confirmar todo o pedido antes de pagar; snapshot de quantidades, nomes, unidades e preços; retomar venda já confirmada |
| Dinheiro | Parciais, entregue, aplicado e troco separados; só o líquido entra no caixa |
| Digitais manuais | M-Pesa, e-Mola e cartão; conta recebedora cadastrada; referência única normalizada; operador verifica fonte independente no POS |
| Mistos e pendentes | Pendentes não reduzem saldo; confirmação posterior; excedente digital preservado como divergência sem dupla liquidação |
| Movimentos | Sangria/suprimento autorizados pelo gerente, com motivo e origem/destino |
| Fecho | Contagem cega; bloqueio de movimentos; conferência de diferenças; recontagem autorizada; aceitação explícita de digitais pendentes |
| Histórico | Fecho congelado; confirmação posterior conserva sessão de origem e identifica sessão da verificação; auditoria das operações |

Rotas: `/pos`, `/pos/catalogo`, `/pos/caixa`, `/pos/pedidos/{id}`, `/pos/vendas/{id}`, `/pos/pendentes` e `/pos/fechos/{id}`.

## Integridade e opções técnicas

A referência de negócio continua a ser [03](03-REGRAS-DE-NEGOCIO.md). Aplicam-se as políticas pertinentes ao balcão, sem substituir partes ainda por implementar.

- Identidade autenticada determina estabelecimento/operador. Terminal vem do vínculo na sessão, verificado contra a credencial ativa em cada operação.
- Permissões são reavaliadas no servidor dentro da transação. Administrador sem competência de gerente não autoriza abertura/fecho. Autoaprovação exige também competência de executor e fica identificada.
- Aprovação síncrona inclui operação, alvo, versão/valores, motivo, solicitante, gerente e instante. É criada e consumida junto do efeito; não há aprovação genérica reutilizável.
- Cada comando tem UUID: mesma intenção/conteúdo devolve resultado guardado; chave reutilizada com conteúdo diferente devolve conflito. A chave não substitui autorização.
- Escritas POS bloqueiam primeiro o estabelecimento. A implementação conservadora serializa comandos do restaurante. Capacidade para quatro equipamentos físicos ainda requer medição.
- Unicidade MySQL impede sessões ativas duplicadas, duas vendas do mesmo pedido, linha vendida duas vezes e referência digital reutilizada na mesma conta.
- Dinheiro final é inteiro em centavos. Quantidades/preços são decimais exatos; multiplicação usa Brick Math. Arredondamento de ensaio: metade para cima por linha, conforme hipótese técnica de 13; não representa validação fiscal.
- Produtos por unidade exigem quantidade inteira; kg/L aceitam até seis casas. Limites de ensaio: 100 linhas por pedido, seis dígitos inteiros por quantidade/preço unitário e total até 999 999 999 999,99 MZN. Escala/overflow inválidos são recusados, nunca truncados.
- Mudança do catálogo exige revisão explícita do rascunho. Venda confirmada conserva preços/linhas.
- Falha de auditoria reverte efeitos. Credenciais/passwords não entram no resultado guardado, auditoria ou dados antigos do formulário.
- CSS/JS são locais. Não existe confirmação fictícia no navegador quando servidor/LAN falham.

Estas escolhas técnicas descrevem o código; não são novas decisões comerciais atribuídas ao utilizador.

## Evidência

**71 testes / 551 asserções passaram em MySQL**: 51 anteriores, 17 novos de fluxo/segurança e três testes com processos e ligações independentes. Build Vite e formatação PHP passaram.

Cobertura nova: gerente/autoaprovação, limite de reautenticação, vínculo/revogação do terminal, âmbito por estabelecimento, preço adulterado/desatualizado, snapshots, quantidades/escala, troco/mistos, pendentes, referência duplicada, excedente digital, versões/repetição, contagem cega/recontagem, fecho e confirmação posterior. Falha simulada de auditoria prova rollback da venda/linhas.

Concorrência real:
1. Dois operadores abrem o mesmo terminal: uma sessão, um fundo, uma aprovação.
2. Dois caixas confirmam dois recebimentos externos de 600,00 para venda de 600,00: uma liquidação e uma divergência preservada.
3. Dois processos repetem a mesma intenção de dinheiro: um pagamento e um movimento líquido.

Navegador, exclusivamente em `restaurante_test`: entrada, vínculo POS, abertura autorizada, pedido, venda de 650,00, digital pendente de 500,00, confirmação, dinheiro entregue 200,00/aplicado 150,00/troco 50,00 e saldo zero. Fecho: fundo 1 000,00 + dinheiro líquido 150,00 = esperado/contado 1 150,00; digital separado de 500,00. Sessão encerrada, servidor temporário parado e base isolada reconstruída sem contas temporárias.

Migrations aplicadas à base de desenvolvimento sem apagar dados: seis migrations. Nenhum funcionário, produto ou venda demonstrativa foi criado nessa base por esta entrega.

## Segundo incremento — correções e reembolsos (12–14/12/2026)

Iniciado no Codex em 12/12/2026 e verificado em 14/12/2026. Migration aditiva `2026_12_12_073004_add_pos_corrections_and_refunds`.

| Área | Implementação |
| --- | --- |
| Descontos | Valor ou percentagem sobre o rascunho, com aprovação do gerente; distribuição exata por linha em centavos; editar linhas retira o desconto e exige nova aprovação; autoridade revogada bloqueia a confirmação |
| Devolução parcial | Quantidade de uma linha vendida; limites acumulados por linha; estado físico «Ainda não usado» / «Já usado» com destino obrigatório no segundo caso |
| Cancelamento | Todas as quantidades ainda não corrigidas; venda original e linhas conservadas; venda não paga não gera reembolso |
| Rejeição de recebimento | Digital pendente rejeitado com aprovação; referência conservada; nunca origina reembolso |
| Reembolso em dinheiro | Só sobre crédito realmente recebido, a partir do recebimento de origem; confirmação de entrega ao cliente; saída de dinheiro uma única vez |
| Reembolso digital | Pedido reserva o crédito até confirmação com referência única e evidência; anulação liberta a reserva; reembolso confirmado não pode ser anulado; aprovador revogado exige reautorização |
| Divergências | Excedente digital pode ser devolvido com autorização, sem alterar a alocação da venda |
| Fecho | Reembolso após fecho não altera o snapshot congelado |

Estas correções são comerciais: não movimentam stock nem registam desperdício automaticamente (stock pertence ao ERP).

**Evidência (14/12/2026): 89 testes / 802 asserções em MySQL**, incluindo 16 testes de correções e quatro de concorrência com processos independentes. Dois caixas não conseguem reembolsar o mesmo recebimento duas vezes e a repetição concorrente do mesmo reembolso gera uma única saída de dinheiro.

Navegador, com base local de ensaio: venda de 3 × 350,00 paga em dinheiro (entregue 1 100,00, troco 50,00), devolução parcial de 1 unidade «Ainda não usado» e reembolso em dinheiro de 350,00 (líquido 700,00, saldo 0); venda de 200,00 em M-Pesa confirmada, cancelamento «Já usado» com destino, reembolso digital reservado e confirmado com referência própria. Sem erros na consola.

Correção de portabilidade: a validação de valores (`App\Support\Money::decimal`) tinha um espaço dentro do quantificador da expressão regular. PCRE2 ≥ 10.43 (PHP para Windows) aceita-o, mas PCRE2 10.42 (Ubuntu 24.04/Debian 12) recusava todos os montantes. Corrigido; relevante para o servidor do restaurante.

## Terceiro incremento — POS-F mesas e divisão de conta (14/12/2026)

Migration aditiva `2026_12_14_133703_create_pos_table_service`: `service_accounts` (atendimento), `service_account_tables` (uma associação ativa por mesa, por coluna gerada única), `service_items` (consumo com preço aceite e quantidades vendida/cancelada/transferida) e `service_item_cancellations`. `sales` e `sale_lines` passam a aceitar origem em atendimento (`service_account_id`, `service_item_id`); vendas de balcão não mudam.

| Área | Implementação |
| --- | --- |
| Mesas | Ecrã `/pos/mesas` por salão: livre/ocupada derivada, valor por cobrar; abrir atendimento com uma ou várias mesas e número de pessoas informativo |
| Juntar/libertar | Juntar mesa livre ao atendimento; libertar mantém pelo menos uma mesa; libertar não apaga consumo, vendas nem pagamentos |
| Consumo | Adicionar produtos ao atendimento sem caixa aberto; preço e versões fixados no pedido; observação; limite de 200 itens |
| Cancelar item não vendido | Gerente com `sales.reverse.approve`, motivo, quantidade e estado físico «Ainda não usado» / «Já usado» com destino |
| Transferir | Quantidades não vendidas para outro atendimento aberto; aprovação com `orders.transfer` e motivo; a cópia conserva preço e aponta para a origem |
| Juntar atendimentos | Move mesas e itens por resolver; o atendimento de origem fica `merged` e tem de estar liquidado; vendas/pagamentos não são copiados |
| Dividir por itens | Cobrar quantidades selecionadas cria uma venda; RN-01: soma vendida/cancelada/transferida nunca excede o pedido (CHECK MySQL); arredondamento cumulativo conserva o preço total |
| Dividir por pessoas | Na venda, saldo ÷ N com cêntimos restantes nas primeiras parcelas (100,00 / 3 → 33,34 + 33,33 + 33,33); cada parcela é um pagamento normal |
| Encerrar | Exige itens resolvidos, vendas liquidadas, nenhum digital pendente, divergência ou reembolso por concluir; liberta as mesas |

As vendas de mesa reutilizam pagamentos, confirmação digital, correções, reembolsos e fecho de caixa. O atendimento não pertence à sessão de caixa: pode atravessar turnos; a venda pertence à sessão de quem cobra.

**Evidência (14/12/2026): 103 testes / 989 asserções em MySQL** (Linux: 102/103, só falha a verificação de MySQL 8.4 deste ambiente). Novos: 10 testes funcionais (TS-18, TS-19, TS-31, ocupação, juntar/libertar, cancelamento, junção, encerramento com digital/reembolso, páginas) e três de concorrência com processos independentes: dois terminais a abrir a mesma mesa (uma abertura), dois caixas a cobrar os mesmos itens (uma venda) e repetição concorrente de transferência (move uma vez).

Navegador: Mesa 1 + Mesa 2 com 4 pessoas; 3 pratos e 4 sumos; 1 sumo transferido para a Mesa 3; 1 prato cancelado «Ainda não usado»; cobrança de 1 000,00 dividida em 333,34 + 333,33 + 333,33 em dinheiro; encerramento liberta as mesas 1 e 2 e a Mesa 3 mantém 100,00 por cobrar. Sem erros na consola nem respostas 5xx.

Limites deste incremento: sem desconto em atendimento; sem passagem a crédito no encerramento; nada é enviado à cozinha (POS-G); o garçom ainda não tem acesso ao POS (`cash.read`), pelo que a operação de mesa é feita pelo caixa até ao MVL-A; cancelamentos não movimentam stock.

## Quarto incremento — POS-G cozinha (KDS) (14/12/2026)

Migration aditiva `2026_12_14_140607_create_pos_kitchen_tickets`: `kitchen_tickets` (pedido de cozinha numerado por restaurante, com rótulo das mesas no envio, estado, versão e quem/quando/em que ecrã mudou cada estado) e `kitchen_ticket_lines` (parcelas de itens de mesa, com quantidades canceladas e transferidas). `service_items.sent_quantity` guarda o que já foi enviado; `service_item_cancellations.sent_quantity` regista quanto do cancelamento já estava na cozinha. CHECK MySQL: enviado + cancelado + transferido nunca excede o pedido.

| Área | Implementação |
| --- | --- |
| Enviar | No atendimento, «Enviar para a cozinha» cria um pedido com as quantidades por enviar (por defeito, todas); 0 deixa itens fora da cozinha (por exemplo, bebidas do balcão). Reenviar não duplica: só o que falta enviar |
| Ecrã KDS | `/cozinha`, permissão `kitchen.prepare` (perfil Cozinha) e credencial de dispositivo KDS emitida no ADM, separada do POS. Três colunas (por preparar, em preparação, pronto), ordem por hora de envio, mesa, quantidades, observações e minutos. Atualiza a cada 10 s sem recarregar |
| Estados | «Confirmar preparação» (por preparar → em preparação) e «Pronto» no KDS; «Confirmar entrega à mesa» no POS (`orders.create`). Cada ação regista funcionário, ecrã e hora; o KDS não mexe em vendas nem pagamentos |
| Dois cozinheiros | O mesmo pedido iniciado em simultâneo: um regista, o outro recebe conflito sem efeitos (versão do pedido); repetição da mesma tentativa devolve o mesmo resultado |
| Som | Um sinal por evento novo (pedido novo ou cancelamento), nunca por atualização. O som é ligado em cada ecrã com «Ativar som» (regra dos navegadores) e há «Testar som»; a informação continua visível sem som |
| Cancelar enviado | Cancela primeiro o que ainda não foi enviado; o resto sai das parcelas da cozinha (primeiro as por preparar e mais recentes). RN-09: a parcela fica riscada como «Cancelado», não é apagada; um pedido sem nada por preparar passa a cancelado e aparece 30 min em «Cancelados — não preparar» |
| Transferir enviado | A parte já enviada continua no mesmo pedido da cozinha, numa linha nova «Transferido para Mesa X» ligada ao item de destino; juntar atendimentos segue a mesma regra |
| Encerrar | O atendimento só encerra quando os pedidos de cozinha dos seus itens estão entregues ou cancelados. Pagar não equivale a servir |
| Mesas | O mapa de mesas mostra «N pronto(s) na cozinha» |

**Evidência (14/12/2026): 108 testes / 1 113 asserções em MySQL** (Linux: 107/108, só falha a verificação de MySQL 8.4 deste ambiente). Novos: 4 testes funcionais (`PosKitchenTest`: envio único e estados até ao encerramento, separação de acessos POS/KDS e credencial revogada, cancelamento depois do envio com histórico, transferência de itens já enviados) e um de concorrência com processos independentes (dois cozinheiros a iniciar o mesmo pedido: um 200 e um 409).

Navegador (POS 1366×900 e KDS 1920×1080 em simultâneo): 2 pratos «Sem cebola» enviados e o sumo deixado fora; vinculação do KDS; segundo envio aparece no KDS sem recarregar; preparação e pronto sem perder o som ligado; versão antiga recusada com mensagem; «1 pronto na cozinha» no mapa; entrega confirmada no POS; prato cancelado depois do envio aparece como «não preparar». Sem erros na consola além do 409 provocado de propósito, e sem respostas 5xx.

Limites deste incremento: **nenhum ingrediente é descontado** — «Confirmar preparação» só muda o estado até existir stock/receitas (ERP-B/ERP-C, PR-06); a escolha «Já usado/Ainda não usado» fica registada para essa altura. O pedido avança inteiro (não há estados por linha nem «pronto parcial»). Sem impressão de cozinha nem fila offline local (POS-H/D-15). O balcão (venda direta) não envia à cozinha. O garçom continua sem acesso ao POS até ao MVL-A; a entrega é confirmada por quem tem POS.

## Quinto incremento — POS-H takeaway e entregas (14/12/2026)

Migration aditiva `2026_12_14_150636_add_pos_takeaway_delivery`: `delivery_zones` (zona e taxa, geridas no ADM em «Zonas de entrega»); `service_accounts` ganha canal (`table`/`takeaway`/`delivery`), dados do cliente, previsão, responsável pela entrega e estado de saída; `service_items.kind` distingue a taxa de entrega (linha sem produto nem stock); `sale_lines.product_id` passa a opcional; o cancelamento de um pedido inteiro regista vários itens no mesmo comando.

| Área | Implementação (PR-14) |
| --- | --- |
| Ecrã | `/pos/takeaway`: pedidos em curso com referência (T-…/E-…), cliente, previsão, estado e valor por cobrar; concluídos do dia; criação de takeaway e de entrega |
| Takeaway | Nome obrigatório, contacto facultativo, previsão (hora de hoje), instruções. Estados: recebido → em preparação → pronto (derivados da cozinha) → levantado ou cancelado |
| Entrega | Contacto, endereço e zona obrigatórios; taxa da zona como linha própria; responsável e instruções. Estados: recebido → em preparação → pronto → expedido → entregue, falhou ou cancelado. A morada não aparece no KDS |
| Itens, cozinha e cobrança | Iguais às mesas: adicionar, enviar à cozinha, cobrar, pagar, corrigir e reembolsar. Juntar mesas, transferir e juntar atendimentos ficam só para mesas |
| Levantar / expedir | Exige tudo cobrado e **pago** (cobrança na entrega desativada, PR-14), nada por preparar na cozinha; os pedidos de cozinha prontos passam a entregues. Regista quem e quando |
| Mudar zona | Antes de cobrar a taxa: a taxa antiga fica cancelada no histórico e entra a da nova zona. Depois de cobrada: recusa, corrigir pela venda |
| Falhou | Regista o motivo e encerra; **não** devolve dinheiro nem repõe stock — a devolução faz-se na venda |
| Cancelar pedido | Gerente com `sales.reverse.approve`, motivo e uso físico; cancela o que não foi cobrado, incluindo a cozinha. Se houver valores cobrados, exige primeiro devolução e reembolso |

Testes: `PosChannelsTest` (5 testes: takeaway completo com cozinha, entrega com zonas/taxa/pagamento antes da saída, entrega falhada sem reembolso automático, cancelamento com aprovação e recusa quando há dinheiro recebido, zonas no ADM). Suíte: 113 testes / 1 204 asserções em MySQL (Linux: 112/113, só a verificação de MySQL 8.4). Navegador: takeaway T-1 pago, levantamento recusado antes da cozinha, KDS, levantamento; entrega E-2 com taxa de 150,00, saída com responsável e entrega confirmada; sem respostas 5xx.

## Sexto incremento — POS-H comprovativos e impressão (14/12/2026)

Migration aditiva `2026_12_14_151457_create_pos_print_jobs`: `print_jobs` guarda cada cópia (documento, número da cópia, original/reimpressão, estado, motivo, quem pediu, em que dispositivo, quem registou o resultado).

| Área | Implementação (PR-15, RN-22, TS-53) |
| --- | --- |
| Comprovativo da venda | Na venda, «Imprimir comprovativo» abre uma página de 80 mm (estabelecimento, venda, operador, origem, linhas, desconto, correções, total, pagamentos confirmados com entregue/troco, reembolsado, saldo) com a menção **«Comprovativo interno — não é fatura nem documento fiscal»** (PG-10/D-16 por validar) |
| Pedido de cozinha | No KDS, «Imprimir» por cartão, num separador novo para o ecrã continuar a funcionar; o cartão mostra «Impressão: não saiu / resultado incerto» |
| Resultado | Depois de imprimir, o operador indica «Saiu», «Não saiu» ou «Não sei». Com uma cópia por confirmar ou incerta não se pode imprimir outra: verifica-se o papel primeiro |
| Original e reimpressão | Enquanto nenhuma cópia saiu, a próxima continua «Original». Depois de uma cópia impressa, as seguintes são «REIMPRESSÃO N.º n», com motivo obrigatório e referência ao original |
| Separação | O POS imprime comprovativos; o KDS imprime pedidos de cozinha. Imprimir nunca altera a venda, os pagamentos ou a cozinha |

Testes: `PosPrintingTest` (3). Suíte: 116 testes / 1 253 asserções em MySQL (Linux: 115/116, só a verificação de MySQL 8.4). Navegador: impressão aberta automaticamente uma vez, resultado registado, reimpressão marcada e pré-visualização de papel.

Limite: a impressão é feita pelo navegador do terminal. A fila local autenticada, a impressão automática na cozinha, a gaveta e os modelos de impressora dependem do ensaio físico (D-15, DEV-A, doc 19).

Atualização 15/12/2026 (DEV-A): com impressora configurada no ADM, as cópias passam pela fila local e o serviço de impressão; a impressão automática na cozinha existe. Gaveta e ensaio dos modelos continuam pendentes. Ver [DEV-A-IMPRESSAO.md](DEV-A-IMPRESSAO.md).

Atualização 22/12/2026 (DEC-026): a venda paga recebe a sua fatura e a gaveta abre com o dinheiro. Ver [FATURACAO.md](FATURACAO.md). Falta o ensaio físico.

## Sétimo incremento — POS-H lacunas finais: desconto em atendimento e transferência entre caixas (14/12/2026)

Migration aditiva `2026_12_14_152012_add_pos_cash_transfers`: `cash_movements.kind` aceita `transfer_out`, `transfer_in` e `transfer_return`; `cash_transfers` guarda a transferência (caixa de origem e de destino, valor, motivo, estado, quem pediu/resolveu e os comandos). Valor positivo e caixas diferentes são garantidos na base.

| Área | Implementação (POS-04, POS-05) |
| --- | --- |
| Desconto em mesa/takeaway/entrega | Ao cobrar, «Aplicar desconto» por valor ou percentagem, com gerente/administrador (`prices.change`, PG-07) e motivo. Não pode ser zero nem maior do que o total cobrado; é distribuído pelas linhas (`Money::allocate`) e fica na venda e no comprovativo |
| Transferência entre caixas | No caixa aberto, «Transferir para outro caixa»: destino, valor e motivo, com gerente (`cash.authorize`). O valor sai logo do caixa de origem (não pode exceder o esperado) e fica «Por aceitar» |
| Aceitar / recusar | Só o operador do caixa de destino resolve: «Contei e aceito» entra no destino; «Recusar» devolve o valor ao caixa de origem. As duas pernas partilham a referência da transferência |
| Fecho | Nenhum dos caixas pode ser contado enquanto houver uma transferência por resolver que o envolva |

Testes: `PosCashTransferAndDiscountTest` (2). Suíte: 118 testes / 1 289 asserções em MySQL (Linux: 117/118, só a verificação de MySQL 8.4).

## Estado do backlog e limites

| Incremento | Estado real |
| --- | --- |
| POS-A | Catálogo simples e rascunho implementados; variantes/extras/receitas ficam para catálogo completo |
| POS-B | Aprovação síncrona, abertura, sangria/suprimento; transferência entre caixas com aceitação no destino (POS-H) |
| POS-C | Venda integral do rascunho, dinheiro, troco, parciais/mistos; divisão por itens/pessoas implementada em POS-F para mesas |
| POS-D | Registo/confirmação manual, referência, pendências/divergências, rejeição e reembolso de divergências |
| POS-E | Fecho/recontagem, descontos, cancelamentos, devoluções parciais e reembolsos em dinheiro/digitais |
| POS-F | Mesas, juntar/libertar, transferências, junção de atendimentos, divisão por itens e por pessoas, encerramento |
| POS-G | Envio de itens de mesa, KDS com preparação/pronto, entrega no POS, cancelamento e transferência depois do envio; sem consumo de ingredientes (ERP) |
| POS-H | Takeaway e entregas por zonas, comprovativos e pedidos de cozinha impressos pelo navegador com original/reimpressão, desconto em atendimento, transferência entre caixas. Fila de impressão física pendente (DEV-A/D-15) |

**O âmbito POS-A a POS-H está implementado.** Continuam fora do POS, por dependerem de outras fases: stock e consumo de ingredientes (ERP-B/ERP-C), crédito de cliente (clientes no ERP), despesas, emissão fiscal (D-16), integração de pagamentos, fila de impressão física e gaveta (DEV-A/D-15), variantes/extras (catálogo completo), acesso do garçom e pedidos por QR (MVL), cloud. O rascunho de balcão não é enviado à cozinha; só itens de mesa. Observações não modelam extras nem alterações de ingredientes.

Divergências preservam recebimentos externos e podem ser devolvidas com autorização do gerente; **ainda não existe crédito de cliente**. Referências registadas não são apagadas para forçar reutilização. O responsável deve manter um único código por conta recebedora real; ainda não há editor da identidade de contas usadas.

Sessões pertencem ao operador. Não há substituição forçada do responsável ausente ou transferência de custódia. Recuperação de identidade/dispositivo usa os procedimentos administrativos existentes; não apagar sessões abertas para resolver bloqueios.

Próximo incremento proposto: ERP-B (stock), para ligar o consumo de ingredientes à confirmação de preparação, ou o ensaio físico de impressoras (D-15/DEV-A). A escolha é do responsável.

## Iniciar ensaio local

1. Criar o primeiro administrador com `scripts/criar-administrador.ps1`, escolhendo a palavra-passe. Não existe password padrão.
2. No ADM, criar gerente e operador com competências adequadas. Administrador não herda poderes de caixa/gerente.
3. Cadastrar POS e emitir credencial; criar categoria/produtos e preços por perfil competente. Gerente/financeiro cadastra contas recebedoras.
4. Entrar como operador em `/pos`, vincular credencial e solicitar abertura autorizada.
5. Executar o percurso de ensaio. Piloto real exige completar âmbito, stock, validação fiscal e equipamentos.

Arranque e testes: [AMBIENTE.md](AMBIENTE.md).

