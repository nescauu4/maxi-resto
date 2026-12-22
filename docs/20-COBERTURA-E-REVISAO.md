# Cobertura, revisão e estado documental

Versão 0.2 · 09/12/2026. Pacote de especificação redigido para revisão, não aprovação automática de negócio nem aplicação pronta.

Atualização de implementação em 11/12/2026: a [Fundação Técnica](FASE-1-IMPLEMENTADA.md) tem código e 33 testes/140 asserções em MySQL. As contagens e cenários deste documento referem-se à especificação completa; não representam execução dos módulos comerciais.

Atualização ADM básico: DEC-008 autorizou a [fase 2](FASE-2-IMPLEMENTADA.md), implementada em 11/12/2026. Suíte dessa entrega com 51 testes/289 asserções MySQL. Os 64 cenários comerciais continuam a ter os limites de execução indicados no relatório.

## Entrega documental

O conjunto 00–20 cobre visão, vocabulário, regras, acessos, quatro interfaces, ecrãs, dados, estados, contratos, operação, testes, entregas e validação externa. Contexto histórico, arquitetura, ambiente e Fundação Técnica permanecem como referências complementares.

Foram mantidas as decisões explícitas do utilizador. As 20 propostas PR completam o desenho onde não havia resposta. As perguntas originais continuam rastreáveis por D; não foram apagadas nem respondidas em nome do utilizador.

## Regras históricas e evidência de aceitação planeada

| Requisito | Especificação principal | Cenários/ensaio |
| --- | --- | --- |
| OP-01: 20 mesas num salão | ADM-01; UI-03; dados de instalação | Fixture das 20 mesas + ADM-B |
| OP-02: QR exige aprovação | MVL-03; estados de pedido | TS-25/TS-26 |
| OP-03: chamar garçom | MVL-04 | TS-30 |
| OP-04: KDS único/impressão configurável, com cozinha e snack bar separados (DEC-027) | POS-08; ADM-03; contratos locais | TS-32/TS-35/TS-53 e ensaio físico |
| OP-05: TVs independentes | ADM-05 | TS-54/TS-55 |
| OP-06: divisão por itens ou por montante/pessoas | PR-01 aprovada, POS-06 | TS-18 e TS-19 |
| PG-01: quatro meios | POS-03; configuração | TS-11 a TS-15; ensaiar cada método |
| PG-02: confirmação manual inicial | PR-03; POS-03 | TS-13/TS-14/TS-21 |
| PG-03: mistos/parciais | POS-03; cálculo | TS-11/TS-12 |
| PG-04: terminal e operador | POS-01; dados de caixa | TS-09/TS-10 |
| PG-05: gerente abre/fecha | POS-01/POS-05; permissões | TS-04/TS-09/TS-20 |
| PG-06: cliente paga no caixa | Permissões; MVL-01 | TS-24 |
| PG-07: descontos/preços restritos | POS-02/POS-04; permissões | TS-08 e AC-10 |
| PG-08: cancelamento/devolução com gerente/motivo | POS-04; estados | TS-22/TS-23/TS-32 |
| PG-09: digital offline pendente | POS-03; operação | TS-12/TS-21/TS-51 |
| PG-10: documentos fiscais pretendidos | Faturas e notas de crédito em DEC-026 ([FATURACAO.md](FATURACAO.md)) | TS-59 automatizado; autorização da AT e contabilista pendentes |
| ST-01: tipos de stock | ERP-01; dados | TS-35/TS-37 + validação de tipos do catálogo |
| ST-02: locais separados | ERP-04 | TS-40 |
| ST-03: composição/unidades/perdas/custo | ERP-06/ERP-07 | TS-35/TS-42/TS-60 |
| ST-04: consumo na confirmação | PR-06; estados de preparação | TS-35/TS-36 |
| ST-05: pedido/programada | ERP-06 | TS-35/TS-37 |
| ST-06: falta com exceção do gerente | ERP-04 | TS-38/TS-39 |
| ST-07: lotes/validade | ERP-03/ERP-04 | TS-34/TS-38 |
| ST-08: compra→aprovação→receção | ERP-03 | TS-33/TS-34 |
| ST-09: ajustes/desperdícios com motivo e gerente | ERP-05/ERP-06 | TS-41/TS-44 |
| ST-10: contagem/comparação/aprovação | ERP-05 | TS-41 |

## Controlos e propostas complementares

| Grupo | Cobertura funcional | Verificação planeada |
| --- | --- | --- |
| CT-01, RN-01, RN-05, RN-07 | Idempotência, concorrência, aprovação vinculada | TS-08/TS-10/TS-13/TS-15 a TS-17/TS-36/TS-52/TS-57/TS-61 |
| CT-02, CT-03, RN-09 a RN-15 | Consumo, reservas, lotes, custos e receções | TS-32 a TS-44/TS-50/TS-60 |
| CT-04, RN-02 a RN-04, RN-06, RN-08, RN-16 a RN-18 | Comercial, saldo, crédito, caixa e financeiro | TS-11/TS-12/TS-20 a TS-23/TS-46 a TS-49 |
| CT-05 a CT-08, RN-19 | Aprovação, histórico, snapshots e acessos | TS-01 a TS-08/TS-27/TS-43/TS-58/TS-61 |
| RN-20, RN-21 | Isolamento QR e revisão de preço | TS-25 a TS-30 |
| RN-22, RN-23 | Impressão e TVs | TS-53 a TS-55 |
| RN-24 | Indicadores e filtros | TS-49/TS-50/TS-58 |
| NF-01 a NF-09 | Operação local, integridade, continuidade e acesso | TS-01/TS-28/TS-51 a TS-58/TS-62/TS-63 |
| UI-01 a UI-21 | Campos, ações, erros e layouts | TS-64 + percursos de homologação |

Uma referência de cobertura não significa execução nem prova exaustiva. Ao implementar, cada cenário deve desdobrar combinações relevantes de produto, perfil, canal e método.

## Revisão de consistência efetuada na redação

- Separados atendimento/pedido, venda interna, pagamento e documento fiscal.
- Definida seleção de porções para impedir vender duas vezes o mesmo consumo.
- Separado ajuste comercial de reembolso efetivo.
- Especificada reconciliação digital posterior sem reescrever fecho de caixa.
- Separado produto preparado sob pedido de produto fabricado para stock.
- Mantidos stock negativo e custo provisório visíveis, sem lote físico inventado.
- Preservada independência dos perfis administrador/gerente.
- Restringido QR à sessão do cliente e atendimento vigente.
- Explicitada dependência do ERP para declarar consumo real no KDS.
- Separadas redação, aprovação, implementação e homologação.

## Verificações documentais

Registo histórico das verificações executadas em 09/12/2026 sobre os ficheiros locais, antes da implementação:

| Verificação | Resultado observado |
| --- | --- |
| Ficheiros Markdown | 27 verificados, incluindo 21 documentos numerados de 00 a 20 |
| Links locais | Todos os destinos referenciados existem |
| Identificadores | 216 IDs referenciados, incluindo DEC-004, DEC-005 e DEC-006 |
| Propostas | PR-01 a PR-20 presentes uma vez no registo canónico |
| Cenários | TS-01 a TS-64 presentes uma vez no plano de teste |
| Regras históricas | 26 identificadores OP/PG/ST mapeados na cobertura; OP-06 posteriormente ratificada em DEC-004 |
| Estrutura Markdown | Blocos de código equilibrados e tabelas com colunas consistentes |
| Histórico de origem | Arquivo JSON preservado com 83 turnos |
| Segredos locais | Regras de exclusão de .env mantidas no Git |

Resultado em 09/12: verificações documentais passaram; naquele momento não havia testes Laravel/MySQL. Em 11/12, a Fundação Técnica passou 33 testes/140 asserções em MySQL. Ensaios de hardware e validação fiscal continuam pendentes. Verificação de links não prova correção de negócio.

## O que continua a exigir confirmação ou evidência

DEC-006 fecha as decisões apresentadas ao utilizador. Custo por lote, receção integral e visualização dos próprios pedidos estão confirmados. Fiscalidade, equipamento e ensaios reais continuam dependentes de evidência.

Essas ausências estão documentadas com procedimento de resolução. Não existem credenciais na documentação ou no código versionável, taxas legais inventadas, percentagem fixa de sinal ou afirmação de software em produção. Credenciais locais geradas na fase 1 ficam exclusivamente em ficheiros ignorados pelo Git. Cada entrega de código deve respeitar os critérios específicos.

## Histórico documental

| Versão | Alteração | Estado |
| --- | --- | --- |
| Recuperação inicial | Arquivo textual de 83 turnos, contexto e diagnóstico do ambiente | Referência histórica preservada |
| 0.1 | Treze documentos-base, regras herdadas e perguntas abertas | Substituída pela redação 0.2 nos documentos de trabalho |
| 0.2 | Processos detalhados, 20 propostas, estados/dados/contratos, ecrãs, 64 cenários, operação e backlog | Redigida para revisão; propostas não ratificadas; sem implementação |
| Validação DEC-006 | Consolidadas as respostas aos 20 pontos e reformulados TS-33 e TS-42 para receção integral e custo por lote | 20 políticas apresentadas aprovadas. Links, tabelas e correspondência dos estados verificados. Ensaios da aplicação e evidência externa pendentes. |
| Fundação Técnica / DEC-007 | Laravel/MySQL, identidade, acessos, auditoria e estrutura partilhada | Implementada em 11/12/2026; 33 testes/140 asserções em MySQL. Ver relatório da fase 1; módulos comerciais e piloto ainda futuros. |
## Atualização de execução — 12/12/2026

DEC-009 autoriza a fase 3. [POS de balcão, primeiro incremento](FASE-3-POS-BALCAO.md): **71 testes/551 asserções MySQL**, incluindo concorrência real; build local e percurso no navegador verificados. ADM e fundação continuam cobertos. A fase POS não está concluída: resolução de divergências, correções/reembolsos, mesas/KDS/entregas/impressão seguem pendentes, além de ERP/MVL e evidências externas.

A correspondência dos cenários efetivamente executados está em 17. As contagens da especificação completa e os estados Confirmado/Proposto/Pendente não mudam pela entrega de código parcial.

