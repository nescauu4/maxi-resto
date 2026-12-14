# Contexto consolidado

> Referência histórica da recuperação inicial. A documentação de trabalho atual começa em [00-INDICE.md](00-INDICE.md); as regras mantêm os identificadores originais no catálogo atual. Este ficheiro preserva a origem das decisões e não controla o estado da fase atual.

Fonte: conversa «Sistema Restaurante Integração Primavera», ID `6a83212c-3514-83ea-8460-3c810c8152a5`, e pedido atual de continuidade no Work. Consolidação em 09/12/2026.

## Como interpretar o histórico

Foram recuperados os 83 turnos textuais disponibilizados pela ferramenta, guardados em `referencia/conversa-original.json`. Alguns turnos só contêm o pedido do utilizador. Imagens, apresentações e ficheiros Markdown anteriormente ligados por `sandbox:` não vieram incorporados; não foram revistos nem se presume o seu conteúdo integral.

As decisões explícitas mais recentes prevalecem. O título antigo menciona Primavera, mas a Etapa 1 do PRD confirmou instalação nova, sem sistema anterior. Integração/migração de Primavera, PSSST, Odoo e SQL Server não faz parte da primeira entrega. Discussões sobre os supermercados pertencem ao histórico, não ao âmbito atual do restaurante.

## Produto e instalação

| Interface | Responsabilidade |
| --- | --- |
| POS | Venda direta, mesas, takeaway, delivery, caixa, pagamentos e ligação ao KDS |
| ERP | Compras, fornecedores, clientes, vendas/B2B, inventário, produção, finanças e relatórios |
| ADM | Utilizadores, permissões, configurações, terminais, dispositivos, TVs e auditoria |
| MVL Staff | Mesas, pedidos, aprovação de pedidos QR e atendimento móvel |
| MVL Cliente | Menu QR, pedidos, acompanhamento, chamada do garçom e pedido de conta |

MVL é uma interface com duas experiências. A primeira instalação tem um restaurante, um salão com 20 mesas, quatro terminais POS, um KDS único e duas TVs totalmente independentes. Lançamento progressivo por módulos aprovados.

Stack acordada: Laravel 13/PHP 8.3+, MySQL, Blade, Bootstrap 5 e JavaScript. Monólito modular com lógica e dados partilhados. Operação local desde a primeira versão do POS; sincronização cloud futura.

Interface branca, minimalista, em português, com preços em MZN. POS com categorias à esquerda, produtos ao centro e carrinho à direita. Evitar poluição visual. A marca «NezTech ERP» foi rejeitada; não usar como nome do produto.

## Regras operacionais confirmadas

| ID | Regra | Origem |
| --- | --- | --- |
| OP-01 | As 20 mesas pertencem a um único salão. | PRD Etapa 2 |
| OP-02 | Pedido QR exige confirmação do garçom ou caixa antes de chegar à cozinha. | PRD Etapa 2 |
| OP-03 | Cliente pode chamar o garçom pelo telemóvel. | PRD Etapa 2 |
| OP-04 | KDS único, com impressão automática configurável. | PRD Etapa 2 |
| OP-05 | Cada TV tem conteúdo e configuração independentes. | PRD Etapa 2 |
| OP-06 | Divisão de conta deve permitir os dois métodos mencionados no formulário. As opções não estão visíveis no texto recuperado; confirmar a definição antes de implementar. | PRD Etapa 2 |
| PG-01 | Dinheiro, M-Pesa, e-Mola e cartão na primeira versão. | PRD Etapa 3 |
| PG-02 | M-Pesa/e-Mola com confirmação manual inicialmente; API futura. | PRD Etapa 3 |
| PG-03 | Pagamentos mistos e parciais; manter saldo por liquidar. | PRD Etapa 3 |
| PG-04 | Identificar terminal e operador em cada operação de caixa. | PRD Etapa 3 |
| PG-05 | Abertura e fecho de caixa só com autorização do gerente. | PRD Etapa 3 |
| PG-06 | Na primeira versão, pagamentos concluídos apenas no caixa. | PRD Etapa 3, prevalece sobre possibilidades da Etapa 2 |
| PG-07 | Só gerente ou administrador pode aplicar descontos ou alterar preços. | PRD Etapa 3 |
| PG-08 | Cancelamentos e devoluções exigem aprovação do gerente e motivo. | PRD Etapa 3 |
| PG-09 | Pagamento digital registado durante falha de Internet fica pendente de verificação. | PRD Etapa 3 |
| PG-10 | Pretende-se recibo e documentos fiscais; requisitos fiscais e emissão real ainda por validar. | PRD Etapa 3 |

## Inventário, compras e produção confirmados

| ID | Regra | Origem |
| --- | --- | --- |
| ST-01 | Controlar produtos, ingredientes, bebidas, embalagens e materiais. | PRD Etapa 4 |
| ST-02 | Separar armazém, cozinha, bar e câmaras. | PRD Etapa 4 |
| ST-03 | Receitas com composição, quantidades, unidades, perdas e custos. | PRD Etapa 4 |
| ST-04 | Descontar ingredientes quando preparação/produção é confirmada. | PRD Etapa 4 |
| ST-05 | Produção sob pedido e programada. | PRD Etapa 4 |
| ST-06 | Stock insuficiente gera aviso; exceção autorizada pelo gerente. | PRD Etapa 4 |
| ST-07 | Lotes, validade e alertas de vencimento. | PRD Etapa 4 |
| ST-08 | Pedido de compra → aprovação do gerente → receção. | PRD Etapa 4 |
| ST-09 | Desperdícios e ajustes exigem motivo e aprovação do gerente. | PRD Etapa 4 |
| ST-10 | Inventário físico: contagem, comparação, diferenças e aprovação dos ajustes. | PRD Etapa 4 |

Salvaguardas técnicas do planeamento: não consumir duas vezes os mesmos ingredientes; distinguir reserva de consumo; não repetir no financeiro uma venda já registada. Um catálogo de produtos e preços alimenta POS, ERP, MVL e TVs.

## Acessos e funcionalidades previstas

Perfis previstos: administrador, gerente, caixa, garçom, cozinha, stock e financeiro. Permissões por perfil e por utilizador, verificadas no servidor. Aprovações devem identificar quem autorizou e a operação autorizada.

ADM básico: utilizadores, perfis, permissões, auditoria, mesas e terminais. As áreas de TVs, pagamentos, impressão, backups e sincronização acompanham as entregas correspondentes.

ERP futuro: gestão comercial; inventário/compras; produção; B2B/finanças; dashboard/relatórios. B2B inclui a intenção de gerir cotações e encomendas por volume, como 1.000 pães ou 200 hambúrgueres. Exemplos históricos de sinais, crédito e entregas não constituem regras fechadas.

MVL Staff: login, mesas, pedidos, estados, aprovar/rejeitar QR, receber chamadas, transferências conforme permissão e encaminhar conta. MVL Cliente: imagens, categorias, pesquisa, quantidades, extras, observações, carrinho e acompanhamento. PWA e notificações serão detalhadas nessa fase.

TVs: menus/preços, imagens, vídeos, playlists, duração e programação; possibilidade de mostrar o mesmo conteúdo. Hardware: impressoras, gaveta, tablets e TVs, com ligação local a validar quando forem implementados. Modelos e capacidades reais continuam por verificar.

## Decisões pendentes

- Método de valorização/custeio de stock.
- Ligação de encomendas B2B à produção, regras de sinais, crédito e entregas; não foram encontradas respostas à Etapa 5.
- Fecho das configurações, relatórios e requisitos da Etapa 6; não foram encontradas respostas completas.
- Métodos exatos de divisão de conta (OP-06).
- Viabilidade e acesso seguro do QR de clientes sem Internet pela rede local.
- Compatibilidade dos equipamentos e serviço local de impressão.
- Requisitos fiscais aplicáveis antes de emitir documentos reais.
- Mecanismo de sincronização, resolução de conflitos e infraestrutura cloud.

Estas pendências não impedem preparar o ambiente, autenticação e núcleo partilhado. Não preencher lacunas com regras inventadas.
