# Maquetes — Lote 1 · POS principal

> **Substituído em 22/12/2026 (DEC-025):** a referência visual em vigor é `restaurante-gestao-pos.html`, nesta pasta. As maquetes do lote 1 ficam só como histórico.

DEC-024 · Sistema de Restaurante. Maquetes de referência, não funcionalidades implementadas.
A pasta `design/` é independente de `restaurante-core/`; não foi alterado Blade, CSS da aplicação, rotas, JavaScript, testes, migrations nem regras de negócio.

## Ver localmente

Abra `telas/c03-inicio.html` (ou a tela que pretende comparar) num navegador, mantendo a estrutura da pasta. Cada página carrega `../vendor/bootstrap.min.css` (Bootstrap 5.3.8) e `../base.css`. A fonte Schibsted Grotesk está em `fontes/`. As ligações entre as maquetes do lote funcionam sem servidor; as outras secções são representações visuais sem destino neste lote. Nenhum botão cria vendas, recebe pagamentos, autentica utilizadores ou realiza operações.

| Código | Tela | Ficheiro |
|---|---|---|
| 00 | Folha de componentes e estados | [00-componentes.html](telas/00-componentes.html) |
| C1 | Entrar | [c01-entrar.html](telas/c01-entrar.html) |
| C3 | Início | [c03-inicio.html](telas/c03-inicio.html) |
| P2 | Balcão | [p02-balcao.html](telas/p02-balcao.html) |
| P3 | Venda | [p03-venda.html](telas/p03-venda.html) |
| P4 | Pagamento da venda | [p04-pagamento.html](telas/p04-pagamento.html) |
| P5 | Mesas | [p05-mesas.html](telas/p05-mesas.html) |
| P6 | Atendimento de mesa | [p06-atendimento-mesa.html](telas/p06-atendimento-mesa.html) |
| P8 | Caixa | [p08-caixa.html](telas/p08-caixa.html) |

## Identidade visual

- **Terracota** como cor de ação principal: `#ae3e21`, com contraste de texto branco. Cartões em creme `#fffefa` e fundo quente `#f5f3ef`. Verde-carvão `#27342d` na navegação e no resumo de cobrança. A paleta retoma a proposta visual aprovada pelo responsável, sem inventar uma marca ou imitar outro produto.
- Tipografia Schibsted Grotesk, reaproveitada da aplicação existente, com o WOFF2 e a licença SIL OFL 1.1 em `fontes/`; Segoe UI/Arial como fallback. Ícones de linha em SVG incorporados no próprio HTML, com `aria-hidden` quando decorativos.
- Hierarquia: títulos, categoria, nome do artigo, montante; poucos elementos ornamentais. O estado é acompanhado por texto ou ícone, não apenas cor.
- Bootstrap **5.3.8**, versão já presente no package.json de restaurante-core, é distribuído localmente em `vendor/bootstrap.min.css` com a licença MIT. Formulários (`form-control`, `form-select`, `form-check-input`), botões, tabelas, badges, cards, alertas e utilitários flex usam a biblioteca. `base.css` personaliza os tokens Bootstrap e os layouts específicos do POS, de modo a não reproduzir um template genérico. Não são necessários CDN, JavaScript do Bootstrap, outra biblioteca CSS ou chamadas de rede para apresentar as maquetes.
- Acabamento revisto: superfícies mais planas, tipografia de produto, densidade operacional, categoria ativa com acento terracota, contraste na navegação e talão de cobrança. Mantidos os textos, dados e quatro estados de cada tela.
- POS: ações principais de 56 px ou mais; restantes ações comuns de 44 px. Barra superior com secções especificadas, utilizadora de exemplo Ana, Sair e modo ensaio. O talão mantém o total visível; listas longas permitem deslocamento.
- Layouts fluidos destinados a 1366×768 e 1920×1080, com grelhas responsivas e scroll onde necessário. A contrapartida é que estados alternativos, listas e formulários extensos aparecem abaixo do ecrã principal em vez de comprimidos.
- Nomes, dados fictícios e valores previstos na secção 4 do documento de desenho, em MZN. Os exemplos alternativos de pagamento, abertura/contagem/fecho são separados da operação atual.

## Estados

Cada página tem uma secção «estados alternativos» no fim: lista vazia, erro de validação junto ao campo, sem permissão e sem ligação ao servidor. A folha de componentes mostra botões, campos, tabela, estados, avisos, mensagem temporária, painel de autorização e padrões de navegação. O ecrã de Caixa separa o estado de abertura e a contagem cega; o formulário não mostra valores esperados.

## Validação e limites

- Validação estática local: 9 HTML lidos com parser, links locais existentes, Bootstrap local e tema próprio, sem scripts nem recursos externos e textos obrigatórios do lote presentes. Verificadas as quatro variantes em todos os HTML.
- O navegador remoto não conseguiu abrir o servidor local de pré-visualização; por isso não foi possível validar visualmente os tamanhos de 1366×768 e 1920×1080, nem ensaiar o toque real. Essa verificação permanece pendente juntamente com as capturas das vistas Blade.
- Não foram corridos os testes Laravel/MySQL: este lote não altera a aplicação. Não declarar integração, fiscalidade, serviço de impressão ou pagamentos reais como concluídos.
- Lotes 2 (restante operação) e 3 (gestão) ficaram por desenhar. Continuar apenas após revisão deste lote pelo responsável, conforme DEC-024.

## Aplicação pelo Claude

Após aprovação, reaproveitar o Bootstrap 5.3.8 e a fonte já existentes na compilação Vite (não carregar Bootstrap duas vezes). Aplicar apenas o desenho e os componentes às vistas reais, preservando os textos e contratos testados, permissões, estados e regras. O comportamento real continua a ser responsabilidade de `restaurante-core/`. Ver `docs/TELAS-PARA-DESENHO.md`, secção 5.
