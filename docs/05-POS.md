# POS — vendas e operação do restaurante

**Implementação em 12/12/2026:** primeiro incremento de balcão disponível para ensaio. [Funcionalidades, testes e limites](FASE-3-POS-BALCAO.md). As secções abaixo continuam a especificar o POS completo; não equivalem a funcionalidades todas implementadas.

Versão 0.2. Âmbito confirmado; especificação funcional detalhada proposta. As perguntas históricas abaixo têm soluções PR-01 a PR-06 e PR-14 no registo de decisões. «Pendente» significa ratificação, não ausência de especificação. Estados canónicos em [13](13-ESTADOS-E-TRANSACOES.md).

## Responsabilidade

Atendimento rápido em quatro caixas, com venda direta, mesas, takeaway e delivery. O POS usa o catálogo comum e identifica operador e terminal. A ligação à cozinha usa um KDS, não um segundo sistema de pedidos.

## Capacidades e fronteiras

| Área | Comportamento esperado | Referências |
| --- | --- | --- |
| Sessão de caixa | Abertura/fecho autorizados; registo da atividade | PG-04, PG-05; D-02 |
| Carrinho | Produtos, quantidades, preço, total, cliente quando aplicável | PG-07; D-05 |
| Pagamentos | Dinheiro, M-Pesa, e-Mola, cartão, mistos e parciais | PG-01 a PG-03, PG-09 |
| Correções | Desconto, cancelamento e devolução conforme competência | PG-07, PG-08 |
| Mesas | Abrir consumo, enviar pedidos, pedir conta, dividir/transferir | OP-01, OP-06; D-01 |
| Cozinha | Pedidos aprovados, preparação, pronto e entrega | OP-02, OP-04; D-06 |
| Takeaway/delivery | Mesmo catálogo e pagamentos; atendimento próprio | D-14 |
| Histórico | Consulta de venda, pagamentos e intervenientes | CT-06, CT-07 propostos |
| Documentos | Comprovativos e documentos fiscais conforme especificação | PG-10; D-16 |

## Venda direta — fluxo proposto

Pré-condições: funcionário autorizado, terminal identificado e sessão de caixa aberta com aprovação. Selecionar produtos e quantidades; apresentar total e condições; recolher pagamentos; confirmar apenas os valores validados; guardar operação e apresentar resultado com referência.

PR-05 aprovada em DEC-005. Pagamentos parciais mantêm saldo aberto. No balcão, a entrega imediata exige liquidação ou crédito autorizado com cliente identificado. O atendimento à mesa permite consumo antes da conta.

Campos: referência, estabelecimento, terminal, operador, canal, instante, itens, preço aplicado, descontos, total, pagamentos e saldo. Troco e distribuição de resíduos estão especificados abaixo e no documento 13; impostos, arredondamento fiscal e séries exigem validação externa em 19.

## Sessão de caixa — definir antes de desenvolver

PR-02 aprovada. Cada terminal tem um operador por sessão. O gerente autoriza a abertura, o fecho e o tratamento de diferenças.

Proposta: movimentos de dinheiro separados dos pagamentos digitais, com origem e motivo; fecho compara esperado e contado por meio. Não escolher tolerância de diferença nem corrigir valores automaticamente.

## Mesas e cozinha

Uma mesa pode receber pedidos do POS, staff e cliente QR. O QR exige aprovação antes de cozinha. Proposta: separar estado da mesa, dos itens de preparação e dos pagamentos; permitir ver itens novos sem reenviar os anteriores.

PR-01 e PR-06 aprovadas. A divisão e transferência seguem POS-06. Na cozinha, o cancelamento distingue ingredientes usados de ingredientes ainda por usar.

## Falhas e concorrência — comportamento proposto

- Clique duplo ou repetição após timeout deve consultar a referência anterior antes de repetir efeitos.
- Se outro caixa alterar a mesma conta, apresentar estado atualizado e impedir sobrescrita silenciosa.
- Perda de Internet mantém operação pela LAN; pagamento externo continua sujeito a confirmação.
- Perda do servidor/LAN mostra indisponibilidade; não inventar venda confirmada no navegador.
- Falha de impressão mantém a venda registada; reimpressão é identificada e não gera nova cobrança.

## Aceitação

Ver AC-01 a AC-06 e AC-10 a AC-12 em [aceitação](12-ACEITACAO-E-ENTREGAS.md). Antes de fechar o documento: D-01 a D-06, D-14 e D-16. A primeira entrega POS proposta é venda direta; mesas e cozinha são incrementos posteriores.

## Especificação detalhada de referência

Todas as secções seguintes aplicam PR-01 a PR-06 e PR-14 como propostas. Não alteram a autoridade confirmada do gerente nem autorizam emissão fiscal não validada.

### POS-01 — Abrir caixa

Ator executor: caixa. Aprovador: gerente. Entrada: terminal, operador responsável, fundo por denominação ou total, observação e pedido de aprovação. Terminal/operador são obtidos do contexto autenticado, não confiados ao formulário.

1. Verificar terminal ativo e credenciado; verificar direitos do operador.
2. Verificar ausência de sessão aberta para terminal e para o operador responsável.
3. Recolher fundo não negativo em MZN; apresentar total ao gerente.
4. Gerente reautentica e autoriza os valores apresentados.
5. Criar sessão e movimento de abertura na mesma transação; associar aprovação consumida.
6. Mostrar referência, operador, terminal, instante e fundo inicial.

Concorrência: duas aberturas simultâneas para o mesmo terminal só podem criar uma sessão. Recusa de aprovação não cria sessão aberta nem movimento. Saída é uma sessão aberta, não uma venda.

### POS-02 — Preparar pedido e confirmar venda

Ator: caixa com sessão aberta. Catálogo mostra apenas produtos vendáveis/ativos no canal; indisponível não desaparece do histórico. Entrada por linha: produto, quantidade positiva, variante, extras permitidos e observação. Preço é calculado pelo servidor. Quantidade fracionada só em produto cuja unidade o permita.

Adicionar/remover linhas de rascunho é livre dentro da permissão. Alterar preços/descontos chama ação de gerente/administrador; uma edição no navegador não concede autorização. Observação não altera automaticamente ingredientes; extras devem estar modelados.

Na confirmação, o servidor revalida disponibilidade, versão, preços e permissões. O checkout seleciona quantidades ainda não associadas a venda confirmada, apresenta total e cria a venda interna imutável. Registar linhas e total como snapshot. Venda começa com saldo em aberto; pagamentos são operações distintas. Não marcar a venda como paga só porque foi criada.

Uma linha de pedido aprovado pode ser fracionada entre vendas, mas a soma das quantidades vendidas não excede a quantidade disponível. Pedido QR pendente/rejeitado não é elegível para venda. Se já há venda confirmada pendente para as mesmas linhas, retomar essa venda em vez de criar outra. Novos consumos posteriores permanecem fora da venda anterior.

### POS-03 — Receber pagamento

Campos: venda, método, valor a aplicar, valor entregue em dinheiro quando aplicável, referência externa para digital, conta recebedora, evidência resumida, identificador da tentativa. Não recolher credenciais bancárias ou dados completos de cartão.

Dinheiro: valor aplicado não excede saldo; valor entregue deve cobrir aplicado; troco = entregue − aplicado. Registar entrada física e troco ou o valor líquido com ambos os componentes preservados. Uma venda de 650,00 MZN, 500,00 digitais confirmados e 200,00 entregues em dinheiro aplica 150,00 em dinheiro e devolve 50,00. Entrada líquida no caixa: 150,00, não 200,00.

Digital: registar tentativa pendente; confirmação exige direito específico e verificação independente. Unicidade da referência por método e conta recebedora; não permitir que a mesma referência liquide duas vendas. Referência ambígua/ausente não é confirmada. Valor superior ao saldo vai para divergência; nenhum troco digital automático.

Verificar saldo sob bloqueio ao confirmar. Se já foi pago noutro terminal, não aplicar o mesmo montante novamente: mostrar saldo atualizado e encaminhar recebimento externo excedente para reconciliação. Não «perder» dinheiro realmente recebido porque a venda ficou sem saldo; criar caso de divergência vinculado à evidência, para crédito/reembolso autorizado.

Confirmar digital depois de fechar caixa preserva data real da confirmação e sessão de origem; regista reconciliação posterior, sem alterar o relatório assinado do fecho. Todos os pagamentos concluídos por pessoa são realizados no POS/caixa, mesmo quando o perfil do executor inclui gerente.

### POS-04 — Desconto, cancelamento e reembolso

Antes de confirmar venda: desconto por valor ou percentagem, com motivo, competência PG-07 e base claramente apresentada. Total não negativo. Desconto global é distribuído pelas linhas proporcionalmente, com resíduo determinístico, para devolução parcial reproduzível.

Depois de confirmar: não editar linhas originais. Gerente autoriza correção ligada à venda/linhas e quantidades. Devolução limita quantidade e valor ao original líquido já não devolvido. Reembolso só sobre montantes recebidos, líquido de reembolsos anteriores. Ajuste comercial e saída de dinheiro são eventos distintos.

Se a venda está parcialmente paga, reduzir o valor comercial primeiro; excedente confirmado torna-se crédito a devolver/alocar, nunca saldo negativo disfarçado. Devolver dinheiro exige caixa aberto; devolver digital exige processo registado de confirmação do reembolso. Não declarar refund bem-sucedido só por emitir pedido.

No cancelamento, a cozinha indica para a parcela ou ingrediente «Ainda não usado» ou «Já usado». Se já houve baixa de stock mas o ingrediente ficou intacto, o sistema propõe uma correção ligada ao consumo original, com motivo e aprovação do gerente. Se foi usado, conserva o consumo e regista o destino. Desperdício só quando houve perda efetiva, sem descontar a mesma quantidade duas vezes.

### POS-05 — Sangria, suprimento e fecho

Sangria/suprimento: montante positivo, motivo, origem/destino, gerente e sessão aberta. Não são vendas, descontos ou despesas por si mesmos. Transferência entre caixas é uma operação de duas pernas com mesma referência; destino deve aceitar e ambos os lados conservam rastreabilidade.

Fecho: operador inicia contagem e deixa de criar movimentos novos nessa sessão; regista contado sem ver esperado. Ao submeter, mostrar diferença para gerente, pagamentos digitais pendentes e operações em análise. Caixa pode continuar noutra sessão apenas após conclusão autorizada da atual.

Esperado em dinheiro = fundo + recebimentos em dinheiro líquidos de troco + suprimentos − sangrias − reembolsos em dinheiro − despesas pagas em dinheiro. Diferença = contado − esperado. Gerente pode rejeitar e mandar recontar ou aceitar com motivo; não existe tolerância automática nesta proposta.

Fecho congela resumo/versão. Pendentes digitais ficam listados e atribuídos a reconciliação; não contam como recebidos. Reabrir fecho para editar é proibido na proposta; correções posteriores são eventos vinculados. Registar quem encerrou, quem aprovou e quando.

### POS-06 — Mesa e divisão de conta

Proposta: atendimento aberto pode agrupar mesas; uma mesa só pertence a um atendimento ativo. Libertar mesa não apaga conta, pedidos ou pagamentos. Número de pessoas é informação, não condição de cobrança.

Dividir por itens: selecionar quantidades ainda não vendidas e criar venda para essas quantidades. Dividir por valor/pessoas: receber parcelas contra a mesma venda; divisão igual distribui centavos restantes por ordem estável de participante. Exemplo: 100,00 / 3 → 33,34 + 33,33 + 33,33; a interface mostra o resíduo, não arredonda todas para 33,33.

Transferir item não vendido requer origem/destino abertos, competência e motivo; bloqueia ambas as contas na mesma transação. Item já vendido não muda de venda; a mesa pode ser fisicamente reassociada sem reescrever a origem financeira. Junção conserva pedidos, responsáveis e histórico; não copia pagamentos.

Conta pode permanecer parcialmente paga. Encerrar atendimento exige itens resolvidos, ausência de pagamento em processamento indeterminado e saldo liquidado ou formalmente transferido para crédito autorizado. A exceção exige cliente, responsável, vencimento e limite.

### POS-07 — Takeaway e delivery

Takeaway: referência de levantamento, nome/apelido, previsão e contacto opcional. Estados de atendimento: recebido, em preparação, pronto, levantado ou cancelado. Marcar levantamento identifica funcionário e instante.

Delivery: contacto e endereço obrigatórios, zona, taxa explicitamente exibida, previsão, responsável e instruções. Não usar informação de morada nos ecrãs públicos. Estados: recebido, em preparação, pronto, expedido, entregue, falhou ou cancelado. «Falhou» não reembolsa nem repõe stock automaticamente.

Taxa de entrega é linha separada, sem inventário e com tratamento fiscal por validar. Mudança de endereço/zona após confirmação exige recalcular antes de aceite e manter snapshot. Cobrança na entrega fica desativada nesta proposta; ativá-la exigirá custódia, liquidação do entregador e permissões próprias, para não contrariar PG-06.

### POS-08 — KDS único

Fila por instante de aprovação/envio, com referência, mesa/canal, itens, quantidades, extras e observações. Um som por novo evento lógico; reconexão não toca todos os pedidos históricos. Filtros nunca escondem silenciosamente pedidos novos de outro canal.

Confirmar preparação por item/parcela lança ingredientes uma vez e fixa a receita. «Pronto» indica resultado; «Entregue» confirma retirada. Para bebida/produto acabado sem receita, expedição lança saída desse produto uma vez. KDS não altera pagamentos.

Pedido alterado mostra diferença e revisão; item anterior não é simplesmente substituído. Dois cozinheiros a iniciar a mesma parcela recebem o mesmo resultado ou conflito, não dois consumos. Se impressão falhar, KDS continua com indicação da falha; não reenviar pedido inteiro.

## Validações comuns

| Entrada | Validação proposta | Resposta ao erro |
| --- | --- | --- |
| Quantidade | Positiva; escala da unidade; não superior à porção disponível | Explicar limite e atualizar linha |
| Preço/desconto | Valor calculado no servidor; competência; total não negativo | Recusar sem efeitos parciais |
| Referência digital | Normalizada, meio/conta conhecidos, não usada | Mostrar conflito sem expor dados de outra venda não autorizada |
| Versão da conta | Igual à versão atualmente lida | Recarregar alterações e pedir revisão |
| Sessão | Aberta, do operador e terminal vinculados | Encaminhar para abertura/retoma correta |
| Aprovação | Alvo, versão, competência e uso válidos | Solicitar nova autorização da operação atual |

Aceitação detalhada de números e falhas em [17](17-CENARIOS-DE-TESTE.md); entrega e dependências em [18](18-BACKLOG-E-ENTREGAS.md).
