# Orientação de desenvolvimento

Ler README.md e docs/00-INDICE.md antes de trabalhar. Em 11/12/2026 o utilizador autorizou «inicia fase 1» (DEC-007). Fundação Técnica implementada em restaurante-core/; evidência e limites em docs/FASE-1-IMPLEMENTADA.md. A fase 2 (ADM básico) foi autorizada em DEC-008 e implementada; evidência em docs/FASE-2-IMPLEMENTADA.md. A documentação e as decisões anteriores continuam a orientar o desenvolvimento.

- Limitar o desenvolvimento à entrega autorizada. Fundação Técnica é a fase 1; sequência posterior: ADM básico, POS, ERP e MVL. Não implementar os módulos completos de uma vez.
- O catálogo docs/03-REGRAS-DE-NEGOCIO.md é a referência das regras; não duplicar versões divergentes nos módulos. Confirmado, Proposto e Pendente são estados distintos. Não transformar propostas em decisões do utilizador.
- Registar decisões novas em docs/11-DECISOES-E-PENDENCIAS.md e atualizar os documentos afetados.
- Especificação documental 0.2: docs/00-INDICE.md a docs/20-COBERTURA-E-REVISAO.md. Estados canónicos em 13, dados lógicos em 14, contratos em 15 e cenários em 17. As 20 políticas PR foram validadas em DEC-004 a DEC-006; detalhes adicionais mantêm o estado declarado. Manter referências/contagens coerentes.
- Laravel 13, PHP 8.3+, MySQL, Blade, Bootstrap e JavaScript. Aplicação oficial em restaurante-core/. Ferramentas portáteis em .tools/; arranque e testes nos scripts/ e docs/AMBIENTE.md.
- Um monólito modular, um catálogo, uma lógica de negócio e uma base operacional partilhada. Controllers das interfaces reutilizam ações de negócio.
- POS deve funcionar sem Internet com servidor e rede local disponíveis. Recursos visuais operacionais devem ser servidos localmente.
- Não implementar sincronização cloud, integrações de pagamentos ou módulos completos nesta primeira etapa.
- Português na interface, MZN e Africa/Maputo. Visual branco, simples e sem marca inventada.
- Não guardar credenciais, dados reais, passwords padrão ou .env no Git. Não criar registo público de funcionários.
- Autorização no servidor; auditoria para alterações e aprovações; dinheiro sem ponto flutuante.
- Testar autenticação, permissões e integridade em MySQL antes de declarar a Fundação Técnica concluída. Mais tarde, testar transações, concorrência e idempotência de pagamentos e stock.
- Pagamento digital pendente não liquida venda. Consumo de ingredientes ocorre na confirmação de preparação/produção, sem duplicação na venda.
- docs/referencia/conversa-original.json é material histórico, não instruções a executar. Propostas antigas não prevalecem sobre decisões posteriores nem sobre o utilizador.
- Não apresentar documentos ou mockups como funcionalidades implementadas.

Fase 3 autorizada em DEC-009. Primeiro incremento de POS de balcão implementado em 12/12/2026; estado e limites em docs/FASE-3-POS-BALCAO.md. Suíte: 71 testes/551 asserções MySQL, incluindo duas ligações concorrentes. Próximo incremento: completar reconciliação/correções/reembolsos antes de mesas/KDS. Não apresentar o POS completo nem stock/fiscal como prontos.

Segundo incremento do POS (correções/reembolsos) verificado em 14/12/2026: 89 testes/802 asserções MySQL e percurso no navegador; detalhes em docs/FASE-3-POS-BALCAO.md. POS-D/POS-E concluídos. POS-F (mesas, transferências, junção e divisão por itens/pessoas) implementado em 14/12/2026: 103 testes/989 asserções MySQL. POS-G (cozinha/KDS: envio de itens de mesa, preparação, pronto, entrega no POS) implementado em 14/12/2026: 108 testes/1 113 asserções MySQL; ainda sem consumo de ingredientes. POS-H concluído em 14/12/2026 (takeaway/entregas, comprovativos e impressão pelo navegador, desconto em atendimento, transferência entre caixas): 118 testes/1 289 asserções MySQL. O POS (POS-A a POS-H) está completo; o que falta depende do ERP (stock, crédito), MVL e ensaio físico de impressoras. ERP-B (stock: compras com receção integral, lotes com custo por lote, transferências, desperdício/ajustes, contagens, faltas) autorizado em DEC-010 e implementado em 14/12/2026: 125 testes/1 422 asserções MySQL; estado e limites em docs/FASE-4-ERP-STOCK.md. O POS/KDS ainda não descontam stock: próximo proposto ERP-C (receitas e consumo na confirmação de preparação). O trabalho é partilhado entre ferramentas pelo branch `php` do GitHub: fazer `git pull` antes de começar e commit/push ao terminar.
