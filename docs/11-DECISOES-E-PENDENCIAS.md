# Registo de decisões e pendências

Versão 0.2 · 09/12/2026. A redação foi aprofundada a pedido do utilizador. Cada pendência tem agora uma solução proposta ou um procedimento concreto de validação. Isto conclui a redação das alternativas de trabalho, não substitui decisões comerciais nem evidência externa.

## Decisões registadas nesta etapa

| ID | Data | Decisão | Origem e efeito |
| --- | --- | --- | --- |
| DEC-001 | 09/12/2026 | Trabalhar primeiro na documentação, regras e definições | Pedido atual do utilizador; adia instalação/código |
| DEC-002 | 09/12/2026 | Reescrever documentos mantendo decisões anteriores como base | Resposta explícita do utilizador; preserva stack, módulos e regras confirmadas |
| DEC-003 | 09/12/2026 | Completar autonomamente a documentação em profundidade | Pedido «termina todos documentos»; autoriza redação e propostas, não aprovação comercial presumida |
| DEC-004 | 09/12/2026 | Validação pela ordem dos 20 pontos apresentados. O utilizador pediu esclarecimento nos pontos 5, 8, 9 e 19. Aprovou os restantes, com confirmação digital pelo operador no POS e opção de indicar uso dos ingredientes. | Resposta do utilizador nesta conversa. A aprovação abrange as políticas apresentadas. |
| DEC-005 | 09/12/2026 | Resposta «sim, nao, nao, sim» aos pontos 5, 8, 9 e 19. PR-05 aprovada, PR-08/PR-09 rejeitadas. PR-19 aguarda esclarecimento porque a pergunta final oferecia duas opções. | Aplicada a ordem das quatro perguntas da mensagem anterior. |
| DEC-006 | 09/12/2026 | Resposta «sim, tudo de uma vez, sim propiro pedido». Aprovado preço de compra por lote, receção integral das compras e acesso do cliente apenas aos próprios pedidos. | Substitui as propostas rejeitadas em PR-08 e PR-09 e esclarece PR-19. |
| DEC-007 | 11/12/2026 | «inicia fase 1»: autorização para iniciar a Fundação Técnica, incluindo ambiente, aplicação Laravel oficial, identidade/acessos e dados partilhados. | Pedido explícito do utilizador. Substitui a restrição temporal a documentação de DEC-001 para esta entrega; preserva as regras aprovadas e a sequência ADM → POS → ERP → MVL. |
| DEC-008 | 11/12/2026 | «agora inicia a fase 2, ADM básico», seguido de «continua». | Autoriza implementar ADM-A a ADM-D sobre a fundação: equipa/acessos, instalação, auditoria, configurações e diagnóstico. Preserva as regras aprovadas; não autoriza antecipar os módulos comerciais completos. |
| DEC-009 | 11/12/2026; continuação em 12/12 | «agora inicia a fase 3, POS», seguido de «continua». | Autoriza os incrementos POS sobre Fundação/ADM. Primeiro incremento de balcão entregue em 12/12, com limites em FASE-3-POS-BALCAO.md. Preserva políticas aprovadas; não ratifica propostas adicionais nem antecipa ERP/MVL, cloud ou emissão fiscal. |
| DEC-010 | 14/12/2026 | «termina todo pos» seguido de «continua com o ERP-B stock». | Autoriza o incremento ERP-B (compras, receções, locais, lotes, contagens e movimentos) com os pré-requisitos mínimos do ERP-A (opções de stock do produto, locais e fornecedores). Estado e limites em FASE-4-ERP-STOCK.md. Não antecipa receitas/consumo (ERP-C), B2B, finanças nem MVL. |
| DEC-011 | 15/12/2026 | «Avançar para ERP-C». | Autoriza o incremento ERP-C: receitas versionadas, consumo de ingredientes na confirmação de preparação (KDS) e na venda de balcão, saída de produtos com stock na entrega ao cliente, produção para stock por parcelas e ativação do stock automático por corte explícito do gerente após o inventário de abertura. Estado e limites em FASE-4-ERP-C-RECEITAS.md. Não antecipa B2B, finanças nem MVL. |
| DEC-012 | 15/12/2026 | «Avançar para ERP-D». | Autoriza o incremento ERP-D: clientes com crédito aprovado pelo gerente (limite e prazo), cotações versionadas com validade explícita e aceite único que gera a encomenda, sinais recebidos no caixa como crédito do cliente alocado uma vez às entregas parciais, verificação do limite em cada compromisso, produção explícita do que falta e cancelamento apenas do remanescente. Estado e limites em FASE-4-ERP-D-B2B.md. Não antecipa finanças (ERP-E) nem MVL. |
| DEC-013 | 15/12/2026 | «Avançar para ERP-E». | Autoriza o incremento ERP-E (financeiro operacional, PR-11): despesas aprovadas pelo gerente, contas a pagar de compras recebidas, pagamentos parciais (dinheiro só pelo caixa aberto, executado pelo perfil Caixa com `refunds.execute`; outros meios registados pelo financeiro com referência), anulação com histórico, devolução de crédito de clientes com o gerente, reconciliação digital por referência e resumo do período. Categorias de despesa e a permissão usada no caixa são propostas de implementação. Estado e limites em FASE-4-ERP-E-FINANCAS.md. Não antecipa contabilidade, fiscal, indicadores/exportações (ERP-F) nem MVL. |
| DEC-014 | 15/12/2026 | «Avançar para ERP-F». | Autoriza o incremento ERP-F (indicadores e exportações, PR-18): relatórios de vendas e margem, recebimentos e caixa, stock e validade, compras, produção e perdas, e clientes B2B, cada um com fórmula, data de referência e exclusões; margem com custo de lote e estados Definitivo/Provisório/Indisponível; exportação CSV auditada pelo âmbito do utilizador. Exportar sem nova palavra-passe (só a permissão `reports.export`), o limite de 366 dias e a janela de 7 dias da validade são propostas de implementação. Estado e limites em FASE-4-ERP-F-RELATORIOS.md. Não antecipa contabilidade, fiscal nem MVL. |
| DEC-015 | 15/12/2026 | «Avançar para MVL». | Autoriza o primeiro incremento do MVL, MVL-A (equipa no telemóvel: mesas, abrir/retomar atendimento, adicionar produtos, enviar para a cozinha, acompanhar e entregar os prontos, pedir a conta ao caixa; MVL-01, MVL-04 só pedido de conta, MVL-05 por polling, TS-24). O garçom não recebe pagamentos (PG-06). São propostas de implementação: o pedido de conta como aviso no atendimento (quem e quando, respondido pela venda seguinte), a reutilização das ações do POS sem terminal, a atualização a cada 15 segundos e a ausência de transferências no MVL. Estado e limites em FASE-5-MVL-A-EQUIPA.md. Não antecipa cliente QR (MVL-B), chamadas (MVL-C) nem PWA/rede (MVL-D). |
| DEC-016 | 15/12/2026 | «Avançar para MVL-B». | Autoriza o incremento MVL-B (cliente pelo QR da mesa: sessão própria por telemóvel, menu, revisão, pedido pendente até aprovação de garçom/caixa, recusa com motivo, revisão de preço aceite pelo cliente, emissão/renovação/impressão do QR no ADM; MVL-02, MVL-03, PR-19, RN-20, RN-21, TS-25 a TS-29). Concretiza parte de D-19 com propostas de implementação: QR com código aleatório renovável; código curto da sessão para o garçom confirmar na mesa; sessão sem pedido aprovado termina em 3 horas ou ao libertar a mesa; sessão ligada termina com o atendimento; limites de 3 pedidos à espera, 20 produtos, 50 unidades, 30 sessões por mesa e 30 pedidos/minuto por telemóvel; o garçom aprova ou recusa sem editar o pedido; gerador de QR próprio, sem dependência. Estado e limites em FASE-5-MVL-B-CLIENTE-QR.md. Não antecipa chamadas (MVL-C) nem PWA/rede (MVL-D); o acesso local dos telemóveis continua por ensaiar. |
| DEC-017 | 15/12/2026 | «Avançar para MVL-C». | Autoriza o incremento MVL-C (chamadas de atendimento pelo QR: chamar o garçom e pedir a conta, uma chamada ativa por sessão e tipo, aceitação com um responsável, conclusão com ator e instante, cancelamento pelo cliente antes de aceite, histórico; OP-03, MVL-04, AC-18, TS-30). São propostas de implementação: o pedido de conta aceite gera o aviso «Conta pedida» do MVL-A em nome de quem aceitou; o cliente não vê o nome do funcionário; limite de 10 chamadas por telemóvel por hora; qualquer membro da equipa pode concluir uma chamada aceite; sem escalonamento automático nem som. Estado e limites em FASE-5-MVL-C-CHAMADAS.md. Não antecipa PWA/rede (MVL-D). |
| DEC-018 | 15/12/2026 | «avançar para o MVL-D». | Autoriza o incremento MVL-D (PWA/cache e acesso seguro na rede local; parte de software de MVL-05 e MVL-06). São propostas de implementação: o service worker guarda só os ficheiros da compilação e os ícones, nunca páginas, dados ou envios; sem servidor, uma navegação mostra «Sem ligação» (503) e nada fica registado; só a equipa tem aplicação instalável (`/mvl`); sair pede ao navegador para apagar caches e service workers (`Clear-Site-Data`); páginas do MVL e da mesa com `no-store`; pedidos vindos das redes `MVL_CLIENT_NETWORKS` só alcançam o QR e `/mesa` (404 no resto), como segunda barreira ao isolamento no router; só um proxy no próprio servidor é aceite; cookie da mesa «só HTTPS» quando aberto por HTTPS; página `/mvl/diagnostico`. Não escolhe nem instala HTTPS/certificado/DNS (opções A, B e C por decidir) e não substitui o ensaio com telemóveis e rede reais; D-19 continua aberta quanto ao QR sem Internet. Estado e ficha do ensaio em FASE-5-MVL-D-PWA-REDE.md. |

As confirmações herdadas estão em [regras](03-REGRAS-DE-NEGOCIO.md) e [visão](01-VISAO-E-ESCOPO.md), com evidência no [contexto](CONTEXTO.md). A nova redação não constitui aprovação de propostas adicionais.

## Etapa A — POS, pagamentos e operação

| ID | Questão por resolver | Documentos afetados | Necessária antes de |
| --- | --- | --- | --- |
| D-01 | Dividir conta por itens, por valor/pessoas ou outra combinação? Pode haver várias contas por mesa, junção e transferência? | POS, dados, OP-06 | Implementar mesas/contas |
| D-02 | Um operador por caixa ou turnos partilhados? Como tratar fundo inicial, sangrias, suprimentos, diferenças e fecho com pendências? | POS, permissões, dados | Implementar caixa |
| D-03 | Quem confirma M-Pesa/e-Mola/cartão e que referência/evidência regista? Como detetar referência já usada e corrigir erro? | POS, permissões, finanças | Implementar pagamentos |
| D-04 | Como aprova o gerente? Pode aprovar operação própria? Existe delegado? Quando uma aprovação expira ou deixa de valer? | Permissões, POS, ERP | Implementar aprovações |
| D-05 | Quando se confirma venda e se entrega produto com saldo pendente? Como tratar troco, reembolso, alteração de preço e cancelamento parcial? | POS, dados, finanças | Implementar venda |
| D-06 | Que ação confirma preparação/produção e consome ingredientes? Como tratar produção parcial, substituição e cancelamento após consumo? | POS/KDS, ERP, ST-04 | Implementar preparação/produção |

A divisão da conta, a responsabilidade por turno e a confirmação dos pagamentos pelo operador do caixa foram validadas em DEC-004.

## Etapa B — ERP

| ID | Questão por resolver | Documentos afetados | Necessária antes de |
| --- | --- | --- | --- |
| D-07 | Quais unidades/conversões, variantes/extras, seleção de lotes e tratamento de vencidos? A exceção por falta gera saldo negativo? | Catálogo, stock, produção | Modelar catálogo/stock detalhados |
| D-08 | Qual método de custeio/valorização e como tratar custos adicionais e revisões? | ERP, relatórios | Calcular custo/margem |
| D-09 | Receção parcial/excedente, diferença de preço, devolução e alteração de compra aprovada: que regras? | Compras, stock, finanças | Implementar compras |
| D-10 | Como funcionam cotação, preços por volume, sinais, crédito, limites, entregas parciais e ligação B2B à produção? | B2B, produção, finanças | Implementar B2B |
| D-11 | Financeiro operacional ou contabilidade formal? Quem aprova despesas, como reconciliar e cobrar saldos? | ERP, acessos | Implementar financeiro |

## Etapa C — Administração, canais e requisitos transversais

| ID | Questão por resolver | Documentos afetados | Necessária antes de |
| --- | --- | --- | --- |
| D-12 | Perfis acumuláveis? Administrador pode exercer papel de gerente? Qual precedência de restrição individual sobre perfil? | Permissões, ADM | Implementar autorização |
| D-13 | Login por email/nome/PIN? Recuperação local, suspensão, sessões simultâneas e proteção do último administrador? | ADM, segurança | Implementar autenticação |
| D-14 | Dados exigidos no takeaway/delivery, taxas, zonas, responsáveis e estados de entrega? | POS, dados | Implementar estes canais |
| D-15 | Modelos/conexões de impressoras, gaveta, caixas, KDS e TVs? Resoluções, formatos e reprodução local? | ADM, UX, infraestrutura | Integrar equipamentos |
| D-16 | Que documentos, dados fiscais, impostos, séries, arredondamentos e requisitos oficiais se aplicam? | POS, ERP, dados | Implementar emissão fiscal real |
| D-17 | Volume esperado, metas de resposta, backup/restauro, retenção e responsáveis por falhas? | Operação, aceitação | Fechar requisitos operacionais/piloto |
| D-18 | Quais relatórios são essenciais e como se define cada indicador/período? | ERP, aceitação | Implementar relatórios |
| D-19 | Como validar QR/mesa e proteger dados? QR local sem Internet? Regras de chamada, rejeição e notificações? | MVL, POS, segurança | Implementar MVL |
| D-20 | Nome do produto, identidade visual e dispositivos de referência? | Visão, UX | Fechar identidade e mockups |

## Como encerrar uma pendência

Adicionar decisão com data, resposta do utilizador, regra resultante, motivo quando conhecido e documentos/cenários afetados. Marcar pendência resolvida com referência à decisão. Se uma decisão mudar, preservar o registo anterior como substituído.

Questões fiscais, hardware e capacidade podem exigir evidência externa, ensaio ou consulta especializada; uma preferência do utilizador não substitui essa validação. Não pesquisar nem declarar conformidade sem contexto suficiente sobre a operação.

## Soluções de referência da versão 0.2

A coluna Estado regista a validação das políticas apresentadas ao utilizador. Os detalhes técnicos e os ensaios dos módulos mantêm a identificação própria.

| ID | Pendência | Estado | Solução e limites |
| --- | --- | --- | --- |
| PR-01 | D-01 | Aprovada | Divisão por itens/quantidade e por montante/pessoas. Uma conta de atendimento por mesa, com várias vendas de liquidação; pagamentos por pessoa podem liquidar a mesma venda. Transferência de itens só antes de incluídos numa venda confirmada. Mesas associadas a uma conta podem ser agrupadas com histórico. |
| PR-02 | D-02 | Aprovada | Um operador responsável por sessão e uma sessão aberta por terminal. Mudança de operador exige fecho autorizado e nova abertura. Fundo inicial declarado; suprimentos/sangrias com motivo e gerente; contagem cega; diferença nunca corrigida silenciosamente. Fecho pode preservar pagamentos digitais pendentes num registo de reconciliação explicitamente aceite pelo gerente. |
| PR-03 | D-03 | Aprovada com esclarecimento | O operador de caixa confirma no POS os pagamentos por M-Pesa/e-Mola/cartão após verificar o recebimento por fonte independente do cliente. Registar meio, conta recebedora, referência, montante e instante. Gerente resolve discrepâncias e estornos. Não guardar número completo de cartão, CVV ou credenciais. |
| PR-04 | D-04 | Aprovada | Aprovação com reautenticação individual do gerente, alvo, versão, motivo e efeito único. Não reutilizar; alteração invalida. Gerente com competência de executor pode autorizar a própria operação após reautenticação, marcada como autoaprovação para auditoria. Sem bypass se não houver gerente autorizado. |
| PR-05 | D-05 | Aprovada | Pedido/conta antecedem venda. No checkout, confirmar uma venda interna imutável com as quantidades selecionadas, antes do primeiro pagamento. Pagamentos parciais liquidam essa venda; novos consumos geram outra venda. Entrega imediata exige liquidação ou exceção de crédito aprovada e cliente identificado. Documento fiscal é entidade separada, sujeito a validação. |
| PR-06 | D-06 | Aprovada com esclarecimento | A ação explícita «Confirmar preparação» inicia a preparação e lança ingredientes da quantidade confirmada. «Pronto» não lança de novo. Fabrico para stock usa ordens: confirmar parcela consome ingredientes; concluir parcela dá entrada no produto bom. Ao cancelar, a cozinha indica «Já usado» ou «Ainda não usado» para apurar o destino e registar apenas o desperdício efetivo. |
| PR-07 | D-07 | Aprovada | Unidades base kg, L e un com conversões explícitas da mesma dimensão; quantidades até seis casas. Lotes sugeridos por validade mais próxima entre lotes utilizáveis. Vencidos bloqueados. Exceção de falta pode gerar saldo negativo num saldo de exceção não utilizável como lote físico, com custo provisório e tarefa de regularização. |
| PR-08 | D-08 | Aprovada com alteração | Custo pelo preço de compra de cada lote. O consumo identifica o lote e usa o respetivo custo. Consumo de vários lotes soma os custos das quantidades utilizadas. Transferências preservam a origem e o custo. |
| PR-09 | D-09 | Aprovada com alteração | Receber cada compra integralmente, de uma vez. A confirmação compara todas as linhas com as quantidades aprovadas. Uma entrega incompleta permanece por resolver e não confirma entrada parcial no stock disponível. |
| PR-10 | D-10 | Aprovada | Cotação com validade explicitamente preenchida; sem percentagem de sinal fixa. Crédito desativado até gerente definir cliente, limite e vencimento. Produção B2B gerada por ação explícita, não automática ao aceitar cotação. Entregas parciais com quantidades e saldo; adiantamento recebido é crédito do cliente até alocação a venda. |
| PR-11 | D-11 | Aprovada | Financeiro operacional, não contabilidade estatutária. Saldos, despesas, contas a pagar/receber e reconciliação com origem rastreável. Gerente aprova despesas e exceções; pagamento de despesa em dinheiro passa por sessão de caixa. Sem diário contabilístico ou submissão fiscal automática nesta versão. |
| PR-12 | D-12 | Aprovada | Perfis acumuláveis; administrador não herda competência de gerente. Negação explícita por utilizador prevalece sobre concessões; permissão requer âmbito válido e conta ativa. Sem autoelevação de direitos. Alteração de permissões exige reautenticação do administrador e auditoria. |
| PR-13 | D-13 | Aprovada | Login por nome de utilizador único e password. Sem PIN como única credencial nem registo público. Recuperação por administrador local com credencial temporária de uso único. Último administrador ativo não pode ser desativado; procedimento de recuperação de emergência registado. POS exige um terminal/sessão de caixa, ainda que existam outras sessões web autorizadas. |
| PR-14 | D-14 | Aprovada | Takeaway com nome/apelido e referência; contacto facultativo. Delivery com contacto e endereço necessários, zona/taxa explícitas e responsável; sem rastreamento GPS nesta entrega. Pagamento antecipado por defeito proposto; cobrança na entrega desativada até fluxo próprio aprovado. |
| PR-15 | D-15 | Aprovada | Impressão por fila local autenticada; ensaios físicos por modelo antes de suportar. TVs abrem leitor local com manifesto e ficheiros locais; cache do último conteúdo validado. Não presumir compatibilidade do browser das TVs. Inventário e ensaios em 19. |
| PR-16 | D-16 | Aprovada | Adaptador fiscal separado e emissão real bloqueada até dossier validado. Referências internas não imitam séries fiscais. Pré-conta identificada como não fiscal. Taxas, documentos, arredondamentos e retenção são parâmetros sem valores legais inventados. |
| PR-17 | D-17 | Aprovada | Metas de ensaio, backup, recuperação e retenção operacional propostas no documento 16; confirmar equipamento, responsáveis e requisitos legais antes do piloto. Sem promessa de disponibilidade baseada apenas em desenho. |
| PR-18 | D-18 | Aprovada | Relatórios: vendas líquidas, recebimentos, pendências, caixa, stock/validade, compras, produção/desperdício e B2B. Cada indicador tem fórmula, data de referência e exclusões no ERP; margens provisórias claramente identificadas. |
| PR-19 | D-19 | Aprovada com esclarecimento | Cada cliente vê apenas os próprios pedidos através da sua sessão no QR da mesa. O funcionário aprova pedidos antes da cozinha. O caixa consulta a conta completa. Acesso local sem Internet depende de ensaio da rede. |
| PR-20 | D-20 | Aprovada | Nome neutro «Sistema de Restaurante» em documentação/interface provisória, sem logotipo inventado. Branco, texto escuro, estados legíveis e layouts responsivos; dimensões de ensaio no documento 10. Marca final não bloqueia o desenho funcional. |

## Situação das decisões após a redação

As 20 políticas apresentadas estão validadas. DEC-006 substitui as alternativas rejeitadas de PR-08/PR-09 e esclarece PR-19. A validação física, fiscal e operacional exige a evidência indicada no documento 19.

PR-12 e PR-13 estão aprovadas para o planeamento da Fundação Técnica. A documentação passa a incorporar as decisões finais de negócio, preservando as propostas técnicas identificadas e os ensaios futuros.
