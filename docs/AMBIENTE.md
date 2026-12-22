# Ambiente de desenvolvimento

Atualizado em **11/12/2026**, Windows x64, PowerShell, Africa/Maputo.

## Ferramentas verificadas

| Componente | Versão / localização |
| --- | --- |
| PHP | 8.4.28 NTS x64, `.tools/php/php.exe` |
| Composer | 2.11.4, `.tools/composer.phar` |
| Laravel framework | 13.46.0, criado a partir do skeleton oficial 13.11.0 |
| MySQL Community | 8.4.13, `.tools/mysql-8.4.13-winx64/` |
| Node / npm | 24.19.0 / 11.17.0 |
| Vite | 8.4.2 |
| Git | 2.55.0.windows.3 |

PHP, Composer e MySQL foram instalados de forma portátil neste projeto. As ferramentas globais e o PATH permanente não foram alterados. PHP tem as extensões necessárias, incluindo pdo_mysql, mbstring, curl, openssl, intl, fileinfo e zip; `composer check-platform-reqs` passou.

Referências utilizadas: [requisitos Laravel 13](https://laravel.com/php/docs/deployment), [distribuição PHP para Windows](https://www.php.net/downloads.php?os=windows), [verificação do instalador Composer](https://getcomposer.org/doc/faqs/how-to-install-composer-programmatically.md), [MySQL Community 8.4](https://dev.mysql.com/downloads/mysql/8.4.html?os=3) e [inicialização de dados MySQL](https://dev.mysql.com/doc/refman/8.4/en/data-directory-initialization.html).

## Configuração local

- MySQL escuta apenas em `127.0.0.1:3307`; MySQL X está desativado.
- Base `restaurante`, utilizador `restaurante_dev`.
- Base `restaurante_test`, utilizador `restaurante_test`, sem acesso à base de desenvolvimento.
- Credenciais aleatórias em `restaurante-core/.env`, `.env.testing` e `.tools/mysql-private.json`; todos ignorados pelo Git.
- Cada ambiente tem a própria APP_KEY. Não regenerar uma chave de instalação já utilizada sem planeamento.
- APP_DEBUG=false; sessões encriptadas e persistidas em MySQL; CSRF ativo; cookies HttpOnly/SameSite.
- Datas armazenadas em UTC; fuso de apresentação Africa/Maputo; idioma pt; moeda MZN.
- Sem serviço Windows permanente. Arranque explícito dos processos locais.
- Aplicação de desenvolvimento em `127.0.0.1:8000`, sem exposição à LAN ou Internet. A implantação no servidor do restaurante e HTTPS pertencem à preparação do piloto.

## Comandos a partir da raiz

```powershell
# Reproduzir dependências e preparar o ambiente sem substituir dados existentes
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\preparar-local.ps1

# Criar primeiro administrador: perguntas interativas; palavra-passe oculta
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\criar-administrador.ps1

# Arrancar aplicação e MySQL
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\iniciar-local.ps1

# Apenas MySQL
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\iniciar-local.ps1 -SoBaseDeDados

# Diagnóstico e testes
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\verificar-ambiente.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\testar.ps1
```

O parâmetro ExecutionPolicy vale apenas para esse processo; não muda a política permanente do Windows. O instalador verifica SHA-256 do PHP, SHA-384 do instalador Composer e o checksum MD5 publicado do arquivo MySQL, obtidos por HTTPS. Downloads antigos podem passar a arquivos do fornecedor; nesse caso atualizar URL/hash após verificação, sem ignorar a verificação.

## Recuperação de acesso

Na pasta `restaurante-core/`:

```powershell
& ..\.tools\php\php.exe artisan restaurant:recover NOME_DO_UTILIZADOR
```

Executar no terminal local pelo responsável pela manutenção. O comando pede motivo e confirmação, revoga sessões, inutiliza a palavra-passe anterior e apresenta uma única vez um segredo aleatório válido por 30 minutos. Entrar com esse segredo exige criar nova palavra-passe. Um segundo uso é recusado mesmo antes da troca. Não executar com transcrição do terminal ativa, nem colocar o segredo em documentação.

A aplicação também tem ação interna de recuperação para administrador autenticado, com reautenticação e motivo. A interface de gestão de funcionários será construída no ADM básico.

## Dados demonstrativos opcionais

```powershell
cd restaurante-core
& ..\.tools\php\php.exe artisan db:seed --class=DemoSeeder
```

Cria estabelecimento DEMO, um salão, 20 mesas, quatro POS, um KDS e duas TVs, de forma repetível. Dispositivos permanecem inativos, sem credenciais nem ligação a equipamentos. Não cria empregados ou palavras-passe. Não foi aplicado à base de desenvolvimento nesta entrega; foi validado na base de testes. Para uma instalação demonstrativa sem contas, criar o primeiro administrador com `restaurant:admin --establishment=DEMO`.

## Atualização ADM básico — 11/12/2026

A fase 2 acrescentou uma migration de campos administrativos e versão dos cadastros, 18 testes e ecrãs de gestão. Resultado dessa entrega: **51 testes / 289 asserções em MySQL**. Acesso em `/adm`, conforme as permissões. [Entrega e limites](FASE-2-IMPLEMENTADA.md).

Foi acrescentada a dependência de desenvolvimento Laravel Boost 2.11.1; as suas funcionalidades web/logs do navegador estão desativadas por defeito. O arranque continua sem dependência de Internet ou deste assistente.

## Resultados observados na fase 1

- Criação inicial das quatro migrations em MySQL e repetição sem alterações.
- Seed de sete perfis e catálogo de direitos; sem contas predefinidas.
- **33 testes passaram, 140 asserções** em `restaurante_test`.
- Testes recusam SQLite, base sem sufixo `_test` ou DB_URL; proteção antes de executar as migrations de teste.
- Build Vite concluído; CSS/JS em `public/build/`, sem CDN operacional.
- Templates Blade compilados; ecrã de login devolve HTTP 200 e foi verificado no navegador.
- Instalador repetido com base existente: preservou configuração e dados, sem reinicialização.
- MySQL reiniciado após retirar o ficheiro SQL de inicialização.
- Dependências Composer/npm instaladas sem alertas de vulnerabilidade reportados nessa instalação. Não equivale a auditoria de segurança completa.

Os testes podem limpar a base cujo nome termina em `_test`; nunca apontar testes a dados reais. Não executar migrate:fresh na base de desenvolvimento. Guardar os ficheiros privados e `.tools/mysql-data/` de forma apropriada antes de mover ou reinstalar o ambiente.

## Atualização POS de balcão — 12/12/2026

Sexta migration aditiva aplicada à base de desenvolvimento; nenhum reset dessa base. Suíte: **71 testes/551 asserções MySQL**, com processos independentes para concorrência. Mesmos scripts de arranque/teste, sem dependências novas. CSS/JS recompilados localmente.

Entrada em `/pos`; catálogo em `/pos/catalogo`. Requer conta de operador, permissões, dispositivo POS ativo com credencial emitida no ADM e gerente para abertura/fecho. A primeira conta continua a ser criada pelo responsável com `scripts/criar-administrador.ps1`.

A base de desenvolvimento continua sem funcionários de demonstração. O ensaio de navegador usou outra porta e exclusivamente `restaurante_test`; esse servidor foi parado, a sessão terminada e as contas sintéticas removidas. Não divulgar credenciais nem confundir a base isolada com a instalação.

[Entrega, limites e próximo incremento](FASE-3-POS-BALCAO.md). Os totais de ensaio não são faturação fiscal e não movimentam inventário.

## Atualização correções e reembolsos — 14/12/2026

Sétima migration aditiva (`2026_12_12_073004_add_pos_corrections_and_refunds`). Numa base de desenvolvimento existente, aplicar com `artisan migrate` (nunca `migrate:fresh`). Suíte: **89 testes/802 asserções MySQL**.

Verificação adicional em Linux (Ubuntu 24.04, PHP 8.4, MySQL 8.0): 88/89; o único teste falhado exige MySQL 8.4, a versão fixada deste ambiente Windows. Em Linux, arrancar o servidor de desenvolvimento a partir de `public/` com o `server.php` do Laravel quando o PHP depende de `PHPRC`, porque `artisan serve` não transmite essa variável.

## Atualização mesas (POS-F) — 14/12/2026

Oitava migration aditiva (`2026_12_14_133703_create_pos_table_service`); aplicar com `artisan migrate`. Torna opcionais as referências de pedido de balcão em `sales`/`sale_lines` para aceitar vendas de mesa, sem alterar as existentes. Suíte: **103 testes/989 asserções MySQL**. Mesas e salões ativos configurados no ADM aparecem em `/pos/mesas`.

## Atualização cozinha (POS-G) — 14/12/2026

Nona migration aditiva (`2026_12_14_140607_create_pos_kitchen_tickets`); aplicar com `artisan migrate` e recompilar os assets (`npm run build`), porque o ecrã da cozinha usa JavaScript novo. Suíte: **108 testes/1 113 asserções MySQL**. Para ensaiar: no ADM, registar um dispositivo do tipo KDS e emitir a credencial; criar um utilizador com o perfil Cozinha; abrir `/cozinha` com esse utilizador e vincular o ecrã com a credencial KDS.

## Atualização POS-H (takeaway, impressão, transferências) — 14/12/2026

Décima a décima segunda migrations aditivas (`2026_12_14_150636_add_pos_takeaway_delivery`, `2026_12_14_151457_create_pos_print_jobs`, `2026_12_14_152012_add_pos_cash_transfers`); aplicar com `artisan migrate` (nunca `migrate:fresh`) e recompilar os assets (`npm run build`). Suíte: **118 testes/1 289 asserções MySQL**. Para ensaiar entregas, criar pelo menos uma zona em ADM → «Zonas de entrega» (código, nome e taxa). Takeaway e entregas em `/pos/takeaway`. A impressão usa o diálogo do navegador do terminal (papel de 80 mm recomendado).

## Atualização ERP-B (stock) — 14/12/2026

Décima terceira migration aditiva (`2026_12_14_152916_create_erp_stock_tables`); aplicar com `artisan migrate` (nunca `migrate:fresh`) e recompilar os assets (`npm run build`). Suíte: **125 testes/1 422 asserções MySQL**. Para ensaiar: no ADM criar «Locais de stock» (ex.: ARM armazém, COZ cozinha, BAR bar); criar um utilizador com o perfil Stock; no catálogo marcar «Controla stock» (e lote/validade quando aplicável) nos ingredientes e bebidas; em `/erp/fornecedores` criar um fornecedor; registar o inventário de abertura em «Entrada sem compra» ou fazer uma compra.

## Atualização ERP-C (receitas e produção) — 15/12/2026

Décima quarta migration aditiva (`2026_12_15_064347_create_erp_recipes_and_production`); aplicar com `artisan migrate` (nunca `migrate:fresh`) e recompilar os assets (`npm run build`). Suíte: **132 testes/1 597 asserções MySQL**. Para ensaiar: no catálogo definir o «Local de saída/consumo» dos pratos (ex.: Cozinha) e das bebidas com «Controla stock» (ex.: Bar); registar o inventário de abertura; criar receitas em `/erp/receitas` e pô-las em vigor; o gerente ativa o stock automático em `/erp/stock` («Ativar a partir de agora»). A partir daí «Confirmar preparação» no KDS desconta os ingredientes; produção para stock em `/erp/producao`.

## Atualização ERP-D (B2B) — 15/12/2026

Décima quinta migration aditiva (`2026_12_15_070802_create_erp_b2b`); aplicar com `artisan migrate` (nunca `migrate:fresh`) e recompilar os assets (`npm run build`). Suíte: **138 testes/1 749 asserções MySQL**. Para ensaiar: o gerente regista o cliente em `/erp/clientes` e, se for o caso, o crédito (limite e prazo); em `/erp/b2b` cria a cotação com validade, emite-a e regista o aceite; no POS, com a caixa aberta, `/pos/b2b` → encomenda → «Receber sinal», «Registar entrega» (quantidades parciais), pagar o saldo na página da venda e «Entregar mercadoria». O perfil Caixa passa a ver o ERP só em «Clientes».

## Atualização ERP-E (financeiro operacional) — 15/12/2026

Décima sexta migration aditiva (`2026_12_15_080956_create_erp_finance`); aplicar com `artisan migrate` (nunca `migrate:fresh`) e recompilar os assets (`npm run build`). Suíte: **143 testes/1 864 asserções MySQL**. Para ensaiar: criar um utilizador com o perfil Financeiro; em `/erp/contas-a-pagar` registar uma despesa; o gerente aprova-a na própria página (palavra-passe); pagar em dinheiro no POS → «Saídas de caixa» (caixa aberta) ou por transferência no ERP; reconciliar extratos em `/erp/reconciliacao`; resumo em `/erp/financas`.

## Revisão ERP-E — 15/12/2026

Décima sétima migration (`2026_12_15_090357_finance_payment_reference_active_only`): a referência de um pagamento é única só entre pagamentos confirmados. Aplicar com `artisan migrate` (nunca `migrate:fresh`). Suíte: **144 testes/1 873 asserções MySQL**.

## Atualização ERP-F (relatórios) — 15/12/2026

Sem migrations novas; basta `git pull` e recompilar os assets (`npm run build`). Suíte: **147 testes/1 949 asserções MySQL**. Para ensaiar: entrar como gerente ou financeiro e abrir ERP → «Relatórios» (`/erp/relatorios`); escolher o período e usar «Exportar CSV» em cada tabela. As exportações ficam na auditoria (ADM).

Revisão ERP-F (15/12/2026): sem migrations; `git pull` e `npm run build`. Suíte: **148 testes/1 969 asserções MySQL**.

## Atualização MVL-A (equipa no telemóvel) — 15/12/2026

Décima oitava migration (`2026_12_15_130453_add_mvl_bill_requests`): o pedido de conta do MVL (`service_accounts.bill_requested_at` e `bill_requested_by`). Aplicar com `artisan migrate` (nunca `migrate:fresh`) e recompilar os assets (`npm run build`). Suíte: **150 testes/2 028 asserções MySQL**.

Para ensaiar: criar no ADM um utilizador com o perfil Garçom; no telemóvel (mesma rede do servidor) ou no navegador com ecrã estreito, entrar e abrir «MVL · Equipa» (`/mvl`). O caixa vê «Conta pedida» em POS → Mesas. Para o telemóvel alcançar o servidor, o servidor tem de escutar na rede local (por exemplo `artisan serve --host=0.0.0.0`) e a firewall do Windows tem de permitir a porta; o acesso seguro na rede local ainda não foi ensaiado (MVL-D).

## Atualização MVL-B (cliente pelo QR) — 15/12/2026

Décima nona migration (`2026_12_15_133717_create_mvl_qr_orders`): QR das mesas, sessões e pedidos dos clientes. Aplicar com `artisan migrate` (nunca `migrate:fresh`) e recompilar os assets (`npm run build`). Suíte: **154 testes/2 186 asserções MySQL**.

Para ensaiar: ADM → «QR das mesas» → «Emitir QR» numa mesa (pede a palavra-passe e o motivo). Para imprimir, indique o endereço do servidor na rede do restaurante (por exemplo `http://192.168.1.10:8000`): o servidor tem de escutar na rede (`artisan serve --host=0.0.0.0`) e a firewall do Windows tem de permitir a porta. Leia o QR com um telemóvel ligado ao mesmo Wi-Fi, faça um pedido e aprove-o em MVL (`/mvl`) como garçom ou caixa. O QR depende da chave `APP_KEY` do `.env`: se a chave mudar, é preciso renovar e reimprimir os QR.

## Atualização MVL-C (chamadas) — 15/12/2026

Vigésima migration (`2026_12_15_135847_create_mvl_calls`): chamadas dos clientes. Aplicar com `artisan migrate` (nunca `migrate:fresh`) e recompilar os assets (`npm run build`). Suíte: **157 testes/2 262 asserções MySQL**.

Para ensaiar: no telemóvel do cliente (QR da mesa, MVL-B) carregar «Chamar o garçom» ou «Pedir a conta»; no MVL (`/mvl`) como garçom carregar «Vou eu» e depois «Concluída». O pedido de conta aceite aparece como «Conta pedida» no POS.

## Atualização MVL-D (PWA e rede local) — 15/12/2026

Sem migration nova. Recompilar os assets (`npm run build`): o service worker (`/sw.js`) usa a lista da compilação. Suíte: **162 testes/2 334 asserções MySQL**.

Nova variável opcional no `.env` (ver `.env.example`):

- `MVL_CLIENT_NETWORKS`: redes do Wi-Fi de clientes, por exemplo `192.168.20.0/24`. Dessas redes só abre o menu da mesa. Deixe vazio se a equipa usa o mesmo Wi-Fi que os clientes.

HTTPS: escolhida a opção B, domínio próprio com certificado público (DEC-019). Os passos propostos, por executar e ensaiar, estão em [FASE-5-MVL-D-PWA-REDE.md](FASE-5-MVL-D-PWA-REDE.md): domínio, DNS, Caddy, firewall e `.env` com `APP_URL=https://…` e `SESSION_SECURE_COOKIE=true`. O token do DNS fica numa variável do Windows, nunca no Git nem no `.env`.

Para ensaiar: entrar no MVL num telemóvel e abrir «Diagnóstico da ligação» (no fundo da lista de mesas). Em `http://IP` o service worker fica desativado (falta HTTPS), mas tudo o resto funciona como antes. No próprio servidor (`http://127.0.0.1:8000`) o navegador já o ativa. Preencher a ficha MVL-06 do relatório.

## Atualização DEV-A (impressão) — 15/12/2026

Vigésima primeira migration (`2026_12_15_145138_create_print_queue`): impressoras, fila de impressão e impressora de cada POS/KDS. Aplicar com `artisan migrate` (nunca `migrate:fresh`). Suíte: **168 testes/2 512 asserções MySQL**.

Serviço de impressão: numa janela própria, depois de `scripts\iniciar-local.ps1`:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\iniciar-impressao.ps1
```

Para ensaiar:
1. ADM → Dispositivos: criar um dispositivo do tipo «Impressora», emitir a credencial e ativá-lo.
2. ADM → Impressoras: «Configurar» com o IP da impressora (por exemplo `192.168.1.50:9100`) ou a partilha do Windows (`\\SERVIDOR\Recibos`), e depois «Imprimir página de teste».
3. Associar o caixa e/ou o ecrã de cozinha à impressora.

Sem impressora configurada, tudo continua a imprimir pelo navegador. Preencher a ficha de ensaio de [DEV-A-IMPRESSAO.md](DEV-A-IMPRESSAO.md) para cada modelo.

## Atualização DEV-B (TVs) — 19/12/2026

Vigésima segunda migration (`2026_12_16_085916_create_tv_signage`): imagens e vídeos, playlists, horários e publicações das TVs. Aplicar com `artisan migrate` (nunca `migrate:fresh`). Suíte, depois da revisão de 21/12/2026: **172 testes/2 646 asserções MySQL** (no Linux falha a verificação do MySQL 8.4; entre as 22:00 e as 24:00 UTC, isto é, de 00:00 a 02:00 em Maputo, falham também 3 testes ERP antigos que usam a data UTC; não dependem do DEV-B).

Para carregar vídeos, o PHP portátil precisa de aceitar ficheiros maiores. Acrescentar ao fim de `.tools\php\php.ini` e reiniciar a aplicação:

```
upload_max_filesize=64M
post_max_size=70M
```

Novas variáveis opcionais no `.env` (valores por omissão): `TV_IMAGE_MAX_MB=10`, `TV_VIDEO_MAX_MB=60`, `TV_MENU_MAX_AGE_MINUTES=720`.

Para ensaiar:
1. ADM → Dispositivos: criar um dispositivo do tipo «TV», emitir a credencial e ativá-lo.
2. ADM → TVs → Imagens e vídeos: carregar conteúdos. Depois criar uma playlist, escolher a playlist principal da TV, pré-visualizar e publicar.
3. No browser da TV (ou noutro computador da rede), abrir `http://IP-do-servidor:8000/tv` e introduzir a credencial.

Os ficheiros das TVs ficam em `restaurante-core/storage/app/private/tv` e devem entrar no backup. Preencher a ficha de ensaio de [DEV-B-TVS.md](DEV-B-TVS.md) para cada TV.

## Atualização OPS-A (cópias e restauro) — 21/12/2026

Vigésima terceira migration (`2026_12_21_083246_create_backup_runs`): registo das cópias e dos ensaios de restauro, para o ADM › Diagnóstico. Aplicar com `artisan migrate` (nunca `migrate:fresh`). Suíte: **177 testes/2 714 asserções MySQL** (com as mesmas exceções da secção DEV-B).

Preparar as cópias, uma vez, com o MySQL a correr:

```
scripts\preparar-copias.ps1 -Testes
```

`-Testes` deixa também o utilizador de testes correr o teste das cópias reais. No servidor do restaurante basta `scripts\preparar-copias.ps1`. Depois:
1. (Recomendado) no `.env`, `BACKUP_PATH=` com a pasta num disco externo.
2. `..\.tools\php\php.exe artisan copia:criar` dentro de `restaurante-core`: primeira cópia completa.
3. `scripts\agendar-copias.ps1` no PowerShell como administrador: cópias automáticas a cada 15 minutos.
4. `..\.tools\php\php.exe artisan copia:ensaiar --utilizador=admin1`: primeiro ensaio de restauro (pede a palavra-passe).
5. Guardar a `APP_KEY` do `.env` num local seguro separado das cópias.

Funcionamento, ensaio, restauro real e limites em [OPS-A-COPIAS-E-RESTAURO.md](OPS-A-COPIAS-E-RESTAURO.md).

## Atualização DEC-026 (faturação, gaveta e base limpa) — 22/12/2026

Vigésima quarta migration (`2026_12_22_120000_create_invoicing`). Depois de `git pull`, correr `scripts\preparar-local.ps1`: aplica-a sem apagar dados.

- Faturação: desligada até o administrador preencher Admin → Faturação.
- Gaveta: menu POS da gestão → Impressoras → «Configurar» → «Gaveta do dinheiro ligada a esta impressora». O serviço `scripts\iniciar-impressao.ps1` tem de estar ligado.
- Começar a sério: `scripts\base-limpa.ps1`, uma só vez, depois de `scripts\preparar-copias.ps1`.

Funcionamento e limites em [FATURACAO.md](FATURACAO.md).

## Atualização DEC-027 (impressoras da cozinha e do snack bar) — 22/12/2026

Vigésima quinta migration (`2026_12_22_180000_add_preparation_stations`). Depois de `git pull`, correr `scripts\preparar-local.ps1`. As categorias começam todas na cozinha e a impressora que já imprimia os pedidos continua a fazê-lo.

Para ensaiar os aparelhos: «Testar os aparelhos» em [GUIAO-DE-ENSAIO.md](GUIAO-DE-ENSAIO.md).
