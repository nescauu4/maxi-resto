# Dicionário de dados e relações

Versão 0.2 · Modelo lógico proposto. Detalhes fiscais dependem do dossier de validação.

Atualização de 11/12/2026: o subconjunto de identidade, estabelecimento, salões/mesas, dispositivos e catálogo básico já tem migrations MySQL. O mapeamento e limites físicos estão na [entrega da fase 1](FASE-1-IMPLEMENTADA.md); as restantes entidades continuam modelo lógico futuro.

Atualização ADM básico: estabelecimentos passam a persistir nome legal/contacto/morada opcionais; estabelecimentos, salões, mesas e dispositivos têm versão de concorrência. Dispositivos registam data de emissão da credencial. A conta usa access_version para invalidar sessões e controlar alterações concorrentes.

## Convenções e tipos

ID interno pode ser inteiro; identificador público opaco proposto UUID/ULID gerado no servidor. Todos os dados operacionais possuem estabelecimento explícito e datas UTC, com apresentação Africa/Maputo. Nunca usar identificador público como substituto de autorização.

Quantidades: decimal até 18 dígitos/6 casas. Preços/custos intermédios: decimal até 19 dígitos/6 casas. Valores monetários finalizados em MZN: decimal até 19 dígitos/2 casas na proposta de representação; política de arredondamento fiscal só depois da validação. Percentuais têm escala explícita e limites, sem misturar 15 e 0,15.

Texto curto tem limites de tamanho; observações são texto sem HTML executável. Valores enum/estados são controlados pelo domínio. Campos `_id` apontam a entidades existentes do mesmo estabelecimento. Campos de dinheiro incluem moeda; versão inicial recusa moeda diferente de MZN, sem conversão implícita.

Campos comuns: `id`, `public_id`, `establishment_id`, `created_at`, `updated_at`, `version`, `created_by`; nem todos os eventos imutáveis precisam de `updated_at`. Eventos incluem `occurred_at`, `recorded_at`, `source_type`, `source_id`, `correlation_id`. Soft delete apenas em cadastro quando apropriado; documentos comerciais usam estado/reversão.

## Identidade e configuração

| Entidade | Campos essenciais | Restrições/relações |
| --- | --- | --- |
| establishment | code, display_name, legal_name?, currency, timezone, active | code único; configurações fiscais em versão própria |
| user | username, display_name, password_hash, active, access_version, must_change_password | username normalizado único; hash não exposto |
| user_establishment | user, establishment, active | Âmbito explícito, mesmo numa instalação única |
| role / permission | code, label, active | Códigos estáveis; permissões por ação |
| role_permission / user_role | ligações de IDs | Sem duplicados; preservar auditoria de alteração |
| user_permission | user, permission, allow_or_deny, scope | Negação prevalece; não usar NULL como concedido |
| device | code, kind, name, credential_hash, active, last_seen_at | Tipos POS/KDS/TV/print; segredo não retornado em listagens |
| hall / table | code, name, capacity?, coordinates?, active | table pertence a hall; código único no estabelecimento |
| config_version | key, typed_value, valid_from, actor, reason | Segredos separados de parâmetros normais |
| approval | action, target, target_version, payload_hash, requester, approver, status, expires_at, consumed_by, reason | Um consumo; parâmetros relevantes vinculados |

## Catálogo e parceiros

| Entidade | Campos essenciais | Restrições/relações |
| --- | --- | --- |
| category | code, name, station, parent?, active, sort_order | Sem ciclo na hierarquia |
| unit | code, dimension, decimal_scale | Unidades incompatíveis não convertem implicitamente |
| product | code, name, category, base_unit, operational_type, sellable, stock_tracked, lot_tracked, expiry_required, active | Combinação de tipo/flags validada |
| unit_conversion | product?, from_unit, to_unit, factor, version | fator > 0; snapshot nas operações |
| price_version | product, channel, currency, unit_price, valid_from, valid_to?, actor | Sem vigências sobrepostas na mesma chave |
| option_group / option | product, min_select, max_select, required, price_delta, recipe_effect | min ≤ max; componentes explícitos |
| customer | code, type, name, contacts?, tax_id?, address?, active | Crédito requer identificação; unicidade fiscal conforme validação local |
| supplier | code, name, contacts, tax_id?, active, payment_terms? | Desativação não apaga obrigações |
| credit_policy | customer, limit, due_terms, approver, version, active | Ausência = crédito não autorizado |

## Atendimento, venda e pagamentos

Atualização 14/12/2026 (POS-F): `service_account` e `account_table` existem como `service_accounts` e `service_account_tables`; os itens de mesa estão em `service_items`, com quantidades vendida/cancelada/transferida em vez de `sale_item_allocation` separado. Ver [relatório da fase 3](FASE-3-POS-BALCAO.md). Atualização POS-G: as tarefas de cozinha existem como `kitchen_tickets` (pedido enviado, estado e autores de cada passo) e `kitchen_ticket_lines` (parcelas com quantidades canceladas/transferidas); `service_items.sent_quantity` guarda o enviado. Atualização POS-H: `service_accounts.channel` distingue mesa, takeaway e entrega (cliente, contacto, endereço, zona, previsão, responsável e estado de saída); `delivery_zones` guarda zonas e taxas; `service_items.kind` separa produto e taxa de entrega; `print_jobs` regista cada cópia impressa (original/reimpressão, estado, motivo); `cash_transfers` e os movimentos `transfer_out`/`transfer_in`/`transfer_return` guardam transferências entre caixas. Atualização MVL-A: `service_accounts.bill_requested_at` e `bill_requested_by` guardam o último pedido de conta feito pelo MVL (aviso ao caixa; não é pagamento). Está pendente enquanto for posterior à última venda do atendimento. Atualização MVL-B: `restaurant_tables.qr_token_hash` (resumo para procurar), `qr_token` (cifrado, para reimprimir), `qr_issued_at`/`qr_issued_by`; `qr_sessions` (uma por telemóvel e mesa: resumo do cookie, código curto, ocupação da mesa em que começou, atendimento ligado, validade e motivo de fim); `qr_orders` (pedido do cliente: estado pendente/revisão/aprovado/recusado/retirado/expirado, total, versão, chave da tentativa, quem decidiu, motivo, pedido de cozinha e atendimento criados); `qr_order_lines` (produto, quantidade, preço aceite e o anterior quando mudou, observação, item do atendimento criado). Atualização MVL-C: `qr_calls` (chamada do cliente: sessão, mesa, atendimento, tipo garçom/conta, estado aberta/aceite/concluída/cancelada/expirada, versão, quem aceitou e concluiu e quando; `active_key` único só para chamadas ativas). As restantes entidades desta secção mantêm o estado anterior.

| Entidade | Campos essenciais | Restrições/relações |
| --- | --- | --- |
| service_account | channel, state, customer?, opened_by, closed_at?, credit_transfer? | Agrega pedidos/vendas; saldo derivado |
| account_table | account, table, assigned_at, released_at? | Uma associação ativa por mesa |
| customer_session | account?, table, token_hash, status, expires_at, revoked_at? | Cliente vê apenas objetos próprios |
| order | account, origin, customer_session?, state, accepted_revision, requested_by | Origem POS/staff/QR; aceite QR explícito |
| order_item | order, product, quantity, unit, accepted_price, options_snapshot, note, cancelled_quantity | 0 ≤ cancelado ≤ pedido; snapshot |
| preparation_batch | order_item ou production_order, sequence, quantity, recipe_version, state, started_by, completed_by | Origem única; quantidade fixa após início |
| sale | account/customer/order_source, commercial_state, currency, totals, confirmed_at, operator, terminal | Confirmada imutável; status cobrança derivado |
| sale_line | sale, product_snapshot, quantity, unit_price, discounts, net, tax_snapshot?, total | Soma coerente com cabeçalho; origem de quantidade |
| sale_item_allocation | sale_line, order_item/encomenda_item, quantity | Soma não excede quantidade líquida elegível |
| sales_adjustment | sale, lines, quantities, values, reason, approval, status | Limite a quantidade/valor ainda não ajustados |
| payment_attempt | method, receiving_account, external_reference?, amount, state, idempotency_key, originating_session? | Referência normalizada por método/conta; pendente não liquida |
| receipt | attempt?, amount, currency, confirmed_at, actor, session?, source | Recebimento confirmado, imutável |
| payment_allocation | receipt/customer_credit, sale, amount, reversed_amount | Soma alocada ≤ saldo disponível da origem e da venda |
| customer_credit | customer, receipt/adjustment_source, amount, available, reservation? | Não criar crédito sem origem; saldo reconciliável |
| refund | receipt/credit, amount, method, state, approval, evidence_reference | Não exceder recebido líquido ainda reembolsável |
| cash_session | terminal, responsible_operator, state, opening_float, opened_at, closed_at? | Uma ativa por terminal e operador |
| cash_movement | session, kind, amount, receipt/refund/expense/transfer_source, reason | Origem única; valores sem dupla contabilização |
| cash_close | session, expected, counted, difference, pending_snapshot, approver, version | Snapshot imutável; diferença = contado − esperado |

`available` e `totals` podem ser projeções para desempenho, mas devem reconciliar-se com linhas/eventos; não são campos de livre edição. A unicidade de «uma associação ativa» precisa de implementação compatível com MySQL, por tabela de associação corrente ou chave única calculada; não presumir suporte a índice parcial genérico.

## Inventário e produção

| Entidade | Campos essenciais | Restrições/relações |
| --- | --- | --- |
| stock_location | code, name, kind, active | Armazém/cozinha/bar/câmara/quarentena/trânsito |
| stock_lot | product, lot_code, supplier?, received_at, expires_at?, status | Identifica a origem física e a validade |
| stock_cost_origin | lot, receipt_line ou production_output, unit_cost, remaining_quantity | Preserva o custo da origem. Entradas com preços diferentes mantêm origens distintas mesmo que partilhem o código de lote do fornecedor. |
| stock_movement | product, location, lot?, cost_origin?, signed_quantity, unit_cost, cost_status, source, reversal_of? | Saída e transferência identificam a origem do custo e a quantidade alocada |
| stock_balance | product, location, lot?, physical, reserved, version | Projeção controlada; reconstituível |
| stock_reservation | product, location, lot?, quantity, source, state | Não é movimento físico; libertação idempotente |
| shortage_case | product, location, missing_quantity, source, approval, provisional_cost?, resolution | Não é lote consumível |
| stock_count / count_line | scope, cutoff, counter, counted_quantity, expected_snapshot, approval | Âmbito congelado/reconciliado |
| recipe_version | result_product, version, yield_quantity, unit, state, valid_from | Não alterar versão usada; impedir ciclos |
| recipe_component | recipe_version, ingredient, quantity, basis_gross_or_net, loss_rate?, unit, substitutions | Cálculo de perda explícito |
| production_order | product, planned_quantity, recipe_version, origin, state | Quantidades planeadas/confirmadas/boas/perdidas distintas |
| production_consumption | batch, movement, actual_component, quantity | Origem de consumo única por parcela/componente/lote |
| production_output | batch, good_quantity, loss_quantity, output_lot?, output_movement?, cost_status | Entrada de produto bom uma vez |
| cost_adjustment | affected_source, previous_cost, new_cost, delta, period, approver | Preserva custo anterior/razão; sem reescrita oculta |

Atualização 14/12/2026 (ERP-B): implementados `stock_locations`, `suppliers`, `purchase_orders`/`purchase_lines` (linhas por revisão), `goods_receipts`/`goods_receipt_lines` (confirmada ou divergente; uma confirmada por compra), `stock_lots` (um registo por origem de custo, com `unit_cost`; reúne `stock_lot` e `stock_cost_origin`), `stock_balances` (saldo por produto/local/lote; saldo sem lote = exceção de falta, nunca positivo), `stock_movements`, `stock_transfers`, `shortage_cases`, `stock_counts`/`stock_count_lines`. Produtos ganham `stock_tracked`, `lot_tracked`, `expiry_required`. Ajustes e desperdícios são movimentos com aprovação em `pos_approvals`. Ainda não existem reservas, receitas/produção, devoluções nem obrigações a fornecedor.

## Compras, B2B e finanças

| Entidade | Campos essenciais | Restrições/relações |
| --- | --- | --- |
| purchase_order / line | supplier, revision, expected_date, status, product, ordered_qty, unit_cost, approval | Confirmar exige todas as linhas e quantidades da versão aprovada |
| goods_receipt / line | purchase_revision, product, accepted_qty, rejected_qty, cost, lot, destination, status | Uma confirmação integral por compra. Conferências divergentes ficam em rascunho. Correções e devoluções são vinculadas ao original. |
| supplier_return | receipt_line, quantity, reason, movement, approval | Quantidade recuperável; crédito financeiro separado |
| supplier_obligation | supplier, document_reference, amount, due_at, source_links | Referência de origem evita obrigação duplicada |
| quotation / line | customer, revision, valid_until, terms, quantities, prices, state | Aceite de uma versão determinada |
| b2b_order / line | quotation?, customer, quantity, terms_snapshot, due_dates, state | Conversão da cotação única |
| delivery / line | source_order, quantity, recipient, destination, dispatched_at, received_at?, state | Quantidade entregue cumulativa limitada |
| expense | category, beneficiary, amount, due_at, evidence?, reason, approval, state | Aprovação separada de pagamento |
| obligation_payment | obligation/expense, amount, method, state, cash_movement? | Pagamento parcial; idempotência |
| reconciliation_case | method, account, evidence_ref, expected, observed, status, resolver | Resolução vinculada; não duplica receipt |

## Dispositivos, auditoria e integração local

| Entidade | Campos essenciais | Restrições/relações |
| --- | --- | --- |
| audit_event | actor/device, action, target, before_after_filtered, reason, time, correlation | Sem segredos; escrita atómica com efeitos críticos |
| idempotency_record | scope, command, key, payload_hash, state, result_ref | Único no âmbito; conteúdo diferente recusa |
| outbox_event | type, version, aggregate, payload, committed_at, attempts, processed_at? | Persistido na transação de negócio |
| print_job | source, printer, document_version, copy_kind, state, attempts, result | Reimpressão identificada; resultado incerto explícito |
| printer_setting | device, connection, target, columns, encoding, cut, station?, drawer_pin? | Uma por impressora; só IP privado ou partilha Windows |
| media_asset | type, path, checksum, size, duration?, validation_state | Upload validado, sem código executável |
| playlist_version | playlist, ordered_items, schedule, state | Versão publicada imutável |
| screen_assignment | device, playlist_version, active_from, acknowledged_version | Independência por TV |
| invoice (o `fiscal_document` lógico) | kind, live, year, number, reference, sale, credited_invoice?, issuer_*, customer_*, taxes, payments, net/tax/total, authorization?, issued_at | Imutável; número único por tipo, ano e operação real/ensaio; nota de crédito refere sempre a sua fatura |
| invoice_line | invoice, sale_line, credited_line?, name, quantity, unit_price, discount, rate, net/tax/total | Soma das linhas igual ao documento |
| tax_rate; invoice_setting; invoice_series | nome, taxa, menção; NUIT, regime, autorização; último número | Percentagem nunca editada; número dado com bloqueio |

## Integridade, índices e acesso

Chaves únicas: códigos de cadastro por estabelecimento; referência de pagamento por método/conta; chave idempotente por comando/âmbito; origem do movimento; versão de receita; atribuições sem duplicados. Campos de referência externa normalizados sem destruir valor original de evidência.

Índices iniciais propostos: pedidos por atendimento/estado/instante; cozinha por estado/instante; pagamentos por estado/conta/referência; stock por produto/local/lote; validade/estado; auditoria por alvo/ator/data; vendas por data/canal/terminal; obrigações por cliente/fornecedor/vencimento. Confirmar com queries reais e planos de execução, não indexar todos os campos.

Não usar cascata para apagar vendas, pagamentos, movimentos ou auditoria. Cadastros referidos são desativados; exclusão definitiva apenas se não houver dependências e a política permitir. Exportação e acesso respeitam estabelecimento/ator, não só conhecimento do ID.

## Migração e dados de demonstração

Criar schema incremental conforme a entrega, não todas as tabelas antecipadamente. Fundação Técnica cria identidade, estabelecimento, catálogo básico, mesas/terminais e auditoria. Seeds de demonstração são explícitos e só para ambiente não produtivo; não inserir utilizadores com passwords fixas nem dados reais.

Migração estrutural exige backup, ensaio, verificação de contagens/saldos e plano de compatibilidade. Nunca usar `migrate:fresh` em base operacional. Nomes de tabelas finais, tamanhos exatos e constraints devem ser revistos no PR da migração correspondente.
## Dados físicos do primeiro incremento POS — 12/12/2026

Uma migration aditiva cria as tabelas seguintes, com estabelecimento obrigatório e referências compostas nas relações operacionais. Modelos canónicos completos acima continuam como especificação.

| Tabela | Dados e garantias principais |
| --- | --- |
| pos_commands | Ator, UUID, operação, hash sem credenciais e resultado JSON; único por estabelecimento/ator/chave |
| pos_approvals | Comando único, solicitante, gerente, operação, snapshot, motivo, autoaprovação, consumed_at |
| cash_sessions | Terminal, operador, estado, versão, fundo/contado/esperado/diferença em centavos, snapshot de fecho |
| cash_movements | Sessão, ator, comando único, tipo, valor líquido assinado em centavos, motivo |
| pos_orders / pos_order_lines | Rascunho de balcão e linhas; versão, quantidade decimal, preço/versão, nome/unidade e total |
| sales / sale_lines | Snapshot confirmado; uma venda por rascunho neste incremento; uma linha de venda por linha de pedido |
| receiving_accounts | Código único no estabelecimento, meio, nome, ativo; identidade criada antes do pagamento |
| payment_attempts | Venda/sessão/operador, conta, meio, estado, montante/entregue/troco, referência original/normalizada, evidência e verificador |

`products` recebe `pos_enabled` (falso por defeito) e `version`. Preços reutilizam `product_prices`, fechando validade anterior e criando nova versão; não há segundo catálogo.

Dinheiro final usa BIGINT em centavos; valores de entrada são strings decimais validadas. Quantidade e preço mantêm seis casas. Chaves geradas anuláveis em `cash_sessions` impedem mais de uma sessão não fechada por operador/terminal. CHECK MySQL impede `paid_cents > total_cents` e quantidades/pagamentos não positivos. O limite comercial aplica-se antes de persistir.

Não há tabelas de stock, receitas, documentos fiscais, reembolsos ou parcelas KDS nesta entrega.

Atualização 15/12/2026 (ERP-C): implementados `recipe_versions` (rascunho/em vigor/substituída; uma em vigor por produto), `recipe_components` (quantidade bruta ou líquida com `loss_rate` 0 ≤ p < 1), `stock_issues` (uma saída por origem e produto — linha de cozinha, item de atendimento, linha de balcão ou parcela de produção — com versão da receita, quantidade base, custo e `reversed_quantity` para devoluções de intactos), `production_orders` e `production_batches` (boa + perda = parcela, lote de produção em `output_lot_id`). `stock_lots.origin` ganha `production`; `stock_movements.kind` ganha `consumption`, `dispatch`, `reversal`, `production_output`. Produtos ganham `stock_location_id` (local de saída/consumo); `kitchen_ticket_lines` ganha `origin_line_id` (linha de origem de uma transferência); `establishments` ganha `stock_started_at`/`stock_started_by` (corte do stock automático).

Atualização 15/12/2026 (ERP-D): implementados `customers` (o `credit_policy` lógico está nas colunas `credit_limit_cents`, `credit_days`, `credit_approved_by/at`; sem limite = crédito não autorizado), `quotations` e `quotation_lines` (série + versão únicas; rascunho/emitida/aceite/recusada/substituída; preço de catálogo guardado por linha), `b2b_orders` e `b2b_order_lines` (uma encomenda por cotação; entregue + cancelado ≤ encomendado), `customer_receipts` (sinal/adiantamento: crédito do cliente com `allocated_cents`; o `customer_credit` lógico é o saldo disponível dos recebimentos), `receipt_allocations` (o `payment_allocation` de crédito do cliente para venda) e `b2b_deliveries` (uma por venda; aguarda pagamento/saiu). `sales` ganha `customer_id`, `b2b_order_id`, `credit_due_at`; `sale_lines` ganha `b2b_order_line_id`; `production_orders` ganha `b2b_order_line_id`; `stock_issues.source_type` ganha `sale_line`; `cash_movements.kind` ganha `customer_receipt`.

Atualização 15/12/2026 (ERP-E): implementados `finance_obligations` (o `expense` e o `supplier_obligation` lógicos numa tabela com `kind`; uma por compra e uma por documento do fornecedor; pago ≤ valor; estado «Paga» só com saldo zero), `obligation_payments` (o `obligation_payment`; meio, data, conta de saída, referência única por meio entre os pagamentos confirmados — revisão: coluna gerada `active_reference_key` —, sessão de caixa obrigatória só para dinheiro; anulação por estado, sem apagar), `customer_refunds` (devolução de crédito do cliente; `customer_receipts.refunded_cents` com alocado + devolvido ≤ recebido) e `reconciliation_lines` (o `reconciliation_case`; uma linha por conta e referência e por recebimento ligado). `cash_movements.kind` ganha `customer_refund`, `expense_payment`, `expense_payment_void`.

Atualização 15/12/2026 (DEV-A): `print_jobs` ganhou `origin` (manual, automática, teste), `printer_id`, `attempts`, `available_at`, `claimed_at`, `sent_at` e `last_error`; os estados são `pending` (navegador), `queued`, `sending`, `sent`, `printed`, `failed` e `uncertain`, e o tipo `printer_test`. `device_id` e `command_id` ficam vazios nas cópias automáticas. `printer_settings` guarda a ligação de cada impressora e `devices.printer_id` a impressora de cada POS/KDS. Ver [DEV-A-IMPRESSAO.md](DEV-A-IMPRESSAO.md).

Atualização 19/12/2026 (DEV-B): `media_asset` é `tv_media` (MIME detetado no conteúdo, checksum SHA-256 que dá o nome ao ficheiro em `storage/app/private/tv`, tamanho, dimensões, ativo). As playlists de rascunho são `tv_playlists`/`tv_playlist_items`. `playlist_version` + `screen_assignment` são `tv_publications`: manifesto JSON imutável por TV, número sequencial, checksum e estado publicada/substituída. A programação e o sinal ficam em `tv_screens` (playlist principal, publicação e menu confirmados, último sinal, último aviso) e `tv_schedule_slots` (minutos do dia, sem sobreposição).

Atualização 21/12/2026 (OPS-A): `backup_runs` (tipo `full`/`incremental`, estado `running`/`verified`/`failed`/`removed`, pasta, bytes, ficheiro e posição binária, registos copiados, erro, início/fim) e `restore_rehearsals` (cópia, responsável, estado `running`/`passed`/`failed`, ponto escolhido, restaurado até, duração, perda em segundos, verificações JSON, relatório, erro). Servem só a evidência do ADM: a verdade de um restauro é a pasta da cópia e o seu `manifesto.json`. Nenhuma tem `establishment_id`: as cópias são do servidor.

Atualização 22/12/2026 (DEC-026): implementados `tax_rates`, `invoice_settings`, `invoice_series`, `invoices` e `invoice_lines`; `establishments.live_at` (vazio = modo ensaio), `products.tax_rate_id` (vazio = taxa normal), `sales.invoice_name/invoice_nuit/invoice_address` e `printer_settings.drawer_pin`. `print_jobs` aceita os tipos `invoice` e `drawer`. Valores em centavos inteiros e taxas em pontos base (1600 = 16%).

Atualização 22/12/2026 (DEC-027): `categories.station` e `kitchen_ticket_lines.station` (`kitchen` ou `snack_bar`; a linha guarda o posto com que foi enviada); `printer_settings.station` (vazio = não imprime pedidos sozinha) substitui `kitchen_auto`; tipo `snack_bar_ticket` em `print_jobs`, com `document_id` do mesmo pedido de cozinha.
