# Contratos de aplicação e integrações

Versão 0.2 · Proposta técnica para implementação posterior. Rotas fora das secções explicitamente identificadas como implementadas são contratos de referência, não endpoints existentes. Blade e interfaces JSON reutilizam as mesmas ações de negócio.

## Contratos implementados no ADM básico — 11/12/2026

As rotas desta secção existem; as tabelas seguintes continuam a orientar módulos futuros. Não há API pública de terceiros. A sessão web e CSRF protegem as escritas administrativas, incluindo pedidos JSON com cookies.

| Operação | Rota real | Campos/condições |
| --- | --- | --- |
| Criar funcionário | POST /adm/users | name, username, roles opcionais, current_password, reason; acesso inicial apresentado uma vez |
| Editar funcionário | PUT /adm/users/{id} | name, username, version, current_password, reason |
| Alterar direitos | PUT /adm/users/{id}/permissions | roles, permissions por chave com allow/deny/inherit, version, current_password, reason |
| Ativar/suspender | PUT /adm/users/{id}/active | active, version, current_password, reason |
| Recuperar acesso | POST /adm/users/{id}/recovery | version, current_password, reason; segredo único e sessões revogadas |
| Criar/editar instalação | POST /adm/installation/{kind}; PUT /adm/installation/{kind}/{id} | kind = halls/tables/devices; code, name, active, campos próprios, motivo e reautenticação; version na edição |
| Emitir/revogar credencial | POST /adm/devices/{id}/credential/{operation} | operation = issue/revoke; version, current_password, reason |
| Configuração do restaurante | PUT /adm/settings | name, legal_name/contact/address opcionais, currency, timezone, version, current_password, reason |
| Exportar auditoria | POST /adm/audit/export | filtros, current_password, reason; audit.read + audit.export; CSV até 10 000 eventos |
| Identidade do dispositivo | GET /device/{kind}/identity | Bearer; kind = POS/KDS/TV/PRINT; devolve apenas code/name/kind do dispositivo autorizado |

Nos formulários Blade, validação devolve redirecionamento com erros por campo. Em pedidos JSON, versões desatualizadas são recusadas com 422 e erro no campo version. O estado guardado fica inalterado. Isto documenta o contrato real do ADM; o modelo 409 de comandos comerciais abaixo é futuro. Listas HTML são paginadas. A resposta JSON de utilizadores conserva o contrato interno inicial com users da página atual; não é um contrato de integração externa.

Credenciais/segredos nunca são incluídos em listagens ou auditoria. As respostas que os emitem têm Cache-Control no-store e não os guardam como mensagens de sessão.

## Convenções de contrato

Namespace proposto `/api/v1` para interações estruturadas quando necessário. Interface Blade pode usar rotas web por sessão. Escritas exigem autenticação/âmbito e proteção CSRF quando usam cookies; APIs de dispositivos têm credencial própria e escopo mínimo. Não instalar um sistema de tokens de cliente apenas por antecipação.

Requisição de comando crítico: chave idempotente, versão esperada do alvo e payload de negócio. Identidade, estabelecimento e terminal vêm do contexto validado. Não aceitar preço final, autoridade de gerente, saldo ou permissões calculados no navegador como verdade.

Resposta contém referência estável, estado, versão e efeitos relevantes. Valores monetários/quantidades via JSON são strings decimais para evitar arredondamento binário. Datas ISO 8601 com fuso; UI converte para Maputo. Listas paginadas com limites; ordenação explícita e filtros autorizados.

## Erros e recuperação

| HTTP proposto | Código de negócio | Significado | Ação do cliente |
| --- | --- | --- | --- |
| 401 | AUTH_REQUIRED | Sessão ausente/expirada | Autenticar; não repetir mutação sem verificar referência |
| 403 | ACTION_FORBIDDEN | Identidade sem competência/âmbito | Explicar falta de direito; não revelar dados protegidos |
| 404 | RESOURCE_NOT_AVAILABLE | Objeto inexistente ou não visível | Recarregar contexto sem enumerar IDs |
| 409 | VERSION_CONFLICT | Alvo mudou | Mostrar versão atual e exigir revisão |
| 409 | IDEMPOTENCY_MISMATCH | Mesma chave, conteúdo diferente | Gerar nova intenção só após revisão |
| 409 | STATE_CONFLICT | Estado não permite ação | Mostrar estado real e próximo passo |
| 422 | VALIDATION_FAILED | Campos/quantidades inválidos | Erros por campo sem apagar rascunho |
| 422 | APPROVAL_REQUIRED | Falta aprovação válida | Abrir fluxo de aprovação, não elevar sessão |
| 422 | STOCK_SHORTAGE | Quantidade insuficiente | Apresentar falta e solicitação autorizada |
| 429 | RATE_LIMITED | Limite temporário | Esperar prazo indicado, sem loops agressivos |
| 503 | SERVICE_UNAVAILABLE | Dependência local indisponível | Não mostrar sucesso; consultar resultado ao recuperar |

Erro inclui `request_id`, código estável, mensagem em português, campos afetados e referência quando já conhecida. Não retornar stack trace, SQL, secrets ou dados de outro cliente. Repetição idempotente concluída retorna sucesso com referência original, não novo efeito.

## Comandos de identidade e administração

| Método/caminho proposto | Entrada principal | Resultado e condição |
| --- | --- | --- |
| POST /sessions | username, password | Sessão renovada; falhas limitadas; nunca retornar password |
| DELETE /sessions/current | contexto | Revogação/logout e limpeza de cache privado |
| POST /users | nome, login, perfis/âmbito | Utilizador criado pelo ADM; credencial via processo próprio |
| PATCH /users/{id} | expected_version, mudanças permitidas | Direitos/estado atualizados com auditoria |
| POST /users/{id}/recovery | reason, reauthentication | Recuperação de uso único; revogar sessões |
| POST /approvals | action, target, expected_version, parameters, reason | Solicitação; resumo calculado no servidor |
| POST /approvals/{id}/authorize | credencial reautenticação do aprovador | Autorização da versão, sem substituir identidade do executor |
| POST /devices/enroll | tipo, nome, código de associação | Credencial de dispositivo entregue uma vez |

## Comandos de atendimento, venda e caixa

| Método/caminho proposto | Entrada principal | Efeito atómico esperado |
| --- | --- | --- |
| POST /cash-sessions | fundo, aprovação, terminal validado | Abertura única com fundo |
| POST /cash-sessions/{id}/movements | tipo, montante, motivo, aprovação | Sangria/suprimento vinculado |
| POST /cash-sessions/{id}/count | contado por meio/denominação | Tentativa de fecho, não fecho aprovado |
| POST /cash-sessions/{id}/close | aprovação, versão, pendências revistas | Snapshot de fecho |
| POST /service-accounts | canal, mesa/contexto | Atendimento único para mesa ativa |
| POST /orders | conta, itens/opções, origem | Pedido staff confirmado ou QR pendente conforme ator |
| POST /orders/{id}/approve | versão, contexto | Aceite QR/tarefas uma vez |
| POST /orders/{id}/reject | versão, motivo | Rejeição sem cozinha |
| POST /service-accounts/{id}/transfer | destino, porções, motivo | Transferência sem duplicar consumo/venda |
| POST /sales | conta, porções elegíveis, condições autorizadas | Venda interna e snapshots |
| POST /sales/{id}/payments | método, valor, entregue?, referência? | Recebimento dinheiro ou tentativa digital |
| POST /payment-attempts/{id}/confirm | versão, evidência | Recebimento/alocação após verificação |
| POST /sales/{id}/adjustments | porções, motivo, aprovação | Correção comercial, não reembolso implícito |
| POST /refunds | origem, valor, método, aprovação | Pedido de reembolso; confirmação tem ação própria |
| POST /refunds/{id}/confirm | evidência, versão | Reembolso e movimento de dinheiro se aplicável |
| POST /preparations/{id}/start | parcela, versão, aprovação de falta? | Receita/consumo/tarefa |
| POST /preparations/{id}/ready | quantidade/parcela, versão | Resultado pronto, sem novo consumo |
| POST /deliveries | origem/porções, contexto | Expedição/entrega de produto; stock uma vez |

Dados de pagamento vêm de fonte verificável; endpoint de confirmação não é acessível ao cliente QR. Não permitir mudar estado arbitrariamente com `PATCH state=paid`.

## Comandos ERP, cliente e dispositivos

| Método/caminho proposto | Entrada principal | Resultado |
| --- | --- | --- |
| POST /purchase-orders | fornecedor, linhas, condições | Rascunho/submissão; aprovação separada |
| POST /goods-receipts | compra/versão, todas as linhas, lotes e local | Confirma receção integral uma vez. Entrega incompleta devolve divergência sem lançar entrada parcial disponível. |
| POST /stock-counts/{id}/approve | versão, aprovação, diferenças | Ajustes uma vez |
| POST /production-orders | produto/receita, quantidade, origem | Planeamento; consumo só no comando de parcela |
| POST /production-batches/{id}/complete | quantidade boa/perda, lote | Entrada produto bom/resultado |
| POST /quotations/{id}/accept | versão, evidência de aceite | Encomenda única |
| POST /customer-credits/{id}/allocate | venda, montante, versão | Alocação sem novo recebimento |
| POST /expenses/{id}/pay | montante, método, autorização/contexto | Pagamento parcial ou total com origem |
| POST /guest-sessions | QR/contexto validável | Sessão restrita; não acesso staff |
| POST /guest-calls | sessão, tipo | Chamada existente ou nova única |
| GET /guest-orders/{id} | sessão/contexto | Apenas pedido pertencente à sessão |
| GET /screens/{id}/manifest | credencial de TV | Manifesto/versão daquela TV, sem dados privados. Implementado no DEV-B como `GET /tv/manifesto` (credencial da TV em cookie cifrado; a TV é a do cookie, sem id no endereço) e `GET /tv/media/{checksum}`; ver DEV-B-TVS.md |
| POST /print-jobs/{id}/ack | credencial, resultado, versão | Entrega da fila, não confirmação financeira |

## Exemplo de pagamento pendente

```json
{
  "idempotency_key": "intencao-aleatoria-gerada-no-cliente",
  "expected_version": 7,
  "method": "mpesa",
  "amount": "350.00",
  "receiving_account_id": "conta-publica-opaca",
  "external_reference": "REFERENCIA-DE-ENSAIO"
}
```

Resposta conceptual: `payment_attempt_id`, `status: pending`, `sale_id`, `amount_due: "350.00"`, `version`. O campo `amount_due` representa saldo ainda por liquidar neste exemplo, não montante já pago. Registar tentativa não altera saldo confirmado. Nenhum exemplo é credencial real.

## Eventos internos

| Evento | Produtor | Consumidores | Garantia |
| --- | --- | --- | --- |
| order.approved.v1 | Ação de aprovação/envio | KDS, impressão, notificações | Uma tarefa por origem/item/versão |
| payment.confirmed.v1 | Pagamentos | Projeção de caixa/financeiro/UI | Origem única; financeiro não cria segundo recebimento |
| preparation.started.v1 | Produção/cozinha | KDS/alertas | Consumo já confirmado na transação, consumidor não consome de novo |
| goods.received.v1 | Compras | Relatórios/alertas | Stock já lançado, consumidor não repete |
| account.closed.v1 | Atendimento | Revogar sessões QR/limpar UI | Revisão do estado canónico ao reconectar |
| signage.published.v1 | ADM | TV selecionada | Manifesto versionado e assets completos |

Evento contém ID, versão de schema, estabelecimento, entidade/versão, instante e correlação. Evitar payload desnecessário com dados pessoais. Consumidor regista processamento e pode receber repetidamente o mesmo evento sem duplicar efeitos.

## Fronteiras de integração

Impressão: serviço local autenticado, fila persistente, formato por equipamento ensaiado, resultado conhecido/incerto. Não expor comandos arbitrários de sistema ou impressão à rede dos clientes.

Pagamentos externos: versão inicial manual. API futura exige assinatura/verificação de webhook, idempotência, reconciliação e ambiente de testes do prestador; endpoints e credenciais não são inventados agora. Callback público nunca muda venda para paga sem evidência validada.

Cloud futura: não replicar tabelas por «último a escrever ganha» para saldos/caixa. Especificar ownership por estabelecimento e eventos, conflitos e reprocessamento numa fase própria. Integração Primavera não faz parte da versão atual.
## Contratos implementados — POS de balcão (12/12/2026)

Sessão web autenticada, proteção CSRF, acesso ativo, âmbito do utilizador e autorização no servidor. Não existe API pública de pagamentos. Respostas HTML redirecionam para o registo; JSON devolve o resultado do comando. Rotas de leitura exigem direitos próprios.

| Rota | Finalidade |
| --- | --- |
| GET /pos | Terminal, pedidos próprios, últimas vendas e fechos do estabelecimento |
| POST /pos/terminal; DELETE /pos/terminal | Vincular credencial POS ativa; retirar vínculo do navegador |
| GET /pos/catalogo; GET /pos/catalogo/{id} | Consultar catálogo/produto |
| POST /pos/catalogo/{category,product,price,account} | Mutação autorizada, reautenticação do próprio utilizador e chave UUID |
| GET /pos/caixa; GET /pos/fechos/{id} | Operação e snapshot de fecho |
| GET /pos/pedidos/{id}; GET /pos/vendas/{id}; GET /pos/pendentes | Rascunho próprio, venda e tentativas pendentes/divergentes |
| POST /pos/operacoes/{operation} | Ações partilhadas de caixa, pedido, venda ou pagamento |

Operações permitidas: `open`, `move`, `count`, `submit-count`, `recount`, `close`, `order`, `line`, `remove-line`, `refresh`, `confirm`, `payment`, `verify`.

Todos os comandos levam `command_key` UUID. Identidade/estabelecimento e terminal não são confiados ao formulário. Edições/checkout e registo de pagamento levam `version`; comandos sobre sessão existente também `session_id`. Aprovação usa `manager_username`, `manager_password` e `reason`, consumidos sincronicamente. Credenciais não são devolvidas nem guardadas no resultado/auditoria.

Pagamento: `sale_id`, `version`, `method` (cash/mpesa/emola/card), `amount`; dinheiro também `tendered`; digital também `account_id` e `external_reference`. Confirmação digital: `payment_id`, `verified=1` e `evidence`; exige sessão de caixa aberta do verificador. Montantes são strings decimais com ponto, sem milhares. Resultados monetários usam campos inteiros `*_cents`.

HTTP: 403 direito/terminal inválido, 404 alvo fora do âmbito/inexistente, 409 estado/versão/chave/referência em conflito, 422 dados inválidos, 429 limite de tentativas. O cliente deve consultar estado atual antes de repetir; não gerar uma nova intenção para esconder um timeout.

O conjunto de contratos conceptual anterior permanece mais amplo. Não há endpoint de refund, fiscalidade, cozinha, mesas ou resolução de divergência neste incremento.

Atualização 22/12/2026 (DEC-026): operações `invoice` (`sale_id`, `version`, `invoice_name?`, `invoice_nuit?`, `invoice_address?`), `invoice-replace` (as mesmas mais a autorização do gerente) e `drawer` (`session_id`, `version` e autorização). `payment` aceita os mesmos três campos do cliente. `payment`, `verify`, `adjust` e `b2b-deliver` devolvem `invoice` ou `credit_note` quando emitem um documento. `print` aceita `document_type=invoice`. Páginas: GET /adm/faturacao, GET /erp/faturas e /erp/faturas/{id}, POST /erp/faturas/exportar. Sem integração com M-Pesa, e-Mola nem com a AT.

Atualização 22/12/2026 (DEC-027): POST do catálogo `stations` (`stations[id_da_categoria]` = `kitchen` ou `snack_bar`, com palavra-passe). No KDS, `print` e `print-result` aceitam `document_type=snack_bar_ticket`: a cópia vai sempre para a impressora do snack bar e é recusada (409) se não houver uma ativa.
