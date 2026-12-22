# Telas para desenhar no Codex

Pedido do responsável em 21/12/2026: o desenho das telas passa a ser feito no Codex. O Claude aplica depois o desenho a todo o sistema (Blade, CSS e JavaScript), sem mexer nas regras.

**Estado (22/12/2026):** encerrado. O responsável aprovou `design/restaurante-gestao-pos.html` e esse desenho foi aplicado às 73 telas (DEC-025; ver docs/10, «Desenho aprovado aplicado»). Os lotes 2 e 3 já não são precisos. Este documento fica como inventário das telas; não voltar a usar as maquetes do lote 1 como referência.

Este documento diz ao Codex **quantas telas fazer, o que cada uma mostra e como entregar**.

---

## 1. Instruções para o Codex (copiar e colar)

> Lê `docs/TELAS-PARA-DESENHO.md` e `AGENTS.md`. Desenha as telas do lote pedido como **maquetes estáticas em HTML + CSS**, dentro da pasta `design/` na raiz do repositório.
>
> - **Não alteres** nada em `restaurante-core/`: nem Blade, nem rotas, nem CSS, nem JavaScript, nem testes. O Claude faz essa parte.
> - Usa os dados de exemplo da secção 4 e os textos de cada tela. Não inventes funções que não estão descritas.
> - Faz commit e push no branch `php` quando terminares cada lote.

### Formato de entrega

```
design/
  README.md              o que foi feito, decisões de cor/tipo, o que ficou por fazer
  base.css               todo o estilo: variáveis (:root), componentes, layouts
  fontes/                só se usares um tipo de letra próprio (ficheiros .woff2 + licença)
  icones/                ícones em SVG (ou desenhados dentro do HTML)
  telas/
    00-componentes.html  folha com todos os componentes e estados
    p03-venda.html       uma página por tela, com o código da lista abaixo
    ...
```

Regras técnicas:

- **Sem Internet.** Nada de CDN, Google Fonts, ícones ou imagens externas. Um tipo de letra só pode entrar se for de licença livre (SIL OFL ou Apache) e com os ficheiros em `design/fontes/`.
- **CSS:** pode usar Bootstrap 5.3 (já instalado no sistema) ou CSS próprio, mas sem outras bibliotecas. Cores, tamanhos e espaços vão em variáveis no `:root` de `base.css`.
- **HTML:** usar elementos verdadeiros (`<button>`, `<a>`, `<form>`, `<label>`, `<table>`). JavaScript só para demonstrar um comportamento, nunca para desenhar.
- **Tamanhos:**
  - POS e ERP/ADM a 1366×768 e 1920×1080;
  - telemóvel (MVL e cliente) a 390×844;
  - cozinha e TV a 1920×1080;
  - papel de impressão a 80 mm de largura.
- **Toque:** botões de ação com pelo menos 44 px de altura (no POS, 56 px ou mais).
- **Acessibilidade:** foco do teclado visível, texto com contraste suficiente, e estado nunca indicado só pela cor (cor + texto ou ícone).
- **Estados:** em cada tela, mostrar também (na mesma página, mais abaixo, ou em ficheiro `-estados.html`): lista vazia, erro de validação junto ao campo, sem permissão, sem ligação ao servidor.

### Regras de conteúdo (do projeto)

- Português de Moçambique, sem estrangeirismos desnecessários.
- Dinheiro sempre `350,00 MZN`: vírgula decimal, duas casas, sem separador de milhares (`1250,00 MZN`). Hora de Maputo: `21/12/2026 14:35`.
- **Sem marca inventada.** O nome é «Sistema de Restaurante» até o responsável escolher um. Não usar logótipos, nomes ou ecrãs de outros produtos (Vendus, etc.).
- O sistema está em **modo ensaio**. As vendas são internas: não é fatura. Isso tem de continuar visível, de forma discreta, no POS.
- Não desenhar funções que ainda não existem: pagamento na entrega, gaveta de dinheiro, fatura fiscal, sincronização com a nuvem.

---

## 2. Quantas telas

O sistema tem **73 telas**. Muitas do ERP e do ADM seguem o mesmo padrão (lista, detalhe, formulário). Por isso, o Codex só precisa de desenhar **1 folha de componentes + 28 peças**: 27 telas e o painel de aprovação do gerente. As outras 46 telas o Claude faz com os mesmos modelos.

| Lote | O que entregar | Telas |
|---|---|---|
| **1. POS principal** (fazer primeiro e mostrar ao responsável) | 00 componentes, C1, C3, P2, P3, P4, P5, P6, P8 | 1 + 8 |
| **2. Restante operação** | P7, P9, P10, P16, K2, M1, M2, Q1, Q2, Q3 | 10 |
| **3. Modelos de gestão** | G1, G2, G3, G4, E2, E23, A4, A13, T2, X1 | 10 |
| **Total a desenhar** | | **1 + 28** (+1 opcional: K4) |

Depois de cada lote: o responsável devolve ao Claude, que aplica no sistema e mostra o resultado.

---

## 3. As telas

Para cada tela: **quem usa · aparelho · o que mostra · ações · textos obrigatórios**. Os textos obrigatórios são frases que os testes automáticos procuram; podem mudar de lugar e de estilo, mas o texto tem de existir.

### 00 · Folha de componentes (desenhar)

Na folha de componentes devem aparecer:

- **Botões:** principal, secundário, perigoso («Cancelar pedido»), só texto e só ícone. Cada um nos estados normal, foco, desativado e a enviar.
- **Campos:** texto, dinheiro (com «MZN»), quantidade com unidade (`2 un`, `1,250 kg`), seleção, caixa de verificação, interruptor, área de texto. Cada campo com ajuda e com erro.
- **Tabela:** com cabeçalho, filtro, paginação, linha selecionada e lista vazia.
- **Etiquetas de estado:** Rascunho, Por aprovar, Aprovada, Liquidada, Por liquidar, Pendente, Divergência, Cancelado, Pronto.
- **Avisos e mensagens:**
  - aviso informativo, de atenção, de erro e de sucesso;
  - mensagem temporária («Operação registada.»);
  - aviso fixo «Sem ligação ao servidor».
- **Painel de aprovação do gerente:** utilizador do gerente, palavra-passe e motivo. É usado em descontos, abertura de caixa e correções.
- **Navegação:**
  - cartão de resumo (número + legenda);
  - separadores;
  - menu lateral (ERP/ADM);
  - barra superior do POS.

### Comum

| Código | Tela | Endereço | Notas |
|---|---|---|---|
| **C1** (desenhar) | Entrar | `/login` | Utilizador e palavra-passe; mensagem de erro; nome «Sistema de Restaurante». Texto: «Bem-vindo». |
| C2 | Alterar palavra-passe | `/palavra-passe` | Atual, nova, confirmar. |
| **C3** (desenhar) | Início | `/` | Nome do restaurante. Um cartão por módulo a que o utilizador tem acesso: POS · Balcão, MVL · Mesas no telemóvel, Cozinha · KDS, ERP · Stock e compras, Catálogo, Administração, A minha conta. |
| C4 | Página de erro | 403/404/409/419/422/429/500 | Um só modelo: código, explicação simples, botão «Voltar ao início». |

### POS (caixa táctil · computador com ecrã de toque, 1366×768 ou maior)

A barra superior do POS tem as secções Balcão, Mesas, Takeaway e entregas, Caixa, Pendentes, Encomendas B2B, Saídas de caixa e Catálogo. Mostra a secção ativa, o nome do utilizador, «Sair» e a indicação «modo ensaio».

| Código | Tela | O que mostra | Ações | Textos obrigatórios |
|---|---|---|---|---|
| P1 | Vincular este POS | Campo «Credencial do dispositivo» | Vincular terminal | «Vincular este POS» |
| **P2** (desenhar) | Balcão | Nome do terminal; estado do caixa (aberto/em contagem/fechado); pedidos em rascunho (Pedido #, n.º de linhas); últimas vendas (venda, total, saldo, estado); terminal e últimos fechos | **Novo pedido** (grande); retomar rascunho; ver caixa | «Balcão», «Novo pedido» |
| **P3** (desenhar) | Venda (pedido) | **A tela mais importante.** Categorias; produtos em botões grandes (nome, preço, quantidade já no pedido); pesquisa; «×N» (quantidade antes de tocar); talão com linhas (quantidade, nome, observação, total); total | Tocar produto = adiciona; na linha: −, +, remover, quantidade, observação; desconto (com aprovação do gerente); atualizar preços; **Cobrar (valor)** | «Adicionar produtos» |
| **P4** (desenhar) | Pagamento da venda | Valor por receber; produtos confirmados (produto, quantidade `3 un`, total); resumo (venda original, correções, recebido, reembolsado, saldo); pagamentos feitos; correções e reembolsos; recibo | Meio: Dinheiro, M-Pesa, e-Mola, Cartão; montante; dinheiro entregue + valores rápidos + troco; conta e referência (digital); dividir por pessoas; **Registar pagamento**; imprimir recibo | «Registar pagamento», «Liquidada», «Desconto incluído», «Reembolsado da venda», «Crédito a devolver», «Autorizar correção da venda» |
| **P5** (desenhar) | Mesas | Mapa por salão: cada mesa livre/ocupada/conta pedida, total por cobrar, hora, pessoas, «N pronto na cozinha». Legenda. Juntar várias mesas num atendimento | Tocar mesa livre = abrir; tocar ocupada = entrar | «1 pronto na cozinha», «Abrir atendimento», «Por cobrar: 200,00 MZN» |
| **P6** (desenhar) | Atendimento de mesa | Mesas do atendimento; consumo (produto, pedido, por resolver, valor por cobrar, «Por enviar»); pedidos à cozinha (Pedido 1, 2…, estado); cobrar por itens; adicionar produtos (quantidade + observação + botões de produto) | Enviar para a cozinha; juntar/libertar mesa; transferir item; cancelar item; confirmar entrega; confirmar venda dos itens; encerrar atendimento | «Enviar para a cozinha», «Pedido 2», «Por preparar», «(já enviado à cozinha)», «Cancelado», «Transferido para Mesa 2», «Confirmar entrega ao cliente» |
| **P7** (desenhar) | Takeaway e entregas | Pedidos em curso (pedido, cliente, previsão, estado: Em preparação/Pronto/Em entrega); concluídos hoje | Novo takeaway; nova entrega (cliente, telefone, morada, zona) | «Pronto», «Levantado às» |
| **P8** (desenhar) | Caixa | Sessão atual; abrir sessão (fundo inicial + aprovação do gerente); sangria/suprimento; transferências por aceitar; preparar o fecho; **contagem cega** (o caixa conta sem ver o esperado); conferência do gerente | Abrir sessão; registar movimento; aceitar transferência; contar; fechar | «Abrir sessão», «Por aceitar», «Contei e aceito», «Contagem cega» |
| **P9** (desenhar) | Fecho da sessão | Resumo por meio de pagamento (esperado, contado, diferença), pendências aceites no fecho, quem fechou e conferiu | Imprimir | «Fecho da sessão», «pendente no fecho» |
| **P10** (desenhar) | Pagamentos por verificar | Pagamentos digitais pendentes (venda, meio/conta, referência, montante, estado); reembolsos digitais por confirmar | Confirmar recebido; marcar divergência | «Divergência» |
| P11 | Encomendas B2B | Lista (encomenda, cliente, previsão, por entregar, sinal disponível, estado) | Abrir | — |
| P12 | Entrega B2B | Linhas a entregar, sinal disponível, crédito do cliente | Registar entrega parcial | — |
| P13 | Saídas de caixa | Contas aprovadas por pagar; pagamentos feitos nesta sessão; crédito de clientes por usar | Pagar em dinheiro | — |
| P14 | Catálogo do balcão | Produtos (código/produto, categoria, unidade, preço, estado); nova categoria; novo produto; contas recebedoras digitais | Criar, editar | — |
| P15 | Produto | Dados do produto; preço atual e histórico | Definir preço | «Definir preço» |
| **P16** (desenhar) | Comprovativo impresso | Papel de 80 mm: restaurante, «Documento interno de ensaio · não é fatura», linhas, totais, pagamentos, troco, data/hora, operador | — | — |

### Cozinha (KDS · TV ou monitor na cozinha, 1920×1080, lido a 2 m)

| Código | Tela | O que mostra | Ações |
|---|---|---|---|
| K1 | Vincular o ecrã de cozinha | Credencial | Vincular |
| **K2** (desenhar) | Fila de preparação | 3 colunas: Por preparar, Em preparação, Pronto. Cada cartão mostra número do pedido, origem (Mesa 3 / Takeaway #12), tempo de espera, linhas com quantidade grande e observações destacadas. Também mostra cancelados recentes («não preparar»), botão de som e «Atualizado às 14:35». | Iniciar; pronto; entregue; falta de ingrediente; imprimir |
| K3 | Falta de ingrediente | Pedido e linhas | Indicar o que falta |
| K4 (opcional) | Talão de cozinha impresso | 80 mm: número grande, origem, linhas, observações | — |

### MVL · empregado de mesa no telemóvel (390×844)

| Código | Tela | O que mostra | Ações |
|---|---|---|---|
| **M1** (desenhar) | Mesas | Mesas por salão com estado; **pedidos do cliente (QR) por aprovar**; **chamadas dos clientes** («Vou eu», «Concluída»); estado da ligação | Abrir mesa; aprovar/recusar pedido QR; aceitar chamada |
| **M2** (desenhar) | Atendimento no telemóvel | Consumo da mesa; estado na cozinha; adicionar produto (pesquisa + botões); botão fixo em baixo | Enviar para a cozinha; entregar prontos; pedir a conta ao caixa |
| M3 | Diagnóstico da ligação | Tabela: contexto seguro, aplicação instalada, rede, latência, relógio | Repetir teste |

### Cliente pelo QR da mesa (telemóvel do cliente, 390×844)

| Código | Tela | O que mostra | Ações |
|---|---|---|---|
| **Q1** (desenhar) | Menu | Nome da mesa; categorias; produtos com preço; carrinho | Adicionar; rever pedido |
| **Q2** (desenhar) | Rever o pedido | Produtos, quantidades, observações, total | Enviar pedido (fica à espera de aprovação do empregado) |
| **Q3** (desenhar) | Os seus pedidos e chamadas | Pedidos com estado (por aprovar, aprovado, recusado + motivo, preço revisto por aceitar); chamar o empregado; pedir a conta | Aceitar preço revisto; cancelar chamada |
| Q4 | QR inválido / sem mesa | Mensagem e o que fazer | — |
| Q5 | Atendimento encerrado | Mensagem | — |

### ERP · gestão (computador, menu lateral)

As telas do ERP seguem os modelos **G1 a G4**. Só E2 e E23 precisam de desenho próprio.

| Código | Tela | Modelo |
|---|---|---|
| **G1** (desenhar) | **Modelo lista**, exemplo «Compras»: filtros (estado, fornecedor, datas), tabela (referência, fornecedor, data, total, estado), botão «Nova compra», paginação, lista vazia | — |
| **G2** (desenhar) | **Modelo detalhe com fluxo**, exemplo «Compra CMP-0012»: cabeçalho com estado; linhas; histórico (quem, quando, o quê); ações conforme o estado: Submeter para aprovação, Aprovar revisão, Devolver para revisão, Conferir e receber a entrega, Cancelar compra; painel «Decisão do gerente» | — |
| **G3** (desenhar) | **Modelo formulário**, exemplo «Nova compra»: fornecedor, local, linhas editáveis (produto, quantidade, unidade, custo), totais, guardar rascunho | — |
| **G4** (desenhar) | **Modelo resumo**, exemplo «Finanças · resumo»: período, cartões com números, tabelas curtas (clientes, contas a pagar) | — |
| **E2** (desenhar) | **Stock por lote**: por local e produto, lotes com quantidade, custo e validade (a vencer destacado); faltas por regularizar; transferir entre locais; desperdício ou ajuste; entrada sem compra; ativar o stock automático | próprio |
| E3 | Movimentos de stock | G1 |
| E4 / E5 | Contagens físicas / Contagem n.º | G1 / G2 |
| E6 / E7 / E8 | Compras / Nova compra / Compra | G1 / G3 / G2 |
| E9 | Fornecedores (lista + editar ao lado) | G1 + G3 |
| E10 / E11 | Receitas / Receita (versões) | G1 / G2 |
| E12 / E13 | Produção / Ordem de produção (parcelas) | G1 / G2 |
| E14 / E15 | Clientes / Cliente (crédito, vendas por receber) | G1 / G2 |
| E16 / E17 / E18 | B2B · cotações e encomendas / Cotação / Encomenda (sinais, entregas) | G1 / G2 / G2 |
| E19 | Finanças · resumo | G4 |
| E20 / E21 | Contas a pagar / Conta a pagar (pagamentos, decisão) | G1 / G2 |
| E22 | Reconciliação digital (linhas do extrato vs registos do caixa) | G1 |
| **E23** (desenhar) | **Relatórios**: vendas e margem, recebimentos e caixa, stock e validade, compras, produção e perdas, B2B. Cada indicador mostra a fórmula, a data e as exclusões; margem provisória destacada; exportar CSV | próprio |

### ADM · administração (computador, menu lateral)

O menu lateral do ADM tem: Visão geral, Equipa e acessos, Salões, Mesas, QR das mesas, Zonas de entrega, Locais de stock, Dispositivos, Impressoras, TVs, Configurações, Auditoria e Diagnóstico.

| Código | Tela | Modelo |
|---|---|---|
| A1 | Visão geral (números da instalação, preparação) | G4 |
| A2 / A3 | Equipa e acessos / Criar utilizador | G1 / G3 |
| **A4** (desenhar) | **Utilizador**: dados da conta; **perfis e permissões** (grelha de permissões com exceções); desativar/reativar; recuperar acesso; confirmação com palavra-passe | próprio |
| A5 / A6 | Salões, Mesas, Zonas de entrega, Locais de stock, Dispositivos (uma lista e um formulário para todos) | G1 / G3 |
| A7 | Credencial emitida (mostrada uma vez, copiar) | próprio simples |
| A8 | Impressoras (serviço, impressoras, caixas e cozinha, últimas cópias) | G1 |
| A9 / A10 | QR das mesas / Folha de QR impressa (A4, várias mesas por folha) | G1 / impressão |
| A11 / A12 | TVs / Imagens e vídeos das TVs | G1 |
| **A13** (desenhar) | **Playlist**: lista ordenada (imagem, vídeo, menu de preços) com duração e pré-visualização; acrescentar item; horários por TV; publicar | próprio |
| A14 | Configurações | G3 |
| A15 / A16 | Auditoria / Detalhe (antes/depois) | G1 / G2 |
| A17 | Diagnóstico (incl. cópias de segurança e restauro) | G4 |

### TV

| Código | Tela | Notas |
|---|---|---|
| T1 | Ativar esta TV | Credencial, ecrã simples |
| **T2** (desenhar) | **Leitor · menu de preços** | Ecrã cheio 1920×1080, lido de longe: categorias, produtos e preços, sem botões. Desenhar também como fica uma imagem e um vídeo em ecrã cheio |

### Outros

| Código | Tela |
|---|---|
| **X1** (desenhar) | **Aprovação do gerente** em janela ou painel, usada no POS e no ERP. Mostra o que se aprova, o valor e a consequência; pede utilizador, palavra-passe e motivo; tem «Autorizar» e «Cancelar». |

---

## 4. Dados de exemplo (usar nas maquetes)

- **Restaurante:** «Restaurante Exemplo», Maputo. Utilizadores: Ana (caixa), Bruno (gerente), Carla (cozinha), Dino (empregado de mesa).
- **Categorias e produtos:**
  - Refeições: Prato do dia 350,00 MZN · Frango grelhado 450,00 MZN · Matapa com arroz 300,00 MZN · Caril de camarão 650,00 MZN
  - Bebidas: Refrigerante lata 60,00 MZN · Sumo natural 100,00 MZN · Água 500 ml 40,00 MZN · Cerveja 2M 80,00 MZN
  - Sobremesas: Bolo do dia 120,00 MZN · Fruta da época 90,00 MZN
  - Ao peso: Peixe fresco 900,00 MZN / kg
- **Mesas:** Salão principal: Mesa 1 a Mesa 12. Esplanada: Mesa 13 a Mesa 20.
- **Exemplo de pedido:**
  - 2× Prato do dia: 700,00 MZN
  - 3× Sumo natural: 300,00 MZN
  - Total: 1000,00 MZN
  - Dinheiro entregue: 1200,00 MZN · Troco: 200,00 MZN
- **Meios de pagamento:** Dinheiro, M-Pesa, e-Mola, Cartão.
- **Referências:** CMP-0012 (compra), COT-0004 (cotação), ENC-0007 (encomenda), DSP-0003 (despesa).

---

## 5. Como o Claude aplica

1. O responsável diz «aplica o lote N».
2. O Claude lê `design/` e passa `base.css` para `restaurante-core/resources/css/`. Se houver fontes, passam para `resources/fonts/`.
3. O Claude refaz as vistas Blade de cada tela, mantendo rotas, formulários, permissões e os textos obrigatórios. Depois aplica os modelos G1–G4 às telas semelhantes.
4. O Claude corre os testes, tira capturas e envia-as. O responsável aprova ou pede ajustes.
