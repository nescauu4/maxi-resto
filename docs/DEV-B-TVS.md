# DEV-B — TVs independentes e playlists (19/12/2026)

Autorizado em DEC-021 («Avançar para DEV-B»). Cada uma das duas TVs passa a ter a sua programação: imagens, vídeos e menus de preços do catálogo comum, numa playlist principal e em horários diários. O ADM publica numa TV de cada vez. A TV só troca de conteúdo depois de descarregar tudo e, sem servidor, continua a passar a última publicação completa. Cobre OP-05, RN-23, PR-15, AC-13, ADM-05, TS-54 e TS-55.

**Nenhuma TV real foi ensaiada.** O leitor foi verificado no Chromium, em ecrã de 1280×720. O browser, os formatos de vídeo e o comportamento de cada TV ao reiniciar dependem do modelo (doc 19, ficha abaixo). O JavaScript do leitor evita sintaxe moderna para servir browsers de TV antigos, mas isso não prova que funcionem.

## Como funciona

1. **Imagens e vídeos** (ADM › TVs › Imagens e vídeos). O tipo real do ficheiro é lido do conteúdo, não do nome:
   - imagens JPG, PNG ou WebP até 10 MB e 8000 píxeis de lado;
   - vídeos MP4 ou WebM até 60 MB, que passam sem som.

   Cada ficheiro é guardado fora da pasta pública (`storage/app/private/tv/`), com o nome igual ao seu código de verificação (SHA-256). Nunca é executado nem tem um endereço que se adivinhe. O mesmo ficheiro não entra duas vezes. Desativar um conteúdo não o apaga: as TVs que já o passam continuam até à próxima publicação.
2. **Playlists.** Uma lista ordenada (até 50 itens) que recomeça no fim. Cada item é:
   - uma **imagem**, que fica 3–600 s no ecrã (10 s por omissão);
   - um **vídeo**, que passa até ao fim ou durante os segundos indicados;
   - um **menu de preços** (5–600 s), de uma categoria ou de todas.

   A mesma playlist pode servir as duas TVs.
3. **Programação de cada TV** (ADM › TVs):
   - uma **playlist principal**, que passa fora dos horários;
   - **horários diários** na hora de Maputo, por exemplo 11:30–15:00 «Almoço», até 12 por TV. O fim pode ser 24:00. Para passar a meia-noite criam-se dois horários.

   Horários sobrepostos são recusados e a mensagem diz com qual chocam, em vez de uma prioridade escondida (ADM-05).
4. **Pré-visualizar** abre o leitor com o que a TV passaria se fosse publicado agora, sem mudar a TV, e lista o que impede a publicação.
5. **Publicar nesta TV** congela a programação numa **publicação** numerada, que não muda depois. A publicação é recusada:
   - se faltar a playlist principal;
   - se houver uma playlist vazia;
   - se um conteúdo estiver desativado;
   - se um ficheiro estiver em falta ou alterado no servidor (o código de verificação de cada ficheiro é recalculado);
   - se a programação mudou desde que a página foi aberta;
   - se não houver alterações.

   A publicação anterior fica «substituída» de uma só vez, nunca em parte (RN-23). Alterar uma playlist não muda nenhuma TV até se publicar nela.
6. **Menus de preços.** Mostram os produtos ativos, à venda no POS e com preço em vigor, por categoria ativa: os mesmos critérios do menu QR. Os preços não ficam congelados na publicação: a TV recebe o menu atualizado a cada pedido, por isso uma mudança de preço chega sem republicar, em até cerca de 45 s. A TV guarda o código da versão do menu que mostra (ADM-05 «menu dinâmico guarda versão do catálogo»). Se a TV ficar sem servidor mais de 12 horas (`TV_MENU_MAX_AGE_MINUTES`), deixa de mostrar os menus e continua com as imagens e os vídeos, para não exibir preços antigos. Este prazo é uma proposta a confirmar no piloto.

## O leitor da TV

- **Ativação, uma vez por TV.** No browser da TV abre-se `http(s)://servidor/tv` e introduz-se a credencial da TV emitida em ADM › Dispositivos. A credencial fica num cookie cifrado, só lido pelo servidor e só enviado para `/tv`. A TV não usa uma conta de funcionário.
- **Pedidos.** A cada 30 s a TV pede o seu manifesto (`/tv/manifesto`). Esse pedido é também o sinal da TV: o ADM mostra «Ligada» (pedido há menos de 2 min), «Sem sinal desde…» ou «Nunca ligada». Mostra também se a TV já passa a publicação em vigor e o último aviso técnico, por exemplo um download incompleto ou um vídeo que o browser não abre. O ecrã da TV nunca mostra avisos técnicos.
- **Troca de publicação (TS-54).** A TV descarrega todos os ficheiros da nova publicação e confere o tamanho de cada um. Só depois troca. Se um falhar, continua a passar a anterior completa, avisa o ADM e tenta de novo no pedido seguinte. Depois de trocar, apaga da memória da TV os ficheiros que já não usa.
- **Sem servidor.** A TV continua a passar a última publicação completa. Com **HTTPS** (opção B, DEC-019) o leitor fica também guardado na TV: se ela reiniciar sem o servidor, volta a abrir o leitor e os ficheiros guardados. **Sem HTTPS**, o browser não permite guardar o leitor. A TV continua enquanto não reiniciar, mas depois de reiniciar fica sem conteúdo até o servidor voltar. O ADM avisa disto.
- **Hora.** A TV usa a hora do servidor (Maputo), mesmo que o relógio dela esteja errado.
- **Ecrã.** Imagens e vídeos são mostrados inteiros e sem deformação, com barras pretas se a proporção for diferente. Os menus têm letra grande para ler à distância. Se tiverem mais de 11 linhas, dividem-se em páginas dentro da duração do item.

**Revogação (TS-55).** Revogar a credencial em Dispositivos corta a TV no pedido seguinte. O leitor apaga o que guardou e volta ao ecrã de ativação. A credencial de uma TV nunca abre o ADM nem qualquer página de funcionários, e a de um POS ou KDS não serve como credencial de TV.

**Rede de clientes.** As páginas `/tv` estão bloqueadas a partir das redes de clientes (MVL-D).

## Dados

Migração `2026_12_16_085916_create_tv_signage`:

| Tabela | Conteúdo |
| --- | --- |
| `tv_media` | título, tipo, MIME detetado, extensão, checksum, tamanho, dimensões, ativo, quem carregou |
| `tv_playlists` / `tv_playlist_items` | nome e versão; itens com posição, tipo, ficheiro ou categoria, título e duração |
| `tv_screens` | por TV: playlist principal, versão, última publicação confirmada, versão do menu, último sinal e último aviso |
| `tv_schedule_slots` | horários em minutos do dia (fim exclusivo, até 1440) |
| `tv_publications` | manifesto congelado (JSON exato), checksum, número por TV, estado publicada/substituída, quem e quando |

Todas as alterações ficam na auditoria (`tv.media.*`, `tv.playlist.*`, `tv.screen.*`, `tv.published`, `tv.player.activated`). Permissão: `signage.manage` (administrador). Os ficheiros das TVs devem entrar no backup (`storage/app/private/tv`).

## Verificação

Testes **`SignageTest`** (4 testes, 134 asserções):

- **TS-54 e AC-13:**
  - TV01 e TV02 com playlists diferentes recebem cada uma só os seus ficheiros;
  - alterar a playlist da TV01 não muda nenhuma das duas antes de publicar;
  - um ficheiro em falta bloqueia a publicação e a TV01 fica com a anterior completa;
  - depois de reposto, a n.º 2 substitui a n.º 1 e a TV02 continua na sua;
  - a mudança de preço chega ao menu sem republicar;
  - a confirmação e o sinal aparecem no ADM, nas páginas de playlist, biblioteca e pré-visualização.
- **TS-55:**
  - credencial errada recusada;
  - ativação por cookie;
  - o cookie ou o cabeçalho da TV no ADM levam ao login;
  - com a credencial revogada, manifesto e ficheiros respondem 401 e o leitor volta à ativação;
  - a TV02 não é afetada;
  - uma credencial de POS não serve.
- **Biblioteca e horários:**
  - ficheiro PHP com nome `.jpg` recusado;
  - ficheiro repetido recusado;
  - duração fora dos limites;
  - conflito de versão;
  - horários sobrepostos ou invertidos recusados e 24:00 aceite;
  - publicação sem playlist principal ou com página desatualizada recusada;
  - os ficheiros usados só num horário entram na publicação;
  - conteúdo desativado bloqueia a próxima publicação, mas a TV que o tem continua a recebê-lo;
  - auditoria.
- **Vendas não esperam pelas TVs** (revisão): carregar, editar playlists, programar, publicar e o sinal da TV nunca bloqueiam a linha do restaurante que cada venda e envio à cozinha bloqueiam.
- **TV que ainda passa a publicação anterior** (revisão): continua a receber os ficheiros dessa publicação, mesmo os que a nova já não usa, até confirmar a nova.

Navegador (servidor de desenvolvimento, Chromium, duas TVs em contextos separados):

- **ADM:** 2 imagens e 1 vídeo carregados; ficheiro falso recusado; playlists «Entrada» (imagem, menu, vídeo) e «Jantar»; horário da TV02 aceite e horário sobreposto recusado; pré-visualização do menu; publicação nas duas TVs.
- **TV01:** imagem, depois o menu com os preços do catálogo, depois o vídeo a reproduzir. **TV02:** no horário, passou a imagem de «Jantar».
- **ADM:** «Ligada» e «a TV confirmou que a passa» nas duas.
- **Download bloqueado da nova imagem da publicação n.º 2:** a TV01 continuou na n.º 1 e o ADM mostrou «A TV ainda passa a n.º 1» e «Download incompleto…». Desbloqueado, a TV passou à n.º 2 e confirmou.
- **Sem rede:** a TV01 recarregou o leitor e continuou a passar a imagem a partir do que guardou.
- **Credencial revogada:** a TV01 voltou ao ecrã de ativação com o aviso; a TV02 continuou.
- Sem erros de JavaScript nem do servidor.

O ensaio encontrou e corrigiu, antes da entrega, dois erros. Os ficheiros usados só nos horários não entravam na publicação. O leitor também não se guardava para arrancar sem servidor quando era aberto pela primeira vez.

## Revisão (21/12/2026)

A revisão encontrou e corrigiu quatro problemas:

1. **Publicar podia atrasar as vendas.**
   - **Antes:** as operações das TVs bloqueavam a mesma linha da base de dados que cada venda e cada envio à cozinha (doc 07: «alteração de conteúdo não deve interromper uma venda ou envio à cozinha»). Ao publicar, o servidor lia todos os vídeos para conferir o código de verificação com esse bloqueio ativo, por isso o POS podia ficar parado alguns segundos. Carregar um vídeo grande copiava-o também com o bloqueio ativo.
   - **Agora:** cada operação bloqueia só a TV, a playlist ou o ficheiro em causa. A leitura dos ficheiros e a cópia do vídeo fazem-se antes de qualquer transação. Ao publicar, o servidor confere tudo fora do bloqueio e, já bloqueado, só confirma que a programação não mudou entretanto. Novo teste de regressão.
2. **Sem HTTPS, a TV podia perder ficheiros da publicação anterior (TS-54).**
   - **Antes:** o servidor só entregava os ficheiros da publicação em vigor. Uma TV que não conseguia descarregar a nova continuava na anterior, mas sem HTTPS volta a pedir os ficheiros ao servidor e recebia «não encontrado» para os que a nova já não usa.
   - **Agora:** também entrega os da publicação que a TV diz estar a passar. Novo teste.
3. **Arranque com o proxy ligado e a aplicação parada.** Com HTTPS, se só o Caddy responder (erro 502/503), o leitor guardado abre na mesma, como sem rede. Verificado no navegador.
4. **Ficheiros que o browser da TV não abre.** Uma imagem ou um vídeo nesse caso passa ao item seguinte ao fim de 1 s, sem ciclos rápidos nem temporizadores duplicados.

## Antes de usar no PC

O PHP portátil aceita, por omissão, ficheiros até 2 MB. Para carregar vídeos, acrescente ao fim de `.tools\php\php.ini`:

```
upload_max_filesize=64M
post_max_size=70M
```

e reinicie a aplicação. Instalações novas feitas com `scripts\preparar-local.ps1` já trazem estes valores. A página de imagens e vídeos mostra o limite em vigor.

## Ficha do ensaio físico (por preencher, doc 19)

| # | Verificação | Resultado esperado | Resultado (modelo, data) |
| --- | --- | --- | --- |
| 1 | Abrir `/tv` no browser da TV e ativar | Leitor em ecrã inteiro, sem barras do browser (ou anotar como pôr em ecrã inteiro/quiosque) | |
| 2 | Imagem 1920×1080 | Inteira, nítida, sem deformação | |
| 3 | Vídeo MP4 H.264 sem som; vídeo WebM | Reproduz sozinho; anotar formatos que falham («um vídeo não abriu» no ADM) | |
| 4 | Menu com 20+ produtos | Legível a 3–5 m; páginas alternam | |
| 5 | Duas TVs com agendas diferentes | Cada uma segue a sua (AC-13) | |
| 6 | Publicar e desligar o cabo de rede a meio do download | A TV continua na anterior (TS-54) | |
| 7 | Sem servidor durante 1 h | Continua a passar; menus desaparecem só depois do prazo | |
| 8 | Reiniciar a TV sem servidor, com HTTPS | Volta ao último conteúdo | |
| 9 | Hora local | Horário muda à hora certa mesmo com o relógio da TV errado | |
| 10 | Mudança de preço no ERP | Aparece no menu em menos de 1 min | |
| 11 | Revogar a credencial | A TV volta ao ecrã de ativação | |
| 12 | Browser sem suporte | Anotar e documentar a necessidade de leitor HDMI externo (doc 19) | |

## Limites

- **Sem ensaio com TVs reais.** O browser, os codecs, o ecrã inteiro, o arranque automático e a memória disponível estão por confirmar (D-15). Se o browser da TV não servir, a alternativa documentada é um leitor HDMI externo com um browser atual.
- **Arranque sem servidor só com HTTPS** (limite do browser, não do sistema).
- **Sem som, sem transições, sem orientação vertical,** sem ficheiros por URL externa e sem streaming. Os vídeos são descarregados inteiros, por isso devem ser curtos e comprimidos.
- **Sem agenda por dia da semana nem por datas:** os horários repetem-se todos os dias.
- **Publicação imediata:** não se marca uma hora para a publicação entrar em vigor (ADM-03); para mudar a certa hora usam-se os horários diários.
- **O prazo de 12 horas dos preços** é uma proposta a validar no piloto (ADM-05).
- **A integridade na TV confere o tamanho dos ficheiros,** não o código de verificação, para não sobrecarregar o browser da TV. O servidor confere o código ao publicar.
- **A TV não confirma que a imagem está a aparecer no ecrã físico,** só que o leitor a passa.
