# Documentação do sistema integrado de restaurante

Versão de trabalho **0.2**, com as 20 políticas apresentadas validadas. DEC-006 estabelece custo por lote, receção integral de compras e visualização dos próprios pedidos no QR.

A documentação foi reescrita mantendo as decisões anteriores como base. Organiza o sistema completo; não significa implementar todos os módulos agora.

Atualização de 11/12/2026: o utilizador autorizou iniciar a fase 1 (DEC-007). A [Fundação Técnica foi implementada](FASE-1-IMPLEMENTADA.md), com 33 testes/140 asserções em MySQL. A versão 0.2 continua como especificação; o estado do código está no relatório de entrega e no [ambiente](AMBIENTE.md). A fase 2 foi depois autorizada em DEC-008 e [implementada](FASE-2-IMPLEMENTADA.md): 51 testes/289 asserções em MySQL. A fase 3 POS foi iniciada em DEC-009.

## Ordem de leitura e responsabilidade dos documentos

Em 12/12/2026, a fase 3 autorizada em DEC-009 tem o [primeiro incremento POS de balcão](FASE-3-POS-BALCAO.md): 71 testes/551 asserções em MySQL. A fase permanece em curso; o relatório distingue funcionalidades disponíveis e incrementos pendentes.

| Documento | Pergunta que responde |
| --- | --- |
| [01 — Visão e âmbito](01-VISAO-E-ESCOPO.md) | O que vamos construir, para quem e em que etapas? |
| [02 — Glossário e processos](02-GLOSSARIO-E-PROCESSOS.md) | O que significa cada conceito e como circula uma operação? |
| [03 — Regras de negócio](03-REGRAS-DE-NEGOCIO.md) | Que condições e restrições o sistema deve aplicar? |
| [04 — Perfis e permissões](04-PERFIS-E-PERMISSOES.md) | Quem pode fazer, aprovar e consultar cada ação? |
| [05 — POS](05-POS.md) | Como funcionam vendas, mesas, caixa, pagamentos e cozinha? |
| [06 — ERP](06-ERP.md) | Como funcionam compras, stock, produção, B2B e finanças? |
| [07 — ADM](07-ADM.md) | Como se administram pessoas, configurações e dispositivos? |
| [08 — MVL](08-MVL.md) | Como operam funcionários e clientes pelo telemóvel? |
| [09 — Dados, segurança e operação](09-DADOS-E-OPERACAO.md) | Que informação partilhamos e que garantias precisamos? |
| [10 — Experiência e ecrãs](10-EXPERIENCIA-E-ECRAS.md) | Que desenho segue o sistema, em que ficheiros está, como organizar as interfaces e tratar erros? |
| [11 — Decisões e pendências](11-DECISOES-E-PENDENCIAS.md) | O que falta decidir e que documentos isso afeta? |
| [12 — Aceitação e entregas](12-ACEITACAO-E-ENTREGAS.md) | Como demonstrar que cada parte está correta? |
| [13 — Estados e transações](13-ESTADOS-E-TRANSACOES.md) | Que transições são válidas e que efeitos ocorrem juntos? |
| [14 — Dicionário de dados](14-DICIONARIO-DE-DADOS.md) | Quais entidades, campos, relações e restrições persistir? |
| [15 — Contratos e integrações](15-CONTRATOS-E-INTEGRACOES.md) | Como as interfaces e dispositivos comunicam com o núcleo? |
| [16 — Operação e recuperação](16-OPERACAO-SEGURANCA-E-RECUPERACAO.md) | Como medir capacidade, tratar falhas, proteger e restaurar? |
| [17 — Cenários de teste](17-CENARIOS-DE-TESTE.md) | Quais dados, ações e resultados verificam as regras? |
| [18 — Backlog e entregas](18-BACKLOG-E-ENTREGAS.md) | Em que ordem construir e com que dependências? |
| [19 — Validações externas](19-VALIDACOES-EXTERNAS.md) | Que evidência fiscal, física e operacional ainda é necessária? |
| [20 — Cobertura e revisão](20-COBERTURA-E-REVISAO.md) | O que foi documentado, revisto e o que não está aprovado/testado? |
| [Arquitetura](ARQUITETURA.md) | Qual a stack e organização técnica previstas? |
| [Fundação Técnica](FUNDACAO-TECNICA.md) | Qual a checklist e aceitação da fase 1? |
| [Entrega da fase 1](FASE-1-IMPLEMENTADA.md) | O que foi implementado e testado na fundação? |
| [Entrega da fase 2](FASE-2-IMPLEMENTADA.md) | O que está disponível no ADM básico e quais os seus limites? |
| [Fase 3 — POS de balcão](FASE-3-POS-BALCAO.md) | Que percurso POS já funciona e o que ainda falta? |
| [Fase 4 — ERP-B stock](FASE-4-ERP-STOCK.md) | Que compras, lotes, movimentos e contagens já funcionam e o que falta? |
| [Fase 4 — ERP-C receitas](FASE-4-ERP-C-RECEITAS.md) | Quando sai o stock na cozinha, no balcão e na entrega? Como funcionam receitas e produção? |
| [Fase 4 — ERP-D B2B](FASE-4-ERP-D-B2B.md) | Como funcionam clientes com crédito, cotações, sinais e entregas parciais de encomendas? |
| [Fase 4 — ERP-E finanças](FASE-4-ERP-E-FINANCAS.md) | Como se registam, aprovam e pagam despesas? Como se reconciliam pagamentos digitais e se devolvem sinais? |
| [Fase 4 — ERP-F relatórios](FASE-4-ERP-F-RELATORIOS.md) | Que relatórios existem, como se calcula cada indicador e margem, e como se exporta? |
| [Fase 5 — MVL-A equipa](FASE-5-MVL-A-EQUIPA.md) | O que faz o garçom no telemóvel, como pede a conta e o que acontece sem rede? |
| [Fase 5 — MVL-B cliente QR](FASE-5-MVL-B-CLIENTE-QR.md) | Como o cliente pede pelo QR da mesa, quem aprova, o que acontece se o preço mudar e como se imprimem os QR? |
| [Fase 5 — MVL-C chamadas](FASE-5-MVL-C-CHAMADAS.md) | Como o cliente chama o garçom ou pede a conta e quem fica responsável? |
| [DEV-A — impressão](DEV-A-IMPRESSAO.md) | Como se configuram as impressoras, o que significa «Enviado», «Não saiu» e «Resultado incerto» e como ensaiar cada modelo? |
| [OPS-A — cópias e restauro](OPS-A-COPIAS-E-RESTAURO.md) | Como se preparam as cópias automáticas, o que copiam, como se ensaia um restauro e o que falta para o gate Continuidade? |
| [Faturação, gaveta e base limpa](FATURACAO.md) | Como saem as faturas e notas de crédito, como abre a gaveta, como se começa a sério e o que falta tratar com a AT? |
| [Memória descritiva](MEMORIA-DESCRITIVA-FATURACAO.md) | Que texto juntar ao pedido de autorização da AT? (Rascunho para o contabilista.) |
| [Guião de ensaio](GUIAO-DE-ENSAIO.md) | Como ensaiar um dia completo num só computador, da abertura da caixa ao fecho, e que valores têm de aparecer? |
| [Inventário das telas](TELAS-PARA-DESENHO.md) | Quantas telas tem o sistema e o que cada uma mostra? (Desenho aplicado em DEC-025; ver 10.) |
| [DEV-B — TVs](DEV-B-TVS.md) | Como se programam e publicam as duas TVs, como se ativa o leitor, o que acontece sem servidor e como ensaiar cada TV? |
| [Fase 5 — MVL-D PWA e rede](FASE-5-MVL-D-PWA-REDE.md) | O que fica guardado no telemóvel, o que acontece sem servidor, como separar o Wi-Fi de clientes e como ensaiar a rede? |

## Estados utilizados

- **Confirmado:** decisão explícita recuperada e mantida pelo utilizador, ou decisão nova registada nesta conversa.
- **Proposto:** recomendação de organização, comportamento ou controlo, ainda não aprovada como regra de negócio.
- **Pendente:** falta informação ou escolha. Não existe valor por defeito autorizado apenas porque o documento precisa de um.

Cada documento declara o seu estado. Uma regra confirmada dentro de um documento em revisão continua confirmada; isso não aprova automaticamente todas as propostas desse documento. «Documentado» não significa «implementado» nem «testado».

## Fontes e precedência

1. Decisão explícita mais recente do utilizador.
2. Registo de decisões desta documentação e regras confirmadas.
3. Contexto histórico recuperado como evidência.
4. Propostas, exemplos e hipóteses de trabalho.

Fonte histórica: [consolidação](CONTEXTO.md) e [83 turnos disponíveis](referencia/conversa-original.json). Não foram recuperados integralmente os antigos anexos, apresentações e mockups; não se presume a sua aprovação.

O catálogo de regras é a referência única para os identificadores OP, PG e ST preservados do histórico. Os módulos referenciam esses identificadores em vez de estabelecer regras incompatíveis. Novas regras recebem identificadores novos; não renumerar regras já citadas.

## Processo de definição

1. Visão, âmbito, termos e sequência de entregas.
2. Operação POS, mesas, pagamentos e caixa.
3. ERP: inventário, compras, produção, B2B e finanças.
4. ADM, acessos, MVL, TVs e equipamentos.
5. Modelo de dados, experiência, requisitos operacionais e aceitação.

Em cada etapa: rever o documento, resolver as perguntas relevantes, registar as respostas e atualizar critérios de aceitação. A resposta do utilizador é a evidência de decisão; ausência de resposta não é aprovação.

## Estado da versão 0.2

A especificação foi aprofundada: processos por módulo, campos/validações, exceções, direitos, máquinas de estados, dicionário lógico, contratos, cálculos, operação, recuperação, 21 ecrãs e 64 cenários de teste. Cada uma das 20 pendências tem proposta ou procedimento de validação, com rastreabilidade.

As 20 políticas apresentadas ao utilizador estão aprovadas, incluindo as alterações em DEC-006. Detalhes técnicos adicionais mantêm o estado indicado em cada documento. Fiscalidade, equipamentos e testes de aplicação aguardam evidência de validação.

## Como usar sem ler tudo de uma vez

Visão do negócio: 01 → 03 → 05/06/07/08. Decisões para ratificar: 11. Implementação futura: 04 → 13 → 14 → 15 → 18. Homologação/piloto: 12 → 16 → 17 → 19. Revisão rápida de cobertura e limitações: 20.

Os resumos iniciais dos módulos preservam as questões históricas; as secções detalhadas apresentam a solução proposta. As transições canónicas estão em 13; o catálogo de regras está em 03; as hipóteses PR estão em 11. Não inferir nova regra a partir de um exemplo isolado.
