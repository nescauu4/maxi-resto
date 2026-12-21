# Experiência de utilização e ecrãs

Versão 0.2. Direção visual confirmada; campos, ações, estados e layouts funcionais propostos. Não contém mockups visuais aprovados nem aplicação renderizada.

## Direção visual

Branco, simples, em português, com preços em MZN. POS: categorias à esquerda, produtos ao centro e carrinho à direita. Priorizar ações frequentes e reduzir elementos decorativos. Marca ainda por definir; não usar «NezTech ERP».

### Desenho do Codex aplicado (DEC-024, lote 1, 21/12/2026)

O visual do sistema segue as maquetes do Codex em `design/` (lote 1: folha de componentes + C1, C3, P2, P3, P4, P5, P6, P8). O DEC-023 (desenho anterior do POS) foi substituído. Identidade: terracota `#ad432a` para a ação principal, superfícies creme (`#fffefa` sobre `#f4f2ed`), verde-floresta `#25362d` na barra do POS, no talão e nos totais; tipo de letra Schibsted Grotesk (SIL OFL, servido pela compilação, sem Internet); ícones de linha em `resources/views/ui/icon.blade.php`.

- **Como foi aplicado:** `design/base.css` foi convertido em `resources/css/theme.css` (as regras de elementos ficam limitadas a páginas com a classe `ds`, para o ADM/ERP/MVL não mudarem de forma); acertos próprios no fim de `resources/css/app.css`. Uma página do POS passa a usar o desenho com `@section('ds', true)`.
- **Entrar** e **Início**: ecrã dividido (painel verde + formulário) e cartões de módulos; o cabeçalho comum (`layouts/app`) usa a barra clara do desenho.
- **Balcão** (`/pos`): faixa «Venda de balcão» com «Novo pedido», rascunhos, últimas vendas, terminal e últimos fechos.
- **Venda** (`/pos/pedidos/{id}`): pesquisa, «×N», separadores de categoria com ícone (refeições, bebidas, sobremesas, ao peso — por palavra no nome da categoria, `App\Support\CategoryStyle`), botões de produto com contador quando já estão no talão, talão à direita com −/quantidade/+, remover, observação, desconto, atualizar preços e «Cobrar» com o total.
- **Pagamento** (`/pos/vendas/{id}`): resumo e saldo à esquerda; à direita meios em botões, montante e dinheiro entregue, valores rápidos (exato e arredondados a 100, 500 e 1000, recalculados quando o montante muda) e troco previsto. O troco registado continua a ser calculado pelo servidor. Sem teclado numérico (o desenho não o tem).
- **Mesas**: legenda com contagens, mesas por salão (livre / ocupada / conta pedida / prontos), tocar numa mesa livre abre-a; lateral com atendimentos abertos e «Juntar várias mesas».
- **Atendimento de mesa** e **Caixa**: cartões do desenho; contagem cega em destaque.
- As restantes páginas do POS (pendentes, canais, catálogo, saídas, B2B, fechos) ficam com a barra nova e as cores do tema, à espera dos lotes 2 e 3.

Funciona sem JavaScript (cada toque adiciona 1; filtros, «×N» e valores rápidos precisam dele). Por validar no ecrã táctil real (tamanho, toque, luz da sala).

Proposta: componentes partilhados de formulário, botão, tabela, diálogo, aviso, total e estado. Erros explicam o problema e a ação possível. Estados não dependem só de cor. Operações sensíveis apresentam objeto, consequência e valor antes de confirmação.

## Inventário inicial de ecrãs

| ID | Interface | Ecrã/fluxo | Informação e ações principais |
| --- | --- | --- | --- |
| UI-01 | Comum | Login e sessão | Identificação, erro, recuperação e saída |
| UI-02 | ADM | Utilizadores e acessos | Lista, detalhe, estado, perfis e permissões |
| UI-03 | ADM | Restaurante e terminais | Salão, mesas, quatro caixas e dispositivos |
| UI-04 | ADM | Auditoria | Ator, ação, alvo, data e filtros |
| UI-05 | POS | Abertura/fecho | Terminal, operador, valores e autorização |
| UI-06 | POS | Venda | Categorias, produtos, carrinho e total |
| UI-07 | POS | Pagamento | Meios, confirmado, pendente, saldo e resultado |
| UI-08 | POS | Mesas e conta | Estado de atendimento, itens e ações autorizadas |
| UI-09 | POS | Histórico e correções | Operação original, pagamentos, motivo e aprovação |
| UI-10 | KDS | Fila de preparação | Origem, itens, observações, tempo e ações |
| UI-11 | POS | Takeaway/delivery | Identificação e estado de atendimento |
| UI-12 | ERP | Catálogo e parceiros | Produtos, categorias, clientes e fornecedores |
| UI-13 | ERP | Compras e receções | Pedido, aprovação, recebido e diferenças |
| UI-14 | ERP | Stock e contagem | Local, lote, quantidade, movimentos e ajuste |
| UI-15 | ERP | Receitas e produção | Ingredientes, unidades, perdas, quantidade e confirmação |
| UI-16 | ERP | B2B | Cotação, encomenda, entrega, pagamentos e saldo |
| UI-17 | ERP | Finanças/relatórios | Recebimentos, despesas, saldos e indicadores definidos |
| UI-18 | MVL Staff | Mesas e pedidos | Seleção, envio, estados e encaminhamento da conta |
| UI-19 | MVL Staff/POS | Aprovações QR e chamadas | Pendentes, detalhe, aprovação/rejeição e atendimento |
| UI-20 | MVL Cliente | Menu, carrinho e acompanhamento | Mesa, produtos, revisão, estado e chamada |
| UI-21 | ADM/TV | Conteúdos e reprodução | TV de destino, playlist, horários e pré-visualização |

Não é necessário desenhar todos os ecrãs antes da Fundação Técnica. Fechar fluxos e regras primeiro, depois detalhar os ecrãs da entrega seguinte. Ordem proposta: UI-01 a UI-04, depois UI-05 a UI-10.

## Estados obrigatórios na especificação de cada ecrã

Carregamento, vazio, sucesso, erro de validação, ação sem permissão, sessão expirada e indisponibilidade. Quando aplicável: aprovação pendente, concorrência, pagamento pendente e falha de impressão. Nunca usar mensagem de sucesso antes de confirmação do servidor.

## Modelo de especificação de ecrã

Registar ID, objetivo, atores, pré-condições, dados exibidos, campos editáveis, ações, regras referenciadas, resultado, erros, navegação seguinte e critério de aceitação. Quantidades/valores de exemplo não devem ser tomados como limites de negócio.

Pendente: resoluções dos caixas, dimensões do KDS/TVs, dispositivos móveis, acessibilidade a validar e identidade visual final (D-15/D-20).

## Sistema visual de referência proposto

Fundo branco, superfícies secundárias cinza muito claro, texto escuro e uma cor principal discreta. Cores de sucesso/aviso/erro acompanhadas de texto/ícone. Fonte sem serifa instalada/servida localmente, com números alinhados nas colunas monetárias. Não depender de fonte externa para abrir POS sem Internet.

Escala proposta: texto base 16 px; ações primárias com área de toque de aproximadamente 44 px ou maior; espaço consistente em múltiplos de 4/8 px. São alvos de desenho a testar no hardware, não certificação de acessibilidade. Foco de teclado visível, labels associados, mensagens junto do campo e nenhuma ação crítica dependente só de hover/cor.

Componentes: botão primário/secundário/destrutivo, campo monetário com moeda, seletor de unidade, erro de campo, aviso de pendência, tabela paginada, filtro com reset, confirmação contextual, painel de aprovação e estado de ligação. Botão destrutivo diz «Cancelar pedido» ou «Desativar utilizador», não «OK».

Formatação: apresentar MZN com duas casas; permitir entrada local normalizada sem interpretar vírgula como milhares ambiguamente. Mostrar unidade de quantidade. Data/hora indicam contexto de Maputo quando exportadas. Labels técnicas como idempotência ou outbox ficam nos diagnósticos, não no percurso de venda.

## Especificação por ecrã

| ID | Campos/dados principais | Ações e permissões | Erros/estados e saída |
| --- | --- | --- | --- |
| UI-01 | Login, password, ambiente, estado de sessão | Entrar, sair; recuperação mediada conforme PR-13 | Erro genérico; limite temporário; após login abrir área permitida |
| UI-02 | Nome, login, estado, perfis, direitos efetivos, terminais/locais | Criar/editar/desativar/recuperar por ADM | Login duplicado, último admin, conflito de versão; auditoria e resumo final |
| UI-03 | Estabelecimento, salão, código/nome/capacidade de mesa; terminal/tipo/estado | Configurar/credenciar/revogar por ADM | Mesa ocupada, terminal em sessão, código duplicado; não apagar histórico |
| UI-04 | Data, ator, ação, alvo, resultado e motivo | Filtrar, abrir detalhe, exportar com direito | Vazio explícito, sem acesso, página seguinte; dados sensíveis filtrados |
| UI-05 | Terminal/operador, fundo, contado, diferenças e pendências | Pedir abertura/fecho, recontar; gerente autoriza | Não mostrar esperado durante contagem cega; conflito/recusa; referência do fecho |
| UI-06 | Canal, cliente/contexto, categorias, pesquisa, produtos, carrinho, subtotal/total | Adicionar/editar rascunho; desconto por pessoa competente; confirmar venda | Produto inativo/preço alterado/sem sessão; manter rascunho válido |
| UI-07 | Venda, total, confirmado, pendente, saldo, meio, aplicado, entregue/troco, referência | Registar/verificar/consultar resultado no POS | Referência repetida, saldo concorrente, resultado desconhecido; sem sucesso antecipado |
| UI-08 | Planta/lista de mesas, atendimento, pedidos e saldos autorizados | Abrir/retomar, adicionar, transferir/dividir/pedir conta | Mesa já ocupada, itens vendidos, encerramento bloqueado; mostrar origem de consumo |
| UI-09 | Vendas, linhas, pagamentos, ajustes, reembolsos e intervenientes | Filtrar, reimprimir, pedir cancelamento/reembolso | Limite de devolução, aprovação inválida; histórico original sempre visível |
| UI-10 | Fila, origem, mesa/canal, idade, itens/extras/notas, parcelas | Confirmar preparação, pronto, entrega conforme direito | Alteração/cancelamento destacado; falta/ligação/print; não exibir nome/endereço privado sem necessidade |
| UI-11 | Referência, nome/contacto necessário, previsão, endereço/zona/taxa e responsável | Preparar, expedir, entregar, registar falha | Taxa não configurada, endereço incompleto, pagamento pendente; estados explícitos |
| UI-12 | Código/nome/categoria/tipo/unidade/preço e flags; parceiros | Criar/editar/desativar; preço separado por competência | Unidade incompatível, combinação inválida, código duplicado; snapshot histórico preservado |
| UI-13 | Compra/versão, fornecedor, todas as linhas, quantidade aprovada/conferida, lote/validade/custo | Submeter/aprovar, confirmar receção integral e devolver | Falta, excesso, custo alterado ou lote ausente geram divergência para resolver antes da confirmação |
| UI-14 | Local, produto, lote, físico/disponível/reservado, movimentos e contagem | Transferir/contar; ajuste aprovado | Âmbito congelado, vencido, stock negativo; diferença/custo provisório identificados |
| UI-15 | Receita/versão/rendimento, componentes/perdas, ordem/parcela/quantidades | Planear, confirmar preparação, concluir bom/perda | Ciclo de receita, falta, parcela repetida; mostrar efeitos de consumo |
| UI-16 | Cliente, cotação/validade, encomenda, sinal, produzido/entregue, saldo/crédito | Emitir/aceitar, gerar produção explícita, entregar, alocar sinal | Cotação expirada, limite crédito, duplicação de planeamento; quantidades remanescentes claras |
| UI-17 | Período/filtros, indicadores definidos, obrigações/despesas/reconciliação | Consultar/exportar; registar/pagar conforme direito | Custo desconhecido, pendência digital, filtro inválido; não chamar vendas de lucro |
| UI-18 | Mesas, pedidos, produtos/extras, referência e estado | Criar/enviar, consultar cozinha, pedir conta | Sem ligação, sessão expirada, envio incerto; nunca botão de cobrar na primeira versão |
| UI-19 | Pedidos QR/revisões e chamadas com responsável | Aprovar/rejeitar/propor revisão; aceitar/concluir chamada | Já tratado por outro, preço alterado, contexto encerrado; atualizar fila |
| UI-20 | Mesa/contexto, menu/preços, carrinho, próprios pedidos e chamada | Rever/enviar/aceitar revisão/chamar | Sessão não validada, produto indisponível, pedido não aprovado; sem acesso à conta de terceiros |
| UI-21 | TVs, media, playlist, duração, agenda, versão/último sinal | Carregar/pré-visualizar/publicar por TV | Formato inválido, agenda sobreposta, download incompleto; conservar versão anterior |

## Layouts funcionais

POS em desktop: cabeçalho curto com terminal, operador, canal e ligação; categorias à esquerda; pesquisa/produtos ao centro; carrinho e total à direita; pagamento como ação principal clara. Permissões de gerente aparecem no contexto da ação, não em dezenas de botões fixos.

ERP/ADM: navegação lateral por responsabilidade, título e ação principal, filtros compactos e lista; detalhe em página/formulário próprio para operações longas. Não colocar uma compra complexa inteira num pequeno modal. Aprovação mostra resumo imutável dos valores a autorizar.

KDS: colunas/agrupamentos por etapa com cartões legíveis à distância, origem e tempo; quantidades/extras destacados. Evitar animação permanente. Som tem controlo e teste; informação continua visível se o som estiver desligado.

MVL: uma coluna, ações ao alcance do polegar, carrinho persistente com total, resumo antes de enviar, estado após envio. Menu não exige scroll horizontal. Staff e cliente têm navegação diferente, embora partilhem componentes.

TV: composição para leitura à distância, sem menus administrativos; preços e informação principal grandes. Conteúdo não deve ser deformado para preencher ecrã. Player separa orientação/tamanho do asset e aplica fallback validado.

## Dimensões de ensaio e acessibilidade

Proposta de ensaio: POS 1366×768 e 1920×1080, tablet 768×1024, telemóvel 360×800 e 390×844, TVs/KDS 1920×1080. Confirmar resoluções reais antes de fechar layout final. Testar zoom 200%, teclado, contraste legível, labels e estado de foco; não declarar conformidade sem auditoria.

## Regras de interação

Guardar rascunho não confirma negócio. Botão em processamento impede repetição visual, mas servidor continua idempotente. Após timeout, ação muda para «Verificar resultado» até resolver; não encorajar múltiplos pagamentos.

Erro de campo preserva dados válidos. Erro de autorização não oferece botão que simule permissão. Cancelamento exige motivo apenas onde regra exige; não transformar navegação normal numa sequência de confirmações.

Tabelas têm paginação, total de resultados, ordenação e estados vazios. Relatórios indicam filtros ativos. Valores negativos, pendentes e provisórios são rotulados. Notificações não ocultam erro persistente; problema fica também no contexto da operação.

## Critério de aprovação de ecrã

Ator consegue executar fluxo normal e uma exceção; campos e ações correspondem a regras/contratos; estados de erro e concorrência foram demonstrados; layout foi visto nas dimensões aplicáveis; teclado/toque funcionam; dados privados não aparecem fora do âmbito. Mockup aprovado e funcionalidade testada são evidências distintas.
