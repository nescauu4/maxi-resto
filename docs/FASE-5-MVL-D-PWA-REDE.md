# Fase 5 — MVL-D: PWA, cache e acesso na rede local (15/12/2026)

Autorizado em DEC-018 («avançar para o MVL-D»). Prepara o MVL para os telemóveis da rede do restaurante:

- aplicação instalável para a equipa;
- página honesta quando o servidor não responde;
- nada de privado guardado no telemóvel;
- separação do Wi-Fi de clientes;
- uma página de diagnóstico para o ensaio de rede (MVL-06).

Implementa a parte de software de MVL-05 e MVL-06.

**O ensaio com telemóveis, Wi-Fi e certificado reais ainda não foi feito.** Nada aqui mostra que o QR funciona sem Internet no restaurante (D-19 continua aberta nesse ponto). A PWA não resolve DNS, certificados nem isolamento de rede.

## O que existe

| O quê | Onde | Comportamento |
| --- | --- | --- |
| Service worker | `/sw.js` (público) | Guarda só os ficheiros da compilação atual (CSS, JS, `public/build/manifest.json`) e os ícones. A versão muda a cada `npm run build` e as caches antigas são apagadas. Nunca guarda páginas, dados, respostas do servidor nem envios (`POST` não passa por ele). |
| Página «Sem ligação» | Gerada pelo service worker | Quando o servidor não responde a uma navegação, mostra «Sem ligação ao servidor do restaurante» com o estado 503.<br>Equipa: «Nada do que fizer agora fica registado. O que enviou antes de a ligação cair pode ou não ter chegado: confirme no ecrã quando a ligação voltar.»<br>Cliente: «Não é possível ver o menu nem enviar pedidos agora. Se precisar, chame o garçom pessoalmente.»<br>Botão «Tentar de novo». |
| Aplicação da equipa | `/equipa.webmanifest`, âmbito `/mvl` | «MVL · Equipa» pode ser adicionada ao ecrã inicial e abre em `/mvl`. O cliente não tem manifesto: a sessão da mesa é temporária e não faz sentido instalá-la. |
| Sair | Botão «Sair» | O navegador apaga as caches do sistema antes de sair. O servidor responde com `Clear-Site-Data: "cache", "storage"`, que também remove o service worker (os navegadores só o aplicam em HTTPS). |
| Páginas privadas | `/mvl/*` e `/mesa/*` | `Cache-Control: no-store, private`: o navegador não as guarda, nem para o botão «voltar». |
| Wi-Fi de clientes | `.env`: `MVL_CLIENT_NETWORKS` | Lista de redes (CIDR, separadas por vírgulas, por exemplo `192.168.20.0/24`). Um pedido dessas redes só alcança `/m/…` (o QR), `/mesa…`, `/sw.js`, `/build/…`, `/icons/…`, `favicon.ico` e `robots.txt`. Tudo o resto, incluindo login, POS, ERP, ADM, MVL da equipa, identificação de dispositivos e `/up`, responde «não encontrado» (404). Vazio: sem separação, como antes. |
| Cookie da mesa | MVL-B | Fica marcado «só HTTPS» quando o QR é aberto por HTTPS. |
| Proxy local | `bootstrap/app.php` | Só um proxy no próprio servidor (127.0.0.1/::1) é aceite para indicar o endereço do telemóvel e o HTTPS. Assim, a separação do Wi-Fi de clientes continua a funcionar atrás de um proxy HTTPS. |
| Diagnóstico | `/mvl/diagnostico` (garçom e caixa), ligação no fundo da lista de mesas | No servidor: endereço usado, HTTPS, endereço do telemóvel, `APP_URL` igual ou diferente, cookie de sessão só por HTTPS, redes de clientes (e as inválidas, que são ignoradas), hora.<br>No telemóvel: contexto seguro, service worker ativo, aberto como aplicação instalada, rede indicada pelo telemóvel, tempo de resposta (3 medições) e diferença de relógio. |
| Aviso no ADM | «QR das mesas» | Se o endereço do QR é `http://` (e não o próprio servidor), avisa que o menu funciona, mas sem a página «Sem ligação» nem os ficheiros guardados. |

## Requisito do navegador: HTTPS

Os navegadores só ativam o service worker e a instalação em **contexto seguro**: HTTPS, ou o próprio servidor (`localhost`/`127.0.0.1`).

Com `http://192.168.x.x` os telemóveis abrem as páginas normalmente, mas sem service worker, sem página «Sem ligação» e sem instalação. É o comportamento do MVL-A a MVL-C, que continua a funcionar.

Nenhuma das opções seguintes foi ensaiada. São propostas para o responsável escolher, e nenhuma está instalada no projeto:

| Opção | Como | Equipa | Clientes | Riscos a ensaiar |
| --- | --- | --- | --- | --- |
| A. Autoridade de certificação local | Um proxy HTTPS no servidor (por exemplo Caddy ou nginx) com um certificado emitido por uma autoridade criada para o restaurante. O certificado da autoridade é instalado nos telemóveis da equipa. | HTTPS completo, com aplicação instalável. | Os telemóveis dos clientes não confiam no certificado. O QR continua em `http://` (menu sem a página «Sem ligação») ou mostra um alerta de segurança. | Instalar e confiar no certificado em Android e iOS (no iOS é preciso ativá-lo em Definições → Geral → Informações → Definições de confiança). Validade e renovação. Guardar a chave privada fora do Git. |
| B. Domínio próprio com certificado público | Um nome (por exemplo `mesa.<domínio>`) que, no DNS do router, aponta para o IP do servidor. Certificado público obtido por validação DNS (por exemplo Let's Encrypt). | HTTPS completo. | HTTPS sem alertas. | A renovação (cerca de 90 dias) precisa de Internet. Alguns routers bloqueiam nomes públicos que apontam para IP privado (proteção contra «DNS rebinding»). O «DNS privado» do Android e o DNS por HTTPS dos navegadores podem ignorar o DNS do router. Custo do domínio. |
| C. Sem HTTPS | Como hoje. | Funciona sem a página «Sem ligação» e sem instalação. | Funciona. | Tráfego legível na rede local: cookies de sessão em claro. Aceitável só num Wi-Fi da equipa com palavra-passe. |

Com HTTPS: pôr `APP_URL=https://…` e `SESSION_SECURE_COOKIE=true` no `.env`. Ver o diagnóstico: «HTTPS: Sim» e «Cookie de sessão só por HTTPS: Sim».

## Separação da rede (MVL-06)

A restrição por `MVL_CLIENT_NETWORKS` é uma segunda barreira: só funciona se o Wi-Fi de clientes tiver uma faixa de endereços própria. **A separação principal é no router**:

- Wi-Fi de clientes isolado (sem ver os outros telemóveis);
- só a porta do sistema no servidor alcançável a partir dessa rede;
- MySQL a escutar só em `127.0.0.1` (nunca na rede);
- Windows com a firewall a permitir apenas a porta do sistema.

Se a equipa usar o mesmo Wi-Fi que os clientes, não configure `MVL_CLIENT_NETWORKS`: bloquearia também a equipa.

## Ficha do ensaio MVL-06 (por preencher no restaurante)

Preencher com os telemóveis reais (pelo menos um Android e um iPhone, da equipa e de clientes), copiando os valores de `/mvl/diagnostico`. Os resultados ficam neste documento ou em docs/19.

| # | Verificação | Como | Resultado esperado | Resultado (data, telemóvel) |
| --- | --- | --- | --- | --- |
| 1 | Telemóvel da equipa alcança o servidor | Abrir o endereço do servidor | Login e `/mvl` abrem; tempo de resposta < 1 s | |
| 2 | HTTPS e contexto seguro | `/mvl/diagnostico` | HTTPS Sim, contexto seguro Sim, service worker Ativo (opções A/B) | |
| 3 | Instalação | «Adicionar ao ecrã inicial» | Abre «MVL · Equipa» como aplicação | |
| 4 | Relógio | Diagnóstico | Diferença < 60 s | |
| 5 | Cliente lê o QR impresso | Câmara do telemóvel no Wi-Fi de clientes | Abre o menu da mesa | |
| 6 | Cliente não alcança o resto | No telemóvel do cliente abrir `/login`, `/adm`, `/mvl` | «Não encontrado» (com `MVL_CLIENT_NETWORKS`) | |
| 7 | Cliente não alcança MySQL | Tentar a porta do MySQL a partir do Wi-Fi de clientes | Recusado | |
| 8 | Internet desligada, rede local ligada | Desligar o cabo da Internet do router | Equipa e cliente continuam a pedir e a aprovar | |
| 9 | Servidor desligado ou fora do Wi-Fi | Navegar no MVL e no menu | Página «Sem ligação»; nada fica registado; ao voltar, «Tentar de novo» recupera | |
| 10 | Envio sem resposta | Cortar o Wi-Fi durante um envio no MVL | «Envio por confirmar»; repetir não duplica (MVL-A) | |
| 11 | Sair | «Sair» no telemóvel da equipa | Voltar atrás não mostra dados; diagnóstico sem service worker até novo login | |
| 12 | Nova compilação | `npm run build` e reabrir | Os ficheiros novos são usados sem limpar o navegador à mão | |

## Verificação

Testes: `MvlPwaTest` (4 testes):

- **Service worker:** JavaScript `no-store`, com a página «Sem ligação», os ficheiros da compilação e os ícones. Escreve na cache uma só vez, na instalação, e nunca guarda respostas.
- **Manifesto e páginas da equipa:** o manifesto é JSON válido com `start_url`/`scope` `/mvl` e ícones existentes. As páginas do MVL ligam o manifesto e são `no-store`. Sair envia `Clear-Site-Data`.
- **Wi-Fi de clientes:** a partir de `10.20.0.0/16` (e de uma rede IPv6) `/login`, `/`, `/mvl`, `/adm`, `/pos`, `/erp`, a identificação de dispositivos, `/up` e um caminho inexistente dão 404, e o `POST /login` também. O QR, `/mesa` e `/sw.js` funcionam. Outra rede não é afetada; sem configuração, nada muda.
- **Cookie da mesa:** «só HTTPS» quando o QR é aberto por HTTPS, normal em HTTP.
- **Diagnóstico:** pede login e a permissão do MVL (a cozinha recebe 403). Mostra as redes configuradas e as inválidas. O ping devolve a hora do servidor.

Navegador (Chromium, iPhone 13 simulado, no próprio servidor, que é contexto seguro sem HTTPS):

- O service worker ficou ativo em `/mvl` e em `/mesa`. A cache tinha só os 2 ficheiros da compilação e os 3 ícones.
- Com a rede cortada, a navegação mostrou a página «Sem ligação» da equipa e a do cliente. Com a rede de volta, «Tentar de novo» voltou ao menu.
- O diagnóstico mediu ~20 ms e menos de 2 s de diferença de relógio.
- Depois de «Sair», não ficou nenhuma cache nem nenhum service worker.

Sem erros de JavaScript nem do servidor (os únicos 503 são a própria página «Sem ligação»).

Suíte: 161 testes / 2 327 asserções em MySQL (Linux: só a verificação de MySQL 8.4 falha em MySQL 8.0).

## Limites

- **Sem ensaio em equipamento real.** HTTPS, certificado, DNS, isolamento do Wi-Fi e Internet desligada estão por fazer (ficha acima). A escolha entre A, B e C é do responsável.
- **Nada funciona sem o servidor.** Nem consulta, nem pedidos, nem aprovações: só a página «Sem ligação». Não existe fila de envios para mais tarde. O menu do cliente não fica em cache (MVL-05 permite-o só para leitura; ficou de fora para não mostrar preços desatualizados).
- **Sem notificações push, som ou vibração:** a equipa continua com atualização a cada 15 segundos.
- **Separação parcial:** a restrição de rede depende de o Wi-Fi de clientes ter uma faixa de endereços própria; não substitui o isolamento no router. Sem proxy local, os endereços vêm diretamente da ligação.
- **Sair limpa todo o sistema nesse navegador:** o `Clear-Site-Data` ao sair aplica-se também ao POS. Os ecrãs do POS não usam armazenamento local, por isso só se perdem ficheiros de layout, que voltam a ser descarregados.
