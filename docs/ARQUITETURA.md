# Arquitetura inicial

Estado: stack e modelo local partilhado mantidos. A fase 1 foi autorizada em DEC-007 e implementada; ver [entrega e limites](FASE-1-IMPLEMENTADA.md). Estruturas de módulos futuros continuam propostas até à respetiva implementação.

## Decisões acordadas

Um projeto Laravel e uma base operacional MySQL. POS, ERP, ADM e MVL são interfaces do mesmo sistema. O servidor local é a fonte operacional principal; a perda de Internet não deve impedir vendas enquanto servidor e rede local estiverem disponíveis. Falha da LAN ou do servidor é um cenário distinto, ainda sem solução offline por terminal.

```text
POS (4)    ADM    ERP    MVL Staff/Cliente    KDS    TVs (2)
   \        |     |             |             |       /
              Laravel no servidor local
           Autenticação e regras partilhadas
                        MySQL
                          |
                Sincronização cloud futura
```

## Proposta de organização para a implementação

Usar a estrutura oficial do Laravel em `restaurante-core/`. Separar interfaces em controllers, rotas e views; concentrar operações reutilizáveis em ações por domínio. Não criar quatro backends nem pacotes modulares desnecessários.

```text
restaurante-core/
  app/
    Actions/Identity/           # utilizadores e acessos
    Actions/Catalog/            # produtos e categorias
    Actions/Restaurant/         # mesas e terminais
    Http/Controllers/{Adm,Pos,Erp,Mvl}/
    Models/
    Policies/
  resources/views/{auth,adm,pos,erp,mvl,components}/
  routes/                      # web.php e rotas das interfaces quando existirem
  database/{migrations,seeders,factories}/
  tests/{Feature,Unit}/
```

Esta árvore orienta a organização: Identity, modelos partilhados e controllers/views de autenticação e entrada ADM já existem. Criar os restantes diretórios conforme forem usados. Modelos partilhados não devem ser copiados para cada interface. Os contratos propostos no documento 15 chamam as mesmas ações e seguem a especificação detalhada do POS; só implementá-los na entrega correspondente.

## Dados da Fundação Técnica

Modelo inicial a implementar: restaurante/estabelecimento, utilizadores, perfis, permissões, atribuições por utilizador, categorias, produtos, salão, mesas, terminais e auditoria. Preparar associação dos dados ao estabelecimento sem desenvolver já uma plataforma multiempresa.

Usar integridade referencial, códigos únicos no estabelecimento e migrations reversíveis quando possível. Preços em decimal exato; regras de arredondamento fiscal ficam para a especificação de vendas. Datas de apresentação em Africa/Maputo e armazenamento coerente documentado. Identificadores públicos não sequenciais são uma opção a avaliar; não equivalem a sincronização implementada.

Bootstrap, JavaScript, fontes e ícones necessários à operação devem ser servidos localmente, sem CDN obrigatória. Assets compilados também precisam funcionar sem Internet.

## Segurança e consistência desde a primeira entrega

- Autenticação por sessão para Blade, proteção CSRF, regeneração de sessão, limitação de tentativas, hash de passwords e logout com invalidação.
- Sem registo público de staff; primeiro administrador criado por procedimento local com credencial definida pelo responsável, sem password padrão.
- Policies/Gates no servidor; negar ações sem permissão. Definir precedência das permissões individuais antes de implementar.
- Auditoria com ator, ação, alvo, data e contexto relevante, sem passwords, tokens ou dados sensíveis desnecessários.
- Futuras operações de pagamentos, caixa e stock precisam de transações, controlo de concorrência e idempotência. Aprovação deve ser validada no momento da operação.
- Configuração sensível no `.env`, utilizador MySQL próprio para desenvolvimento e base de testes separada.

Sincronização cloud, Reverb, filas adicionais, serviço de impressão e integrações serão escolhidos nas entregas em que forem necessários.

## Contrato arquitetural da versão 0.2

Uma interface chama uma ação; a ação coordena validação, autorização, transação e eventos. Models representam persistência/relacionamentos, não quatro implementações paralelas da mesma regra. Policies verificam quem pode agir; ações verificam também se o estado de negócio permite a operação.

```text
Controller / Form Request
        ↓
Policy + contexto autenticado
        ↓
Action de negócio partilhada
        ↓
Transação MySQL + auditoria + evento local
        ↓
Resposta canónica e efeitos pós-commit
```

Domínios propostos: Identity, Catalog, Restaurant, Sales, Cash, Payments, Inventory, Purchasing, Production, B2B, Finance e Devices. Não criar um pacote externo para cada um. Introduzir diretórios/ações quando a entrega precisar.

Exemplos de ações futuras: OpenCashSession, ConfirmSale, ConfirmPayment, StartPreparation, ReceiveGoods, AllocateCustomerCredit. A mesma ação serve POS e clientes autorizados internos; MVL Cliente chama apenas o subconjunto restrito, nunca ações financeiras de staff.

## Consistência e serviços auxiliares

MySQL operacional é fonte de verdade. Efeitos críticos e auditoria ficam na mesma transação. Eventos locais persistidos asseguram recuperação de notificações/impressão após commit; consumidores idempotentes não repetem efeitos que o produtor já aplicou. Não chamar impressora ou operador externo mantendo locks de base de dados.

Não são necessários Redis, WebSockets ou múltiplos serviços para iniciar autenticação/ADM. Na fase KDS, escolher transporte com medição real; polling pode cumprir o contrato se respeitar as metas. Reverb continua opção prevista, não dependência instalada por esta documentação.

Backend valida montantes, permissões e estados; frontend só apresenta rascunho e estado recebido. Usar números decimais exatos e biblioteca/arithmetic decimal adequada ao implementar. Não confiar em arredondamento de JavaScript para cobrança.

## Testabilidade e fronteiras

Separar cálculo puro de efeitos persistidos permite testar arredondamentos/quantidades e executar integração em MySQL para locks/constraints. Teste SQLite não comprova concorrência ou integridade equivalente de MySQL. Testes de interfaces verificam autenticação, autorização e contrato, não apenas HTML presente.

Não criar API pública de terceiros, multi-tenancy comercial ou sincronização bidirecional nesta fundação. O estabelecimento explícito prepara limites de dados, mas não declara multi-filial pronta.

## Referências técnicas

Laravel fornece mecanismos de [autenticação](https://laravel.com/php/docs/13.x/authentication), [autorização](https://laravel.com/php/docs/13.x/authorization) e [transações](https://laravel.com/php/docs/13.x/database). MySQL documenta [DECIMAL como representação exata](https://dev.mysql.com/doc/refman/8.4/en/fixed-point-types.html). Esses mecanismos apoiam o desenho; regras comerciais e escolhas PR continuam específicas do projeto.
