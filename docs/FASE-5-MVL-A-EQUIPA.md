# Fase 5 — MVL-A: equipa no telemóvel (15/12/2026)

Autorizado em DEC-015 («Avançar para MVL»). É o primeiro incremento do MVL: o **garçom no telemóvel**, pelo servidor local. Implementa MVL-01, o pedido de conta de MVL-04 e a reconexão de MVL-05 (polling) para a equipa, e TS-24.

Não inclui o cliente por QR (MVL-B), as chamadas de atendimento (MVL-C) nem a PWA/cache e o ensaio de rede (MVL-D).

## Onde

`/mvl` (permissão `orders.create`: Garçom e Caixa). Ecrã estreito, com botões grandes. Cartão «MVL · Equipa» na página inicial.

| Ecrã | O que faz |
| --- | --- |
| Mesas | Salões e mesas. A mesa livre abre-se com um toque. A mesa em atendimento mostra o número do atendimento, a hora de abertura e avisos: «N pronto(s) para levar», «N por enviar» e «Conta pedida». Não mostra valores. |
| Mesa | Consumo (quantidade, produto, observação, estado: por enviar/enviado/vendido). Pedidos da cozinha com o estado de cada um e «Levei à mesa» quando estão prontos. Enviar para a cozinha (quantidades por item). Adicionar produto (procura, quantidade, observação). Pedir a conta. Em «Juntar mesa ou cancelar item»: juntar uma mesa livre e cancelar um item com o gerente presente (PG-08). |

## Regras

- **O garçom não recebe pagamentos (PG-06, TS-24).** O MVL não tem operações de venda, pagamento, verificação nem fecho: pedidos a esses endereços dão 404. No POS, o garçom continua sem `sales.confirm` nem `payments.record` (403).
- **Pedir a conta é um aviso ao caixa, não uma cobrança.** Fica registado quem pediu e quando (`service_accounts.bill_requested_at` e `bill_requested_by`), com auditoria `mvl.bill.requested`. O caixa vê «Conta pedida» na lista de mesas do POS e «Conta pedida pelo MVL às HH:MM por …» no atendimento. Repetir o pedido não cria outro aviso: mantém o primeiro autor. Depois de o caixa registar uma venda do atendimento, o aviso fica respondido e pode pedir-se de novo para o que resta.
- **Abrir uma mesa já aberta retoma o mesmo atendimento** (MVL-01). Dois garçons a tocar na mesma mesa ficam com o mesmo atendimento, sem duplicar.
- **As operações são as mesmas do POS.** Abrir, juntar, adicionar, enviar, cancelar e entregar usam as ações do POS (`TableService`, `Kitchen`), sem terminal: a mesma validação de preço do catálogo, a versão do atendimento (conflito 409 se outro aparelho mudou entretanto), a auditoria e a chave de cada tentativa.
- **O estabelecimento vem do utilizador autenticado.** Mesas, atendimentos e produtos de outro restaurante dão 404. As recusas ficam na auditoria (`mvl.operation.denied`).
- O garçom não altera preços. As observações têm até 300 caracteres.

## Ligação ao servidor (MVL-05)

- Cada envio leva a sua chave de tentativa. Se a resposta não chegar, o ecrã diz «Envio por confirmar» e o botão «Repetir o mesmo envio» repete **a mesma tentativa**: o servidor devolve o primeiro resultado em vez de registar outra vez.
- Nada é dado como feito sem resposta do servidor. Não há rascunhos guardados no telemóvel nem envios automáticos.
- O ecrã da mesa atualiza-se a cada 15 segundos (consumo e estados da cozinha) e diz «Ligado ao servidor · HH:MM» ou «Sem ligação ao servidor. O que vê pode estar desatualizado».
- Sem JavaScript, os formulários funcionam como envio normal e voltam à mesa com a mensagem do resultado.

## Verificação

Testes: `MvlStaffTest` (2 testes, 59 asserções):

- garçom abre a mesa, um segundo garçom retoma o mesmo atendimento; item com a mesma chave repetida conta uma vez; envio para a cozinha; o estado «Pronto» aparece no telemóvel; «Levei à mesa» e conflito de versão para o segundo garçom;
- pedido de conta repetido mantém o primeiro autor, sem venda nem pagamento; o POS mostra «Conta pedida pelo MVL»; depois da venda no caixa, novo pedido possível;
- TS-24: `payment`, `table-sell`, `table-close` e `verify` não existem no MVL; o POS recusa a venda ao garçom; cancelamento sem gerente recusado; cozinha sem acesso ao MVL; outro restaurante sem acesso às mesas, aos atendimentos nem à abertura.

Suíte: 150 testes / 2 028 asserções em MySQL (Linux: só a verificação de MySQL 8.4 falha em MySQL 8.0).

Navegador (iPhone 13, ensaio local): o garçom abriu a Mesa 1 e adicionou 2 pratos com observação. Sem rede, o envio de um sumo ficou «Envio por confirmar»; com a rede de volta, «Repetir o mesmo envio» registou um só sumo. Depois enviou para a cozinha. O KDS marcou pronto e o telemóvel mostrou «Pronto» sem recarregar. O garçom entregou e pediu a conta. A lista de mesas e o POS do caixa mostraram «Conta pedida». Sem erros de JavaScript nem do servidor.

## Limites

- Sem transferência de itens nem junção de atendimentos no MVL; continuam no POS, com as permissões de lá.
- Sem extras/variantes modelados: só observação em texto.
- Sem notificação ativa (som/vibração) quando um pedido fica pronto; o garçom vê-o na lista ou no ecrã da mesa.
- Sem chamadas do cliente nem pedidos QR (MVL-B/MVL-C).
- Sem PWA, cache nem instalação no telemóvel; o MVL precisa do servidor local acessível (MVL-D). O acesso dos telemóveis à rede local do restaurante ainda não foi ensaiado em equipamento real (MVL-06).
- A lista de mesas não se atualiza sozinha (só o estado da ligação); recarrega-se ao voltar a ela.
