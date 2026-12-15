# Fase 5 — MVL-B: cliente pelo QR da mesa (15/12/2026)

Autorizado em DEC-016 («Avançar para MVL-B»). O cliente lê o QR da mesa, vê o menu e faz pedidos no próprio telemóvel, sem conta nem palavra-passe. **Nenhum pedido vai para a cozinha sem a aprovação de um garçom ou caixa** (OP-02). Implementa MVL-02, MVL-03, PR-19, RN-20, RN-21, AC-05 e TS-25 a TS-29.

Não inclui as chamadas de atendimento nem o pedido de conta pelo cliente (MVL-C), nem a PWA/cache e o ensaio de rede (MVL-D).

## Onde

| Quem | Onde | O que faz |
| --- | --- | --- |
| Administrador (`settings.manage`) | ADM → «QR das mesas» (`/adm/qr`) | Emite, renova ou revoga o QR de cada mesa, com a palavra-passe e o motivo (auditado). Imprime uma folha com os códigos (`/adm/qr/imprimir`), indicando o endereço do servidor na rede do restaurante. |
| Cliente (sem login) | QR → `/m/<código>` → `/mesa` | Menu por categoria (preço em vigor), quantidade e observação por produto, revisão com total, envio. Vê **só os pedidos deste telemóvel** e o estado de cada um; pode retirar um pedido ainda não aprovado e aceitar novos preços. |
| Garçom e caixa (`orders.qr.approve`) | MVL (`/mvl`, no topo e no ecrã da mesa) | Pedidos por aprovar, com a mesa, o código da sessão, os produtos e o total. «Aprovar e enviar para a cozinha» ou «Recusar» com motivo. O POS mostra «N pedidos do cliente (QR) por aprovar» com ligação ao MVL. |

## Regras

- **O QR é um código aleatório e opaco** (48 caracteres), não o número da mesa. Na base fica só o resumo (hash) para procurar e o código cifrado com a chave da aplicação, para o ADM poder reimprimir. Nunca vai para listas, auditoria nem JSON. Renovar ou revogar torna o QR antigo inválido.
- **Cada telemóvel tem a sua sessão** (cookie próprio) e um código curto de 4 caracteres que o garçom vê no pedido. Ler o QR de novo no mesmo telemóvel continua a mesma sessão. Outro telemóvel na mesma mesa começa uma sessão nova e não vê os pedidos dos outros (PR-19, TS-28). Um pedido de outra sessão, mesmo com o número conhecido, dá «não encontrado».
- **Aprovar é uma só operação:** o pedido passa a itens do atendimento da mesa (abre-o se a mesa estiver livre) e a um pedido de cozinha. Duas aprovações ao mesmo tempo dão um só pedido de cozinha; a segunda recebe conflito (TS-26). A primeira aprovação liga a sessão a esse atendimento; os pedidos seguintes do mesmo telemóvel vão para o mesmo atendimento.
- **O preço nunca muda em silêncio (RN-21, TS-27).**
  - Se o preço mudar enquanto o cliente revê o pedido, nada é enviado: a revisão aparece outra vez com o preço novo.
  - Se mudar depois do envio, «Aprovar» não aprova: o pedido volta ao cliente com «era X, agora Y». Só depois de o cliente aceitar o garçom pode aprovar.
- **Recusar exige um motivo**, que o cliente vê. Recusar ou retirar não cobra nada.
- **A sessão termina** (TS-29):
  - quando o atendimento a que está ligada é encerrado no caixa;
  - sem pedido aprovado, quando a mesa é libertada ou passadas 3 horas;
  - quando o QR é renovado ou revogado (só as sessões ainda sem pedido aprovado).

  Uma sessão terminada não envia nem mostra os pedidos anteriores. Os pedidos que ainda esperavam ficam «Sem resposta: a sessão terminou» e saem da lista do garçom. Para pedir outra vez, lê-se o QR da mesa: começa uma sessão nova.
- **Limites contra abuso** (não são autorização):
  - no máximo 3 pedidos à espera por sessão, 20 produtos diferentes por pedido e 50 unidades por produto;
  - no máximo 30 sessões sem pedido aprovado por mesa;
  - 30 pedidos por minuto por telemóvel e 20 leituras do mesmo QR por minuto por endereço.

  Os limites seguem a sessão de cada telemóvel e não o endereço IP partilhado do Wi-Fi (MVL-04).
- O cliente não tem acesso a nenhuma área do staff (POS, MVL, ERP, ADM), nem ao total da mesa nem a pagamentos. O pagamento é feito no caixa.
- Auditoria:
  - ADM: emissão, revogação e impressão;
  - cliente, sem utilizador e com a sessão: envio, aceitação e retirada;
  - staff: aprovação e recusa.

## O código QR

Gerado no próprio servidor (`App\Support\QrCode`, norma ISO/IEC 18004, modo byte, correção M), sem serviço externo nem dependência nova. A folha de impressão é SVG e imprime nítida em qualquer tamanho. Verificado com um leitor independente (zxing-cpp): códigos de 1 a 2 000 caracteres (versões 1 a 38) e um QR impresso do ADM lidos corretamente.

O endereço dentro do QR tem de ser o que os telemóveis usam para chegar ao servidor (por exemplo `http://192.168.1.10:8000`). Se o ADM for aberto por `localhost`/`127.0.0.1`, o ecrã avisa e pede o endereço da rede local antes de imprimir. O acesso dos telemóveis à rede do restaurante ainda não foi ensaiado em equipamento real (MVL-06/MVL-D).

## Verificação

Testes: `MvlQrTest` (4 testes, 158 asserções):

- **TS-25:** pedido enviado e não aprovado: um pedido pendente, zero pedidos de cozinha, itens, atendimentos, vendas e pagamentos. O mesmo envio repetido conta uma vez. O cliente vê «Aguarda aprovação» e «Ainda não foi para a cozinha».
- **TS-26:** dois garçons aprovam a mesma versão: um pedido de cozinha e um conflito. O atendimento é aberto na mesa e a sessão fica ligada a ele. O segundo pedido do mesmo telemóvel vai para o mesmo atendimento.
- **TS-27:** preço alterado durante a revisão (nada enviado) e depois do envio (pedido volta ao cliente com «era 260,00, agora 270,00»). Depois de o cliente aceitar, é aprovado a 270,00.
- **TS-28:** outro telemóvel não vê nem altera o pedido pelo número. O QR não dá acesso ao MVL, ao POS nem às operações do staff.
- **TS-29:** depois do fecho da mesa no caixa, a sessão antiga não envia nem lê. Os pedidos à espera expiram. Uma sessão sem pedido aprovado termina quando a mesa é libertada. Ler o QR outra vez começa sem histórico.
- **Recusa e limites:** recusa sem motivo é rejeitada, e com motivo o cliente vê-o. O cliente retira um pedido e o garçom já não o pode aprovar. Há um limite de 3 pedidos à espera.
- **QR e outro restaurante:** o QR fica cifrado e ausente da auditoria. Renovar invalida o QR antigo e termina a sessão por confirmar; revogar também. Exige a palavra-passe. O garçom não gere QR. Outro restaurante não vê nem aprova.

Suíte: 154 testes / 2 186 asserções em MySQL (Linux: só a verificação de MySQL 8.4 falha em MySQL 8.0).

Navegador:

- **ADM:** emitiu o QR da Mesa 1 e imprimiu a folha. O QR impresso foi lido por um leitor independente e aberto num iPhone 13 simulado, sem login.
- **Cliente 1:** pediu 2 pratos (com observação) e 1 sumo, reviu e enviou. Viu «Aguarda aprovação».
- **Cliente 2:** um segundo telemóvel na mesma mesa teve outro código e nenhum pedido.
- **Garçom e cozinha:** o garçom viu o pedido com o código do cliente e aprovou. O cliente viu «Aprovado · enviado para a cozinha» e, depois de a cozinha começar, «Em preparação», sem recarregar.
- **Recusa:** o pedido do segundo cliente foi recusado com «Sumo esgotado hoje» e ele viu o motivo.

Sem erros de JavaScript nem do servidor.

## Limites

- **Sem chamadas de atendimento**: o cliente não chama o garçom nem pede a conta pelo telemóvel (MVL-C).
- **Sem imagens de produtos**; o menu usa o catálogo do POS (produtos ativos e vendidos no POS, com preço em vigor) e mostra a categoria do catálogo tal como está.
- **O garçom não altera o pedido do cliente** (quantidade ou substituição): aprova ou recusa com motivo, e o cliente envia outro.
- **Sem pedido de cancelamento pelo cliente depois de aprovado**: fala-se com o garçom (cancelamento com gerente, PG-08).
- **Sessão ligada a um atendimento que é junto a outro**: termina com «O atendimento da mesa foi encerrado»; o cliente lê o QR outra vez.
- **Sem notificação ativa** (som/vibração) de pedidos novos para o garçom: a lista atualiza-se a cada 15 segundos no MVL.
- **Sem PWA nem funcionamento sem rede**; o envio só conta com resposta do servidor. Se a rede falhar ao enviar, repetir o envio no navegador usa a mesma tentativa e não duplica.
- **Rede local por ensaiar** em equipamento real: o QR, o Wi-Fi dos clientes e o certificado HTTPS (MVL-06).
