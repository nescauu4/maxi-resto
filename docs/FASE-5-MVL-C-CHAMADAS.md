# Fase 5 — MVL-C: chamadas de atendimento (15/12/2026)

Autorizado em DEC-017 («Avançar para MVL-C»). O cliente, pelo QR da mesa, chama o garçom ou pede a conta. Um garçom aceita e fica responsável; os outros veem quem aceitou. Implementa OP-03, MVL-04, AC-18 e TS-30.

Não inclui a PWA/cache nem o ensaio de rede (MVL-D), nem notificações com som ou vibração.

## Onde

| Quem | Onde | O que faz |
| --- | --- | --- |
| Cliente (sessão do QR, MVL-B) | `/mesa` | Botões «Chamar o garçom» e «Pedir a conta». Vê o estado de cada chamada: «Aguarda um garçom», «Um garçom vem a caminho», «Atendida», «Cancelada». Pode cancelar uma chamada que ninguém aceitou. Não vê o nome do funcionário nem a conta da mesa. |
| Garçom e caixa (`orders.create`) | MVL (`/mvl`, no topo e no ecrã da mesa) | «Chamadas dos clientes»: mesa, tipo, hora e código do cliente. «Vou eu» aceita; depois aparece «Aceite por X às HH:MM» e o botão «Concluída». A mesa mostra o aviso «Chamada» na lista de mesas. |
| Caixa no POS | POS → Mesas | «N chamadas de clientes sem resposta», com ligação ao MVL. |

## Regras

- **Uma chamada ativa por telemóvel e por tipo** (AC-18, TS-30). Carregar outra vez enquanto a chamada está aberta ou aceite devolve a mesma chamada e não avisa a equipa de novo. A base de dados também o garante: um índice único só sobre chamadas ativas. «Chamar o garçom» e «Pedir a conta» são independentes.
- **Um só responsável.** Aceitar compara a versão. Um segundo garçom com o ecrã antigo recebe «Esta chamada já foi aceite por X». Concluir regista quem e quando; pode ser outro garçom que não o que aceitou (ficam os dois registados).
- **Estados:** aberta → aceite → concluída. O cliente pode cancelar enquanto está aberta; depois de aceite, não. Chamadas canceladas e concluídas ficam no histórico.
- **Pedir a conta não é pagamento.**
  - Ao aceitar um pedido de conta, o atendimento da mesa recebe o aviso «Conta pedida pelo MVL» do MVL-A, em nome do garçom que aceitou. Fica no atendimento ligado à sessão ou, se não houver, no atendimento aberto da mesa.
  - O caixa vê o aviso no POS e cobra como sempre.
  - O cliente não vê valores da mesa (PR-19).
- **A chamada termina com a sessão:** atendimento encerrado, mesa libertada, sessão expirada ou QR renovado. As chamadas ativas passam a «Terminou com a sessão» e saem da lista da equipa.
- **Limite:** 10 chamadas por telemóvel por hora, contando as canceladas, além do limite de pedidos por minuto do MVL-B. Segue a sessão, não o IP do Wi-Fi.
- Auditoria:
  - cliente, sem utilizador e com a sessão: criação e cancelamento;
  - equipa: aceitação e conclusão.

Revisão do MVL-B no mesmo incremento: na aprovação de pedidos QR, um segundo garçom com o ecrã antigo recebe agora o estado atual («Este pedido já foi aprovado por X») em vez de «Este registo mudou».

## Verificação

Testes: `MvlCallsTest` (3 testes) e a verificação do aprovador em `MvlQrTest`:

- **TS-30:** chamada repetida dá uma só chamada e uma só auditoria; a base de dados recusa uma segunda chamada ativa do mesmo tipo.
  - Dois garçons aceitam a mesma versão: um responsável; o outro recebe «já foi aceite por Ana Garçom».
  - O cliente vê «vem a caminho» sem o nome; já não pode cancelar.
  - Concluir regista quem concluiu e mantém quem aceitou. Uma nova chamada depois é outra chamada.
- **Pedido de conta:** chamar o garçom e pedir a conta coexistem. Aceitar o pedido de conta põe «Conta pedida pelo MVL» no atendimento, sem venda nem pagamento. O cliente não vê o aviso do caixa.
- **Cancelamento e limites:** só o telemóvel que chamou cancela; uma chamada cancelada não pode ser aceite. A cozinha não aceita chamadas; outro restaurante não as encontra; o QR não dá acesso às operações da equipa. Limite de 10 por hora. QR renovado: a chamada aberta expira e sai da lista.

Suíte: 157 testes / 2 262 asserções em MySQL (Linux: só a verificação de MySQL 8.4 falha em MySQL 8.0).

Navegador (iPhone 13 simulado, QR impresso lido por leitor independente):

- O cliente chamou o garçom duas vezes («A chamada já tinha sido feita e continua ativa») e pediu a conta. A lista de mesas mostrou «Chamada».
- Dois telemóveis da equipa: um aceitou; o outro, com o ecrã antigo, recebeu «Esta chamada já foi aceite por Garçom de ensaio».
- O cliente viu «Um garçom vem a caminho» sem recarregar. A chamada foi concluída e o pedido de conta foi cancelado pelo cliente; a lista da equipa ficou vazia.

Sem erros de JavaScript nem do servidor.

## Limites

- Sem som, vibração nem notificação no telemóvel da equipa: a lista atualiza-se a cada 15 segundos no MVL.
- Sem escalonamento automático (por exemplo, avisar o gerente se ninguém aceitar em X minutos) nem atribuição por zona de mesas.
- O caixa não aceita nem conclui chamadas no ecrã do POS: usa o MVL (tem a permissão).
- Sem relatório de tempos de resposta; o histórico está na base e na auditoria.
- Rede local dos telemóveis por ensaiar em equipamento real (MVL-D/MVL-06).
