# Guião de ensaio: um dia completo no restaurante

Este guião leva-o, passo a passo, por um dia inteiro: preparar, comprar, abrir a caixa, vender, servir mesas, cozinhar, fechar e conferir. Faz-se num só computador, com quatro janelas do navegador. O telemóvel é opcional.

**Como usar.** Faça as partes por ordem. Em cada linha, faça o que está em «Faça» e compare com «Deve aparecer». Se bater certo, marque ☐. Se não bater, siga a secção «Se algo não bater certo», no fim.

**Porque é que os números importam.** Os valores deste guião saíram de um ensaio real do sistema, com estas mesmas quantidades. Se fizer tudo igual, tem de chegar ao mesmo dinheiro na caixa: **1050,00 MZN**.

> **Atenção.** É um ensaio com dados inventados. Fica tudo na base até correr a base limpa, explicada no fim em «Quando for para começar a sério». As faturas deste guião saem marcadas «ENSAIO» e não têm valor fiscal.

## Antes de começar

### Ligar o sistema

Abra o PowerShell na pasta do projeto e corra estes comandos, um de cada vez.

1. Trazer a última versão:

```powershell
git pull origin php
```

2. Atualizar o sistema (não apaga os dados que já tem):

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\preparar-local.ps1
```

3. Só se ainda não tiver nenhum administrador, criar o primeiro. O guião chama-lhe `admin1`; se o seu tiver outro nome, use o seu.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\criar-administrador.ps1
```

4. Ligar o sistema e deixar esta janela do PowerShell aberta:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\iniciar-local.ps1
```

O sistema abre em `http://127.0.0.1:8000`.

### As quatro janelas

Cada janela só aguenta uma pessoa de cada vez. Abra as quatro e deixe-as abertas até ao fim.

| Janela | Onde | Quem entra |
| --- | --- | --- |
| **Caixa** | Chrome normal | `caixa1`, o dia todo |
| **Cozinha** | Edge normal | `cozinha1`, o dia todo |
| **Garçom** | Chrome, janela anónima (Ctrl+Shift+N), estreita como um telemóvel | `garcom1`, o dia todo |
| **Escritório** | Edge, janela InPrivate (Ctrl+Shift+N) | `admin1`, `gerente1`, `stock1` e `financeiro1`, à vez |

### Regras que evitam enganos

- **Não carregue em «Sair» nas janelas Caixa e Cozinha.** Ao sair, o aparelho fica desligado do sistema e pede outra vez a credencial.
- No Escritório, para trocar de pessoa: nome no canto superior direito → «Sair».
- Alguns formulários pedem «Motivo» (pelo menos 5 letras) e «A sua palavra-passe». É a palavra-passe de quem está dentro.
- Quando pedir «Utilizador que autoriza», escreva `gerente1` e a palavra-passe do gerente.
- Guarde as palavras-passe e as credenciais num sítio seu. **Não as escreva neste guião nem as envie a ninguém.**
- Se já usou o sistema antes, alguns códigos podem já existir (use os que lá estão) e os números dos pedidos e vendas podem ser outros.

## Parte 1 — Pessoas, mesas e aparelhos

Janela **Escritório**, com `admin1`.

| ☐ | Faça | Deve aparecer |
| --- | --- | --- |
| ☐ | ADMIN → Equipa e acessos → «Criar». Nome «Gerente de ensaio», utilizador `gerente1`, perfil Gerente → «Criar conta e emitir acesso» | Um acesso temporário, mostrado **uma só vez**. Guarde-o e carregue em «Já guardei, continuar» |
| ☐ | Repita para `caixa1` (perfil Caixa), `garcom1` (Garçom), `cozinha1` (Cozinha), `stock1` (Stock) e `financeiro1` (Financeiro) | Seis pessoas novas na lista |
| ☐ | POS → Salões → «Criar registo»: código `S01`, nome «Salão principal» → «Guardar registo» | O salão na lista |
| ☐ | POS → Mesas → «Criar registo»: `M01` «Mesa 1» e depois `M02` «Mesa 2», ambas no Salão principal, 4 lugares | Duas mesas na lista |
| ☐ | ADMIN → Locais de stock → «Criar registo»: `ARM` «Armazém», `COZ` «Cozinha», `BAR` «Bar» (o tipo de local tem o mesmo nome) | Três locais na lista |
| ☐ | POS → Dispositivos → «Criar registo»: `POS01` «Caixa 1», tipo «POS / caixa». Depois «Editar» → «Emitir credencial» | A credencial da caixa, mostrada **uma só vez**. Guarde-a |
| ☐ | O mesmo para `KDS01` «Ecrã da cozinha», tipo «KDS / cozinha» | A credencial da cozinha. Guarde-a |

**Entre já com cada pessoa.** O acesso temporário só vale **30 minutos**. Entre com o utilizador e o acesso temporário, escolha uma palavra-passe nova (pelo menos 12 caracteres) e carregue em «Guardar palavra-passe».

| ☐ | Faça | Deve aparecer |
| --- | --- | --- |
| ☐ | Janela **Caixa**: `caixa1` | «Palavra-passe alterada.» |
| ☐ | Janela **Cozinha**: `cozinha1` | «Palavra-passe alterada.» |
| ☐ | Janela **Garçom**: `garcom1` | «Palavra-passe alterada.» |
| ☐ | Janela **Escritório**: saia de `admin1`; entre e saia com `stock1`, depois `financeiro1`, e por fim `gerente1` (este fica dentro) | «Palavra-passe alterada.» em cada um |

Se um acesso já expirou: `admin1` → Equipa e acessos → abra a pessoa → «Revogar acesso e emitir segredo».

Notas: ______________________________________________________________

## Parte 2 — Produtos e preços

Janela **Escritório**, com `gerente1`.

| ☐ | Faça | Deve aparecer |
| --- | --- | --- |
| ☐ | GESTÃO → Produtos → Catálogo → «Mais» → «Nova categoria»: `BEB` «Bebidas», `PRA` «Pratos», `ING` «Ingredientes» | As três categorias |
| ☐ | «Mais» → «Contas recebedoras digitais»: código `MPESA1`, meio M-Pesa, nome «M-Pesa do restaurante» → «Criar conta recebedora» | A conta criada |
| ☐ | «Adicionar Produto»: `FRANGO` «Frango cru», Ingredientes, Quilograma. **Tire** «Habilitar no POS», **marque** «Controla stock», local Cozinha → «Criar produto» | O produto criado, sem preço |
| ☐ | «Adicionar Produto»: `AGUA` «Água 500 ml», Bebidas, Unidade. **Marque** «Controla stock», local Bar. Depois, no produto, «Definir preço»: 50 | 50,00 MZN |
| ☐ | «Adicionar Produto»: `GRELHADO` «Frango grelhado», Pratos, Unidade, local Cozinha. **Não** marque «Controla stock». Depois «Definir preço»: 350 | 350,00 MZN |

Notas: ______________________________________________________________

## Parte 3 — Compra, armazém e receita

Janela **Escritório**. Aqui troca-se de pessoa: quem compra não aprova.

| ☐ | Quem | Faça | Deve aparecer |
| --- | --- | --- | --- |
| ☐ | `stock1` | GESTÃO → Compras → Fornecedores → «Novo fornecedor»: `F01` «Avícola de ensaio» → «Guardar fornecedor» | O fornecedor na lista |
| ☐ | `stock1` | Compras → Compras → «Nova compra»: Avícola de ensaio, receção no Armazém. Linha 1: Frango cru, 10, custo 200. Linha 2: Água, 24, custo 25 → «Guardar rascunho» | Total **2600,00 MZN** |
| ☐ | `stock1` | «Submeter» | A compra fica à espera do gerente |
| ☐ | `gerente1` | Compras → Compras → abra a compra → «Aprovar compra» | A compra aprovada |
| ☐ | `stock1` | Abra a compra. Recebido: frango 10, água 24. Documento `GUIA-1` → «Confirmar conferência» | «Receção confirmada» |
| ☐ | `stock1` | Produtos → Stock por lote → «Transferir»: Frango cru, do Armazém para a Cozinha, 5 | Frango: 5 kg no Armazém e 5 kg na Cozinha |
| ☐ | `stock1` | «Transferir»: Água, do Armazém para o Bar, 24 | Água: 24 no Bar |
| ☐ | `gerente1` | Produtos → Receitas → Frango grelhado. Rendimento 1; Frango cru 0,250 → «Guardar rascunho» → «Pôr em vigor» | A receita em vigor |
| ☐ | `gerente1` | Produtos → Stock por lote → «Ativar a partir de agora» | «Stock automático ativo desde…» |

O último passo é importante: sem ele, as vendas não descontam o stock. Se o botão não aparecer, já estava ativo.

Notas: ______________________________________________________________

## Parte 4 — Abrir a caixa e vender ao balcão

Janela **Caixa**, com `caixa1`.

| ☐ | Faça | Deve aparecer |
| --- | --- | --- |
| ☐ | Abra «Ponto de Venda», cole a credencial da caixa → «Vincular terminal» | O balcão, com «Caixa 1» |
| ☐ | «Abrir caixa»: fundo 1000 e, em «Utilizador que autoriza», ponha `caixa1` → «Autorizar e abrir caixa» | **Tem de recusar:** «Não foi possível autorizar.» O caixa não se autoriza a si próprio |
| ☐ | Outra vez, agora com `gerente1` | «Operação registada.» |
| ☐ | Menu → Balcão → «Novo pedido». Toque duas vezes em Água → «Registar» | Por receber **100,00 MZN** |
| ☐ | Dinheiro. «Dinheiro entregue»: 200 | Troco **100,00 MZN** |
| ☐ | «Registar pagamento» | «Venda liquidada» |
| ☐ | «Novo pedido»: 1 Frango grelhado e 1 Água → «Registar» | Por receber **400,00 MZN** |
| ☐ | M-Pesa, conta «M-Pesa do restaurante», referência `ENSAIO001` → «Registar pagamento» | Continua por receber 400,00: o sistema ainda não acredita no pagamento |
| ☐ | Fonte: «Conferido no telefone do restaurante», marque «Verifiquei que o restaurante recebeu este montante» → «Confirmar recebimento digital» | «Venda liquidada» |

Notas: ______________________________________________________________

## Parte 5 — Mesa 1, com o garçom e a cozinha

| ☐ | Janela | Faça | Deve aparecer |
| --- | --- | --- | --- |
| ☐ | Cozinha | Abra «Pedidos da Cozinha», cole a credencial da cozinha → «Vincular ecrã» | Três colunas vazias |
| ☐ | Garçom | Abra «Mesas no Telemóvel» → toque na Mesa 1 | A Mesa 1 aberta |
| ☐ | Garçom | Frango grelhado, quantidade 2 → «+». Água, quantidade 2 → «+» | Os dois produtos no consumo |
| ☐ | Garçom | Em «Enviar para a cozinha», ponha a Água a 0 → «Enviar para a cozinha» | O pedido em «Por preparar» |
| ☐ | Cozinha | Espere até 10 segundos | «2× Frango grelhado», Mesa 1 |
| ☐ | Cozinha | «Confirmar preparação» e depois «Marcar pronto» | «Por entregar» passa a 1 |
| ☐ | Garçom | «Levei à mesa» → «Pedir a conta ao caixa» | «Conta pedida ao caixa às…» |
| ☐ | Caixa | Menu → Mesas → Mesa 1 | A mesa amarela, 800,00 MZN |
| ☐ | Caixa | «Adicionar produtos» → «Registar» → «Confirmar venda dos itens selecionados» | Por receber **800,00 MZN** |
| ☐ | Caixa | Dinheiro → botão «1000,00 MZN» | Troco **200,00 MZN** |
| ☐ | Caixa | «Registar pagamento» → «Voltar» → «Encerrar» → «Encerrar atendimento e libertar mesas» | Em Mesas: «Livre · 2» |

No ecrã do caixa, cada produto diz onde está. Os grelhados passam de «Na cozinha 2» a «Entregue 2» quando o garçom carrega em «Levei à mesa». As águas ficam em «Por enviar 2», porque não foram para a cozinha.

Notas: ______________________________________________________________

## Parte 6 — Mesa 2

Escolha **um** dos dois caminhos. O valor é o mesmo, 400,00 MZN, e os números finais também.

### Caminho A — sem telemóvel

| ☐ | Janela | Faça | Deve aparecer |
| --- | --- | --- | --- |
| ☐ | Garçom | Mesa 2: 1 Frango grelhado e 1 Água → «Enviar para a cozinha» (os dois) | O pedido em «Por preparar» |
| ☐ | Cozinha | «Confirmar preparação» → «Marcar pronto» | «Por entregar» 1 |
| ☐ | Garçom | «Levei à mesa» → «Pedir a conta ao caixa» | «Conta pedida ao caixa às…» |

### Caminho B — com telemóvel, como se fosse o cliente

O telemóvel tem de estar no mesmo Wi-Fi do computador. Primeiro, abra o sistema à rede:

1. No PowerShell onde o sistema corre, carregue em Ctrl+C.
2. Ligue-o outra vez, agora aberto à rede. Se o Windows perguntar, permita só em redes privadas.

```powershell
cd restaurante-core
```

```powershell
..\.tools\php\php.exe artisan serve --host=0.0.0.0 --port=8000
```

3. Noutra janela do PowerShell, veja o número em «Endereço IPv4» (por exemplo 192.168.1.10):

```powershell
ipconfig
```

As janelas do computador continuam em `http://127.0.0.1:8000`.

| ☐ | Janela | Faça | Deve aparecer |
| --- | --- | --- | --- |
| ☐ | Escritório (`admin1`) | POS → QR das mesas → Mesa 2 → «Emitir QR» | «Código QR de Mesa 2 emitido.» |
| ☐ | Escritório | Em «Endereço do servidor na rede do restaurante», escreva `http://` + o seu número + `:8000` → «Imprimir com este endereço» | O QR da Mesa 2 no ecrã (não precisa de imprimir) |
| ☐ | Telemóvel | Leia o QR com a câmara | O menu da Mesa 2 |
| ☐ | Telemóvel | Junte 1 Frango grelhado e 1 Água → «Rever o pedido» → «Enviar pedido» | Total 400,00 MZN; «Aguarda a aprovação do garçom» |
| ☐ | Garçom | Abra Mesas → «Aprovar e enviar para a cozinha» | O pedido na cozinha |
| ☐ | Cozinha | «Confirmar preparação» → «Marcar pronto» | «Por entregar» 1 |
| ☐ | Garçom | Mesa 2 → «Levei à mesa» | O pedido entregue |
| ☐ | Telemóvel | «Pedir a conta» | «Conta pedida. Um garçom vem à mesa» |
| ☐ | Garçom | «Vou eu · avisar o caixa» → «Concluída» | A chamada sai da lista |

### Cobrar a Mesa 2 (nos dois caminhos)

| ☐ | Janela | Faça | Deve aparecer |
| --- | --- | --- | --- |
| ☐ | Caixa | Menu → Mesas → Mesa 2 → «Adicionar produtos» → «Registar» → «Confirmar venda dos itens selecionados» | Por receber **400,00 MZN** |
| ☐ | Caixa | M-Pesa, referência `ENSAIO002` → «Registar pagamento» → confirme o recebimento como na Parte 4 | «Venda liquidada» |
| ☐ | Caixa | «Voltar» → «Encerrar» → «Encerrar atendimento e libertar mesas» | «Atendimento encerrado» |

Notas: ______________________________________________________________

## Parte 7 — Devolução, cofre e despesa

| ☐ | Janela | Faça | Deve aparecer |
| --- | --- | --- | --- |
| ☐ | Caixa | Menu → Caixa → abra a primeira venda (as 2 águas) → «Devolver uma parcela ou cancelar o restante». Devolver uma quantidade, Água, 1, «Ainda não usado», autorização do `gerente1` → «Autorizar correção da venda» | Crédito a devolver: 50,00 MZN |
| ☐ | Caixa | «Devolver Dinheiro»: 50, marque a confirmação, `gerente1` → «Autorizar e registar saída de dinheiro» | Reembolsado: 50,00 MZN |
| ☐ | Caixa | Menu → Caixa → «Sangria · saída», 500, `gerente1`, motivo «Dinheiro para o cofre» → «Autorizar movimento» | «Operação registada.» |
| ☐ | Escritório (`financeiro1`) | Finanças → Contas a pagar → «Nova despesa»: Outras, «Loja do gás», «Botija de gás para a cozinha», 300 → «Registar despesa» | «Aguarda aprovação do gerente; nada foi pago.» |
| ☐ | Escritório (`gerente1`) | Contas a pagar → abra a despesa → «Aprovar despesa» | «Despesa aprovada.» |
| ☐ | Caixa | Menu → Saídas de caixa → «Pagar em dinheiro» | «Pagamento de 300,00 MZN registado; o dinheiro saiu desta sessão.» |

Notas: ______________________________________________________________

## Parte 8 — Fechar a caixa

Primeiro o caixa conta o dinheiro sem saber quanto o sistema espera. Aqui engana-se de propósito, para ver a diferença aparecer.

| ☐ | Janela | Faça | Deve aparecer |
| --- | --- | --- | --- |
| ☐ | Caixa | Menu → Caixa → «Fecho da sessão» → «Iniciar contagem cega» | Só o campo «Total contado», sem o valor esperado |
| ☐ | Caixa | Conte **1040** → «Submeter contagem» | Esperado **1050,00**; diferença **−10,00 MZN** |
| ☐ | Caixa | «Rejeitar esta contagem e contar novamente», `gerente1` → «Autorizar recontagem» | Volta a pedir o total |
| ☐ | Caixa | Conte **1050** → «Submeter contagem» | Diferença **0,00 MZN** |
| ☐ | Caixa | Autorização do `gerente1` → «Autorizar fecho definitivo» | Fecho da sessão; digitais confirmados 800,00 MZN |

### De onde vêm os 1050,00 MZN

| Movimento | Dinheiro (MZN) |
| --- | ---: |
| Fundo de abertura | 1000,00 |
| Venda das 2 águas | + 100,00 |
| Mesa 1 | + 800,00 |
| Devolução de 1 água | − 50,00 |
| Sangria para o cofre | − 500,00 |
| Botija de gás | − 300,00 |
| **Tem de estar na gaveta** | **1050,00** |

Os dois pagamentos por M-Pesa (800,00) não entram na gaveta.

Notas: ______________________________________________________________

## Parte 9 — Conferir o dia

Janela **Escritório**.

| ☐ | Quem | Faça | Deve aparecer |
| --- | --- | --- | --- |
| ☐ | `stock1` | Produtos → Stock por lote | Frango: 5 kg no Armazém e **4 kg** na Cozinha (4 grelhados × 0,250). Água: **18** no Bar |
| ☐ | `stock1` | Produtos → Contagens → «Iniciar contagem»: Bar. Conte 19 águas → «Submeter contagem» | «Contagem submetida para aprovação.» |
| ☐ | `gerente1` | Contagens → abra a contagem → «Aprovar e ajustar as diferenças», motivo «Água devolvida voltou ao bar» → «Confirmar decisão» | Diferença 1; «Decisão registada.» |
| ☐ | `gerente1` | Finanças → Resumo | Vendas líquidas **1650,00**; recebido **1650,00**; por receber 0,00 |
| ☐ | `gerente1` | Relatórios | Margem **1300,00 MZN**, 78,8 % |
| ☐ | `gerente1` | ADMIN → Auditoria | Todas as ações do dia, com nome e hora |

A água devolvida não volta sozinha ao stock: é a contagem que a repõe. Por isso o sistema diz 18 e no bar estão 19.

Se já tinha feito vendas hoje nesta base, os totais de Finanças e Relatórios incluem-nas.

Notas: ______________________________________________________________

## Parte 10 — Quando algo corre mal

| ☐ | Janela | Faça | Deve aparecer |
| --- | --- | --- | --- |
| ☐ | Caixa | Abra a caixa outra vez, com fundo 1000 e `gerente1`. «Novo pedido» com 1 Água, **sem** registar | O pedido no ecrã |
| ☐ | PowerShell | Ctrl+C, para simular uma falha | O sistema parado |
| ☐ | Caixa | «Registar» | Uma página de erro do navegador |
| ☐ | PowerShell | Ligue o sistema outra vez, com o comando que usou | O sistema ligado |
| ☐ | Caixa | Abra `http://127.0.0.1:8000/pos` → «Retomar» | O pedido com a Água. Não se perdeu |
| ☐ | Caixa | «Registar» → «Valor exato» → carregue **duas vezes seguidas** em «Registar pagamento» | **Um só** pagamento de 50,00 MZN |
| ☐ | Garçom | Escreva o endereço `http://127.0.0.1:8000/erp/compras` | «Acesso não autorizado» |
| ☐ | Caixa | Feche a caixa como na Parte 8, contando 1050 | Diferença 0,00 MZN |

Notas: ______________________________________________________________

## Opcional — Comprovativo e cópia de segurança

**Comprovativo.** Numa venda liquidada, carregue em «Imprimir comprovativo». Se não tiver impressora, escolha «Guardar como PDF». Depois marque «Saiu completo e legível» → «Registar resultado».

**Fatura em ensaio.** Precisa da caixa aberta (Parte 3).

| ☐ | Janela | Faça | Deve aparecer |
| --- | --- | --- | --- |
| ☐ | Escritório | Entre como `admin1` → Admin → Faturação. Escreva um nome legal, o NUIT `400123456` e uma morada, todos inventados. Marque «Emitir fatura em cada venda paga», escreva o motivo e a sua palavra-passe → «Guardar» | «As faturas saem em ensaio.» |
| ☐ | Caixa | Novo pedido: 2 Frango grelhado e 1 Água 500 ml → «Registar». Dinheiro entregue: 1000. Abra «Fatura com nome ou NUIT», escreva `Empresa Cliente, Lda` e o NUIT `500111222` → «Registar pagamento» | «Fatura ENSAIO FT 2026/1 emitida.» e troco 250,00 MZN |
| ☐ | Caixa | No cartão «Fatura», «Imprimir». Escolha «Papel de 80 mm» ou «Folha A4» | Valor sem IVA 646,55 · IVA 103,45 · Total 750,00 |
| ☐ | Caixa | Volte à venda → «Corrigir nome ou NUIT» → NUIT `500333444`, autorização de `gerente1` → «Anular e emitir outra» | Nota de crédito ENSAIO NC 2026/1 e fatura ENSAIO FT 2026/2 |
| ☐ | Escritório | Gestão → Finanças → Faturas emitidas | Total faturado 750,00 MZN: 2 faturas, menos 1 nota de crédito |

O número da fatura e o ano mudam se já tiver feito outras.

**Cópia de segurança.** Na pasta do projeto, com o sistema ligado noutra janela. O primeiro comando só é preciso uma vez.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\preparar-copias.ps1
```

```powershell
cd restaurante-core
```

```powershell
..\.tools\php\php.exe artisan copia:criar
```

Deve aparecer «Cópia completa verificada».

## Se algo não bater certo

1. **Não repita um pagamento.** Veja primeiro, em Menu → Caixa, se a venda já lá está.
2. Tire uma fotografia do ecrã, sem palavras-passe nem credenciais.
3. Escreva estas cinco linhas e envie-as na conversa:

```text
Parte e linha:
Janela e utilizador:
O que fiz:
O que devia aparecer:
O que apareceu (frase exata) e a que horas:
```

| Problema | O que fazer |
| --- | --- |
| Não consigo entrar | Depois de 5 tentativas erradas, espere 1 minuto |
| «Não foi possível autorizar» | Confirme `gerente1` e a palavra-passe **do gerente** |
| Pede outra vez a credencial do aparelho | A janela saiu ou esteve 2 horas parada. Cole a credencial; se a perdeu, `admin1` → POS → Dispositivos → Editar → «Emitir credencial» |
| O pedido não aparece na cozinha | Espere 10 segundos; confirme que o garçom carregou em «Enviar para a cozinha» |
| O stock não desceu | Confirme «Ativar a partir de agora», na Parte 3 |
| O telemóvel não abre o QR | Mesmo Wi-Fi? Sistema ligado com `0.0.0.0`? Porta 8000 permitida na firewall do Windows? |

## Testar os aparelhos

O programa foi ensaiado com impressoras, telemóvel e TV **simulados**. Com aparelhos verdadeiros ainda ninguém testou: é isso que esta parte faz. Pode fazê-la por qualquer ordem, depois da Parte 1 e da Parte 2.

### Primeiro: abrir o sistema à rede

Os aparelhos têm de estar no mesmo Wi-Fi ou cabo que o computador do sistema.

1. Ligue o sistema aberto à rede, como no «Caminho B» da Parte 6. Se o Windows perguntar, permita só em redes privadas.
2. Veja o «Endereço IPv4» com `ipconfig`. Aqui usa-se `192.168.1.10` como exemplo: troque pelo seu.
3. No router, reserve esse número para o computador e um número para cada impressora de rede. Se mudarem, os aparelhos deixam de os encontrar.

### Três impressoras: recibos, cozinha e snack bar

Noutra janela do PowerShell, na pasta do projeto, ligue o serviço de impressão e deixe-a aberta:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\iniciar-impressao.ps1
```

| ☐ | Quem | Faça | Deve aparecer |
| --- | --- | --- | --- |
| ☐ | `admin1` | POS → Dispositivos → «Criar registo», três vezes: `IMP01` «Impressora dos recibos», `IMP02` «Impressora da cozinha», `IMP03` «Impressora do snack bar», tipo «Impressora» | Três impressoras na lista |
| ☐ | `admin1` | POS → Impressoras → «Ativar» → «Emitir credencial» → «Já guardei, continuar», em cada uma. A impressora não usa a credencial: serve só para a ativar | Sem a marca «Inativa» |
| ☐ | `admin1` | «Configurar» em cada uma: **ligação** e **endereço** (ver abaixo), papel e «Pedidos que imprime sozinha»: recibos «Nenhuns», cozinha «Cozinha», snack bar «Snack bar» | «Impressora configurada» |
| ☐ | `admin1` | «Imprimir página de teste» em cada uma | A régua numa só linha e os acentos certos. Se não, mude o papel ou os caracteres |
| ☐ | `admin1` | Em baixo, «Caixas e cozinha»: Caixa 1 imprime em «Impressora dos recibos» → «Guardar» | «Caixa 1: as cópias saem na impressora escolhida» |
| ☐ | `gerente1` | GESTÃO → Produtos → Catálogo → «Mais» → «Cozinha ou snack bar»: escolha onde se prepara cada categoria (por exemplo, Bebidas no snack bar) → «Guardar» | «Catálogo atualizado» |
| ☐ | Garçom | Numa mesa, 2 Frango grelhado e 1 Água → «Enviar para a cozinha» | O frango sai na cozinha e a água no snack bar, com o mesmo número de pedido |
| ☐ | Caixa | Receba em dinheiro e carregue em «Imprimir comprovativo» (ou em «Imprimir», na fatura) | Sai na impressora dos recibos; a gaveta abre |

**Endereço da impressora:**

- **Impressora de rede (cabo ou Wi-Fi):** ligação «Rede», endereço `192.168.1.50:9100`, com o número da sua impressora. Muitas imprimem esse número se as ligar com o botão FEED carregado.
- **Impressora USB:** instale-a no Windows, partilhe-a (Propriedades → Partilha) com um nome curto sem acentos e escolha a ligação «Impressora partilhada no Windows», endereço `\\NOME-DO-PC\Cozinha`.

**Bom saber:**

- Se só tiver uma impressora para tudo o que se prepara, configure só a da «Cozinha»: o pedido inteiro sai nela.
- Só saem os pedidos **enviados** (mesas, para levar, entregas e QR). Uma venda direta no balcão não vai para a cozinha nem para o snack bar.
- O ecrã da cozinha mostra o pedido inteiro, com a marca «Snack bar» no que é de lá. É nele que se marca «Pronto».
- Se um produto for **cancelado** depois de enviado, o aviso aparece no ecrã da cozinha e **não sai em papel**: avise o snack bar.
- Se um talão não sair, no ecrã da cozinha carregue em «Não saiu?». O do snack bar tem ali «Imprimir outra vez no snack bar».

### Gaveta do dinheiro

| ☐ | Faça | Deve aparecer |
| --- | --- | --- |
| ☐ | `admin1`: POS → Impressoras → impressora dos recibos → «Configurar» → «Gaveta do dinheiro ligada a esta impressora» → «Sim, no pino 2» → «Guardar» → «Testar gaveta» | A gaveta abre. Se não abrir, escolha o pino 5 |
| ☐ | Caixa: um pagamento em dinheiro e outro por M-Pesa | Abre no dinheiro; fica fechada no M-Pesa |

### Telemóveis

| ☐ | Faça | Deve aparecer |
| --- | --- | --- |
| ☐ | **Garçom:** no telemóvel, abra `http://192.168.1.10:8000` e entre com `garcom1` → «Mesas no Telemóvel» | As mesas |
| ☐ | Envie um pedido a andar pela sala | O pedido na cozinha. Se o Wi-Fi falhar, aparece um aviso e nada se perde nem se repete |
| ☐ | **Cliente:** Parte 6, «Caminho B» (QR da mesa) | O menu da mesa |

Enquanto não houver domínio, é normal o telemóvel dizer «Não seguro»: o endereço ainda não tem HTTPS. Teste só no seu Wi-Fi.

### Ecrã da cozinha num computador

| ☐ | Faça | Deve aparecer |
| --- | --- | --- |
| ☐ | No computador da cozinha, abra `http://192.168.1.10:8000`, entre com `cozinha1` e vincule-o com a credencial do `KDS01`. Se testar no próprio PC do sistema, use a janela Cozinha | «Pedidos» |
| ☐ | Carregue em F11 (ecrã inteiro) e, no menu ☰, em «Ativar som» | Um aviso sonoro em cada pedido novo |
| ☐ | Leia os pedidos a dois metros; deixe ligado um turno inteiro | Continua a atualizar sozinho |

Se mais tarde usar uma TV em vez do computador, precisa de rato, teclado ou toque: é ali que se carrega em «Confirmar preparação» e «Marcar pronto».

### TV do menu

| ☐ | Faça | Deve aparecer |
| --- | --- | --- |
| ☐ | `admin1`: POS → Dispositivos → «Criar registo»: `TV01` «TV da sala», tipo «TV» → «Editar» → «Emitir credencial» | A credencial da TV. Guarde-a |
| ☐ | POS → TVs → «Nova playlist» «Menu» → «Acrescentar menu» → «Voltar às TVs» | A playlist com 1 item |
| ☐ | «Playlist principal» → «Menu» → «Guardar» → «Publicar nesta TV» | «Publicação n.º 1» |
| ☐ | No navegador da TV, abra `http://192.168.1.10:8000/tv`, escreva a credencial e carregue em «Ativar» | O menu com os preços |
| ☐ | Desligue e volte a ligar a TV | Abra outra vez o mesmo endereço: volta sem pedir a credencial |

### Falha de luz

| ☐ | Faça | Deve aparecer |
| --- | --- | --- |
| ☐ | Desligue e volte a ligar o computador do sistema; ligue outra vez o sistema e o serviço de impressão | As vendas continuam lá |

Anote o modelo de cada aparelho e o que falhou. Se uma impressora não funcionar, basta o modelo e uma fotografia da página de teste.

## Quando for para começar a sério

Faça isto uma só vez, quando acabar os ensaios. Apaga vendas, produtos, mesas, aparelhos e contas do ensaio. Fica o restaurante e a sua conta de administrador.

1. Feche a caixa e todas as janelas do sistema.
2. Se ainda não preparou as cópias, corra primeiro `preparar-copias.ps1`, na secção acima.
3. Na pasta do projeto:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\base-limpa.ps1
```

4. Escreva o seu utilizador, a palavra-passe e, no fim, `LIMPAR`. O programa guarda antes uma cópia completa; se a cópia falhar, não apaga nada.
5. Deve aparecer «Base limpa. O modo ensaio acabou». Entre no sistema: a marca «Modo ensaio» desapareceu.
6. Crie os dados reais: Admin → Configurações e Faturação; depois aparelhos, impressoras, mesas, equipa e produtos.

Depois da primeira venda real, este programa recusa voltar a correr. **Antes de entregar faturas a clientes, trate da autorização da Autoridade Tributária** com o contabilista; o que falta está em `docs/FATURACAO.md`.

## Resultado do ensaio

Data: ____ / ____ / ______   Quem fez: ______________________________

☐ Correu tudo como no guião   ☐ Houve diferenças, anotadas em cada parte

Dinheiro contado no fecho da Parte 8: ______________ MZN (esperado: 1050,00)
