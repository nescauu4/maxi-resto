# Dados partilhados e requisitos operacionais

Versão 0.2. Visão conceptual; detalhes em [14 — Dicionário](14-DICIONARIO-DE-DADOS.md), [13 — Estados](13-ESTADOS-E-TRANSACOES.md) e [16 — Operação](16-OPERACAO-SEGURANCA-E-RECUPERACAO.md). Tudo permanece proposto e não implementado.

## Entidades conceptuais

| Grupo | Entidades | Relações e informação essencial |
| --- | --- | --- |
| Organização | Estabelecimento, salão, mesa, terminal, dispositivo | Mesas pertencem a salão; operações identificam estabelecimento |
| Identidade | Utilizador, perfil, permissão, atribuição | Conta individual; direitos distintos de aprovações |
| Catálogo | Produto, categoria, unidade, preço, extra | Um catálogo; condições aplicadas preservadas no histórico |
| Atendimento | Conta, pedido, item, tarefa de cozinha, chamada | Pedido tem origem e contexto; item pode ter preparação própria |
| Venda/caixa | Venda, pagamento, sessão, movimento, aprovação | Pagamento distinto da venda; terminal e operador identificados |
| Abastecimento | Fornecedor, pedido de compra, receção | Receção referencia compra e movimentos de stock |
| Stock | Local, lote, movimento, contagem, ajuste | Quantidade por local/lote, motivo e origem |
| Produção | Receita, versão, ingrediente, ordem, consumo | Consumo ligado à confirmação e à receita utilizada |
| B2B/financeiro | Cliente, cotação, encomenda, entrega, despesa | Cardinalidades e condições dependem das regras por fechar |
| Administração | Configuração, conteúdo, playlist, evento de auditoria | Histórico de alterações; dispositivo de destino |

O modelo interno conta/venda/pagamentos orienta as próximas entregas; o contrato fiscal final depende de D-16. DEC-007 autorizou as migrations da Fundação Técnica. Não antecipar nesta fase as entidades comerciais completas nem tratar hipóteses adicionais como ratificadas.

Na versão 0.2, as relações internas estão propostas por PR-01, PR-05 e PR-10 e detalhadas no documento 14. Documento fiscal mantém adaptador separado e gate D-16 (implementado em DEC-026 como documento próprio, separado da venda; ver [FATURACAO.md](FATURACAO.md)). A ratificação comercial precede a implementação dependente dessas hipóteses.

## Invariantes propostas

- Dinheiro usa precisão decimal exata ou unidades monetárias inteiras; não usar ponto flutuante para liquidação.
- Somatório dos pagamentos confirmados determina o saldo; pagamentos pendentes são separados.
- Movimento de stock tem origem; correções não apagam o movimento original.
- Receita usada e preço aplicado ficam identificáveis mesmo após edição do cadastro.
- Cada efeito crítico tem referência única; repetição não duplica o resultado.
- Alterações concorrentes a uma conta, caixa ou lote têm controlo de consistência.
- Datas são armazenadas com convenção explícita e apresentadas em Africa/Maputo.

## Requisitos operacionais

| ID | Requisito | Estado | Evidência futura |
| --- | --- | --- | --- |
| NF-01 | POS opera sem Internet com LAN/servidor ativos | Confirmado | Ensaio nos quatro terminais |
| NF-02 | Dados e lógica partilhados entre interfaces | Confirmado | Mesmo pedido/catalogo observado em fluxos integrados |
| NF-03 | Recursos necessários à operação disponíveis localmente | Proposto para NF-01 | Arranque sem acesso a CDN |
| NF-04 | Acesso validado no servidor e sessão protegida | Proposto | Testes negativos de autenticação/autorização |
| NF-05 | Ações relevantes auditáveis sem gravar segredos | Proposto | Consulta de trilho e revisão dos campos |
| NF-06 | Recuperação por backup testada | Proposto | Restauro num ambiente isolado |
| NF-07 | Tempo de resposta e capacidade mensuráveis | Pendente D-17 | Metas e teste de carga definidos |
| NF-08 | Falha de impressão não duplica venda | Proposto | Repetição/reimpressão controladas |
| NF-09 | Dados de clientes restritos ao necessário | Proposto | Matriz de acesso e retenção definida |

## Segurança e continuidade

Proposta: passwords protegidas, sessões renovadas e revogáveis, proteção CSRF, limitação de tentativas, credenciais fora do Git e logs sem passwords/tokens. Definir auditoria, retenção, cópias, responsável e restauro em D-13/D-17. Não fixar prazo de retenção sem requisitos legais e de negócio validados.

Sem Internet não equivale a ausência de energia, falha do servidor ou perda da LAN. Esses cenários precisam de procedimento próprio. Sincronização cloud é futura e exigirá prevenção de duplicados e resolução de conflitos; não é tratada como backup automático já existente.

Requisitos fiscais e de proteção de dados aplicáveis precisam de validação específica antes de adoção em produção. Este documento não declara conformidade legal nem inventa taxas ou prazos.

## Fluxo de dados e autoridade

```mermaid
flowchart LR
    POS[POS] --> Core[Núcleo Laravel local]
    ADM[ADM] --> Core
    ERP[ERP] --> Core
    Staff[MVL Staff] --> Core
    Client[MVL Cliente restrito] --> Core
    Core --> DB[(MySQL operacional)]
    DB --> Events[Eventos locais persistidos]
    Events --> KDS[KDS]
    Events --> Print[Fila de impressão]
    Core --> TV[Manifestos TV 01 e TV 02]
```

O diagrama não concede ao cliente acesso aos dados internos: cada comando passa por identidade, âmbito e validação. KDS/impressão recebem projeções/eventos, sem gerar uma segunda venda. Cache/browser não é fonte de verdade financeira.

## Proteção e exportação por categoria

| Categoria | Acesso proposto | Proteção/retensão |
| --- | --- | --- |
| Catálogo público | Cliente e staff conforme canal | Imagens/preços ativos; sem custos/fornecedores |
| Pedido cliente | Dono da sessão e staff autorizado | Não expor pedidos de outros clientes |
| Financeiro/stock | Perfis de gestão autorizados | Auditoria, backups, exportação por âmbito |
| Credenciais | Apenas subsistema de identidade | Hash/segredo protegido; nunca em exportações |
| Documentos/evidência | Ator autorizado por processo | Armazenamento privado e acesso autenticado |
| Media de TV | Dispositivos TV e gestão autorizada | Ficheiros públicos apenas se explicitamente publicados |
| Auditoria | Gerente/administrador conforme direito | Sem segredos; prazo legal a validar |

Exportação não é canal de contornar permissões. Uma listagem filtrada deve manter filtros na exportação; proteção contra conteúdo interpretado como fórmula em formatos tabulares deve ser incluída quando a funcionalidade for implementada.
