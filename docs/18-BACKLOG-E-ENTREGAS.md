# Backlog e sequência de desenvolvimento

Atualização DEC-006. As 20 políticas apresentadas estão validadas. ERP-B usa receções integrais e custos por lote. MVL-B restringe cada cliente aos próprios pedidos.

Versão 0.2 · Planeamento sem estimativas fictícias. Em 11/12/2026, DEC-007 autorizou a fase 1. FT-A a FT-F têm implementação e evidência na [entrega da Fundação Técnica](FASE-1-IMPLEMENTADA.md). ADM-A a ADM-D foram implementadas no âmbito descrito na [entrega da fase 2](FASE-2-IMPLEMENTADA.md), autorizada por DEC-008. A fase 3 POS foi iniciada em DEC-009.

## Princípios de execução

Uma entrega demonstra um processo completo; respeita arquitetura partilhada e dependências. Não criar quatro aplicações. Validar PR pertinentes antes de codificar comportamento comercial dependente delas. Mudanças fiscais/hardware requerem evidência própria.

Documentar todo o produto não exige criar todas as tabelas/ecrãs na Fundação Técnica. O backlog abaixo estabelece incrementos e critérios de saída, sem antecipar dashboards ou cloud.

## Fundação Técnica

| ID | Trabalho | Dependência | Evidência de conclusão |
| --- | --- | --- | --- |
| FT-A | Preparar PHP/Composer/MySQL e projeto oficial Laravel | Definição documental; ambiente | Arranque, MySQL e build local verificáveis |
| FT-B | Configuração, estabelecimento, ambientes e logs | FT-A | Desenvolvimento/testes separados; sem segredos no Git |
| FT-C | Login/logout, recuperação e ciclo de conta | FT-B; PR-13 | TS-01, TS-05 a TS-07 |
| FT-D | Perfis, direitos, âmbito e auditoria | FT-C; PR-12 | TS-02 a TS-04; negar acesso direto |
| FT-E | Catálogo básico, salão, mesas e terminais | FT-B | Migrations/seed sintético repetíveis; sem pedidos/vendas completos |
| FT-F | Layout Blade/Bootstrap e assets locais | FT-C | UI de base e build sem CDN operacional |

Saída: fundação instalada e testada, não restaurante pronto para vender. Modelo de aprovação genérico pode começar aqui, mas regras de caixa só na entrega POS.

## ADM básico

| ID | Trabalho | Dependência | Evidência de conclusão |
| --- | --- | --- | --- |
| ADM-A | CRUD de utilizadores/perfis, suspensão e recuperação | FT-C/FT-D | Gestão sem autoelevação e último administrador protegido |
| ADM-B | Salão/mesas e quatro terminais | FT-E | Configuração realista, credenciais de dispositivo revogáveis |
| ADM-C | Consulta de auditoria e direitos efetivos | FT-D | Antes/depois filtrado; zero segredos em exportação |
| ADM-D | Configurações essenciais e diagnóstico | FT-B | Estado real do ambiente, sem indicadores inventados |

Saída: utilizadores e instalação configuráveis. TVs/impressão avançadas seguem mais tarde.

## POS — incrementos

DEC-009 autorizou esta fase. Em 12/12/2026, foi entregue o [primeiro incremento de balcão](FASE-3-POS-BALCAO.md): base de POS-A/B/C, digitais manuais de POS-D e fecho de POS-E. Em 14/12/2026 foram verificados resolução de divergências, descontos, cancelamentos, devoluções e reembolsos (POS-D/POS-E) e implementados POS-F (mesas, transferências e divisão de conta) e POS-G (KDS com fila e estados, sem consumo de ingredientes, conforme a dependência abaixo). POS-H foi implementado no mesmo dia (takeaway/entregas, comprovativos e impressão pelo navegador, desconto em atendimento e transferência entre caixas); a fila de impressão física continua em DEV-A. A tabela abaixo mantém o âmbito completo; consultar o relatório para o estado exato.

| ID | Trabalho | Dependência | Evidência de conclusão |
| --- | --- | --- | --- |
| POS-A | Catálogo operacional e rascunho de pedido | ADM básico; PR-05 | Quantidades/preços validados no servidor |
| POS-B | Aprovações, abertura e movimentos de caixa | POS-A; PR-02/PR-04 | TS-08 a TS-10 e TS-20 |
| POS-C | Venda interna, dinheiro, troco, mistos/parciais | POS-B; PR-01/PR-05 | TS-11, TS-12, TS-16 a TS-19 |
| POS-D | Digitais manuais, referências e reconciliação | POS-C; PR-03 | TS-13 a TS-15, TS-21 |
| POS-E | Fecho, descontos/cancelamentos/reembolsos | POS-D | TS-20 a TS-24; histórico íntegro |
| POS-F | Mesas, transferências e divisão de conta | POS-E; PR-01 | TS-18, TS-19, TS-31 |
| POS-G | KDS e preparação por parcelas | POS-F; PR-06 | Tarefas/estados coerentes; consumo exige ERP stock |
| POS-H | Takeaway/delivery e impressão | POS-G; PR-14/PR-15 | Ensaio físico e estados de entrega |

Dependência importante: POS-G pode demonstrar fila e estados com catálogo sintético sem stock ativo. A operação real de ingredientes só é declarada completa depois de ERP-B/ERP-C e integração TS-35 a TS-44. Não acumular consumos reais para lançar retroativamente por suposição; ativação de stock exige inventário de abertura e corte explícito.

Uma primeira venda interna de ensaio não equivale a autorização de faturação fiscal real. O piloto comercial depende do dossier fiscal, equipamentos e escopo operacional habilitado.

## ERP — incrementos

| ID | Trabalho | Dependência | Evidência de conclusão |
| --- | --- | --- | --- |
| ERP-A | Catálogo completo, parceiros, unidades e preços | FT-E/POS catálogo; PR-07 | Unidades/extras/tipos sem conflito de stock |
| ERP-B | Compras, receções, locais, lotes, contagens e movimentos | ERP-A; PR-07 a PR-09 | TS-33, TS-34, TS-38 a TS-42 — implementado em 14/12/2026 com pré-requisitos mínimos do ERP-A ([relatório](FASE-4-ERP-STOCK.md)) |
| ERP-C | Receitas versionadas, preparação e produção | ERP-B/POS-G; PR-06 | TS-35 a TS-37, TS-43/TS-44; sem consumo duplicado — implementado em 15/12/2026 ([relatório](FASE-4-ERP-C-RECEITAS.md)) |
| ERP-D | B2B, cotações, sinais, crédito e entregas | ERP-C/POS pagamentos; PR-10 | TS-45 a TS-47 — implementado em 15/12/2026 ([relatório](FASE-4-ERP-D-B2B.md)) |
| ERP-E | Despesas, obrigações, alocações e reconciliação | ERP-D; PR-11 | TS-48/TS-49; origem única — implementado em 15/12/2026 ([relatório](FASE-4-ERP-E-FINANCAS.md)) |
| ERP-F | Indicadores e exportações | ERP-B a ERP-E; PR-18 | Fórmulas reconciliadas, custos provisórios visíveis — implementado em 15/12/2026 ([relatório](FASE-4-ERP-F-RELATORIOS.md)) |

## MVL e dispositivos

| ID | Trabalho | Dependência | Evidência de conclusão |
| --- | --- | --- | --- |
| MVL-A | Staff: mesas, pedidos, estados e conta | POS-F/POS-G; acessos | Operação móvel; TS-24 — implementado em 15/12/2026 ([relatório](FASE-5-MVL-A-EQUIPA.md)) |
| MVL-B | Cliente QR, sessão e aprovação | MVL-A; PR-19 | TS-25 a TS-29 — implementado em 15/12/2026 ([relatório](FASE-5-MVL-B-CLIENTE-QR.md)) |
| MVL-C | Chamadas e atendimento | MVL-B | TS-30; responsável e histórico — implementado em 15/12/2026 ([relatório](FASE-5-MVL-C-CHAMADAS.md)) |
| MVL-D | PWA/cache e acesso LAN seguro | MVL-C; ensaio de rede | Sem sucesso offline fictício; cache privado protegido — software implementado em 15/12/2026 ([relatório](FASE-5-MVL-D-PWA-REDE.md)); HTTPS por domínio próprio escolhido (DEC-019), por instalar; ensaio com telemóveis e rede reais por fazer |
| DEV-A | Serviço/fila de impressão | POS-H; hardware ensaiado | TS-53; original/reimpressão claros — software implementado em 15/12/2026 ([relatório](DEV-A-IMPRESSAO.md)); ensaio com impressoras reais por fazer |
| DEV-B | TVs independentes e playlists | ADM; catálogo; hardware | TS-54/TS-55; menus/preços validados — software implementado em 19/12/2026 ([relatório](DEV-B-TVS.md)); ensaio com TVs reais por fazer |
| OPS-A | Cópias de segurança e restauro de ensaio | Doc 16; servidor | TS-56; ADM-06 com evidência verificada — software implementado em 21/12/2026 ([relatório](OPS-A-COPIAS-E-RESTAURO.md)); primeira cópia e ensaio no servidor do restaurante, disco externo e responsáveis por fazer |

MVL segue o ERP na sequência geral pedida; contratos de pedidos/aprovação são preparados antes para evitar reescrita. TVs e impressão podem ser incrementos próprios conforme a operação exigir, mantendo os mesmos gates.

## Prontidão para piloto

| Gate | Evidência exigida |
| --- | --- |
| Negócio | PR relevantes ratificadas; responsável do restaurante e fluxo de exceção definidos |
| Dados | Inventário/cadastros iniciais validados; corte de ativação, sem dados de demonstração misturados (`scripts\base-limpa.ps1`, DEC-026) |
| Funcional | Cenários essenciais passaram no escopo habilitado |
| Fiscal | Documentos e integração real validados antes de emissão (software em DEC-026; faltam o contabilista e a autorização da AT) |
| Equipamentos | Quatro POS, KDS, impressora e TVs ensaiados conforme escopo |
| Continuidade | Backup/restauro, energia/rede e responsáveis testados (software de cópias e ensaio em OPS-A; falta o ensaio no servidor real) |
| Formação | Caixa, gerente, cozinha e stock executam cenários sem assistência técnica constante |
| Reversão | Procedimento para parar/recuperar sem duplicar pagamentos ou perder histórico |

## Modelo de tarefa e mudança

Cada tarefa: objetivo, regra(s), PR aplicáveis, entradas/saídas, estados, efeitos, escopo excluído, testes, documentação e demonstração. Estimar apenas depois de confirmar dependências e ambiente.

Mudança que afeta preço, saldo, stock, autorização ou fiscalidade exige atualizar regra, fluxo, dados, contrato e cenário. Alteração visual simples não precisa reabrir todo o PRD. Defeito crítico de integridade impede avanço para operação afetada.

## Fora desta sequência inicial

Cloud bidirecional, multiempresa/multifilial operacional, programa de fidelização, marketing, IA, API de pagamento automática, integração Primavera e contabilidade formal. Existe intenção de evolução, não obrigação escondida de implementá-las antes de entregar o núcleo.
