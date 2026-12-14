# Fase 1 — Fundação Técnica

Entrega de **11/12/2026**, autorizada por DEC-007. Implementação em `restaurante-core/`, sobre Laravel oficial, não um protótipo estático.

## Implementado

| Área | Resultado |
| --- | --- |
| Ambiente | PHP/Composer/MySQL portáteis; bases e credenciais separadas; lockfiles de dependências |
| Identidade | Login por utilizador normalizado, logout, troca de palavra-passe e criação local do primeiro administrador |
| Recuperação | Segredo aleatório de uso único, validade de 30 minutos, revogação de sessões e troca obrigatória |
| Autorização | Sete perfis acumuláveis; concessão individual; negação individual prevalece; recusa por defeito e âmbito por estabelecimento |
| Administração interna | Ações partilhadas para mudar direitos, suspender/ativar conta e recuperar acesso, com reautenticação e motivo |
| Proteções | Sem autoalteração de direitos; último administrador efetivo protegido; versão de acesso verificada em cada pedido |
| Auditoria | Acessos relevantes, recusas e alterações de identidade, com contexto permitido por lista; segredos excluídos |
| Dados partilhados | Estabelecimentos, membros, salões, mesas, dispositivos, categorias, produtos e preços decimais versionados |
| Interface | Login, início autenticado, troca de palavra-passe e entrada administrativa de configuração; Blade/Bootstrap local |

Os controllers administrativos chamam ações em `app/Actions/Identity/`. As interfaces comerciais reutilizarão o mesmo núcleo. O catálogo completo de direitos prepara as fases seguintes; possuir uma chave de permissão não significa que a operação comercial esteja implementada.

## Evidência

**33 testes / 140 asserções em MySQL 8.4**, nas classes AuthenticationTest, AuthorizationTest e IntegrityTest. Incluem autenticação e logout, limitação temporária, CSRF, recuperação única/expirada, reautenticação, suspensão, revogação, último administrador, autoelevação, âmbito, atomicidade, auditoria sem credenciais, chaves estrangeiras, unicidade, moeda MZN e preços decimais.

Os critérios de identidade de TS-02 a TS-07 têm ensaios correspondentes na fundação. TS-01 tem recusa de acesso administrativo anónimo; a criação de staff pela interface será testada quando existir esse endpoint. TS-04 verifica a separação de permissões; o fecho de caixa real só será ensaiado no POS. Não declarar executados os 64 cenários comerciais do documento 17.

Build Vite, requisitos Composer, migrations, compilação Blade, diagnóstico e arranque HTTP verificados. O login foi inspecionado no navegador.

## Escolhas técnicas da entrega

- PHP 8.4.28, MySQL 8.4.13, portas 3307/8000 apenas loopback. Aplicação PHP mantém UTC; apresentação usa configuração Africa/Maputo.
- Password mínima de 12 caracteres; cinco falhas por utilizador/origem por minuto e limite adicional de 50 falhas por origem/minuto.
- Recuperação dura 30 minutos; após o uso do segredo, apenas troca de password e logout são permitidos.
- Alterações de direitos/estado invalidam sessões antigas em vez de manter permissões antigas em cache.
- A ligação de um utilizador a estabelecimentos é explícita. Nesta instalação o estabelecimento principal é o âmbito selecionado; não existe seletor multi-filial.
- Preços são decimal(19,6), recuperados como strings; não há motor de vendas/impostos ou conversão de moeda.
- O catálogo ainda não tem ação de publicação de preços: sobreposição de vigências, canal, tipos operacionais e flags de stock serão tratados com o catálogo comercial, antes de expor escrita na interface.
- Mudanças administrativas serializam por estabelecimento para preservar o último administrador; os efeitos e a auditoria de sucesso são gravados na mesma transação.
- Bootstrap inicial não tem utilizador ou password predefinidos. A base de desenvolvimento permanece sem funcionários até o responsável executar o comando local.

Estas são escolhas técnicas de implementação dentro do âmbito autorizado; não novas aprovações comerciais atribuídas ao utilizador.

## Limites e próximo passo

**Próxima entrega: ADM básico.** Construir ecrãs para utilizadores/perfis, salões/mesas/dispositivos, configurações e auditoria, reutilizando as ações existentes. Depois avançar para POS, ERP e MVL.

Não estão implementados vendas, caixa, pagamentos, stock operacional, produção, QR, sincronização cloud, impressoras, KDS ou reprodução de TVs. Não foi realizado piloto com quatro caixas ou corte real da Internet. Recursos locais e a arquitetura preparam esse ensaio, sem o substituir.

Arranque, primeiro acesso e recuperação estão em [AMBIENTE.md](AMBIENTE.md). A aplicação pode ser aberta em [127.0.0.1:8000/login](http://127.0.0.1:8000/login) enquanto o servidor local estiver ligado.

