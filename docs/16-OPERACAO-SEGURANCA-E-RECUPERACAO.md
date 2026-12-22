# Operação, segurança, capacidade e recuperação

Versão 0.2 · Plano proposto para homologação. Metas abaixo são hipóteses de ensaio; não garantias de desempenho, prazos legais ou infraestrutura já instalada.

## Topologia inicial

Servidor local com aplicação/base de dados; quatro POS, um KDS, dois leitores de TV e dispositivos staff na rede autorizada. Rede de clientes acede apenas às funções públicas necessárias. Não expor MySQL, consola administrativa ou serviço de impressão à Internet ou Wi-Fi de clientes.

HTTPS deve funcionar nos dispositivos reais; escolher DNS e certificados conforme rede e política operacional. «Servidor local» não dispensa autenticação, atualizações ou proteção dos backups. Máquina de desenvolvimento não é automaticamente servidor de produção.

Ambientes separados: desenvolvimento com dados sintéticos, testes com base descartável identificada, homologação com equipamento/pessoas representativos, produção com dados reais. Chaves e contas distintas. Nome do ambiente visível em homologação para evitar confundir comprovativos de ensaio com operações reais.

## Perfil de carga para ensaio

Proposta: quatro caixas simultâneos, um KDS, duas TVs, oito sessões staff e vinte sessões cliente; catálogo de 2.000 produtos e histórico sintético de 100.000 vendas. Estes números são dados de teste propostos, não dimensão comercial confirmada.

| Operação | Meta de ensaio proposta | Limite da medição |
| --- | --- | --- |
| Pesquisa de catálogo | p95 ≤ 500 ms no servidor | Catálogo carregado/indexado; medir também dispositivo |
| Guardar pedido/venda local | p95 ≤ 1 s | Exclui aprovação humana e impressão |
| Propagar pedido ao KDS | p95 ≤ 2 s após commit | Transporte local saudável |
| Carregar ecrã operacional | p95 ≤ 2 s na LAN | Assets locais, dispositivo de referência |
| Sessão contínua | Um turno de 8 h sem perda de operações | Simular falhas/reconexão e verificar saldos |
| Erros de integridade em concorrência | Zero duplicações/saldos perdidos | Contagens e invariantes, não só HTTP 200 |

Registar hardware, sistema operativo, versões, dataset, concorrência e latência. Se a meta falhar, medir antes de adicionar cache/infraestrutura. Cache não pode ser fonte de verdade de saldo ou autorização.

## Sessões, dispositivos e dados

Identidade e permissões seguem documento 04. TLS, cookies adequados, CSRF, invalidação de sessão, limitação de tentativas e validação de inputs entram na Fundação Técnica. Dispositivo revogado perde acesso no pedido seguinte; token não fica em logs nem é reutilizado por várias TVs.

Dados privados só nos ecrãs autorizados. Fotos/vídeos de TV são separados de comprovativos financeiros. Upload tem tipo/tamanho real verificado e armazenamento sem execução. Exportação é autorizada e auditada; não disponibilizar ficheiros privados através de URL previsível.

Segredos locais em configuração protegida fora do Git. Cópias de segurança incluem chaves necessárias ao restauro de dados cifrados, armazenadas separadamente com acesso controlado. Não cifrar dados sem planear a recuperação da chave.

## Plano de backup proposto

Objetivos iniciais de ensaio: perda máxima de dados de 15 minutos (RPO) e recuperação em até 2 horas (RTO), sujeitos ao hardware e ensaio. Estes objetivos exigem desenho real de backup incremental/binlog e restauro, não são garantidos por uma cópia diária.

Proposta: cópia consistente diária da base, logs incrementais protegidos ao longo do dia, assets/documentos necessários, configuração recuperável, manifesto de versões e checksums. Pelo menos uma cópia fora da máquina operacional; cópia externa/offsite cifrada quando a conectividade permitir. Backup e cloud são mecanismos distintos.

Retenção operacional inicial para avaliação: sete cópias diárias e quatro semanais; retenção de documentos/financeiro será definida no dossier fiscal e pode exigir mais. Não apagar dados legais ou operacionais com base nesta rotação de backups. Monitorizar espaço e testar que a falha da cópia gera alerta.

Responsáveis a nomear antes do piloto: operador de backup, custodiante de chaves, aprovador de restauro e suporte técnico. Sem nomes reais confirmados, funções ficam explícitas no plano e impedem declarar prontidão operacional.

## Procedimento de restauro de ensaio

1. Escolher cópia e ponto de recuperação; verificar checksums, chaves e versões.
2. Restaurar em máquina/base isolada, com envios externos e impressão desativados.
3. Aplicar incrementais até ponto escolhido e documentar o intervalo perdido.
4. Verificar arranque, utilizadores, pedidos, vendas, pagamentos, stock e relações.
5. Reconciliar totais amostrados e últimas referências com evidências disponíveis.
6. Medir tempo real até operação utilizável e comparar RTO/RPO.
7. Registar relatório, falhas, correções e responsável. Não anunciar backup validado se só foi criado um ficheiro.

Restauro real exige parar escritas no servidor antigo e impedir dupla operação. Antes de reabrir, reconciliar pagamentos externos efetuados após o ponto restaurado; evitar nova cobrança de transação que o banco recebeu mas o backup perdeu.

Atualização 21/12/2026 (OPS-A, DEC-022): o plano e o procedimento de ensaio acima existem no software. Há cópia completa diária verificada, incrementais por registos binários a cada 15 min, rotação 7+4, ensaio isolado até um ponto escolhido com reconciliações e medição de RTO/RPO, e evidência no ADM › Diagnóstico. Ainda não foram ensaiados no servidor do restaurante e os responsáveis estão por nomear. Faltam a cópia fora do local e a cifra. O restauro real é um procedimento de manutenção documentado em [OPS-A-COPIAS-E-RESTAURO.md](OPS-A-COPIAS-E-RESTAURO.md).

## Resposta a incidentes

| Incidente | Comportamento do sistema | Ação operacional |
| --- | --- | --- |
| Internet indisponível | POS/KDS locais continuam; digitais externos não presumidos pagos | Confirmar meios disponíveis e registar pendências |
| LAN/servidor indisponível | Mostrar falha; nenhuma confirmação local fictícia | Interromper escritas, avaliar rede/energia; procedimento manual só se definido pelo restaurante |
| Disco cheio | Falhar comando sem sucesso parcial | Alertar, preservar evidência, libertar espaço por procedimento controlado |
| Impressora sem papel | Job pendente/falhou; venda preservada | Corrigir dispositivo e reimprimir de forma identificada |
| Resultado de impressão desconhecido | Job indeterminado | Verificar impressão física antes de reemitir |
| Pagamento digital divergente | Caso pendente, saldo não falsificado | Gerente consulta evidência e resolve crédito/reembolso |
| Base restaurada | Operação suspensa até validação | Conciliar últimos pagamentos e referências antes de abrir |
| Conta/dispositivo comprometido | Revogar acesso, preservar auditoria | Identificar operações afetadas; mudar segredo; não apagar trilho |
| Falha de worker/KDS | Outbox/fila persistem; estado degradado | Reiniciar consumidor idempotente e comparar backlog |

Níveis propostos: crítico = impossibilidade de vender ou risco de integridade; alto = módulo essencial degradado; normal = defeito sem perda operacional. Sem SLA externo contratado, não prometer atendimento 24/7.

## Deploy, migração e rollback

Antes: versão identificada, notas, testes da entrega, backup validado, espaço e janela. Durante: impedir escritas quando migração não for compatível; executar migrações controladas; compilar/servir assets locais; reiniciar consumidores; verificar saúde. Depois: teste operacional curto e observação de erros, saldos e filas.

Preferir mudanças de dados compatíveis em etapas. Reverter código não desfaz automaticamente movimentos ou schema. Se houver dados novos incompatíveis, restaurar pode perder operações: decidir e reconciliar explicitamente. Nunca executar limpeza destrutiva automática para «corrigir» migração.

## Monitorização mínima

Estado da aplicação/base, espaço livre, fila/outbox mais antiga, taxa de falhas, duplicações recusadas, pagamentos indeterminados, stock negativo/custos provisórios, dispositivos sem sinal e backup/restauro. Alertas têm responsável, referência e estado; repetir aviso não cria automaticamente nova compra, ajuste ou reembolso.

## Começar a operação real (DEC-026)

`scripts\base-limpa.ps1` apaga os dados do ensaio com palavra-passe de administrador, cópia completa verificada e confirmação escrita, e recusa correr depois da primeira venda real. Procedimento em [FATURACAO.md](FATURACAO.md).

## Fronteira fiscal e privacidade

Não há taxas, obrigações de reporte ou prazos legais confirmados neste documento. Dossier em [19](19-VALIDACOES-EXTERNAS.md). Validar dados pessoais necessários, acessos, exportação, retenção e eliminação por categoria antes de produção. Até lá, usar dados sintéticos no desenvolvimento e não anunciar conformidade.
