# Fase 4 — ERP-C: receitas, consumo e produção para stock (15/12/2026)

Autorizado em DEC-011 («Avançar para ERP-C»). Liga a cozinha, o balcão e as entregas ao stock do ERP-B. Não inclui B2B, finanças, substituições/extras de receita nem devoluções a fornecedor.

Migration aditiva `2026_12_15_064347_create_erp_recipes_and_production`. Aplicar com `artisan migrate` (nunca `migrate:fresh` numa base existente). Testada migrate → rollback → migrate.

## Ativação do stock automático (corte explícito)

As saídas automáticas só começam quando o gerente as ativa em ERP → «Stock por lote» → «Ativar a partir de agora» (confirmação com a sua palavra-passe). Exige o inventário de abertura antes: entradas de abertura, receções ou uma contagem aprovada. Nada do que aconteceu antes do corte é descontado (sem consumos retroativos). A ativação é única e fica auditada.

## Como cada produto sai do stock

| Produto | Momento | Origem do movimento |
| --- | --- | --- |
| Sem «Controla stock», com receita em vigor (prato) | Cozinha: «Confirmar preparação» no KDS, uma vez por linha do pedido. «Pronto» e «Entregue» não voltam a descontar (PR-06, RN-10, TS-35) | Ingredientes da receita no local de saída/consumo do produto |
| O mesmo prato vendido sem passar pela cozinha | No fecho da mesa, levantamento takeaway ou saída da entrega, para a parte nunca enviada | Ingredientes da receita |
| Com «Controla stock» (bebida, revenda, produto feito para stock) | No fecho da mesa, levantamento takeaway ou saída da entrega: nessa altura as quantidades são finais | O próprio produto, pelos lotes de validade mais próxima (CT-02, TS-37) |
| Venda de balcão | Na confirmação da venda: preparação e entrega no mesmo momento | Ingredientes da receita ou o próprio produto |
| Sem stock nem receita | — | Nada |

O local de saída/consumo define-se no catálogo («Local de saída/consumo»). Um produto que precisa de sair sem local definido é recusado com a indicação para o configurar.

Cálculo (ERP-06): quantidade bruta = líquida ÷ (1 − perda), 0 ≤ perda < 100%; necessidade = bruta × quantidade ÷ rendimento, com seis casas; ingredientes à unidade arredondados para cima.

Falta de stock (PR-07): sem stock utilizável suficiente a operação é recusada sem efeitos e a mensagem lista o que falta. Com a autorização do gerente no mesmo pedido (utilizador, palavra-passe e motivo), a diferença vai para o saldo de exceção com custo provisório e caso de regularização do ERP-B. Na cozinha a autorização faz-se na página «Falta ingrediente? Autorizar com o gerente» do pedido; no POS, nos formulários de fecho, levantamento, saída e confirmação de balcão.

Cancelamento depois do consumo: «Ainda não usado» devolve aos mesmos lotes a parte proporcional da linha cancelada (movimento «Reposição de intacto»); «Já usado» mantém o consumo. A parte que veio de uma falta autorizada não é devolvida automaticamente: regulariza-se no caso de falta. As transferências de itens já preparados entre mesas mantêm o consumo na linha de origem e a devolução segue-a. Entrega «Falhou» não repõe stock.

## Receitas (`/erp/receitas`)

| Regra | Implementação |
| --- | --- |
| Versões (ST-03, RN-14) | Rascunho editável; «Pôr em vigor» retira a versão anterior, que fica no histórico. Uma versão em vigor ou substituída nunca se altera: «Nova versão a partir desta». Cada saída guarda a versão usada (TS-43) |
| Ingredientes | Só produtos com «Controla stock», uma vez cada; bruta ou líquida com perda; sem receitas circulares |
| Permissões | Editar/ativar: `catalog.manage` (stock, gerente). Consultar: também `production.manage` (cozinha) |
| Requisito | Para ativar a receita de um prato é preciso o local de consumo no catálogo |

## Produção para stock (`/erp/producao`, `production.manage`)

| Passo | Regra |
| --- | --- |
| Planear | Produto com «Controla stock» e receita em vigor; local de consumo e entrada. A versão da receita fica fixa na ordem. Não mexe no stock |
| Confirmar parcela | Consome os ingredientes da parcela uma vez (TS-36); repetição com a mesma chave devolve o mesmo resultado; versão desatualizada é recusada. Falta só com autorização do gerente |
| Concluir parcela | Boa + perda = parcela. A quantidade boa entra num lote de produção (lote/validade conforme o produto; por omissão `OP-n-parcela`) com custo = custo consumido ÷ quantidade boa; provisório se houve falta. Perda exige motivo e autorização do gerente (`stock.adjust.approve`) |
| Encerrar ordem | Parcelas em curso passam a perda explícita com autorização do gerente; nada volta ao stock (TS-44). Estado final «Concluída» se houve produção boa, senão «Cancelada» |

Um produto feito para stock vende-se como produto em stock: sai ele próprio na entrega, nunca volta a consumir os ingredientes (TS-37).

## Verificação

Testes: `ErpRecipesTest` (7 testes: consumo único na preparação e corte sem retroativos, receita líquida com arredondamento e falta autorizada, cancelamento «Ainda não usado/Já usado», produtos em stock na entrega e venda de balcão idempotente, produção por parcelas e venda do produto produzido, encerramento com perda explícita, versões imutáveis e histórico). Suíte: 132 testes / 1 597 asserções em MySQL (Linux: 131/132; só a verificação de MySQL 8.4 falha em MySQL 8.0).

Navegador: inventário de abertura (carne, embalagens, refrigerantes), local do prato no catálogo, receita com quantidade líquida e 20% de perda (bruto 0,25 kg), ativação pelo gerente, 2 pratos confirmados no KDS → −0,5 kg de carne e −2 embalagens; 4 pratos com uma embalagem em falta recusados no KDS e iniciados com autorização do gerente (falta de 1 un com custo provisório); ordem de produção de molho: parcela de 3 kg (−0,3 kg de carne, 120,00 MZN), concluída com 2,5 kg bons e 0,5 kg de perda autorizada, lote MOL-1 a 48,00 MZN/kg. Sem erros nem respostas 5xx (o único 409 é a recusa esperada por falta).

## Limites

- Produtos em stock servidos à mesa saem no fecho do atendimento, não em cada entrega parcial; até lá o saldo mostra-os disponíveis.
- Devoluções de venda (correções/reembolsos) não repõem stock automaticamente; registar entrada encontrada ou ajuste aprovado quando a mercadoria volta intacta.
- Sem substituições ou extras por pedido, variantes de receita, sub-receitas consumidas em cascata (um semi-acabado tem de ser produzido para stock), reservas de stock nem custo-padrão.
- A regularização de faltas continua manual no ERP-B (com stock que entrou ou ajuste aprovado).
