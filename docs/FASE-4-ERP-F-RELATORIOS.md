# Fase 4 — ERP-F: relatórios e exportações (15/12/2026)

Autorizado em DEC-014 («Avançar para ERP-F»). Implementa PR-18, RN-15, RN-24, TS-50 e TS-58. São **indicadores de gestão, não contabilidade**: sem demonstração de resultados, lucro tributável nem submissão fiscal.

Sem migrations: os relatórios leem os registos operacionais já existentes (vendas, pagamentos, saídas de stock com o custo do lote, compras, produção, B2B). Nada é lançado em duplicado.

## Onde

`/erp/relatorios` (permissão `reports.read`: Gerente e Financeiro). Seis relatórios, com o mesmo filtro de período (de/até inclusive, hora de Maputo, até 366 dias):

| Relatório | Tabelas |
| --- | --- |
| Vendas e margem | Por produto (quantidade líquida, bruto, descontos, devoluções/cancelamentos, receita líquida, custo, estado do custo, margem, margem %); por dia |
| Recebimentos e caixa | Por origem (vendas/sinais B2B), meio e conta recebedora: confirmado, reembolsado/devolvido, líquido, pendente; sessões de caixa (esperado, contado, diferença) |
| Stock e validade | Stock valorizado agora (por produto e local); lotes vencidos ou a vencer em 7 dias |
| Compras | Compras recebidas no período, com o estado, o pago e o saldo da conta a pagar; encomendado e por receber |
| Produção e perdas | Parcelas concluídas (boa, perda, custo); desperdício, ajustes e diferenças de contagem valorizados |
| Clientes B2B | Encomendas abertas e valor por entregar, vendas do período, crédito por usar (sinais), crédito por receber e vencido |

Cada tabela mostra, em «Como se calcula», a **fórmula**, a **data de referência** e o que **fica de fora** (RN-24). Os mesmos textos vão no cabeçalho do CSV.

## Margem e custos (RN-15, TS-50, PR-08)

- O custo é o dos **lotes que saíram do stock** por operações do produto vendido: ingredientes na confirmação da preparação ou da venda de balcão, produto em stock na entrega, entregas B2B. As devoluções ao stock («Cancelado sem uso») abatem o custo.
- Estado do custo por produto:
  - **Definitivo**: todas as saídas têm custo de lote conhecido.
  - **Provisório**: houve saída sem custo conhecido (falta autorizada ou lote sem preço). A margem aparece marcada e não entra na margem definitiva.
  - **Indisponível**: o produto não tem receita nem stock próprio, ou o stock automático não estava ativo. Sem custo e sem margem; **nunca 100 %**.
- Resumo: receita líquida, «margem com custo definitivo» (só produtos com custo definitivo) e «receita sem custo definitivo», à parte.
- A produção para stock entra no custo quando o produto produzido sai na entrega. Itens cancelados depois de usados ficam no custo do produto.
- A receita conta pela data da venda e o custo pela data da saída do stock: uma mesa aberta antes da meia-noite pode ter o custo num dia e a venda no outro.

## Reconciliação das fórmulas

- A receita líquida de «Vendas e margem» e o recebido líquido de «Recebimentos» são comparados com «Finanças · resumo» do mesmo período. O ecrã e o CSV dizem «Confere com Finanças · resumo» ou mostram a diferença.
- O valor do stock é Σ quantidade de cada lote × preço desse lote. Lotes sem preço e faltas por regularizar aparecem como quantidades, nunca como valor zero.

## Exportação (TS-58, RN-19)

- Botão «Exportar CSV» em cada tabela (permissão `reports.export`: Gerente e Financeiro; POST com CSRF; limite de 30 por minuto).
- O CSV tem o mesmo período e os mesmos dados do ecrã. O cabeçalho indica o estabelecimento, o período e o fuso, o instante de geração, o autor, a fórmula, a data de referência e as exclusões. Formato: UTF-8 com BOM, separador `;`, valores MZN com vírgula decimal e sem símbolo.
- O estabelecimento vem sempre do utilizador autenticado; um `establishment_id` enviado é ignorado.
- Cada exportação fica na auditoria (`report.exported`, com a tabela, o período e o número de linhas).
- Proteção contra fórmulas: o texto que começa por `=`, `+`, `-` ou `@` leva um apóstrofo. Os números negativos continuam números.

## Verificação

Testes: `ErpReportsTest` (3 testes):

- margem por produto com custo de lote, devolução, custo indisponível e provisório (TS-50);
- receita líquida a conferir com o resumo financeiro e stock valorizado com lote sem preço;
- acesso negado a caixa e stock, período > 366 dias recusado, outro estabelecimento ausente, CSV com cabeçalho, auditoria e proteção contra fórmulas (TS-58);
- recebimentos a conferir com o resumo e todos os relatórios abertos.

Suíte: 147 testes / 1 949 asserções em MySQL (Linux: 146/147; só a verificação de MySQL 8.4 falha em MySQL 8.0).

Navegador: venda de 3 pratos paga em dinheiro. Os seis relatórios abrem sem erros. Vendas: 1 050,00, «Confere com Finanças», custo «Indisponível» (produto sem receita). Recebimentos: 1 050,00 em dinheiro, a conferir. A exportação CSV foi descarregada.

## Limites

- Sem gráficos, comparações entre períodos nem agendamento/envio automático de relatórios.
- Exportação só em CSV (sem Excel/PDF); sem filtros por categoria, local, operador ou canal.
- O stock valorizado e a validade são a posição atual; não há posição histórica numa data passada.
- A margem não inclui despesas operacionais nem impostos; não é lucro.
- A perda na produção é estimada pela proporção da quantidade perdida no custo da parcela.
