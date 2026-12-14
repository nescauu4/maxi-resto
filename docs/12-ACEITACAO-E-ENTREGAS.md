# Aceitação, rastreabilidade e entregas

Versão 0.2. Matriz resumida de aceitação, complementada por [64 cenários concretos](17-CENARIOS-DE-TESTE.md) e [backlog](18-BACKLOG-E-ENTREGAS.md). Em 11/12/2026, a Fundação Técnica foi implementada e verificada com 33 testes/140 asserções em MySQL. O [relatório da fase 1](FASE-1-IMPLEMENTADA.md) distingue essa evidência dos cenários comerciais ainda futuros.

## Cenários de aceitação

| ID | Situação e ação | Resultado esperado | Regras / dependências |
| --- | --- | --- | --- |
| AC-01 | Funcionário sem acesso tenta abrir ADM/alterar utilizadores diretamente | Servidor recusa; nenhum dado é alterado | CT-08; D-12 |
| AC-02 | Caixa tenta abrir/fechar sem autorização do gerente | Operação não é concluída; com autorização válida pode prosseguir | PG-04, PG-05; D-02, D-04 |
| AC-03 | Registar parte do total em dinheiro e parte num segundo meio | Somar apenas pagamentos confirmados; conservar saldo em pagamento parcial | PG-01, PG-03; D-05 |
| AC-04 | Garçom tenta finalizar pagamento por MVL | Operação recusada; conta pode ser encaminhada ao caixa | PG-06 |
| AC-05 | Cliente envia QR e funcionário ainda não aprova | Pedido aparece pendente e não entra no KDS; aprovação permite encaminhamento | OP-02; D-19 |
| AC-06 | Registar pagamento digital durante falha de Internet | Fica pendente; confirmação autorizada posterior atualiza saldo uma vez | PG-02, PG-09; D-03 |
| AC-07 | Pedido de compra aprovado é recebido | Receção gera entrada coerente por local/lote; aprovação isolada não recebe mercadoria | ST-02, ST-07, ST-08; D-09 |
| AC-08 | Produção é confirmada e comando repetido | Consumo ocorre no evento definido sem duplicação; venda posterior não repete ingredientes | ST-04, CT-01, CT-02; D-06 |
| AC-09 | Contagem física diverge do stock | Diferença é apresentada; ajuste só com motivo e aprovação | ST-09, ST-10 |
| AC-10 | Caixa tenta desconto ou devolução sem competência | Respeitar autoridade e motivo; operação autorizada fica identificável | PG-07, PG-08; D-04 |
| AC-11 | Dois caixas alteram a mesma conta | Não perder itens nem liquidar duas vezes o mesmo saldo | CT-01; D-01, D-05 |
| AC-12 | Desligar Internet mantendo servidor/LAN | Quatro caixas executam operações locais previstas; digitais externos não são assumidos confirmados | NF-01, PG-09 |
| AC-13 | Alterar playlist da TV 01 | TV 02 mantém programação própria | OP-05; D-15 |
| AC-14 | Produzir com stock insuficiente | Aviso e bloqueio da exceção sem gerente; efeito aprovado segue a política definida | ST-06; D-07 |
| AC-15 | Encomenda B2B tem sinal e entrega parcial | Conforme PR-10: entrega só quantidades selecionadas, sinal é alocado uma vez, saldo e remanescente preservados; exemplo TS-46 | D-10, RN-16 |
| AC-16 | Venda já paga chega ao financeiro | Mesmo recebimento é rastreável sem novo lançamento duplicado | CT-04; D-11 |
| AC-17 | Desativar utilizador com operações históricas | Impedir acesso futuro e preservar identificação no histórico | D-13; proposta de ciclo de conta |
| AC-18 | Cliente chama garçom duas vezes enquanto chamada está aberta | Conforme PR-19: devolve chamada existente por sessão/tipo, com um responsável; exemplo TS-30 | OP-03; D-19 |

Resultados que dependem de propostas ou pendências não são requisitos finais até serem decididos. Para implementar cada cenário, definir dados concretos, pré-condições, ator, ações, resultado, efeitos em dados e evidência de execução.

## Entregas documentais

| Etapa | Saída | Estado atual |
| --- | --- | --- |
| DOC-01 | Visão, âmbito, módulos e glossário | Redação 0.2 completa para revisão; base histórica mantida |
| DOC-02 | Regras, aprovações e fluxos POS | PR-05 aprovada em DEC-005. Pagamentos e cancelamento na cozinha validados em DEC-004. |
| DOC-03 | ERP, stock, produção, B2B e finanças | Custo por lote e receção integral confirmados em DEC-006. |
| DOC-04 | ADM, MVL, dispositivos e acessos | Permissões, sessões, conteúdo, contratos e ensaios especificados; hardware real a validar |
| DOC-05 | Dados, UX, operação e aceitação | Estados, dicionário, 21 ecrãs, 64 cenários e recuperação documentados |

## Critérios para uma especificação estar pronta

- Objetivo, atores, entradas, ações e resultados claros.
- Regras críticas sem contradição e com origem identificável.
- Estados, transições, exceções e aprovações definidos.
- Efeitos em caixa, stock, financeiro e auditoria identificados quando aplicáveis.
- Campos e relações necessários identificados, sem antecipar tecnologia desnecessária.
- Critérios de aceitação concretos e ligados às regras.
- Pendências que impedem a entrega resolvidas; restantes com impacto e momento explícitos.
- Decisões do utilizador registadas, sem aprovação presumida de propostas.

## Construção posterior

Fundação Técnica → ADM básico → POS → ERP → MVL. Cada módulo pode ter várias entregas funcionais. Hardware e TVs acompanham as operações que deles dependem. A validação de cada entrega deve incluir os cenários pertinentes, e não esperar pelo fim do projeto.

O plano da [Fundação Técnica](FUNDACAO-TECNICA.md) já dispõe das políticas de identidade e acessos aprovadas em DEC-004.

## Definição de conclusão documental

Redação concluída significa que o âmbito solicitado possui processos normais, exceções, campos, estados, responsabilidades, dados, contratos e verificação, com hipóteses identificadas. Aprovação significa que o utilizador ratificou essas hipóteses. Homologação significa que a implementação passou os ensaios. Estes três estados não são intercambiáveis.

O [relatório de cobertura](20-COBERTURA-E-REVISAO.md) regista o que foi coberto e as validações externas remanescentes. A ausência de hardware/dados fiscais não é preenchida por uma afirmação de conformidade.
