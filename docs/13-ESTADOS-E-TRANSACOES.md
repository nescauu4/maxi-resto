# Estados, transições e transações

Versão 0.2 · Especificação técnica proposta, baseada nas PR. Documento canónico dos estados; listas introdutórias de outros documentos são resumos. O subconjunto implementado em 12/12/2026 está identificado no fim deste documento; as restantes transições são especificação futura.

## Convenções

Comando expressa intenção de uma pessoa; evento regista facto persistido. A ação valida ator, âmbito, estado, versão e aprovação antes dos efeitos. Estados derivados são calculados a partir de linhas/pagamentos, não editados livremente.

Cada transição bem-sucedida incrementa versão e regista instante/ator. Repetição idempotente devolve o resultado original. Transição inválida recusa sem efeitos parciais. Conflito de versão exige revisão do estado atual, não sobreposição automática.

## Sessão de caixa

| Origem | Comando | Destino | Condições/efeitos |
| --- | --- | --- | --- |
| Inexistente | Solicitar abertura | Pedido de aprovação | Sem sessão concorrente; nenhum dinheiro lançado |
| Pedido de aprovação | Autorizar e abrir | Aberta | Gerente; criar fundo/movimento e sessão atomicamente |
| Pedido de aprovação | Rejeitar | Rejeitada | Motivo; sem sessão aberta |
| Aberta | Iniciar contagem | Em fecho | Congelar movimentos de dinheiro na sessão |
| Em fecho | Rejeitar contagem | Aberta | Gerente; preservar tentativa de contagem |
| Em fecho | Autorizar fecho | Fechada | Congelar esperado/contado/diferença e pendências |
| Fechada | Conciliar digital posterior | Fechada | Evento de reconciliação ligado à sessão; não editar snapshot |

Estado «pedido de aprovação» pertence ao pedido, não a uma sessão já utilizável. Bloqueios de unicidade impedem sessões concorrentes. Falha do navegador durante fecho não liberta a sessão; retoma pelo servidor.

## Atendimento, mesa e pedidos

Atendimento: aberto → encerrado; encerramento pode ser reaberto apenas por nova operação autorizada que cria novo ciclo vinculado, não reescreve factos. Conta é vista financeira/consumo desse atendimento. Mesa é livre quando não há associação a atendimento ativo; ocupação é derivada.

| Origem do pedido | Ação | Resultado | Efeitos |
| --- | --- | --- | --- |
| Rascunho staff/POS | Confirmar envio | Aprovado | Guardar itens/preços; criar tarefas de cozinha aplicáveis |
| Rascunho cliente | Enviar | Pendente de aprovação | Guardar sessão/versão; nenhuma tarefa de cozinha |
| Pendente | Aprovar | Aprovado | Staff/caixa; preço/contexto válidos; criar tarefas uma vez |
| Pendente | Propor alteração | A aguardar cliente | Versão alternativa; sem cozinha |
| A aguardar cliente | Aceitar revisão | Pendente de aprovação | Nova versão aceite; revalidação final por staff |
| Pendente/aguardar cliente | Rejeitar/retirar | Rejeitado/retirado | Motivo quando funcionário rejeita; sem cobrança |
| Aprovado | Cancelar item | Aprovado com ajuste ou cancelado integralmente | Gerente/motivo; cozinha e efeitos físicos tratados |

Pedido pode conter itens em diferentes estados. «Em preparação», «pronto parcial» e «entregue parcial» no cabeçalho são derivados de parcelas. Não atualizar cabeçalho para pronto se ainda há quantidade ativa por preparar.

## Preparação e produção

| Entidade | Origem → destino | Ação | Efeito físico/custo |
| --- | --- | --- | --- |
| Parcela KDS | Por preparar → em preparação | Confirmar preparação | Consumir receita efetiva da parcela |
| Parcela KDS | Em preparação → pronta | Marcar pronta | Não repetir consumo |
| Parcela KDS | Pronta → entregue | Confirmar entrega | Sem ingredientes adicionais |
| Item stockável sem receita | Por expedir → entregue | Expedir | Saída do produto acabado/bebida, uma vez |
| Ordem para stock | Planeada → em curso | Confirmar primeira parcela | Consumo da parcela; custo em curso |
| Parcela de fabrico | Em curso → concluída | Registar bom/perda | Entrada de produto bom; custo distribuído e perdas identificadas |
| Ordem para stock | Em curso → concluída | Encerrar quantidades | Todas as parcelas e diferenças resolvidas |
| Qualquer origem ainda sem consumo | → cancelada | Cancelar | Libertar reserva, sem entrada artificial |
| Depois de uma baixa de ingredientes | → cancelada com tratamento | Cozinha indica «Ainda não usado» ou «Já usado» por quantidade | Intacto: correção aprovada vinculada à baixa. Usado: conservar consumo e avaliar destino. Só perda efetiva origina desperdício. |

Quantidade planeada, confirmada, boa, perdida e entregue são métricas distintas. Parcela tem sequência/UUID e não pode mudar de quantidade depois do consumo; correção cria parcela compensatória aprovada.

## Venda, pagamentos e correções

Venda interna tem estado documental rascunho/confirmada. Depois de confirmada não regressa a rascunho. Cancelada integralmente/parcialmente ajustada são projeções dos documentos de correção, não eliminação do original.

Situação de cobrança: não paga, parcialmente paga, liquidada ou crédito a devolver, calculada por valor comercial líquido e alocações líquidas. Pagamento pendente não altera cobrança. Uma venda pode estar confirmada e ainda não paga.

| Entidade | Origem → destino | Condições | Efeitos |
| --- | --- | --- | --- |
| Venda | Rascunho → confirmada | Porções disponíveis, versão e condições válidas | Snapshot comercial/saldo; porções ficam vinculadas |
| Tentativa digital | Nova → pendente | Referência/contexto registados | Nenhuma liquidação |
| Tentativa digital | Pendente → confirmada | Verificação independente, competência, unicidade | Recebimento, alocação e evento financeiro |
| Tentativa digital | Pendente → rejeitada | Evidência/motivo | Nenhum recebimento; saldo permanece |
| Tentativa digital | Pendente → em divergência | Valor/referência/estado não reconciliável | Caso a resolver, não sucesso |
| Dinheiro | Nova → confirmada | Caixa aberto, entregue/aplicado/troco válidos | Recebimento/alocação/movimento líquido |
| Reembolso | Solicitado → aprovado | Gerente e valor disponível | Autoriza, não prova saída efetiva |
| Reembolso | Aprovado → confirmado | Executor autorizado e evidência da saída | Reduz recebimento líquido; dinheiro gera saída de caixa |
| Reembolso | Aprovado → falhou/indeterminado | Falha/resultado externo desconhecido | Não confirmar; reconciliar antes de repetir |

Pagamento confirmado não é alterado para «rejeitado» para esconder erro; usar correção/reembolso. Estorno de confirmação incorreta sem dinheiro efetivo exige gerente e evidência, mantendo erro histórico. Reembolso parcial deixa recebimento original intacto e deriva saldo líquido.

## Compra, inventário, B2B e chamadas

| Entidade | Sequência proposta | Transições condicionadas |
| --- | --- | --- |
| Compra | Rascunho → submetida → aprovada → recebida, ou cancelada antes de receber | Receção integral numa entrega. Divergência registada até resolução. Correções/devoluções referenciam a receção original. |
| Receção | Rascunho → confirmada | Confirmação imutável; correção/devolução por movimento vinculado |
| Contagem | Planeada → em contagem → submetida → aprovada | Recontagem preserva anterior; aprovação gera ajustes uma vez |
| Cotação | Rascunho → emitida → aceite/rejeitada/expirada | Aceite identifica versão; expiração não aceita silenciosamente |
| Encomenda B2B | Confirmada → em execução → parcialmente entregue → concluída | Estado de pagamento separado; cancelar só remanescente |
| Crédito/adiantamento | Disponível → parcialmente alocado → alocado | Reembolso reduz disponível; nunca alocar mais do que recebido |
| Chamada | Aberta → aceite → concluída | Uma ativa por sessão/tipo; cancelamento antes do atendimento |
| Playlist | Rascunho → validada → publicada → substituída | Publicação por TV; não substituir parcialmente |

## Limites transacionais

| Comando | Registos atómicos | Efeitos posteriores à confirmação |
| --- | --- | --- |
| Confirmar pedido | Pedido/itens, autorização, tarefas, auditoria, evento | Notificar KDS e imprimir |
| Confirmar venda | Venda/linhas/porções/total, auditoria | Gerar projeções e eventual documento permitido |
| Confirmar pagamento | Tentativa/recebimento/alocação, saldo, caixa se dinheiro, auditoria | Recibo/atualização UI |
| Autorizar fecho | Contagem/fecho/snapshot/aprovação/auditoria | Relatório de fecho |
| Confirmar preparação | Parcela/receita/lotes/consumos/custos/auditoria | Atualizar KDS/alertas |
| Receber compra | Receção/linhas/lotes/movimentos/custos/auditoria | Notificações/relatórios |
| Alocar adiantamento | Crédito disponível/alocação/saldo da venda/auditoria | Extrato atualizado |

Não manter transação de base de dados aberta enquanto alguém escreve password, enquanto impressora responde ou durante chamada a fornecedor externo. Preparar intenção antes; confirmar efeitos locais depois da verificação apropriada.

## Idempotência e concorrência

Chave por intenção do cliente, com tipo de comando, estabelecimento, ator/âmbito e hash do payload normalizado. Mesma chave/mesmo conteúdo retorna referência anterior; mesma chave/conteúdo diferente recusa. Chaves de efeitos financeiros e stock têm unicidade durável da origem; expirar cache de resposta não permite repetir um efeito.

Para conta, caixa, lotes, aprovação e crédito: ordenar aquisição de locks por tipo/ID; bloquear saldo e revalidar dentro da transação. Retry de deadlock é limitado e só para comando idempotente. Usar versão otimista na edição; não confiar em botão desativado como trava de concorrência.

Outbox local proposto: evento persistido junto do efeito de negócio e processado depois do commit, com consumidor idempotente. Serve KDS/impressão local; não significa sincronização cloud pronta. Falha do worker deixa evento pendente visível, sem repetir venda/consumo.

Impressão física não tem garantia universal de «exatamente uma vez»: timeout pode ocorrer depois de imprimir. Registar resultado indeterminado e oferecer reimpressão marcada, em vez de retry cego. A garantia é não repetir o efeito comercial.

## Contrato de cálculo e reconciliação

Hipótese de representação: MZN com duas casas no valor final e precisão maior nos cálculos intermédios. Arredondamento de ensaio: metade para cima, aplicado na fronteira monetária definida; a política fiscal real pode exigir outro método e precisa substituir esta hipótese antes de emissão.

Subtotal bruto de linha = quantidade × preço unitário do snapshot. Desconto percentual atua sobre base explícita; desconto global é distribuído proporcionalmente às bases elegíveis. Não aplicar desconto antes/depois de imposto arbitrariamente: o adaptador fiscal validado determina essa parte. Em ambiente de ensaio sem perfil fiscal, os valores são totais comerciais sintéticos e não documentos fiscais.

Distribuição de desconto/resíduo: calcular parcelas em alta precisão, truncar às unidades monetárias mínimas e distribuir o resíduo pelas maiores frações, com desempate pelo identificador estável da linha. Soma das parcelas deve igualar o desconto global. Na divisão igual de pagamento, distribuir centavos restantes por ordem estável dos participantes.

Valor comercial líquido = vendas confirmadas − ajustes comerciais confirmados. Recebimento líquido alocado = alocações confirmadas − reversões/reembolsos vinculados. Posição = valor comercial líquido − recebimento líquido alocado. Se positiva, é saldo por receber; se negativa, é crédito a devolver/alocar, exibido separadamente. Não limitar silenciosamente a zero e perder o crédito.

Exemplo: venda 300,00 totalmente paga; ajuste de devolução 100,00 → comercial 200,00, recebido líquido 300,00, crédito 100,00. Reembolso efetivo 100,00 → recebido líquido 200,00, posição zero. Reembolso não reduz novamente a venda, pois o ajuste comercial já o fez.

Recebimento = soma alocada a vendas + crédito ainda disponível + valor já reembolsado, após considerar estornos explícitos da origem. Uma aplicação de sinal desloca valor de disponível para alocado, sem criar recebimento nem receita novos.

Stock físico = entradas − saídas ± ajustes; reserva só afeta disponível. Transferência interna tem débito e crédito iguais em quantidade/valor. Custo consumido em fabrico = custo atribuído ao produto bom + custo de perdas reconhecidas + custo ainda em curso, com arredondamentos compensados de forma rastreável.

Perda técnica prevista na receita já integra a quantidade/custo necessário; não lançar a mesma perda como despesa extra automaticamente. Perda anormal efetiva é identificada e aprovada separadamente. Um custo provisório mantém a igualdade através de saldo/ajuste provisório explícito, não de zero inventado.

Não aplicar valores negativos como atalho para devolução num pedido normal. Correções, créditos e reembolsos têm tipos e permissões próprios. Validações de overflow/escala ocorrem antes de persistir; não truncar quantidade/montante silenciosamente.
## Implementação parcial em 12/12/2026

O [incremento de balcão](FASE-3-POS-BALCAO.md) implementa caixa `open → counting → closed`; recontagem mantém `counting` e preserva o valor anterior na auditoria/aprovação. Pedido físico `pos_orders` usa `draft → confirmed` para indicar conversão integral numa venda interna. **Não é confirmação de envio à cozinha** nem implementação dos estados de preparação acima.

Vendas só são persistidas após confirmação; saldo deriva de total menos pagamentos confirmados. Tentativa digital usa `pending → confirmed` ou `pending → divergent`; divergência conserva valor/evidência sem alocar à venda. Não há transição de resolução de divergência nesta entrega. Dinheiro nasce confirmado, após validar sessão/versão/saldo/troco.

Aprovações síncronas são persistidas já consumidas na mesma transação do efeito. Não existe fila de pedidos de aprovação pendentes nesta implementação. O fecho aceita pendências explicitamente e congela o resumo; verificação posterior acrescenta evento sem editar o fecho. Estados/documentos futuros da especificação continuam pendentes.

