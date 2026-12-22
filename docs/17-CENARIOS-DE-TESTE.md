# Cenários de teste e homologação

Atualização DEC-006. TS-33 verifica receção integral e TS-42 verifica custo por lote. Os cenários de acesso QR mantêm a consulta limitada aos próprios pedidos. A execução parcial dos cenários comerciais em 12/12/2026 está registada no fim deste documento.

Versão 0.2 · Plano de homologação com dados sintéticos. Em 11/12/2026 foram executados 33 testes/140 asserções da Fundação Técnica em MySQL, com correspondência e limites descritos na [entrega da fase 1](FASE-1-IMPLEMENTADA.md). Isso não equivale a executar os 64 cenários completos. As 20 políticas PR estão validadas; detalhes adicionais mantêm o estado indicado na especificação.

## Ambiente e dados de referência

MySQL isolado de testes, sem credenciais/rede de produção. Um estabelecimento, salão com mesas M01–M20, POS01–POS04, KDS01, TV01/TV02. Contas de ensaio individuais para A, G, C1–C4, W, K, S e F; passwords geradas para o ensaio, não publicadas nesta documentação.

Catálogo proposto: P01 bebida acabada a 100,00 MZN; P02 prato sob pedido a 250,00; P03 pão fabricado para stock a 10,00; farinha em kg e embalagem em un. Receita de ensaio de P02: 0,150 kg de ingrediente I01 e 1 embalagem. Dados fiscais sintéticos não fiscais: total comercial tratado como valor final de ensaio, sem alegar taxa legal.

Não misturar dataset de contagem com dataset de concorrência: cada cenário declara saldo inicial ou repõe fixture isolada. Números abaixo ilustram resultado exato da regra, não preços reais.

## Identidade, autorizações e configuração

| ID | Preparação e ação | Resultado verificável | Referências |
| --- | --- | --- | --- |
| TS-01 | Sem login, tentar criar utilizador via requisição direta | 401/negação; zero utilizadores novos, sem dados privados na resposta | AC-01, CT-08 |
| TS-02 | C1 autenticado tenta alterar próprio perfil para G | Recusa; direitos e access_version não promovidos; tentativa rastreável | PR-12 |
| TS-03 | Utilizador tem concessão por perfil e negação individual da mesma ação | Ação recusada; UI e servidor consistentes | RN-19 |
| TS-04 | A sem perfil G tenta aprovar fecho | Recusa apesar de acesso ao ADM; G competente consegue | PG-05, PR-12 |
| TS-05 | Desativar W e reutilizar a sessão web anterior | Pedido seguinte recusa; histórico continua atribuído a W | AC-17 |
| TS-06 | Tentar desativar último A ativo | Recusa sem perda de acesso administrativo; evento registado | PR-13 |
| TS-07 | Recuperar C1 e usar segredo temporário duas vezes | Primeiro uso obriga troca; segundo recusa; sessão antiga revogada | PR-13 |
| TS-08 | Aprovar desconto para total X, alterar quantidade antes de executar | Aprovação inválida; zero alteração comercial até nova autorização | RN-07 |

## Caixa, vendas e pagamentos

| ID | Preparação e ação | Resultado verificável | Referências |
| --- | --- | --- | --- |
| TS-09 | Abrir POS01 sem gerente; depois abrir com G e fundo 1.000,00 | Primeira falha sem movimento; segunda cria uma sessão/fundo | AC-02 |
| TS-10 | Duas requisições concorrentes abrem POS01 | Apenas uma sessão ativa e um fundo; outra retorna conflito/resultado idempotente | RN-05 |
| TS-11 | Venda 650,00; digital confirmado 500,00; dinheiro entregue 200,00 | Aplicado em dinheiro 150,00, troco 50,00, saldo 0,00; caixa aumenta 150,00 | AC-03, RN-04 |
| TS-12 | Venda 600,00; dinheiro 200,00 e digital pendente 400,00 | Recebido confirmado 200,00; saldo 400,00; digital não entra em recebido | AC-06, RN-03 |
| TS-13 | Confirmar a tentativa de 400,00 duas vezes com mesma chave | Um recebimento/alocação; saldo 0,00; resultado devolve mesma referência | CT-01 |
| TS-14 | Usar referência digital já confirmada noutra venda | Recusa/reconciliação; nenhuma segunda liquidação | PR-03 |
| TS-15 | Dois caixas confirmam pagamentos diferentes de 600,00 para saldo único 600,00 | Só alocação até 600,00; excedente externo vira divergência, nunca perdido/dupla liquidação | AC-11 |
| TS-16 | Clique duplo em «confirmar venda» com mesma intenção | Uma venda, mesmas linhas e referência; não duplicar porções | RN-01, CT-01 |
| TS-17 | Mesmo idempotency_key, alterar valor de 100,00 para 200,00 | Conflito de payload; não retornar sucesso de conteúdo diferente | CT-01 |
| TS-18 | Conta 100,00 dividida em três participantes | 33,34 + 33,33 + 33,33; saldo final 0,00, sem cêntimo perdido | PR-01 |
| TS-19 | Quantidade 3 de P01; liquidar 1 e tentar liquidar 3 novamente | Segunda seleção máxima 2; soma de porções não excede 3 | RN-01 |
| TS-20 | Caixa: fundo 1.000,00, recebimento líquido 150,00, suprimento 200,00, sangria 300,00, reembolso 50,00, despesa 100,00 | Esperado 900,00; contado 880,00 gera diferença −20,00, sem autocorreção | RN-06 |
| TS-21 | Fechar com digital pendente 400,00 aprovado como pendência; confirmar depois | Snapshot do fecho intacto; evento posterior mostra origem/data e liquida uma vez | PR-02 |
| TS-22 | Pedido pago 300,00; devolver item líquido 100,00; repetir reembolso | Uma correção de 100,00 e um reembolso de 100,00; pedido repetido não paga outra vez | PG-08, CT-01 |
| TS-23 | Tentar devolver valor/quantidade maior que original ainda não devolvido | Recusa; limites e saldo mantidos | POS-04 |
| TS-24 | Utilizador W tenta receber pagamento pelo MVL/API | Recusa; sem receipt/alocação; encaminhamento de conta permitido | AC-04 |

## Mesas, KDS, QR e atendimento

| ID | Preparação e ação | Resultado verificável | Referências |
| --- | --- | --- | --- |
| TS-25 | Cliente QR envia dois P02 e ninguém aprova | Um pedido pendente, zero tarefas KDS, zero consumo e zero pagamento | AC-05 |
| TS-26 | Dois staff aprovam simultaneamente o mesmo QR | Um conjunto de tarefas; segunda ação devolve resultado/conflito | OP-02, CT-01 |
| TS-27 | Preço P02 muda de 250,00 para 270,00 antes de aceite | Cliente recebe revisão; não é cobrado silenciosamente por 270,00 | RN-21 |
| TS-28 | Cliente A tenta consultar pedido de B por ID conhecido | Recusa sem revelar conteúdo; lista de A só contém pedidos próprios | RN-20 |
| TS-29 | Encerrar atendimento e reutilizar cookie/QR de sessão antiga | Menu pode abrir novo contexto; sessão velha não envia nem lê pedidos anteriores | PR-19 |
| TS-30 | Cliente repete chamada ativa; dois garçons tentam aceitar | Uma chamada; um responsável; outro vê estado atual | AC-18 |
| TS-31 | Transferir 2 itens não vendidos entre contas e repetir comando | Quantidade sai uma vez da origem e entra uma vez no destino; total conservado | PR-01 |
| TS-32 | Cancelar duas parcelas já descontadas. Na primeira o ingrediente está intacto, na segunda foi usado | Primeira: correção autorizada repõe apenas o intacto, sem desperdício. Segunda: mantém consumo e identifica destino. Perda efetiva exige motivo/gerente e não gera segunda baixa. | ST-04, ST-09, PR-06 |

## Stock, compras e produção

| ID | Preparação e ação | Resultado verificável | Referências |
| --- | --- | --- | --- |
| TS-33 | Aprovar compra de 10 unidades. Tentar confirmar entrega de 6. Depois resolver com entrega integral de 10 e repetir confirmação | Entrega de 6 gera divergência, zero receções confirmadas e zero entrada disponível. Entrega integral gera uma receção e entrada de 10. Repetição conserva o mesmo resultado. | AC-07, RN-13 |
| TS-34 | Receber compra com lote/validade obrigatórios ausentes | Recusa atómica; zero receção confirmada e zero stock | ST-07 |
| TS-35 | Preparar 2 P02 com receita 0,150 kg I01 + 1 embalagem por unidade | Consumo 0,300 kg e 2 un; marcar pronto e entregar não repete | AC-08 |
| TS-36 | Confirmar parcela de produção duas vezes | Uma origem de consumo; saldo/custo correspondem à parcela única | RN-10 |
| TS-37 | Produzir para stock 10 P03 e vender/entregar 3 | Consumo de ingredientes uma vez; produto acabado entra 10 e sai 3; saldo 7 | CT-02 |
| TS-38 | Só existe lote vencido, mas gerente aprova falta | Lote vencido continua bloqueado; tratamento de exceção não o consome | RN-12 |
| TS-39 | Faltam 0,100 kg; sem aprovação e depois com gerente | Primeiro bloqueia; segundo regista falta/exceção e custo provisório, sem lote fictício | AC-14 |
| TS-40 | Transferir 5 unidades de armazém a bar, com falha antes do commit | Nada muda; depois com sucesso −5/+5, total global conservado | CT-01 |
| TS-41 | Saldo 20, contagem 18, sem aprovação e depois aprovada | Sem aprovação não altera; após aprovação um ajuste −2 com motivo | AC-09 |
| TS-42 | Lote A com 10 unidades a 100,00 e B com 10 a 120,00. Consumir 2 de A e 1 de B | Custo 320,00. Saldo A de 8 unidades e B de 9, valor total 1.880,00. Movimentos identificam os lotes e custos respetivos. | PR-08 |
| TS-43 | Editar receita após ordem ter consumido versão antiga | Histórico de componentes/quantidade/custo não se altera | RN-14 |
| TS-44 | Cancelar fabrico já consumido sem decidir destino físico | Não repõe stock; caso de trabalho em curso/perda permanece explícito | PR-06 |

## B2B, financeiro e relatórios

| ID | Preparação e ação | Resultado verificável | Referências |
| --- | --- | --- | --- |
| TS-45 | Aceitar duas vezes mesma cotação válida | Uma encomenda; alterações exigem versão nova | PR-10 |
| TS-46 | Encomenda 100 P03 a 10,00; sinal confirmado 300,00; entregar 40 com venda de 400,00 e alocar sinal | Venda 400,00; saldo venda 100,00; sinal disponível 0; remanescente 60 un; recebido não duplica | AC-15, RN-16 |
| TS-47 | Cliente limite 1.000,00, exposição 800,00; duas vendas concorrentes a crédito de 150,00 | Uma pode elevar a 950,00; outra bloqueada, sem exceder limite | RN-17 |
| TS-48 | Despesa aprovada 500,00; pagar 200,00 e 300,00 | Uma despesa, dois pagamentos, saldo 0,00; movimentos de caixa só se método dinheiro | RN-18 |
| TS-49 | Relatório com venda 1.000,00, ajuste −100,00, recebimento 600,00 e pendente 300,00 | Venda líquida 900,00; recebido 600,00; saldo 300,00; pendente separado | RN-24 |
| TS-50 | Produto sem custo definitivo aparece em relatório de margem | Marca provisória/indisponível; não apresenta 100% de margem por custo zero | RN-15 |

## Infraestrutura, impressão e continuidade

| ID | Preparação e ação | Resultado verificável | Referências |
| --- | --- | --- | --- |
| TS-51 | Desligar Internet por 30 minutos mantendo LAN/servidor, operar quatro caixas | Pedidos/vendas locais persistem; digitais não confirmados automaticamente | AC-12 |
| TS-52 | Cortar resposta HTTP depois do commit e repetir comando | Recuperar referência da operação original, sem venda/pagamento duplicado | CT-01 |
| TS-53 | Impressora recebe trabalho mas confirmação falha | Job indeterminado; verificação/reimpressão marcada, sem nova venda | RN-22 |
| TS-54 | Publicar TV01; interromper download de asset; TV02 com outra agenda | TV01 mantém manifesto anterior completo; TV02 inalterada | AC-13, RN-23 |
| TS-55 | Revogar credencial de TV e tentar endpoint de administração | Acesso revogado; token de TV nunca concede ADM | PR-15 |
| TS-56 | Restauro isolado até ponto escolhido | Totais/últimas referências reconciliados; tempo/perda medidos; impressão e APIs externas desativadas | NF-06 — automatizado em `BackupRestoreTest` (OPS-A); ensaio no servidor real por fazer |
| TS-57 | Simular deadlock/timeout durante consumo de parcela | Retry idempotente ou falha integral; zero consumo parcial/duplicado | CT-01 |
| TS-58 | Gerar exportação com filtro/âmbito do financeiro e tentar outro estabelecimento | Apenas dados autorizados; filtros/instante incluídos; exportação auditada | RN-19, RN-24 |

## Validação transversal complementar

| ID | Preparação e ação | Resultado verificável | Referências |
| --- | --- | --- | --- |
| TS-59 | Perfil fiscal não validado; tentar emitir documento real | Emissão real bloqueada sem a referência da autorização; ensaio claramente marcado e em série própria (automatizado em `InvoiceTest`, DEC-026) | PG-10, PR-16 |
| TS-60 | Receita de 0,900 kg útil com perda de 10%; confirmar uma parcela | Bruto 1,000 kg; se receita já indicar 1,000 kg bruto, não aplicar perda novamente | ST-03, PR-06 |
| TS-61 | Deixar aprovação expirar ou remover direito do aprovador antes do uso | Recusa; nova aprovação necessária; operação não fica parcialmente executada | RN-07 |
| TS-62 | Abrir POS com cache de navegador vazia e Internet desligada, LAN ativa | Assets/fontes essenciais carregam localmente; autenticação e catálogo disponíveis | NF-01, NF-03 |
| TS-63 | Aplicar perfil de carga do documento 16 por turno de ensaio | Medir p95/erros; zero duplicações/perdas; meta falhada gera evidência, não declaração automática de sucesso | NF-07 |
| TS-64 | Percorrer ecrãs aplicáveis nas dimensões propostas, teclado/zoom 200% e toque | Sem ações principais inacessíveis, labels/foco/erros legíveis; lista de limitações para revisão | UI-01, UI-06, UI-20 |

## Execução e evidência

Por cenário registar: versão da aplicação, PR aprovadas relevantes, ambiente, fixture, operador de ensaio, pré-condições, comandos/ações, resultado esperado/observado, consultas de invariantes, screenshots quando úteis e defeitos. Estado: não executado, passou, falhou ou bloqueado; nunca «passou» por leitura do código apenas.

Testes automáticos preferidos para cálculos, permissões, estado, idempotência e concorrência. Fluxos de browser para integração/UI. Ensaios humanos para toque, som, impressão, rede, QR e restauro. Concorrência exige duas ligações reais à base; teste sequencial não prova exclusão mútua.

## Percursos de homologação

1. Fundação/ADM: login → criar utilizador → negar acesso indevido → configurar mesas/terminais → consultar auditoria.
2. POS: gerente abre caixa → venda → misto/parcial → fecho → reconciliação → correção autorizada.
3. Restaurante: mesa → QR aprovado → KDS → consumo → pronto → pagamento → entrega/encerramento.
4. ERP: compra aprovada → receção → transferência → produção → venda de acabado → contagem/ajuste.
5. B2B: cotação → sinal → produção explícita → entrega parcial → crédito/recebimento → saldo final.
6. Resiliência: todos os quatro caixas → corte Internet → repetição após timeout → impressora falha → recuperação.

Bloquear piloto se existir duplicação monetária/stock, violação de permissões críticas, corrupção/perda não explicada, ausência de restauro validado ou emissão fiscal real não autorizada. Defeitos visuais sem impacto podem ser classificados e planeados sem esconder limitações.
## Execução do incremento POS em 12/12/2026

A suíte possui 71 testes/551 asserções MySQL; isso **não significa que os 64 cenários comerciais estejam todos executados**. Evidência e limites em [FASE-3-POS-BALCAO.md](FASE-3-POS-BALCAO.md).

| Cenários de referência | Evidência atual |
| --- | --- |
| TS-09 / TS-10 | Abertura autorizada/recusada e duas ligações concorrentes; sessão/fundo únicos |
| TS-11 a TS-14 | Troco/mistos, pendentes, confirmação repetida e referência duplicada; valores adicionais de ensaio além dos exemplos |
| TS-15 | Dois processos verificam recebimentos de 600,00 contra saldo único de 600,00; excedente preservado em divergência |
| TS-16 / TS-17 | Checkout repetido, mesma chave com conteúdo diferente e pagamento concorrente repetido |
| TS-20 | Fórmula parcial executada para abertura, recebimentos, suprimento e sangria; reembolsos/despesas do cenário completo ainda ausentes |
| TS-21 | Fecho com digital pendente, confirmação posterior e snapshot intacto |
| TS-08; TS-18 / TS-19; TS-22 em diante | Divisão/correções/KDS/ERP e restante âmbito não são declarados concluídos por esta entrega |

Testes adicionais: isolamento de estabelecimento, vínculo/revogação de terminal, negação individual, autoaprovação, limite de reautenticação, preço/quantidade adulterados, mudança de preço, recontagem e rollback por falha de auditoria. Os testes de concorrência usam processos independentes, duas ligações reais e uma barreira de lock no estabelecimento.

Inspeção no navegador: vínculo, abertura, pedido/venda, digital pendente/confirmado, dinheiro/troco e fecho; dados sintéticos isolados e removidos após o ensaio. Hardware, quatro terminais físicos, falha real de rede/energia e fiscalidade permanecem por validar.

