# Perfis, permissões e aprovações

Versão 0.2. Perfis e restrições históricas confirmados; direitos detalhados e procedimentos abaixo propostos para revisão. PR-04, PR-12 e PR-13 fornecem soluções às pendências iniciais.

Perfis: administrador, gerente, caixa, garçom, cozinha, stock e financeiro. O cliente QR é um ator externo, não um funcionário com acesso administrativo.

## Matriz inicial

| Operação | Atores previstos | Estado / regra |
| --- | --- | --- |
| Gerir utilizadores e permissões | Administrador | Proposto |
| Consultar relatórios de gestão | Gerente; financeiro conforme relatório | Proposto |
| Registar venda e pagamento | Caixa | PG-06; direito específico proposto |
| Aprovar abertura/fecho de caixa | Gerente | Confirmado PG-05 |
| Aplicar desconto/alterar preço | Gerente ou administrador | Confirmado PG-07 |
| Aprovar cancelamento/devolução | Gerente | Confirmado PG-08 |
| Confirmar pagamento digital manual | Operador de caixa no POS após verificação | Confirmado em PR-03 |
| Criar pedidos de mesa | Garçom e caixa | Proposto |
| Aprovar pedido QR | Garçom ou caixa | Confirmado OP-02 |
| Atualizar preparação no KDS | Cozinha | Proposto |
| Criar compra, receber e contar stock | Stock | Proposto |
| Aprovar compra/exceção/ajuste | Gerente | Confirmado ST-06, ST-08, ST-09 |
| Registar despesas e reconciliar | Financeiro | Proposto |
| Programar TVs | Administrador; eventual delegado | Proposto |
| Consultar auditoria | Administrador e gerente, com limites | Proposto |

## Modelo de autorização proposto

PR-12 aprovada. Os perfis são acumuláveis e a negação individual prevalece sobre a concessão. Na ausência de concessão, o sistema recusa acesso.

Separar capacidade de pedir uma operação, executá-la e aprová-la. Ter acesso ao ecrã de caixa não concede autorização para descontos. Ter acesso ao ADM não equivale a competência para autorizar qualquer operação financeira.

## Aprovação — contrato proposto

Guardar operação solicitada, solicitante, terminal quando aplicável, aprovador, instante, motivo e resultado. A aprovação deve referir-se ao objeto e às condições que foram examinadas. Aprovação não pode ser um simples botão executado com a sessão de outro funcionário.

PR-04 aprovada. O gerente reautentica-se para autorizar a operação apresentada. A autorização tem uso único e a autoaprovação fica identificada na auditoria.

## Ciclo de conta proposto

Criar funcionário → atribuir perfil/acessos → ativar → permitir mudança de credencial → suspender/desativar quando necessário. Preservar o vínculo a operações anteriores. Definir recuperação de acesso local sem dependência obrigatória de email/Internet (D-13).

Critérios: um caixa não altera permissões por URL direta; um garçom não conclui pagamento; uma aprovação não executa operação diferente; utilizador desativado perde acesso. Estes são cenários planeados, não testes executados.

## Catálogo de permissões proposto

Os nomes técnicos identificam ações, não URLs. A coluna «concessão inicial» é uma proposta de seed; não implica acesso global nem elimina a aprovação da operação. G = gerente, A = administrador, C = caixa, S = stock, F = financeiro, W = garçom, K = cozinha.

| Chave | Ação | Concessão inicial | Âmbito/condição |
| --- | --- | --- | --- |
| identity.users.manage | Criar/desativar/recuperar utilizadores | A | Estabelecimento; reautenticação para ação sensível |
| identity.permissions.manage | Alterar perfis/direitos | A | Sem autoelevação; preservar administrador recuperável |
| settings.manage | Configurar restaurante e parâmetros | A | Não concede preço, stock ou pagamentos |
| devices.manage | Credenciar/revogar dispositivos | A | Apenas estabelecimento autorizado |
| audit.read | Consultar trilho de ações | A, G | Sem exposição de segredos; filtros de âmbito |
| audit.export | Exportar a auditoria filtrada | A | Implementação ADM básico: exige também audit.read, reautenticação, motivo e registo da exportação |
| catalog.read | Consultar catálogo operacional | C, W, K, S, F, G, A | Cada interface recebe só campos necessários |
| catalog.manage | Gerir produtos/categorias/unidades | S, G | Alterar preços requer direito próprio |
| prices.change | Alterar preço/desconto comercial | G, A | Motivo e versão; PG-07 |
| cash.open.request | Solicitar abertura | C | Próprio terminal/operador |
| cash.close.request | Solicitar fecho | C | Própria sessão |
| cash.authorize | Aprovar abertura/fecho/sangria/suprimento | G | Alvo/versão específicos |
| cash.read | Consultar movimentos | C, G, F | Caixa: própria sessão; gerente/financeiro: âmbito concedido |
| orders.create | Criar pedido | C, W | Canal/mesa autorizados |
| orders.qr.approve | Aprovar/rejeitar pedido QR | C, W | Atendimento ativo; OP-02 |
| orders.transfer | Transferir/juntar atendimento | W, G | Motivo; sem reescrever venda confirmada |
| sales.confirm | Confirmar venda interna no checkout | C | POS e sessão válida |
| payments.record | Registar tentativa/recebimento | C | POS; sessão válida quando há dinheiro |
| payments.verify | Verificar e confirmar digital | C | POS; competência explícita; PR-03 |
| payments.reconcile | Resolver divergências | G, F | Financeiro prepara resolução; efeitos de pagamento exigem executor POS habilitado |
| sales.reverse.approve | Autorizar cancelamento/devolução | G | PG-08, motivo e quantidade/valor |
| refunds.execute | Executar reembolso aprovado | C | Caixa aberto para dinheiro; limite ao recebido |
| kitchen.prepare | Confirmar preparação/atualizar KDS | K | Parcela específica; falta exige gerente |
| stock.read | Consultar stock | S, K, G | Cozinha limitada aos locais operacionais |
| stock.receive | Registar receção aprovada | S | Compra/quantidade/versão autorizadas |
| stock.transfer | Transferir entre locais | S | Origem/destino autorizados |
| stock.count | Contar stock | S | Âmbito e corte da contagem |
| stock.adjust.approve | Aprovar ajustes/desperdícios | G | ST-09, motivo e referência |
| stock.shortage.approve | Aprovar exceção de insuficiência | G | Não desbloqueia vencidos |
| purchases.manage | Criar/submeter compra | S | Fornecedor e versão |
| purchases.approve | Aprovar compra/revisão | G | Valor e quantidades da versão |
| production.manage | Planear/concluir produção | K, G | Receita válida; confirmar consumo requer kitchen.prepare |
| customers.manage | Gerir cadastro de clientes | C, F, G | Dados mínimos; direito não concede crédito |
| b2b.manage | Gerir cotações/encomendas | G, F | Preço especial exige prices.change |
| credit.approve | Aprovar crédito/limites | G | Cliente e exposição verificáveis |
| expenses.manage | Registar despesas/obrigações | F | Não marca pago sem recebimento/saída vinculada |
| expenses.approve | Aprovar despesas | G | Valor/beneficiário/motivo |
| reports.read | Consultar indicadores | G, F | Caixa tem apenas histórico próprio por cash.read |
| reports.export | Exportar dados | G, F | Mesmos filtros/dados do acesso; auditar |
| signage.manage | Publicar TVs | A | TV específica; validar conteúdo |
| operations.restore | Executar recuperação | A | Procedimento de manutenção, nunca comando público |

Um utilizador pode acumular C+G para operar e aprovar no POS; o sistema regista autoaprovação se for a mesma pessoa. A não recebe G implicitamente. Se A precisar de operar, outro administrador autorizado atribui direitos correspondentes; evitar que um superutilizador silencioso anule regras de negócio.

## Algoritmo de decisão de acesso

1. Confirmar identidade, sessão e conta ativa.
2. Confirmar estabelecimento e objeto pertencente ao âmbito permitido.
3. Confirmar dispositivo/canal quando a ação os exige.
4. Se existir negação explícita individual da ação, recusar.
5. Se existir concessão individual ou por perfil válido, prosseguir; caso contrário recusar.
6. Verificar condições do negócio: sessão de caixa, estado, limites e aprovação.
7. Revalidar condições dentro da transação de escrita para evitar alteração concorrente.

Não manter permissões indefinidamente numa sessão. Alteração de direitos ou desativação incrementa versão de acesso; pedido seguinte reavalia/revoga. Resposta recusada não expõe conteúdo do objeto de outro âmbito.

## Procedimento de aprovação

Pedido de aprovação contém tipo, alvo, versão, resumo humano, hash dos parâmetros relevantes, solicitante, motivo e estado. Reautenticação abre contexto separado do gerente, sem substituir a sessão do caixa. Não gravar password/PIN digitado nem devolvê-lo ao navegador.

A operação e o consumo da aprovação são atómicos. Aprovação rejeitada não executa nada; uso duplicado devolve operação já realizada se a chave é a mesma, ou recusa se tenta outro efeito. Permissão removida antes da execução invalida a aprovação ainda não consumida.

Proposta de expiração de ensaio: cinco minutos após concedida, sempre invalidada por mudança de versão. Não é prazo comercial confirmado; parametrizar e validar no piloto. Autoaprovação precisa de motivo e fica filtrável no relatório.

## Ciclo de identidade e recuperação

Nome de utilizador normalizado e único; nome de apresentação separado. Password proposta de pelo menos 12 caracteres, permitindo frases longas e colagem, sem exigir troca periódica arbitrária. Primeiro acesso com credencial temporária exige substituição. PIN rápido pode ser avaliado depois, não substitui a autenticação desta especificação.

Recuperação local: administrador reautentica, seleciona utilizador, regista motivo e gera segredo temporário aleatório de uso único, entregue por procedimento local. Revogar sessões anteriores. O segredo só é apresentado no ato autorizado e não aparece na auditoria. Último administrador: recuperação através de procedimento de manutenção local documentado, não link público de emergência.

Tentativas: hipótese técnica de ensaio de cinco falhas por identidade e origem em um minuto, com atraso temporário e auditoria agregada. Testar que limita força bruta sem tornar bloqueio permanente uma ferramenta de negação de serviço. Mensagem de erro não revela se conta existe.

KDS/TV/impressora usam credencial de dispositivo com direitos estritos, separada de funcionários. Atualizações atribuídas à cozinha precisam de ator identificável no dispositivo. TV não usa conta de administrador.
