# ADM — administração do sistema

Versão 0.2. Âmbito confirmado; especificação detalhada proposta segundo PR-12, PR-13, PR-15 e PR-20. Dados reais de hardware e identidade final dependem de validação externa.

Atualização de 11/12/2026: o [ADM básico está implementado](FASE-2-IMPLEMENTADA.md). O relatório distingue as funções disponíveis das configurações avançadas abaixo, que acompanham POS/ERP/MVL e equipamentos.

## Responsabilidade

Administrar pessoas, acessos, restaurante, terminais e configurações utilizadas pelas outras interfaces. Vendas pertencem ao POS; compras e inventário pertencem ao ERP. O ADM configura o funcionamento e dá visibilidade às alterações.

## Áreas previstas

| Área | Operações propostas | Condição de conclusão |
| --- | --- | --- |
| Utilizadores | Criar, ativar, desativar, recuperar acesso | Conta individual e histórico preservado |
| Perfis/permissões | Atribuir direitos e limites | Autorização efetiva no servidor |
| Restaurante | Dados do estabelecimento, salão e mesas | 20 mesas identificadas sem duplicação |
| Terminais | Identificar quatro caixas e dispositivos | Operação atribuída ao terminal correto |
| Auditoria | Filtrar ações por ator, alvo e data | Alterações e aprovações rastreáveis |
| Pagamentos | Ativar meios e parâmetros autorizados | Não confundir configuração com confirmação |
| KDS/impressão | Configurar destino e comportamento | Um KDS e impressão opcional coerentes |
| TVs | Gerir conteúdos, playlists e horários | Duas TVs independentes |
| QR | Configurar mesas e acesso ao menu | Pedido exige aprovação antes de cozinha |
| Operação técnica | Estado local, backups e futura sincronização | Informação de estado real, sem sucesso presumido |

## Primeira entrega ADM proposta

Login depende da Fundação Técnica. Depois: lista/formulário de utilizadores, perfis/permissões, mesas, terminais e consulta de auditoria. Configurações avançadas acompanham os módulos que as utilizam.

Fluxo: administrador entra → cria utilizador → atribui perfil e acessos → configura terminal/mesa → confirma → alteração é auditada. Não inventar operador real ou criar password fixa para demonstração.

## Alterações sensíveis

Proposta: apresentar consequência antes de desativar um terminal em utilização ou alterar direitos. Preservar identificadores históricos. Definir comportamento de sessões já abertas, último administrador e recuperação local em D-12/D-13.

A alteração do preço de catálogo não deve reescrever uma venda passada (CT-07). O comportamento para pedidos abertos precisa de decisão; não aplicar nova tarifa silenciosamente.

## TVs e equipamentos

Confirmado: cada TV é independente. Proposto: biblioteca de imagens/vídeos, playlist ordenada, duração, programação e opção de repetir a mesma playlist nas duas. Menu de preços usa o catálogo comum.

Pendente D-15: formatos, resolução, capacidade do navegador, dispositivo HDMI, armazenamento local e comportamento ao perder ligação. Alteração de conteúdo não deve interromper uma venda ou envio à cozinha. Configuração de impressora deve distinguir original e reimpressão.

Aceitação: AC-01, AC-02, AC-13 e AC-17. Dependências: D-04, D-12, D-13, D-15 e D-17.

## ADM-01 — Configuração inicial guiada

Pré-condição: aplicação instalada em ambiente de desenvolvimento/piloto com administrador criado por procedimento local. Não criar contas públicas nem senha padrão.

Passos: identificar estabelecimento → configurar fuso/moeda → registar salão/20 mesas → registar quatro terminais → criar utilizadores/perfis → registar KDS e TVs → validar meios de pagamento disponíveis → executar diagnóstico. Os passos são retomáveis e auditados; configuração incompleta não se apresenta como restaurante pronto.

Campos do estabelecimento: código, nome de apresentação, nome legal quando disponível, contacto, morada, moeda MZN, fuso Africa/Maputo e identificação fiscal quando validada. Ausência de dados fiscais não impede desenvolvimento, mas impede emissão fiscal real.

Mesa: código único, nome, salão, capacidade informativa, ativa, posição visual opcional. Não permitir apagar mesa com histórico; desativar após resolver atendimento ativo. Terminal: código, nome, tipo, estado e credencial do dispositivo. Não confiar apenas no IP ou num parâmetro enviado pelo cliente para identificar caixa.

## ADM-02 — Gestão de utilizadores

Lista com pesquisa, estado e perfis. Formulário: nome, identificador de login, contactos opcionais, perfis, concessões/restrições e terminais/locais permitidos. Mostrar direitos efetivos, incluindo a origem da concessão e negações que prevalecem.

Desativação: apresentar sessões/caixas ativos; exigir plano de transferência/fecho ou intervenção de gerente competente; revogar acesso e preservar operações anteriores. Não pode desativar o último administrador ativo nem remover todos os seus direitos de recuperação. Troca de função não altera autoria histórica.

## ADM-03 — Parâmetros e efeitos de alteração

| Parâmetro | Tipo/validação | Quem altera | Quando produz efeito |
| --- | --- | --- | --- |
| Nome e contacto de apresentação | Texto validado | Administrador | Novos ecrãs/documentos; histórico preserva snapshot |
| Fuso/moeda | Valores suportados | Administrador, antes da operação | Mudança após movimentos exige procedimento de migração |
| Meio de pagamento ativo | Booleano + conta recebedora | Administrador | Novos recebimentos; pendências anteriores continuam reconciliáveis |
| Preço | Decimal e vigência | Gerente/administrador | Novas linhas aceites; não altera histórico |
| Permissões | Ações/âmbito, sem referências inválidas | Administrador reautenticado | Próximo pedido; revoga acesso quando necessário |
| Faturação (DEC-026) | Nome legal, NUIT, morada, regime e taxas de IVA, autorização da AT | Administrador, com motivo e palavra-passe | Próximas faturas; as emitidas não mudam. A emissão real exige a referência da autorização |
| Gaveta do dinheiro | Impressora do caixa, contacto 2 ou 5 | Administrador | Próximos movimentos em dinheiro; ensaia-se com «Testar gaveta» |
| Impressão automática | Destino/formato ativo; cozinha, snack bar ou nenhum posto (uma impressora por posto) | Administrador | Próximos trabalhos; fila existente preservada |
| Posto de cada categoria (DEC-027) | Cozinha ou snack bar | Gerente ou stock, com palavra-passe | Próximos pedidos; os já enviados não mudam |
| Playlist e agenda | Manifesto válido por TV | Administrador | Publicação completa/horário de ativação |
| Prazos técnicos de sessão/alerta | Faixa permitida e unidade explícita | Administrador | Política versionada; não altera factos históricos |
| Stock mínimo | Produto/local, quantidade não negativa | Stock/gerente | Geração futura de alertas, sem compra automática |

Não disponibilizar editor livre de tabelas ou JSON como substituto de formulários de negócio. Campos não utilizados pela versão ficam ocultos ou claramente indisponíveis, nunca aparentam funcionalidade já implementada.

## ADM-04 — Auditoria e suporte

Consulta por intervalo, ator, tipo de ação, entidade/referência, terminal e resultado. Detalhe mostra antes/depois apenas nos campos permitidos, motivo e aprovação. Dados sensíveis são mascarados; passwords, tokens e conteúdos de sessão não são gravados.

Eventos mínimos: login relevante/falhas agregadas, mudança de perfil, recuperação, terminal revogado, preços, aprovações/rejeições, caixa, pagamentos/reembolsos, stock, produção, publicações e restauro. Separar erro técnico de trilho de negócio. Log técnico não substitui auditoria transacional.

Exportação de auditoria requer direito próprio/âmbito, identifica filtros e ator. Proposta: trilho sem edição pela interface; ações administrativas sobre arquivo/retensão passam por procedimento controlado. Retenção legal depende do dossier, não apagar pelo simples limite de disco.

## ADM-05 — Publicação nas duas TVs

Conteúdo: título, tipo imagem/vídeo/menu, ficheiro validado, duração, orientação, estado e checksum. Playlist: lista ordenada, duração por item, repetição, agenda e TV de destino. TV 01 e TV 02 têm identificadores/credenciais próprios.

Upload valida tamanho/tipo real; ficheiros ficam fora de execução de código. Gerar pré-visualização; apenas conteúdos aprovados/ativos entram no manifesto. Publicar nova versão só após todos os assets estarem disponíveis. TV confirma versão recebida e reproduz versão ativa; «ligada» depende de sinal recente, não apenas de cadastro ativo.

Sobreposição de agendas na mesma TV é recusada na proposta inicial, em vez de prioridade oculta. Ausência de agenda usa playlist padrão. Se perder servidor, leitor mantém último conteúdo validado e mostra estado técnico apenas na gestão; preços potencialmente antigos têm política de expiração a validar no equipamento/piloto.

Menu dinâmico guarda versão do catálogo usado. Confirmar que mudança de preço chega à TV e que indisponibilidade não expõe preço errado sem sinalização de gestão. Vídeos/promos nunca contêm dados pessoais de clientes.

Atualização 19/12/2026 (DEV-B): implementado em software em ADM › TVs (DEC-021); funcionamento, limites e ficha de ensaio em [DEV-B-TVS.md](DEV-B-TVS.md).

## ADM-06 — Estado operacional

Painel discreto: servidor, base de dados, espaço, fila de impressão, último backup verificável, resultado de restauro de ensaio, dispositivos e erros pendentes. «Backup efetuado» exige evidência de ficheiro válido e verificação; não apenas tarefa agendada.

Atualização 21/12/2026 (OPS-A): o ADM › Diagnóstico mostra a última cópia completa e incremental verificadas, as tentativas falhadas, o último ensaio de restauro (resultado, tempo, perda, responsável), a pasta e o espaço livre, e alertas: sem cópia há mais de 26 h, incremental há mais de 30 min, mesmo disco do servidor, ensaio em falta, falhado ou com mais de 30 dias. Não arranca cópias nem restauros; o ensaio é um comando no servidor com reautenticação ([OPS-A-COPIAS-E-RESTAURO.md](OPS-A-COPIAS-E-RESTAURO.md)).

Na fase sem cloud, não apresentar botão de sincronização funcional nem contador fictício. Reservar apenas documentação da evolução. Ações de restauro, exportação sensível e revogação de dispositivos requerem competência, reautenticação e confirmação do alvo real.
