# Fundação Técnica — plano executável

Checklist técnica da versão 0.2. Fase 1 autorizada por DEC-007 e implementada em 11/12/2026: 33 testes/140 asserções em MySQL. Ver [evidência, escolhas técnicas e limites](FASE-1-IMPLEMENTADA.md). Validações externas e módulos comerciais continuam pendentes.

## FT-00 — Recuperar e preparar (concluída)

- [x] Recuperar o histórico textual disponível e consolidar decisões atuais.
- [x] Registar pendências sem voltar a perguntar o que já foi decidido.
- [x] Verificar ferramentas disponíveis e criar diagnóstico repetível.
- [x] Definir arquitetura, limites e entregas da Fundação Técnica.

## FT-01 — Ambiente e Laravel (concluída)

- [x] Disponibilizar PHP compatível, extensões necessárias e Composer.
- [x] Disponibilizar MySQL e preparar base/utilizador de desenvolvimento e base de testes.
- [x] Criar aplicação oficial Laravel 13 em `restaurante-core/`.
- [x] Configurar `.env` local, `.env.example` sem segredos, chave da aplicação e MySQL.
- [x] Configurar português, MZN e Africa/Maputo.
- [x] Instalar apenas dependências necessárias de Bootstrap/Vite e compilar assets locais.
- [x] Executar verificação de requisitos, migrations e teste de arranque em MySQL.

Aceitação: aplicação abre localmente, liga a MySQL, executa migrations e compila assets. Guardar comandos e resultados reais em docs/AMBIENTE.md. Não substituir silenciosamente MySQL por SQLite para declarar sucesso.

## FT-02 — Identidade e acessos (concluída)

- [x] Login/logout e criação segura do primeiro administrador.
- [x] Perfis: administrador, gerente, caixa, garçom, cozinha, stock e financeiro.
- [x] Permissões por perfil e por utilizador, com precedência explícita e negação por defeito.
- [x] Rotas autenticadas e autorização no servidor.
- [x] Auditoria mínima de acessos relevantes e alterações administrativas.

Aceitação: login válido funciona; inválido falha; tentativas são limitadas; logout invalida sessão; anónimo não entra no ADM; caixa não altera utilizadores/permissões por URL direta. Mudança de permissão tem efeito e fica auditada. Nenhum segredo é registado nos logs.

## FT-03 — Estrutura partilhada (concluída)

- [x] Migrations/modelos de estabelecimento, salão, mesas, terminais, categorias e produtos.
- [x] Dados demonstrativos opcionais: um salão, 20 mesas e quatro terminais POS; não criar funcionários reais nem passwords fixas.
- [x] Prever registo de um KDS e duas TVs; reprodução e cozinha continuam fora desta entrega.
- [x] Testes de unicidade, relações e validação de preços/quantidades aplicáveis ao catálogo.
- [x] Layout Blade/Bootstrap base, branco e em português, com recursos locais.

Aceitação: instalação limpa reproduzível; relações válidas em MySQL; testes essenciais passam; autenticação e base partilhada prontas para ADM básico.

## Limite da fase

Sem POS completo, pagamentos reais, movimentos de stock, receitas, produção, sincronização cloud, API M-Pesa/e-Mola, emissão fiscal ou ligação a hardware. Estruturas de dados não contam como módulos funcionais.

## Sequência posterior

1. **ADM básico:** gerir utilizadores, permissões, mesas, terminais e consultar auditoria.
2. **POS:** catálogo operacional e venda direta, caixa/pagamentos; depois mesas, takeaway, delivery e KDS. Testar quatro terminais e perda de Internet.
3. **ERP:** comercial, compras/inventário, produção, B2B/finanças e relatórios, em entregas distintas.
4. **MVL:** staff; menu/pedido QR com aprovação; atendimento; PWA/conectividade.

TVs, impressão e hardware entram junto das funcionalidades correspondentes. QA acompanha cada entrega. Cloud, multi-filial, automação e otimizações avançadas ficam no roadmap futuro; não atrasam o início da Fundação Técnica.

## Entradas prontas para planear esta fase

- [Permissões](04-PERFIS-E-PERMISSOES.md): catálogo de ações, negação por defeito, âmbitos e ciclo de identidade.
- [Dados](14-DICIONARIO-DE-DADOS.md): entidades da fundação e convenções; não criar todas as entidades futuras agora.
- [Ecrãs](10-EXPERIENCIA-E-ECRAS.md): UI-01 a UI-04 e componentes base.
- [Testes](17-CENARIOS-DE-TESTE.md): TS-01 a TS-08, TS-62 e verificações pertinentes de UI.
- [Backlog](18-BACKLOG-E-ENTREGAS.md): FT-A a FT-F, depois ADM-A a ADM-D.

PR-12 e PR-13 foram implementadas no âmbito da fundação e verificadas em MySQL. Os ecrãs completos de gestão de staff continuam no ADM básico.

## Critérios de saída completos

Instalação limpa reproduzível; conexão MySQL e migrations verificadas; login/logout/recuperação seguros; utilizadores e direitos funcionais no servidor; establishment/salão/mesas/terminais/catálogo básicos persistidos; auditoria sem segredos; assets locais compilados; testes essenciais com resultados guardados; README de arranque e limitações atualizado.

Checklist atualizada com base em implementação e ensaios reais, não por conclusão da documentação. O primeiro administrador da instalação deverá ser criado pelo responsável através do procedimento local; não existem contas ou passwords padrão. A implantação no restaurante e os ensaios de quatro caixas/equipamentos continuam fora desta entrega.
