# Fase 2 — ADM básico

Entrega local de **11/12/2026**, autorizada pelo pedido «agora inicia a fase 2, ADM básico» e pelo pedido de continuação. Registo DEC-008. O código reutiliza o núcleo Laravel e a mesma base operacional.

## Funcionalidades implementadas

| Área | Operações disponíveis |
| --- | --- |
| Visão geral | Contagens reais do estabelecimento e atalhos de acordo com as permissões |
| Equipa | Pesquisa por nome/login, filtros por estado/perfil, paginação, criação e edição de contas |
| Acesso inicial | Segredo aleatório de uso único, mostrado apenas na resposta; obriga a definir palavra-passe |
| Perfis e direitos | Atribuição dos sete perfis aprovados; concessões/negações individuais; consulta de direitos efetivos e origem |
| Ciclo de conta | Suspensão, reativação, recuperação local, revogação de sessões e proteção do último administrador |
| Salões e mesas | Criar, editar e desativar, com códigos únicos, salão obrigatório e capacidade informativa |
| Dispositivos | Cadastro POS/KDS/TV/impressora; emitir, substituir e revogar credenciais próprias |
| Configurações | Nome de apresentação, nome legal/contacto/morada opcionais, MZN e Africa/Maputo |
| Auditoria | Pesquisa por datas, responsável, ação e alvo; detalhe antes/depois; exportação CSV autorizada |
| Diagnóstico | Consulta MySQL real, pasta de dados, recursos compilados e espaço livre observado |

Rotas principais: `/adm`, `/adm/users`, `/adm/installation/halls`, `/adm/installation/tables`, `/adm/installation/devices`, `/adm/settings`, `/adm/audit` e `/adm/diagnosis`.

## Garantias verificadas

- Todas as operações exigem sessão ativa e permissão no servidor. O estabelecimento vem da identidade autenticada; não é escolhido por um campo enviado no formulário.
- Escritas sensíveis pedem palavra-passe atual e motivo. As ações partilhadas coordenam validação, transação e auditoria.
- Os formulários levam a versão lida. Alterações concorrentes devolvem erro para revisão, sem substituir silenciosamente dados recentes.
- Não há exclusão física de funcionários, mesas, salões ou dispositivos pela interface; usa-se desativação e preserva-se histórico.
- Um salão com mesas ativas não pode ser desativado; uma mesa ativa exige salão ativo do mesmo estabelecimento.
- As credenciais dos dispositivos são aleatórias e guardadas apenas como SHA-256. Substituição/revogação invalida imediatamente a anterior.
- `GET /device/{POS|KDS|TV|PRINT}/identity` aceita Bearer e devolve apenas a identidade do próprio dispositivo. Não concede sessão de funcionário ou acesso ADM. Existe limite de pedidos.
- Estado «ativo» do dispositivo significa autorizado, nunca «ligado». O tipo não muda enquanto existir credencial válida.
- A auditoria não permite edição. Os campos antes/depois têm lista permitida, sem passwords, hashes, tokens ou conteúdo de sessões.
- Exportar exige `audit.read` e `audit.export`, reautenticação e motivo. Limite de 10 000 eventos, filtros preservados, datas Africa/Maputo e exportação auditada.
- Nenhum funcionário ou credencial padrão foi criado na base de desenvolvimento.

## Testes e revisão

**51 testes / 289 asserções passaram em MySQL**: os 33 testes da Fundação Técnica e 18 cenários novos em AdministrationTest e InstallationTest.

Cobertura nova: criação HTML/JSON e acesso temporário, unicidade e rollback, edição/versionamento, restrições de atribuição de direitos, isolamento entre estabelecimentos, pesquisa, leitura dos direitos efetivos, auditoria filtrada, exportação separadamente autorizada, conversão de datas, salões/mesas, credenciais de dispositivos, revogação e configurações.

As migrations foram aplicadas sem apagar os dados existentes. Build Vite e formatação PHP verificados. Inspeção no navegador com conta sintética na base isolada de testes: entrada, visão geral, equipa, dispositivos, formulário de edição e auditoria. A sessão de ensaio foi encerrada, o servidor temporário foi parado e a base de testes voltou a ser reconstruída pela suíte.

Laravel Boost 2.11.1 foi instalado como dependência de desenvolvimento conforme a orientação local do skeleton. As funcionalidades web e recolha de logs do navegador ficam desativadas por defeito; não são necessárias para operar o ADM.

## Limites desta entrega

- Os sete perfis base são fixos; a gestão nesta fase é atribuição/acumulação e exceções individuais. Não há editor global de perfis personalizados.
- Restrições por caixa/local de stock e bloqueios por operações comerciais abertas entram com POS/ERP. Nesta versão ainda não existem sessões de caixa nem atendimentos.
- Cadastro e identidade técnica dos dispositivos não equivalem a impressão, funcionamento do KDS ou reprodução de TVs. Não houve homologação de equipamento físico.
- Diagnóstico não executa backups/restauros nem afirma que foram realizados.
- Parâmetros fiscais, meios de pagamento, preços comerciais, sincronização cloud e funcionalidades POS/ERP/MVL permanecem fora desta fase.
- Validações automatizadas e inspeção no navegador não substituem o piloto no restaurante.

## Utilização e próxima entrega

Abrir [ADM local](http://127.0.0.1:8000/adm) e entrar com a conta criada pelo responsável. Se ainda não existe o primeiro administrador, executar na raiz:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\criar-administrador.ps1
```

[Arranque e ambiente](AMBIENTE.md). Não usar as contas temporárias de ensaio como contas de operação.

**Próxima entrega: POS**, começando pelo catálogo operacional e venda direta, de acordo com o backlog aprovado. Pagamentos, caixa, concorrência e idempotência exigem os seus próprios ensaios.

