# Validações fiscais, físicas e operacionais

Versão 0.2 · Dossier de recolha de evidência. Completa o procedimento de validação, sem inventar resultados. Não contém aconselhamento fiscal nem certificação de equipamentos.

## O que esta especificação consegue e não consegue fechar

Podemos definir comportamento, contratos, estados e testes. Não podemos concluir a conformidade fiscal de um sistema ainda não implementado, identificar modelos de hardware não fornecidos nem comprovar desempenho sem ensaio. Estes pontos têm dono, evidência exigida e condição de saída abaixo.

## Dossier fiscal — D-16 / PR-16

| Questão | Evidência necessária | Responsável a designar | Condição de saída |
| --- | --- | --- | --- |
| Entidade e enquadramento | Dados legais reais, atividade e enquadramento aplicável | Responsável do restaurante/contabilista | Perfil da entidade validado |
| Tipos de documento | Documentos exigidos por operação/canal e diferenças entre pré-conta, recibo e fiscal | Contabilista + fonte oficial vigente | Lista de tipos/campos/regras aprovada |
| Impostos | Taxas, isenções, incidência, preços inclusivos/exclusivos | Especialista fiscal + fonte oficial | Configuração versionada com base documentada |
| Numeração/séries | Requisitos de sequência, anulação, duplicados e operação local | Especialista + autoridade/fornecedor aplicável | Algoritmo e exceções testáveis |
| Cálculo | Método e momento de arredondamento; descontos, sinais e devoluções | Especialista fiscal | Casos numéricos de referência aceites |
| Certificação/comunicação | Obrigatoriedade e procedimento que realmente se aplicam à entidade/software | Fonte oficial e eventual fornecedor habilitado | Evidência escrita; não mera hipótese da conversa |
| Crédito/B2B | Tratamento de sinais, entregas parciais e documentos de correção | Contabilista | Matriz de evento→documento validada |
| Retenção/exportação | Categorias de documento, prazos e formato exigido | Responsável legal/contabilista | Política implementável sem prazo inventado |
| Falha de Internet | Procedimento fiscal permitido para operação local | Fonte oficial/especialista | Modo de contingência documentado e ensaiado |

Registar em cada evidência: título/fonte, URL ou documento, data de consulta, jurisdição, versão/entrada em vigor, responsável, decisão e casos afetados. Uma pesquisa futura deve privilegiar fontes oficiais e comparar vigência; não usar títulos de conversas antigas como prova legal.

Atualização 22/12/2026 (DEC-026): o software já emite faturas e notas de crédito; o que cada linha acima exige continua por confirmar com o contabilista e a AT. O que se leu, com as fontes, está em [FATURACAO.md](FATURACAO.md) e o rascunho do pedido de autorização em [MEMORIA-DESCRITIVA-FATURACAO.md](MEMORIA-DESCRITIVA-FATURACAO.md).

Até este gate ser satisfeito: documentos de ensaio claramente identificados; emissão fiscal real desativada. O sistema pode ter referências internas de pedido/venda, mas não deve apresentá-las como número fiscal certificado. Não assumir que software de gestão operacional dispensa validação fiscal.

## Inventário de equipamento — D-15 / PR-15

| Equipamento conhecido | Quantidade | Informação ainda a recolher | Ensaio mínimo |
| --- | --- | --- | --- |
| Servidor local | 1 previsto | CPU, RAM, disco, SO, energia/UPS, rede, suporte | Carga, disco, reinício e restauro |
| Terminal POS | 4 | SO/browser, resolução, toque, USB/rede, impressora/gaveta | Venda, aprovação, impressão, reconexão |
| KDS | 1 | Resolução, toque/teclado, som, browser, rede | Novo pedido, alerta, parcelas e perda de ligação |
| TV | 2 | Modelo/firmware, browser, codecs, orientação, dispositivo HDMI se necessário | Imagem/vídeo/menu, agenda e cache local |
| Impressora de recibos | Por confirmar | Modelo, largura, protocolo, ligação, driver | Acentos, MZN, corte, estado, repetição e falha |
| Impressoras da cozinha e do snack bar | O responsável tem impressora (DEC-027); quantidade por confirmar | Modelo, papel, som/protocolo e destino | Pedido novo/alterado/cancelado e reimpressão |
| Gaveta | Por confirmar | Interface física e ligação à impressora (contacto 2 ou 5) | Abre em cada movimento em dinheiro; à mão só com autorização e auditoria (software em DEC-026) |
| Telemóveis/tablets staff | Existem (DEC-027); modelos por anotar | SO/browser, Wi-Fi, bateria e gestão | Login, pedido, toque e reconexão |
| Rede de clientes | 1 lógica prevista | Isolamento, DNS, HTTPS e alcance permitido | QR com/sem Internet sem acesso a ADM/MySQL — ficha MVL-06 em [FASE-5-MVL-D-PWA-REDE.md](FASE-5-MVL-D-PWA-REDE.md), por preencher; HTTPS por domínio próprio (DEC-019) por instalar |

Não instalar drivers desconhecidos nem afirmar suporte universal a USB/Bluetooth/ESC-POS. Um protocolo provável é hipótese até testar modelo/firmware. Serviço local deve poder diagnosticar falha sem expor acesso irrestrito ao computador.

## Matriz de ensaio físico

Para cada modelo: data, firmware/driver/browser, ligação, operador, conteúdo, resultado, limitações, fotografia/evidência e versão do software. Estados: não ensaiado, compatível com limitações, compatível no cenário ensaiado ou incompatível. «Compatível» não significa todos os formatos/condições possíveis.

Atualização 15/12/2026 (DEV-A): a fila e o serviço de impressão existem no software; a ficha de ensaio por modelo está em [DEV-A-IMPRESSAO.md](DEV-A-IMPRESSAO.md).

Atualização 19/12/2026 (DEV-B): o leitor das TVs, as playlists, os horários e a publicação por TV existem no software, verificados só no Chromium. A ficha de ensaio por TV (browser, codecs, ecrã inteiro, reinício sem servidor, hora, preços) está em [DEV-B-TVS.md](DEV-B-TVS.md).

Impressão: texto português, caracteres especiais, itens longos, extras, cancelamento, 80/58 mm conforme modelo real, corte, fim de papel, desconexão e resultado indeterminado. Medir nova impressão versus reimpressão e verificar ausência de segunda venda.

TVs: duas agendas distintas, publicação interrompida, vídeo sem Internet, reinício do leitor, horário local, preço atualizado e expiração do conteúdo. Sem suporte adequado, documentar necessidade de leitor externo antes de compra/instalação.

## Operação e responsáveis — D-17

Preencher antes do piloto: gerente responsável por autorizações; responsável de stock; financeiro/reconciliação; administrador técnico; backup/chaves; suporte de rede/energia; aprovador de entrada em operação. Não preencher com pessoas inventadas. Decidido em DEC-026: o administrador é o responsável técnico, das cópias e chaves, do restauro e da entrada em operação; escrever o nome na ficha quando a conta real existir. As autorizações de caixa continuam no gerente.

Atualização 21/12/2026 (OPS-A): as cópias e o ensaio de restauro existem no software. Antes do piloto: nomear o operador de backup, o custodiante de chaves (guarda a APP_KEY) e o aprovador de restauro; escolher o disco externo; fazer e registar o primeiro ensaio no servidor (ficha em [OPS-A-COPIAS-E-RESTAURO.md](OPS-A-COPIAS-E-RESTAURO.md)).

Recolher volume de produtos, pedidos/dia, picos simultâneos, tamanho de ficheiros/retensão, horários/turnos e duração aceitável de interrupção. Comparar com metas de ensaio do documento 16. Recurso insuficiente resulta em ajuste de arquitetura/equipamento ou escopo, não em promessa verbal.

## Registo de risco e resposta

| Risco | Sinal observável | Resposta prevista | Gate afetado |
| --- | --- | --- | --- |
| Confirmar digital sem entrada real | Evidência ausente/duplicada | Pendente/divergência; reconciliação autorizada | Pagamentos |
| Dupla operação após timeout | Mesma intenção enviada duas vezes | Idempotência durável e consulta de resultado | Integridade |
| Consumo duplicado | Venda e produção lançam mesmos ingredientes | Origem única e estratégia por tipo de produto | Stock |
| Produto vencido tratado como disponível | Lote bloqueado selecionado | Recusar; falta não desbloqueia validade | Inventário |
| Exposição de conta pelo QR | Link acessa outro cliente/atendimento | Sessão restrita e revogação no encerramento | MVL |
| Fiscalidade presumida | Documentos emitidos sem perfil validado | Emissão real bloqueada até gate fiscal | Piloto comercial |
| Restauro incompleto | Cópia existe mas não restaura | Ensaio isolado e reconciliação antes do GO | Continuidade |
| Hardware sem suporte | Falha de formato/codec/ligação | Matriz de compatibilidade e alternativa ensaiada | Dispositivos |

## Fontes técnicas consultadas nesta redação

Referências oficiais consultadas em 09/12/2026; sustentam mecanismos do framework/base de dados, não as políticas comerciais propostas.

- [Laravel 13 — Authentication](https://laravel.com/php/docs/13.x/authentication): autenticação por sessão e gestão de login/logout.
- [Laravel 13 — Authorization](https://laravel.com/php/docs/13.x/authorization): Gates/Policies para autorizar ações.
- [Laravel 13 — Database](https://laravel.com/php/docs/13.x/database): transações e tratamento de deadlocks.
- [MySQL 8.4 — DECIMAL/NUMERIC](https://dev.mysql.com/doc/refman/8.4/en/fixed-point-types.html): tipos decimais exatos para valores monetários.

As escolhas de limites, método de custeio, metas e workflows são propostas do projeto. Nenhuma fonte acima aprova PR comerciais nem comprova conformidade fiscal moçambicana.
