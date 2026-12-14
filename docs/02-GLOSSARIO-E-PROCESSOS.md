# Glossário e processos partilhados

Versão 0.2. Definições propostas para uniformizar a documentação, respeitando as regras confirmadas. Os estados detalhados do documento 13 prevalecem sobre os exemplos introdutórios desta página.

| Termo | Significado de trabalho |
| --- | --- |
| Interface | Forma de utilizar o mesmo sistema: POS, ERP, ADM ou MVL |
| Terminal | Posto/dispositivo identificado; não é o utilizador |
| Operador | Pessoa autenticada responsável pela ação |
| Sessão de caixa | Período entre abertura e fecho de um caixa; regras de partilha ainda pendentes |
| Pedido | Intenção de consumir produtos e instruções de atendimento/preparação |
| Conta/comanda | Agrupamento de consumos a liquidar, por exemplo numa mesa |
| Venda | Registo comercial interno imutável confirmado no checkout para quantidades selecionadas; pode estar por pagar. PR-05 proposta, documento fiscal separado. |
| Pagamento | Registo de valor recebido ou pendente de confirmação |
| Liquidação | Aplicação de pagamento confirmado ao saldo de uma conta/venda |
| Preparação | Execução na cozinha de um pedido de consumo |
| Produção | Transformação de ingredientes em produto, sob pedido ou programada |
| Reserva de stock | Quantidade comprometida, distinta de consumo físico |
| Movimento de stock | Entrada, saída, transferência ou ajuste com origem rastreável |
| Aprovação | Autorização de uma operação concreta por pessoa competente |
| Estorno | Registo corretivo ligado ao original; não apagar o histórico |
| Offline local | Sem Internet, mas com servidor e rede local disponíveis |
| Sincronização | Troca futura de dados entre servidor local e cloud |

Separar pedido, preparação e pagamento evita tratar um pedido pronto como pago ou cobrar antes da confirmação de um meio digital. Os nomes finais dos estados serão fechados com os fluxos.

## Processos de referência

| Processo | Caminho normal | Exceções a especificar |
| --- | --- | --- |
| Venda direta | Caixa autorizado → produtos → total → pagamento → registo/comprovativo | Pagamento pendente, parcial, cancelamento, repetição do envio |
| Mesa | Abrir atendimento → adicionar consumo → cozinha → entrega → conta → caixa | Transferir/juntar/dividir, cancelamento após preparação |
| QR | Menu → enviar pedido → funcionário aprova → cozinha | Rejeição, alteração de preço, mesa encerrada, repetição |
| Compra | Pedido → gerente aprova → receção integral → stock | Entrega incompleta, divergência, devolução e revisão autorizada |
| Produção | Receita → confirmar preparação/produção → consumir ingredientes | Falta, substituição, rendimento, desperdício, cancelamento |
| B2B | Cotação → encomenda → preparação/produção → entrega → recebimento | Sinal, crédito, entrega parcial; regras ainda pendentes |

Os caminhos de compra, QR e consumo obedecem às regras confirmadas. As restantes sequências detalhadas são propostas, não estados implementados.

## Separação de estados proposta

Pedido: rascunho, pendente de aprovação (QR), aprovado, cancelado. Preparação: por preparar, em preparação, pronto, entregue. Pagamento: pendente, confirmado, rejeitado, estornado. Conta: aberta, parcialmente liquidada, liquidada, encerrada.

O documento 13 especifica atores, transições por parcela/item, efeitos e condições de encerramento. As políticas D-02, D-05 e D-06 foram aprovadas em DEC-004 e DEC-005.

Na versão 0.2 essas transições estão redigidas em [13 — Estados e transações](13-ESTADOS-E-TRANSACOES.md) com base nas propostas PR-02, PR-05 e PR-06. A ratificação das propostas permanece distinta da redação técnica.

## Cardinalidades de negócio propostas

Um atendimento agrega uma ou mais mesas e vários pedidos. Um pedido contém itens; cada item pode ter várias parcelas de preparação e várias porções de liquidação. A venda interna referencia porções de itens e pertence a um atendimento/encomenda de origem. Uma porção não pertence a duas vendas.

Uma venda recebe vários pagamentos/alocações; um recebimento de cliente pode distribuir-se por várias vendas mediante alocações explícitas. Reembolso não elimina o recebimento original. Uma venda pode ter vários documentos fiscais associados segundo as regras do adaptador a validar, nunca por pressupor correspondência universal um-para-um.

Uma receita tem versões imutáveis quando usadas. Uma ordem de produção possui parcelas com consumo e conclusão identificados. Uma compra tem uma confirmação integral de receção, à qual ficam ligadas eventuais correções e devoluções.
