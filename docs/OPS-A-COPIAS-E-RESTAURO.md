# OPS-A — Cópias de segurança e restauro de ensaio (21/12/2026)

Autorizado em DEC-022 («Avançar para backup e restauro»). O servidor passa a fazer, sozinho:
- uma cópia completa verificada por dia;
- uma cópia incremental a cada 15 minutos.

Um administrador prova as cópias com um **ensaio de restauro** numa base isolada. O ensaio verifica a cópia e mede quanto tempo demorou e que dados se perderiam. O ADM › Diagnóstico mostra a última cópia verificada, falhas e o último ensaio, e não arranca cópias nem restauros. Cobre o plano e o procedimento de ensaio do doc 16, NF-06, TS-56, ADM-06 e a parte de software do gate «Continuidade».

**Ainda não houve nenhuma cópia nem ensaio no servidor do restaurante.** Tudo foi verificado no ambiente de desenvolvimento (MySQL 8.0 em Linux). No Windows com MySQL 8.4 falta correr `preparar-copias.ps1`, a primeira cópia e o primeiro ensaio. Até lá o gate «Continuidade» não está cumprido.

## O que é copiado

| Peça | Quando | Como |
| --- | --- | --- |
| **Cópia completa** | Uma vez por dia, a partir das 04:00 de Maputo (`BACKUP_FULL_HOUR`) ou se a última tiver mais de 24 h | `mysqldump --single-transaction`: uma fotografia consistente sem parar as vendas, com a posição nos registos binários. Comprimida (`base.sql.gz`). |
| **Ficheiros** | Com cada cópia completa | Imagens e vídeos das TVs e restantes ficheiros da aplicação (`storage/app`). Cada ficheiro é guardado uma só vez pelo seu código SHA-256, por isso os vídeos não se repetem em cada dia. |
| **Manifesto** | No fim da cópia completa | `manifesto.json`: data, versão do MySQL, migrações, posição binária, impressão digital da APP_KEY (não a chave) e somas de verificação de tudo. **Só é escrito depois de a cópia ser lida até ao fim e conferida**: uma pasta sem manifesto não conta como cópia. |
| **Cópia incremental** | A cada 15 minutos | Fecha o registo binário atual do MySQL e copia os registos fechados, cada um com tamanho e SHA-256 conferidos. Dá a perda máxima de cerca de 15 minutos (RPO). |

Rotação: ficam a cópia mais recente de cada um dos últimos **7 dias** e de cada uma das últimas **4 semanas**. Nunca se apaga a cópia mais recente. Saem também:
- pastas que nunca terminaram, ao fim de um dia;
- ficheiros que nenhuma cópia mantida usa;
- registos binários anteriores à cópia mantida mais antiga.

A rotação é só das cópias e nunca apaga dados da base nem documentos. A retenção legal será fixada no dossier fiscal.

Antes de cada cópia completa verifica-se o espaço livre (pelo menos o dobro da última cópia). A falha fica registada e aparece no ADM.

## Preparar no servidor (uma vez)

1. Com o MySQL a correr (`scripts\iniciar-local.ps1 -SoBaseDeDados`), executar `scripts\preparar-copias.ps1`. O script:
   - cria o utilizador MySQL `restaurante_copias`. Pode ler a base em funcionamento e os registos binários, mas só escreve na base de ensaio;
   - grava as credenciais apenas no `.env`, sem as mostrar.
2. Escolher a pasta das cópias no `.env`. De preferência um **disco externo** ou uma partilha de rede: uma cópia no mesmo disco perde-se com ele, e o ADM avisa disso. Exemplo: `BACKUP_PATH=E:\copias-restaurante`. Sem esta linha, as cópias vão para a pasta `backups` ao lado do projeto, fora do Git.
3. Fazer a primeira cópia: `..\.tools\php\php.exe artisan copia:criar` (dentro de `restaurante-core`).
4. Agendar as cópias automáticas: `scripts\agendar-copias.ps1`, no PowerShell **como administrador**.
   - Cria a tarefa «Restaurante - copias de seguranca», que corre `artisan copia:automatica` a cada 15 minutos, sem janela e mesmo sem sessão aberta. O registo fica em `storage\logs\copias.log`.
   - Para uma partilha de rede, a tarefa tem de correr com a palavra-passe da conta: no Agendador de Tarefas, «Executar estando o utilizador ligado ou não».
   - `-Remover` apaga a tarefa.
5. **Guardar a APP_KEY** (linha `APP_KEY=` do `.env`) num local seguro, separado das cópias, com o custodiante de chaves. Sem ela, os códigos QR das mesas restaurados ficam ilegíveis. O manifesto guarda só uma impressão digital, para o ensaio confirmar que a chave é a certa.
6. Fazer o primeiro ensaio de restauro (abaixo) e confirmar no ADM › Diagnóstico.

O MySQL tem de estar a correr para as cópias. Se o servidor estiver desligado, a tarefa falha e o ADM mostra a cópia atrasada.

## Comandos

| Comando | Para quê |
| --- | --- |
| `artisan copia:criar` | Cópia completa agora (por exemplo antes de uma atualização). |
| `artisan copia:incremental` | Cópia incremental agora. |
| `artisan copia:automatica` | O que a tarefa agendada corre: completa quando devida, incremental, rotação. |
| `artisan copia:estado` | O mesmo que o ADM › Diagnóstico, na consola. |
| `artisan copia:ensaiar --utilizador=NOME [--ate="AAAA-MM-DD HH:MM"] [--copia=PASTA] [--manter]` | Ensaio de restauro (TS-56). |

Nenhum destes comandos tem botão na interface web (doc 07: restauro é procedimento de manutenção, nunca comando público).

## Ensaio de restauro (TS-56)

`copia:ensaiar` pede a palavra-passe do utilizador indicado. Exige a permissão «Executar recuperação operacional» (perfil Administrador). Recusas ficam na auditoria. O ensaio segue os passos 1–7 do doc 16:

1. **Escolher a cópia e o ponto.** Sem `--ate`, a cópia mais recente e todos os incrementais. Com `--ate` (hora de Maputo), a última cópia anterior a esse momento e os registos binários até lá: para antes da primeira transação desse momento.
2. **Verificar.** A cópia da base é lida até ao fim e conferida com o manifesto. Cada ficheiro e cada registo binário confere com o seu SHA-256, e os registos têm de ser seguidos, sem faltar nenhum.
3. **Restaurar em isolamento.** A cópia vai para a base de ensaio (`restaurante_ensaio`), que é apagada e recriada. O nome tem de terminar em `_ensaio` e ser diferente da base em funcionamento. A base em funcionamento só é lida. A base de ensaio não está ligada à aplicação, ao serviço de impressão nem a serviços externos, por isso nada do que é restaurado imprime ou envia. As escritas do ensaio ficam fora dos registos binários. Se os registos tiverem escritas na base de ensaio, o ensaio é recusado.
4. **Aplicar os incrementais** até ao ponto, com os nomes da base trocados para a de ensaio.
5. **Provar:**
   - **estrutura:** migrações iguais ao manifesto e ao código; se faltarem migrações do código, aviso: num restauro real corre-se `php artisan migrate`;
   - **chaves estrangeiras:** nenhum registo órfão em nenhuma das chaves;
   - **vendas:** cada total igual à soma das suas linhas;
   - **stock:** cada saldo igual à soma dos seus movimentos;
   - **comparação com a base em funcionamento:** contagens e somas de auditoria, linhas de venda, pagamentos, movimentos de caixa e de stock iguais até ao último registo restaurado; estes registos nunca se alteram;
   - **últimas referências:** última venda, pagamento, movimento e registo de auditoria restaurados, e quantos há depois na base em funcionamento;
   - **chave da aplicação:** a APP_KEY atual lê os dados cifrados da cópia;
   - **impressão:** cópias por imprimir na base restaurada, que não foram enviadas.
6. **Medir:**
   - o tempo total, comparado com o objetivo de 2 horas (RTO);
   - os dados que se perderiam: do fim da última cópia ao momento do ensaio ou ao ponto escolhido, comparado com 15 minutos (RPO).
7. **Registar:**
   - relatório em `<pasta das cópias>\ensaios\AAAAMMDD-HHMMSS-ensaio-N.txt` (e `.json`);
   - registo na base e na auditoria, com o responsável;
   - estado «aprovado» ou «falhou»: falha qualquer verificação, e o tempo ou a perda acima do objetivo dão «atenção».

   Sem `--manter`, a base de ensaio é apagada no fim. Com `--manter`, fica e os ficheiros são extraídos para `ensaios\ficheiros-N`.

O ensaio mede o restauro da base, não o «arranque até operação utilizável» completo do doc 16, passo 6. Esse inclui ligar a aplicação à base restaurada e verificar utilizadores e pedidos no ecrã, e é feito no restauro real assistido.

## Restauro real (procedimento de manutenção)

Não há botão nem comando que substitua a base em funcionamento. Num desastre, com o técnico e o aprovador de restauro:

1. Parar as escritas:
   - `php artisan down`;
   - fechar a janela do serviço de impressão;
   - parar a tarefa agendada de cópias, para não misturar.

   Se o servidor antigo ainda arrancar, não o voltar a ligar à rede ao mesmo tempo (doc 16: impedir dupla operação).
2. Copiar a pasta das cópias para o servidor novo e instalar o sistema (`preparar-local.ps1`, `preparar-copias.ps1`). Repor no `.env` a **APP_KEY original**.
3. `artisan copia:ensaiar --utilizador=... --manter` (com `--ate` se for preciso parar antes de um erro). Confirmar que o ensaio foi aprovado.
4. Como root no MySQL, dar à conta da aplicação acesso à base restaurada (`GRANT ALL ON restaurante_ensaio.* TO 'restaurante_dev'@'localhost'`). No `.env`, mudar `DB_DATABASE=restaurante_ensaio` e escolher outro nome para ensaios futuros (`BACKUP_REHEARSAL_DATABASE=restaurante2_ensaio`). Copiar `ensaios\ficheiros-N\local\*` para `storage\app\private\` e `ensaios\ficheiros-N\public\*` para `storage\app\public\`. Correr `php artisan migrate`.
5. Antes de reabrir:
   - rever as cópias por imprimir (o relatório diz quantas);
   - **reconciliar os pagamentos digitais feitos depois do ponto restaurado**, para não cobrar duas vezes o que o banco recebeu mas a cópia perdeu.

   Depois `php artisan up`, nova cópia completa e voltar a agendar.

Este procedimento só foi ensaiado até ao passo 3. Um comando de restauro real assistido fica proposto para um incremento seguinte (OPS-B).

## Limites e pendências

- **Sem cópia fora do local nem cifra.** A cópia é tão privada como a pasta onde fica: contém dados pessoais e financeiros. O acesso ao disco externo deve ser restrito ao administrador. Para cópia externa ou cloud cifrada, decisão futura (doc 16).
- **Um disco externo ligado sempre ao servidor protege de avaria do disco, não de roubo, incêndio ou vírus.** Recomenda-se rodar dois discos e levar um para fora do restaurante. É uma proposta: a decisão é do responsável.
- **Responsável (D-17):** o administrador, por decisão em DEC-026: cópias, custódia da APP_KEY, restauro e suporte técnico. Falta escrever o nome na ficha quando a conta real existir.
- **Alertas só no ADM e na consola.** Não há envio por e-mail ou SMS: alguém tem de olhar para o Diagnóstico. Proposta: incluir na rotina diária do gerente.
- **Um MySQL só.** Não há réplica. Se o disco do servidor avariar, perdem-se os registos desde a última cópia incremental: até cerca de 15 minutos, se a tarefa estiver a correr.
- Sem o utilizador de cópias, ou com os registos binários desligados, só há cópias completas diárias: a perda pode ir até um dia. O ADM avisa.
- Os testes automáticos das cópias reais precisam de `scripts\preparar-copias.ps1 -Testes` no computador de desenvolvimento. Sem isso, esse teste é saltado e os restantes correm.

## Ficha do ensaio no servidor (preencher)

| Campo | Valor |
| --- | --- |
| Data / responsável (nome e função) | |
| Pasta das cópias (disco, local físico) | |
| Cópia ensaiada / ponto escolhido | |
| Resultado do `copia:ensaiar` (aprovado/falhou) e relatório | |
| Tempo de restauro (RTO) / perda medida (RPO) | |
| Tamanho da cópia completa / tempo da cópia | |
| APP_KEY guardada por (custodiante) e onde | |
| Tarefa agendada a correr (sim/não; última cópia incremental) | |
| Problemas e correções | |
