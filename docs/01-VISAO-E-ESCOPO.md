# Visão e âmbito

Versão 0.2. Base confirmada; fronteiras e políticas complementares propostas para revisão. Especificação completa de referência nos documentos 00–20, com validações externas separadas.

## Objetivo

Construir um sistema próprio que concentre atendimento, vendas e gestão do restaurante, permitindo que os funcionários operem com simplicidade e a gerência acompanhe o negócio a partir dos mesmos dados.

O produto combina quatro interfaces: POS para operação, ERP para gestão, ADM para administração e MVL para funcionários e clientes. Produtos, mesas, utilizadores, pedidos e regras são partilhados. KDS e TVs são superfícies específicas ligadas a esse núcleo.

## Contexto confirmado

- Instalação nova num restaurante, sem migração de sistema anterior.
- Um salão, 20 mesas, quatro caixas, um KDS e duas TVs independentes.
- Servidor local e MySQL; POS deve operar sem Internet pela rede local.
- Laravel 13/PHP 8.3+, Blade, Bootstrap e JavaScript.
- Português, preços em MZN e apresentação de horários de Maputo.
- Lançamento incremental, começando pela Fundação Técnica depois da documentação.

## Utilizadores e necessidades

| Público | Necessidade principal |
| --- | --- |
| Caixa | Registar vendas, pagamentos e movimentos do seu caixa |
| Garçom | Atender mesas, enviar pedidos e acompanhar preparação |
| Cozinha | Receber pedidos claros e atualizar preparação |
| Stock | Registar entradas, transferências, contagens e necessidades |
| Financeiro | Acompanhar recebimentos, despesas e valores por receber |
| Gerente | Aprovar exceções e acompanhar a operação |
| Administrador | Configurar utilizadores, acessos e funcionamento |
| Cliente | Consultar menu, pedir e chamar atendimento pelo telemóvel |

Estas necessidades não concedem automaticamente todas as permissões; ver a matriz de acessos.

## Âmbito do produto completo

POS: venda direta, mesas, takeaway, delivery, pagamentos, caixa, KDS, comprovativos e impressão. ERP: catálogo, clientes, fornecedores, compras, inventário, receitas, produção, vendas B2B, finanças e relatórios. ADM: acessos, configurações, auditoria, dispositivos e conteúdo das TVs. MVL: atendimento de staff e menu/pedidos QR de clientes.

Não confundir este âmbito com a primeira entrega: o primeiro resultado funcional é uma fundação utilizável, seguida do ADM básico. A primeira entrega comercial do POS será uma venda direta completa com caixa e pagamentos, após especificar as suas regras.

## Evolução futura preservada

Sincronização cloud, integração automática de pagamentos, PWA mais robusta, multi-filial, automações e análise avançada. Não há compromisso de implementar tudo numa única versão. Integrações com Primavera/Odoo não são requisito atual.

## Critérios de sucesso propostos

- Uma operação aparece de forma coerente nas interfaces autorizadas sem redigitação.
- Uma tentativa repetida não cria uma segunda cobrança, venda ou consumo.
- Quatro caixas trabalham sobre o mesmo restaurante sem perder alterações.
- Uma falha de Internet não interrompe as operações locais previstas.
- Aprovações, pagamentos e movimentos de stock podem ser rastreados.
- Cada entrega é demonstrável num processo completo e com testes relevantes.

Tempos de resposta, metas de disponibilidade, volume de catálogo e número de utilizadores simultâneos precisam de valores antes dos testes de capacidade; ver D-17.

Os valores de ensaio já estão propostos em [16](16-OPERACAO-SEGURANCA-E-RECUPERACAO.md); a dimensão real deve validá-los antes de produção.

## Fronteira entre produto e primeira versão utilizável

| Marco | O que entrega | O que não declara pronto |
| --- | --- | --- |
| Documentação 0.2 | Regras, propostas, fluxos, dados, contratos e plano de testes | Aplicação, homologação ou conformidade fiscal |
| Fundação Técnica | Ambiente, identidade, acessos e base comum | Venda real ou inventário operacional |
| ADM básico | Pessoas, mesas, terminais e auditoria | TVs/integrações completas |
| POS venda direta | Ciclo de venda interna, caixa e pagamentos no âmbito validado | Todos os canais e emissão fiscal sem validação |
| Restaurante integrado | Mesas/KDS e consumo de ingredientes após ERP stock/produção | Cloud e multi-filial |
| ERP/MVL completos no âmbito | Gestão e canais móveis definidos neste PRD | Contabilidade estatutária, IA ou integrações futuras |

## Não objetivos da primeira implantação

Sem aplicação nativa separada para cada interface, sem microserviços por módulo, sem base própria por caixa e sem dependência cloud a cada venda. O funcionamento local exige rede/servidor; operação totalmente autónoma por terminal desconectado não está incluída.

Sem contabilidade formal presumida, certificação fiscal presumida, aquisição de equipamentos automática ou suporte universal de impressoras. Integrações futuras só entram após contratos, testes e escopo explícitos.

## Gestão de âmbito

Mudança de regra confirmada exige registo de decisão, análise de impacto e atualização dos cenários. Funcionalidade nova deve indicar público, problema, processo completo, dependências e prioridade. Não crescer o MVP apenas porque um campo ou menu foi mencionado num exemplo.

Qualidade alvo: operador consegue concluir o processo, gerente entende exceções e histórico, e os totais podem ser reconciliados. A escolha de uma interface bonita não substitui essas condições; a experiência é validada junto dos fluxos.
