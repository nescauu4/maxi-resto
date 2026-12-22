# DEV-A — serviço e fila de impressão (15/12/2026)

Autorizado em DEC-020 («Avançar para DEV-A»). As cópias de comprovativos e de pedidos de cozinha deixam de depender da janela do navegador quando o caixa ou o ecrã de cozinha têm uma impressora configurada. Ficam numa fila no servidor e um serviço local envia-as para a impressora. Cobre PR-15, RN-22, OP-04 (impressão automática configurável) e TS-53.

**Nenhuma impressora real foi ensaiada.** O envio foi verificado com impressoras simuladas, que recebem os bytes numa porta TCP. Largura, acentos, corte e comportamento sem papel dependem de cada modelo (doc 19, ficha abaixo).

Sem impressora configurada, tudo funciona como no POS-H: impressão pelo navegador e resultado registado pelo operador.

## Como funciona

1. **Pedir uma cópia.** No POS («Imprimir comprovativo») ou no KDS («Imprimir»/«Reimprimir»), com impressora escolhida no ADM, a cópia entra na fila: «Na fila da impressora». Pedir não altera a venda, os pagamentos nem a cozinha.
2. **Cozinha e snack bar automáticos** (opcional, OP-04, DEC-027). Cada impressora pode imprimir sozinha os pedidos da cozinha, os do snack bar ou nenhuns. Um pedido enviado (POS, mesas, takeaway, MVL, pedidos QR aprovados) divide-se pelos postos e cada parte entra logo na fila da sua impressora, com o mesmo número de pedido e o aviso de que há artigos no outro posto. Só uma impressora por posto.
   - O posto é o da categoria do produto: gerente ou stock, em Produtos → Mais → «Cozinha ou snack bar». A linha enviada guarda-o; mudar a categoria depois não mexe em pedidos antigos.
   - Sem impressora ativa do snack bar, o pedido inteiro sai na da cozinha.
   - No KDS vê-se o estado de cada talão. O do snack bar repete-se na página da cópia («Não saiu?» → «Imprimir outra vez no snack bar») e sai sempre na impressora do snack bar.
3. **Serviço de impressão** (`php artisan impressao:agente`, no Windows `scripts\iniciar-impressao.ps1`). Corre no servidor e verifica a fila a cada 2 segundos. Prepara o texto ESC/POS na largura e nos caracteres da impressora e envia-o.
4. **Resultado:**

| O que aconteceu | Estado | O que acontece a seguir |
| --- | --- | --- |
| A impressora aceitou todos os bytes | **Enviado à impressora** | Conta como impressa: a próxima cópia é uma reimpressão com motivo. Se o papel não saiu, o operador regista «Não saiu» e a próxima volta a ser o original. |
| Não houve ligação (desligada, IP errado) | Na fila, com o erro | Nada chegou à impressora, por isso tenta de novo: 5 tentativas em até 3 minutos (um pedido de cozinha atrasado meia hora é pior do que nenhum). Depois fica **Não saiu**. |
| A ligação caiu a meio | **Resultado incerto** | Nunca é repetido sozinho (TS-53). Alguém verifica o papel e regista «Saiu» ou «Não saiu». Enquanto isso, não se pode pedir outra cópia. |
| O serviço parou durante o envio | **Resultado incerto**, ao fim de 60 s | Igual ao anterior. |
| Impressora desativada ou sem configuração | **Não saiu** | O caixa volta a imprimir pelo navegador. |

Uma cópia ainda «Na fila» pode ser cancelada pelo operador antes de o serviço a enviar. Se o serviço já a estiver a enviar, a base de dados garante que só um dos dois ganha.

**«Enviado» não é «impresso».** As impressoras térmicas aceitam os bytes mesmo sem papel. A confirmação do papel exige consultar o estado da impressora, e esse comando muda de modelo para modelo: fica para o ensaio físico.

## ADM → Impressoras

Página `/adm/impressoras`, para quem gere dispositivos (`devices.manage`).

- **Serviço de impressão:** «A correr» (com o número de cópias na fila) ou o aviso de que está parado e como o iniciar.
- **Impressoras.** São dispositivos do tipo «Impressora» criados em Dispositivos. Ficam inativos até carregar em «Ativar» e emitir a credencial. Em «Configurar», cada uma tem:
  - **Ligação:**
    - rede: IP privado e porta, normalmente `192.168.1.50:9100`;
    - impressora partilhada do Windows: `\\SERVIDOR\Recibos`.
  - **Papel:** 58 mm (32 colunas) ou 80 mm (42 ou 48 colunas).
  - **Caracteres:** CP860 Português, CP858 ou sem acentos.
  - **Corte** do papel no fim.
  - **Pedidos que imprime sozinha:** nenhuns, cozinha ou snack bar.
  - **Gaveta do dinheiro**, se estiver ligada a esta impressora.

  Cada alteração pede um motivo e fica auditada.
- **Página de teste.** Passa pela fila como uma cópia real. Mostra uma régua com a largura escolhida, os acentos portugueses e um valor em MZN, para confirmar a largura e os caracteres.
- **Caixas e cozinha:** para cada POS/KDS, «Navegador» ou uma impressora ativa e configurada. Fica auditado.
- **Últimas cópias:** as 30 últimas enviadas às impressoras, com o estado, as tentativas e o erro.

**Segurança:**
- Só são aceites endereços IPv4 privados (não 127.0.0.1, endereços públicos nem as portas do MySQL, web ou SSH) e partilhas `\\computador\nome` sem subpastas. Assim o serviço não pode ser apontado para outros serviços ou ficheiros.
- Nomes de produtos, notas e motivos perdem os caracteres de controlo: um texto nunca envia comandos à impressora (corte, gaveta).
- O serviço não recebe pedidos da rede. Só lê a fila na base de dados, por isso não há nada para expor ao Wi-Fi de clientes.

## O papel

O conteúdo é o mesmo da cópia do navegador (POS-H):
- **comprovativo interno** com «Não é fatura nem documento fiscal», linhas, desconto, correções, total, pagamentos, entregue/troco, reembolsado e saldo;
- **pedido de cozinha** com número em letra dupla, origem, hora, quantidades, notas, transferências e cancelados;
- as **reimpressões** começam com «*** REIMPRESSÃO N.º n ***» e a hora do original;
- o **rodapé** diz «Original» ou «Reimpressão n.º n» e a hora de impressão.

Os comandos ESC/POS usados são só os básicos (iniciar, página de código, negrito, letra dupla, avanço e corte parcial). Os números das páginas de código são os da Epson (CP860 = 3, CP858 = 19) e têm de ser confirmados em cada modelo.

## Correção do POS-H no mesmo incremento

O ensaio revelou um erro antigo. No KDS, o último estado de impressão de um pedido podia vir do comprovativo de uma venda com o mesmo número interno, e então o cartão mostrava «Imprimir» em vez de «Reimprimir». O filtro do tipo de documento passou para dentro da consulta e há um teste de regressão para isso.

## Verificação

Testes:

- **`PrintQueueTest`** (4 testes):
  - **Rede:** comprovativo em fila enviado a um servidor TCP real. Confirma o código de página CP860, os acentos, «Não é fatura», valores, entregue/troco e corte. A reimpressão exige motivo e é marcada; «Não saiu» é registado por quem e quando. A venda e os pagamentos não mudam.
  - **TS-53:**
    - impressora inacessível: 5 tentativas espaçadas, depois «Não saiu», e a cópia seguinte continua original;
    - envio cortado a meio: «Resultado incerto», sem novo envio e com outra cópia bloqueada até alguém verificar;
    - serviço parado durante o envio: incerto ao fim de 60 s, sem chamar a impressora;
    - cancelamento de uma cópia na fila;
    - impressora desativada: «Não saiu» e regresso ao navegador.
  - **Cozinha automática:** o pedido enviado entra na fila da impressora da cozinha (origem automática, sem terminal). Em 58 mm sem acentos, todas as linhas cabem em 32 colunas. O KDS com impressora reimprime pela fila. Só uma impressora automática. O pedido de cozinha não muda. Inclui o teste de regressão do KDS.
  - **ADM:**
    - permissões;
    - endereços recusados (público, 127.0.0.1, porta do MySQL, porta inválida, texto arbitrário, caminhos de ficheiro, partilhas com subpasta);
    - conflito de versão;
    - associação só a impressoras prontas;
    - página de teste com régua e acentos;
    - estado do serviço;
    - auditoria.
- **`EscPosTest`** (2 testes): CP860, CP858 e sem acentos; acentos decompostos; caracteres de controlo removidos; espaços especiais; linhas dentro da largura.

Suíte: 168 testes / 2 512 asserções em MySQL (Linux: só a verificação de MySQL 8.4 falha em MySQL 8.0).

Navegador (servidor de desenvolvimento, serviço de impressão a correr, duas impressoras simuladas nas portas 9100 e 9101):

- O ADM configurou as duas impressoras, associou o POS e o KDS e imprimiu a página de teste.
- Takeaway com 2 pratos enviado para a cozinha: o pedido saiu sozinho na impressora da cozinha (32 colunas).
- Venda paga e comprovativo pedido: «Comprovativo enviado para a fila», depois «Enviado à impressora». A reimpressão saiu com a marca e a hora do original. O KDS reimprimiu pela fila, sem abrir separadores.
- Impressora desligada: a cópia ficou na fila com «Sem ligação à impressora (Connection refused)» e foi cancelada pelo caixa.

O conteúdo recebido foi descodificado e conferido: acentos certos em CP860, colunas alinhadas, corte no fim. Sem erros de JavaScript nem do servidor.

## Ficha do ensaio físico (por preencher, doc 19)

| # | Verificação | Resultado esperado | Resultado (modelo, data) |
| --- | --- | --- | --- |
| 1 | Página de teste em cada modelo | Régua numa linha; acentos e «nº» certos; corte | |
| 2 | Código de página | Se os acentos saírem errados, testar CP858 ou «Sem acentos» e anotar o que funciona | |
| 3 | Comprovativo com produto de nome longo | Quebra de linha legível; valores alinhados | |
| 4 | Pedido de cozinha com nota, transferência e cancelamento | Tudo visível; número grande | |
| 5 | Sem papel | Anotar se a impressora aceita os bytes («Enviado») e o que sai ao repor o papel | |
| 6 | Impressora desligada | «Na fila» com erro; ao fim de 3 min «Não saiu» | |
| 7 | Cabo desligado durante o envio | «Resultado incerto»; nada repetido sozinho | |
| 8 | Serviço parado e reiniciado | Cópias em fila saem; uma que estava a ser enviada fica incerta | |
| 9 | Impressora USB partilhada no Windows | `\\SERVIDOR\nome` imprime (não ensaiado no Linux) | |
| 10 | Gaveta: «Testar gaveta», pagamento em dinheiro, pagamento por M-Pesa | Abre, abre, não abre | |
| 11 | Fatura com NUIT, várias taxas e nota de crédito | Tudo legível; valores alinhados | |
| 12 | Tempo | Pedido de cozinha impresso em menos de 5 s após o envio | |

## Limites

- **Sem ensaio físico.** Tudo o que depende do modelo (código de página, largura real, corte, sem papel, impressoras USB pelo Windows) está por confirmar.
- **«Enviado» não confirma o papel:** não há leitura do estado da impressora (sem papel, tampa aberta).
- **O serviço corre no servidor.** Impressoras ligadas por USB a outro computador têm de ser partilhadas pelo Windows. Não há um agente noutro computador nem um serviço do Windows (arranca-se com o script, numa janela própria, como a aplicação).
- **Gaveta de dinheiro (DEC-026):** abre pela impressora do caixa em cada movimento em dinheiro, sem repetir e só durante 15 segundos; à mão com autorização. Ver [FATURACAO.md](FATURACAO.md). Falta o ensaio com uma gaveta real.
- **Alterações e cancelamentos posteriores** não são impressos automaticamente: aparecem no KDS e podem ser reimpressos à mão. Um snack bar que trabalhe só com papel tem de ser avisado.
- **Sem impressão de logótipos, códigos QR ou imagens; texto apenas.**
- **O comprovativo continua a ser interno.** A fatura é outro documento (DEC-026) e usa a mesma fila.
