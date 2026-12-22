# Faturação, gaveta e base limpa (DEC-026, 22/12/2026)

Pedido do utilizador: «faca uma fatura de verdade, mete essa base limpa, dados reais eu vou adicionar, responsavel e admin, abri gaveta automaticamente, ligacao direta com mpesa e emola nao sera via api, eles vao pagar via pos».

> **Antes de entregar faturas a clientes.** O software emite faturas completas e numeradas, mas **não está autorizado nem certificado pela Autoridade Tributária (AT)**. Quem pede a autorização é o restaurante, com o seu contabilista. Até lá, use as faturas em papel autorizadas. O texto para o pedido está em [MEMORIA-DESCRITIVA-FATURACAO.md](MEMORIA-DESCRITIVA-FATURACAO.md).

## Como sai uma fatura

| Momento | O que acontece |
| --- | --- |
| Venda paga por inteiro (dinheiro, ou digital já confirmado) | A fatura é emitida sozinha, na mesma operação do pagamento |
| Pagamento digital por confirmar, ou pagamento parcial | Ainda não há fatura; sai quando a venda ficar paga |
| Encomenda B2B entregue a crédito | A fatura sai com a entrega e mostra o vencimento; receber depois não emite outra |
| Sinal de uma encomenda | Não gera fatura; aparece como «Sinal» na fatura da entrega |
| O cliente quer a fatura antes de pagar | Na venda, «Emitir a fatura agora» |
| Devolução ou cancelamento de uma venda faturada | Sai uma **nota de crédito** ligada à fatura, com a aprovação do gerente que a correção já pede |
| Nome ou NUIT errado | «Corrigir nome ou NUIT»: nota de crédito que anula a primeira e fatura nova, com autorização do gerente |
| A faturação está desligada ou faltam dados | A venda e o pagamento continuam; a venda fica em «Vendas pagas sem fatura» e pode ser faturada depois |

O nome, o NUIT (9 algarismos) e a morada do cliente escrevem-se no pagamento. Sem eles sai «Consumidor final». Nas encomendas vêm da ficha do cliente.

**Uma fatura emitida não se altera nem se apaga.** Guarda uma cópia dos dados do restaurante, do cliente, dos produtos, das taxas e dos pagamentos nesse momento.

## O que a fatura mostra

Nome legal, nome comercial, morada, contacto e NUIT do restaurante; tipo e número; data e hora; cliente; cada produto com quantidade, preço, taxa e desconto; valor sem IVA e IVA por taxa; total em meticais; meios de pagamento, entregue e troco; por pagar e vencimento; «Processada por computador» e a referência da autorização da AT.

Sai em papel de 80 mm (sozinha, se o caixa tiver impressora térmica) ou em A4 / PDF pelo navegador.

## Números

- Reais: `FT 2026/1`, `FT 2026/2`… e `NC 2026/1`… Recomeçam em cada ano.
- Ensaio: `ENSAIO FT 2026/1`, com a marca «ENSAIO — sem valor fiscal». É uma série à parte e nunca gasta números reais.
- Sem falhas nem repetidos: o número é dado com a base bloqueada, na mesma transação que grava o documento.
- Se o relógio do computador estiver atrasado em relação à última fatura, o sistema não emite e explica porquê.

## IVA

Os preços do catálogo **já incluem o IVA**: o cliente paga o preço do menu e a fatura separa o imposto. Exemplo a 16%: 350,00 = 301,72 + 48,28.

O cálculo é feito sobre o total de cada taxa e repartido pelas linhas, por isso as somas batem sempre certo; as notas de crédito de uma linha somam exatamente o que foi faturado.

A taxa normal aparece preenchida com 16%, que é a taxa publicada para 2026, e **tem de ser confirmada pelo contabilista**, tal como o regime do restaurante. Um produto com outra taxa escolhe-a na ficha. Uma taxa de 0% obriga a escrever o motivo que sai na fatura. Se o restaurante não cobra IVA, a fatura leva a menção que o contabilista indicar.

## Configurar (Admin → Faturação)

1. Nome legal, NUIT e morada.
2. «O restaurante cobra IVA?» e a taxa normal.
3. Referência da autorização da AT. Obrigatória para ligar a faturação na operação real; em ensaio pode ficar vazia.
4. «Emitir fatura em cada venda paga», motivo, palavra-passe, «Guardar».

Só o administrador (`settings.manage`) altera. Fica na auditoria.

## Todos os meses

Gestão → Finanças → **Faturas emitidas**: escolha o mês, confira os totais por taxa e carregue em «Ficheiro para o contabilista (CSV)».

A lei obriga a comunicar as faturas emitidas à AT todos os meses. **O sistema não envia nada à AT.** O formato oficial do ficheiro não foi confirmado: o contabilista diz se o CSV serve ou que formato é preciso.

## M-Pesa, e-Mola e cartão

O cliente paga no terminal POS ou no telemóvel. No sistema, o caixa escolhe o meio, escreve a referência do talão e confirma o recebimento. **Não há ligação por API**, por decisão do utilizador. Um pagamento digital por confirmar não liquida a venda (regra PG-09).

## Gaveta do dinheiro

Liga-se por cabo à impressora de talões. No menu da gestão, em POS → Impressoras, abra «Configurar» na impressora do caixa, escolha «Gaveta do dinheiro ligada a esta impressora» e carregue em «Testar gaveta». Se não abrir, experimente a outra opção.

| Abre sozinha | Não abre |
| --- | --- |
| Abertura do caixa, pagamento em dinheiro, reembolso em dinheiro, suprimento, sangria, sinal ou despesa em dinheiro, transferência entre caixas e início da contagem | Pagamento por M-Pesa, e-Mola ou cartão; repetição do mesmo pedido; caixa sem gaveta configurada |

Para dar troco sem venda: Caixa → «Abrir gaveta», com motivo e autorização do gerente. Fica na auditoria e não muda o saldo.

Uma abertura que não chegue à impressora em 15 segundos é cancelada: uma gaveta nunca abre mais tarde sozinha. O serviço de impressão (`scripts\iniciar-impressao.ps1`) tem de estar ligado. **Falta o ensaio com uma gaveta real.**

## Base limpa: começar a sério

`scripts\base-limpa.ps1` apaga os dados do ensaio. Só o utilizador o corre; nada o corre sozinho.

1. Pede o utilizador e a palavra-passe de um administrador.
2. Mostra o que vai apagar.
3. Pede que escreva `LIMPAR`.
4. Faz uma cópia completa e verificada. **Se a cópia falhar, nada é apagado.**
5. Apaga tudo numa só transação: ou apaga tudo ou não apaga nada.

| Fica | Sai |
| --- | --- |
| Restaurante (nome, morada, contacto), a conta desse administrador, permissões e registo das cópias | Vendas, faturas de ensaio, produtos, mesas, dispositivos, impressoras, equipa, clientes, fornecedores, stock, finanças, imagens das TVs, dados de faturação e auditoria do ensaio (tudo isto continua na cópia) |

Depois disso acaba o «Modo ensaio»: as marcas desaparecem e as faturas passam à série real. **Com a primeira venda real, o comando recusa correr outra vez.**

Antes é preciso ter corrido `scripts\preparar-copias.ps1` uma vez.

## O que falta, fora do software

| O quê | Quem |
| --- | --- |
| Confirmar NUIT, regime de IVA, taxas e menções | Contabilista |
| Pedir a autorização à Direção da Área Fiscal, com fatura de exemplo e memória descritiva | Restaurante / contabilista |
| Confirmar se se aplica a certificação de software e como comunicar as faturas todos os meses | Contabilista / AT |
| Ensaiar a fatura na impressora térmica e a abertura da gaveta | No restaurante |

## O que se leu sobre as regras (22/12/2026)

Lido em resumos de pesquisa, **não nos textos oficiais** (a rede deste ambiente não abre esses sites). Serve para orientar a conversa com o contabilista, não como parecer.

- Elementos da fatura (artigo 27 do Código do IVA) e autorização prévia para faturas processadas por computador, com a menção «processada por computador»: [Código do IVA com alterações de 2025](https://mooremz.co.mz/wp-content/uploads/2025/04/Lei-n.o-32_2007-de-31-de-Dezembro-Codigo-do-Imposto-Sobre-o-Valor-Acrescentado_alteracoes-2025.pdf), [Boletim da República n.º 9, I Série, 29/02/2012](https://archive.gazettes.africa/archive/mz/2012/mz-government-gazette-series-i-dated-2012-02-29-no-9.pdf).
- Taxa normal de 16% em 2026: [Guia Fiscal 2026, RSM](https://www.rsm.global/mozambique/sites/default/files/media/documents/Mo%C3%A7ambique%20Guia%20Fiscal%202026.PT%20.pdf).
- Comunicação mensal das faturas emitidas: [DLA Piper](https://www.dlapiperafrica.com/pt/mozambique/insights/2025/Notice-from-the-Tax-Authority-Regarding-the-Obligation-to-Submit-Invoices-), [EY](https://www.ey.com/pt_mz/technical/tax-alerts/procedimento-de-comunicacao-das-facturas-emitidas-a-autoridade-tributaria-de-mocambique), [PwC](https://www.pwc.pt/pt/pwcinforfisco/flash/mocambique/novo-procedimento-at-mocambicana-facturas-emitidas.html).
- Faturação eletrónica e certificação de software em preparação: [OCAM, perguntas frequentes](https://ocam.org.mz/2025/06/perguntas-frequentes-sobre-a-facturacao-electronica/), [RSM, pacote fiscal 2026](https://www.rsm.global/mozambique/pt-pt/news/pacote-fiscal-2026-principais-alteracoes-fiscais-em-mocambique).

## No código

- Migration `2026_12_22_120000_create_invoicing`: `establishments.live_at`, `tax_rates`, `invoice_settings`, `invoice_series`, `invoices`, `invoice_lines`, `products.tax_rate_id`, dados do cliente em `sales`, `printer_settings.drawer_pin`, tipos `invoice` e `drawer` em `print_jobs`.
- `App\Actions\Pos\Invoices` emite; `App\Actions\Restaurant\ManageInvoicing` configura; `App\Http\Controllers\Erp\InvoiceController` lista e exporta; `PrintQueue::openDrawer` abre a gaveta; `App\Actions\Operations\CleanBase` limpa.
- `@rehearsal … @endrehearsal` mostra um texto só em ensaio.
- **Uma tabela nova é apagada pela base limpa, salvo se for posta na lista `KEPT` de `CleanBase`.** `CleanBaseTest` confirma-o.
- Testes: `InvoiceTest`, `CleanBaseTest`, `PrintQueueTest` (gaveta) e `ErpB2bTest` (encomendas faturadas).
