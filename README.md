# Sistema integrado de restaurante

Quatro interfaces — POS, ERP, ADM e MVL — sobre um único núcleo Laravel e uma base MySQL. Primeira instalação prevista: um restaurante, um salão com 20 mesas, quatro caixas, um KDS e duas TVs independentes.

## Estado real — 14/12/2026

**Fase 3 — POS completo (POS-A a POS-H) implementado e verificado.** Catálogo, pedidos, vendas internas, caixa, pagamentos manuais, troco, fecho, descontos, cancelamentos, devoluções, reembolsos e atendimento de mesas (juntar/libertar, transferências, divisão por itens e por pessoas) ecrã de cozinha (envio, preparação, pronto e entrega), takeaway e entregas por zonas, comprovativos impressos (original/reimpressão), desconto em atendimento e transferência entre caixas sobre o núcleo partilhado em `restaurante-core/`. **ERP-B — stock** disponível em `/erp`: compras com aprovação e receção integral, lotes com custo de compra, transferências, desperdícios/ajustes aprovados, contagens e faltas. **ERP-C — receitas e produção**: receitas versionadas, consumo de ingredientes quando a cozinha confirma a preparação (uma só vez), saída de bebidas/produtos em stock na entrega, produção para stock por parcelas, faltas só com autorização do gerente e ativação do stock por corte explícito. **ERP-D — B2B**: clientes com crédito aprovado pelo gerente (limite e prazo), cotações versionadas com validade e aceite único, sinais recebidos no caixa como crédito do cliente, entregas parciais com alocação única do sinal, limite verificado em cada compromisso, produção explícita e cancelamento só do remanescente. **ERP-E — financeiro operacional**: despesas aprovadas pelo gerente, contas a pagar de compras recebidas, pagamentos parciais (dinheiro só pelo caixa), anulações com histórico, devolução de sinais, reconciliação digital por referência e resumo do período. **ERP-F — relatórios**: vendas e margem por produto (custo do lote; custo provisório ou indisponível nunca vira margem de 100 %), recebimentos e caixa, stock valorizado e validade, compras, produção e perdas, clientes B2B, com fórmula de cada indicador e exportação CSV auditada. **MVL-A — equipa no telemóvel** em `/mvl`: o garçom abre ou retoma mesas, adiciona produtos, envia para a cozinha, entrega os prontos e pede a conta ao caixa, sem receber pagamentos; sem rede, o envio fica «por confirmar» e repete-se sem duplicar. **MVL-B — cliente pelo QR da mesa**: QR emitido e impresso no ADM; cada telemóvel tem a sua sessão e vê só os próprios pedidos; o pedido espera a aprovação do garçom ou caixa antes da cozinha; preço alterado volta ao cliente para aceitar. **MVL-C — chamadas**: o cliente chama o garçom ou pede a conta pelo telemóvel; uma chamada ativa por tipo, um garçom responsável e histórico. Suíte: **197 testes / 3 329 asserções em MySQL**, incluindo concorrência real. Fundação Técnica e ADM básico continuam disponíveis.

A conta do primeiro administrador ainda deve ser criada pelo responsável, com palavra-passe escolhida no terminal. Não existem funcionários nem credenciais padrão na base de desenvolvimento.

O sistema emite faturas e notas de crédito numeradas (DEC-026), em ensaio marcadas «ENSAIO». **Ainda não tem autorização da Autoridade Tributária**: ver [faturação](docs/FATURACAO.md), que explica também a gaveta do dinheiro e a base limpa para começar a sério. Ver [entrega e limites do POS](docs/FASE-3-POS-BALCAO.md).

## Abrir e criar o primeiro acesso

Na raiz deste projeto, em PowerShell:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\criar-administrador.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\iniciar-local.ps1
```

Abrir [aplicação local](http://127.0.0.1:8000/login). O primeiro comando pede nome do restaurante, nome do administrador, utilizador e palavra-passe oculta. O segundo mantém a aplicação aberta; Ctrl+C para o servidor web. O MySQL continua local.

Instalação/reprodução do ambiente Windows e verificações:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\preparar-local.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\testar.ps1
```

O instalador usa `.tools/`, sem alterar o PATH permanente. Não substitui bases ou ficheiros privados existentes. Requer Windows x64, Node/npm, Git, curl, tar e runtime Microsoft Visual C++ 2022 disponível. As dependências de PHP e frontend estão fixadas pelos lockfiles.

## Documentação

- [Índice e regras aprovadas](docs/00-INDICE.md)
- [Fase 3 — POS de balcão e próximos incrementos](docs/FASE-3-POS-BALCAO.md)
- [Fase 4 — ERP-B stock, compras e contagens](docs/FASE-4-ERP-STOCK.md)
- [Fase 4 — ERP-C receitas, consumo e produção](docs/FASE-4-ERP-C-RECEITAS.md)
- [Fase 4 — ERP-D clientes, crédito e encomendas B2B](docs/FASE-4-ERP-D-B2B.md)
- [Fase 4 — ERP-E financeiro operacional](docs/FASE-4-ERP-E-FINANCAS.md)
- [Fase 4 — ERP-F relatórios e exportações](docs/FASE-4-ERP-F-RELATORIOS.md)
- [Fase 5 — MVL-A equipa no telemóvel](docs/FASE-5-MVL-A-EQUIPA.md)
- [Fase 5 — MVL-B cliente pelo QR](docs/FASE-5-MVL-B-CLIENTE-QR.md)
- [Fase 5 — MVL-C chamadas de atendimento](docs/FASE-5-MVL-C-CHAMADAS.md)
- [Fase 5 — MVL-D PWA e rede local](docs/FASE-5-MVL-D-PWA-REDE.md)
- [DEV-A — serviço e fila de impressão](docs/DEV-A-IMPRESSAO.md)
- [DEV-B — TVs independentes e playlists](docs/DEV-B-TVS.md)
- [OPS-A — cópias de segurança e restauro de ensaio](docs/OPS-A-COPIAS-E-RESTAURO.md)
- [Entrega da fase 2 — ADM básico](docs/FASE-2-IMPLEMENTADA.md)
- [Entrega da fase 1 e limites](docs/FASE-1-IMPLEMENTADA.md)
- [Ambiente, arranque e recuperação](docs/AMBIENTE.md)
- [Faturação, gaveta e base limpa](docs/FATURACAO.md)
- [Memória descritiva para o pedido à AT (rascunho)](docs/MEMORIA-DESCRITIVA-FATURACAO.md)
- [Guião de ensaio de um dia completo](docs/GUIAO-DE-ENSAIO.md)
- [Checklist da Fundação Técnica](docs/FUNDACAO-TECNICA.md)
- [Catálogo de regras de negócio](docs/03-REGRAS-DE-NEGOCIO.md)
- [Decisões e pendências](docs/11-DECISOES-E-PENDENCIAS.md)
- [Arquitetura](docs/ARQUITETURA.md)

As 20 políticas de negócio foram validadas em DEC-004 a DEC-006. Autorizações: Fundação Técnica em DEC-007, ADM básico em DEC-008 e POS em DEC-009. Sequência: **Documentação → Fundação Técnica → ADM básico → POS → ERP → MVL**.

