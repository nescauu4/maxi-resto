# MVL — funcionários e clientes

PR-19 aprovada em DEC-006. Cada cliente consulta apenas os pedidos da sua sessão. Funcionários autorizados e operador de caixa podem consultar o atendimento completo conforme os seus direitos.

Versão 0.2. Duas experiências confirmadas; especificação de acesso, pedidos e notificações proposta segundo PR-19. A viabilidade de acesso local sem Internet exige ensaio, não é assumida.

## MVL Staff

Atualização 15/12/2026 (DEC-015): MVL-A implementado em `/mvl` — mesas, abrir/retomar, adicionar, enviar, entregar os prontos e pedir a conta; sem pagamentos. Estado e limites em [FASE-5-MVL-A-EQUIPA.md](FASE-5-MVL-A-EQUIPA.md). Cliente QR, chamadas e PWA continuam por fazer.

Atualização 15/12/2026 (DEC-016): MVL-B implementado — QR por mesa emitido no ADM, sessão própria por telemóvel em `/mesa`, pedidos pendentes até aprovação no MVL, revisão de preço aceite pelo cliente. Estado e limites em [FASE-5-MVL-B-CLIENTE-QR.md](FASE-5-MVL-B-CLIENTE-QR.md). Chamadas (MVL-C) e PWA/rede (MVL-D) continuam por fazer.

Atualização 15/12/2026 (DEC-017): MVL-C implementado — «Chamar o garçom» e «Pedir a conta» no telemóvel do cliente, uma chamada ativa por tipo, «Vou eu»/«Concluída» no MVL com um responsável. Estado e limites em [FASE-5-MVL-C-CHAMADAS.md](FASE-5-MVL-C-CHAMADAS.md). PWA/rede (MVL-D) continua por fazer.

Atualização 15/12/2026 (DEC-018): MVL-D implementado no software — service worker só com os ficheiros da compilação, página «Sem ligação» sem sucesso fictício, aplicação instalável da equipa, caches limpas ao sair, Wi-Fi de clientes restrito ao menu (`MVL_CLIENT_NETWORKS`) e diagnóstico em `/mvl/diagnostico`. HTTPS e o ensaio MVL-06 em equipamento real continuam por fazer. Estado, opções de HTTPS e ficha do ensaio em [FASE-5-MVL-D-PWA-REDE.md](FASE-5-MVL-D-PWA-REDE.md).

Utilização por garçom/funcionário autenticado: visualizar mesas, abrir atendimento, adicionar produtos, enviar pedidos, acompanhar cozinha, aprovar/rejeitar pedidos QR, receber chamadas e encaminhar a conta. Transferências seguem a permissão proposta `orders.transfer` e os limites de PR-01.

Confirmado PG-06: o garçom não conclui pagamentos na primeira versão. Solicitar conta ou encaminhá-la ao caixa não equivale a cobrar.

Fluxo proposto: escolher mesa → preparar pedido → confirmar → receber referência → acompanhar estados. Repetição do envio mantém a mesma operação (CT-01). Mostrar estado de ligação ao servidor e resultado explícito.

## MVL Cliente

Cliente abre o menu no navegador pelo QR da mesa. Consulta produtos, imagens e preços; escolhe quantidade, extras/observações; envia pedido; acompanha aprovação e preparação; pede conta ou chama garçom.

Confirmado OP-02: envio fica pendente até garçom/caixa aprovar. Não mostrar «enviado à cozinha» antes disso. Pedidos aprovados utilizam a mesma lógica e catálogo do POS.

## Fluxo QR proposto

1. Validar contexto da mesa e apresentar menu disponível.
2. Cliente escolhe itens e revê o pedido.
3. Servidor valida disponibilidade e preço; diferenças são apresentadas.
4. Pedido recebe referência e estado pendente de aprovação.
5. Funcionário aprova ou rejeita; PR-19 propõe motivo legível na rejeição e revisão aceite pelo cliente se houver mudança de conteúdo/preço.
6. Apenas pedido aprovado segue para cozinha.
7. Consumo acompanha a conta; pagamento é finalizado no caixa.

Pendente D-19: validade do QR, sessão de atendimento, clientes diferentes na mesma mesa, reutilização externa do link, encerramento, dados que o cliente pode consultar e prevenção de pedidos abusivos. O número da mesa sozinho não é autorização para consultar toda a sua conta.

## Chamada de atendimento proposta

Estados: solicitada → aceite por funcionário → concluída. Evitar chamadas duplicadas ainda abertas; permitir que outro funcionário veja que já existe atendimento. Limite de repetição, escalonamento e notificações dependem de D-19; não fixar segundos arbitrariamente.

## Conectividade

Staff usa o servidor local. Acesso QR sem Internet pelos telemóveis de clientes continua pendente de validação (D-19). PWA não significa que todas as operações funcionam sem rede. Não declarar pagamentos, pedidos ou aprovações concluídos apenas porque ficaram guardados no dispositivo.

Aceitação: AC-04, AC-05 e AC-18. Interfaces pequenas precisam de alvos de toque confortáveis e leitura de estado sem depender só de cor.

## MVL-01 — Sessão staff

Staff usa autenticação individual e as permissões do núcleo. Lista das 20 mesas mostra livre/atendimento e pendências autorizadas; não apresenta dados financeiros desnecessários ao garçom. Abrir mesa adquire atendimento ativo de forma concorrente segura; se já existe, retomar o mesmo atendimento.

Pedido em rascunho pode permanecer na sessão do dispositivo enquanto se edita, mas só é considerado recebido após resposta do servidor com referência. Se a ligação falhar, mostrar «envio por confirmar» e consultar a chave da tentativa ao reconectar. Nunca enviar automaticamente um rascunho antigo sem contexto de mesa válido.

Garçom pode adicionar produtos, observações e extras modelados; não pode alterar preço arbitrariamente. Botão de conta cria solicitação visível ao caixa; não cria pagamento. Transferência segue PR-01 e autorização; fila de atendimento continua acessível ao restante staff autorizado.

## MVL-02 — Identificação do cliente e da mesa

QR contém token aleatório opaco, não identificador sequencial de cliente/conta. Token identifica a mesa configurada e pode ser revogado/renovado. Digitalizar QR abre menu; leitura do menu não concede acesso à conta integral.

Cliente inicia sessão de atendimento própria. Proposta: funcionário associa/valida a sessão ao atendimento da mesa antes de aceitar consumo, por confirmação presencial ou código curto temporário fornecido localmente. A escolha de experiência pode ser afinada, mas o vínculo deve ser real: um link fotografado fora do restaurante não é prova de presença.

Sessão de cliente permite apenas criar/ver os próprios pedidos, acompanhar estados e chamar atendimento. Encerramento de atendimento revoga sessões associadas. Novo cliente na mesma mesa não herda pedidos anteriores. Não exigir nome/telefone para simples menu e pedido de mesa se não forem necessários ao processo.

## MVL-03 — Pedido QR e revisão de alterações

Revisão apresenta produtos, quantidades, extras, observações, total calculado e mesa. Envio recebe chave idempotente, versão do menu e contexto. Servidor revalida sessão, atendimento aberto, produtos e preço. Pedido inválido não entra na fila de cozinha.

Estados do cliente: rascunho → enviado/pendente → aprovado ou rejeitado → preparação/pronto/entregue quando aplicável. Funcionário vê origem QR e detalhes. Aceitar e enviar cozinha é uma ação transacional; duas aceitações simultâneas não duplicam o pedido.

Se funcionário propõe substituição, quantidade ou preço diferente, criar revisão pendente de aceite do cliente. O pedido original fica preservado; não submeter alteração silenciosa. Rejeição exige motivo legível e não cobra. Cliente pode retirar pedido ainda não aprovado; depois de aprovado solicita cancelamento sujeito à regra PG-08.

Se o cliente perde o telemóvel/cookie, o funcionário pode localizar o pedido pela referência e conta; não disponibilizar consulta pública por referência sequencial. Pedido retomado só após provar o contexto da sessão.

## MVL-04 — Chamada e pedido de conta

Uma chamada ativa por sessão/tipo. Repetição devolve a chamada existente, não notifica toda a equipa novamente. Aceitação por staff usa comparação de versão; segundo funcionário vê responsável atual. Concluir regista ator e instante. Cliente pode cancelar chamada não atendida; pedido já em atendimento não desaparece do histórico.

Pedido de conta é chamado específico; caixa apresenta saldo real, incluindo pagamentos pendentes, e verifica consumos em curso antes de fechar. Não mostrar no telemóvel de um participante o consumo privado de outros clientes sem decisão explícita posterior.

Hipóteses de ensaio: limitar criação de pedidos por sessão e chamadas por mesa, com valores configuráveis e mensagens claras. Limites não são barreira de autorização. Endereço IP compartilhado pelo Wi-Fi não deve bloquear todos os clientes por um utilizador abusivo.

## MVL-05 — Notificações e reconexão

Notificações contêm referência, tipo e estado, nunca credenciais ou dados pessoais dispensáveis. Atualização em tempo real ou polling são transportes substituíveis; origem é a base local. Ao reconectar, obter estado canónico e eventos posteriores ao último marcador, sem reenviar mutações antigas cegamente.

PWA staff poderá guardar assets e catálogo permitido com versão, mas dados privados não permanecem acessíveis após logout. Aprovações, pagamentos e mudanças de estado exigem servidor acessível. Cache do menu cliente é só leitura; envio exige nova validação de preço/contexto.

## MVL-06 — Ensaio de rede local

Ensaiar Android/iOS reais: ligação ao Wi-Fi de clientes, isolamento de rede, DNS local, certificado HTTPS, abertura por QR, sessão, atualização, desligar Internet mantendo LAN e recuperação. Wi-Fi de cliente deve alcançar apenas endpoints públicos necessários, não a base de dados ou administração.

Se o acesso local seguro não for viável no equipamento, menu QR fica dependente da conectividade disponibilizada; POS local mantém requisito próprio. Documentar esta limitação no rollout, sem apresentar PWA como solução automática para DNS/certificados/rede.
