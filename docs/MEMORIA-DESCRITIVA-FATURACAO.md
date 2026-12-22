# Memória descritiva do programa de faturação

Modelo de texto para juntar ao pedido de autorização de faturas processadas por computador, na Direção da Área Fiscal. **É um rascunho para o contabilista rever**: os campos entre parênteses retos são preenchidos pelo restaurante. Não indica nenhuma autorização já concedida.

## 1. Requerente

| Campo | Valor |
| --- | --- |
| Nome legal | [preencher] |
| NUIT | [preencher] |
| Morada do estabelecimento | [preencher] |
| Atividade | Restauração |
| Regime de IVA | [confirmar com o contabilista] |
| Contacto | [preencher] |

## 2. O programa

Sistema de gestão do restaurante desenvolvido à medida. Funciona num servidor instalado no próprio restaurante, usado pelos caixas através da rede local, mesmo sem Internet. Tecnologia: PHP 8.4, Laravel 13 e base de dados MySQL 8.4.

## 3. Documentos emitidos

| Documento | Numeração | Quando |
| --- | --- | --- |
| Fatura | `FT ano/número` | Quando a venda é paga ou entregue a crédito, ou a pedido do cliente |
| Nota de crédito | `NC ano/número`, com a fatura a que se refere e o motivo | Devolução, cancelamento ou correção dos dados do cliente, com autorização do gerente |

Cada documento indica: nome, morada e NUIT do restaurante; nome, NUIT e morada do cliente, quando indicados; número e data de emissão; quantidade e descrição dos produtos; preço unitário; descontos; taxa de IVA; valor sem imposto; valor do IVA; total em meticais; meio de pagamento; a menção «Processada por computador» e a referência da autorização.

## 4. Numeração

Sequencial, uma série por tipo de documento e por ano. O número é atribuído pelo servidor no momento em que o documento é gravado, com a série bloqueada, para não haver repetições nem falhas entre os vários caixas. O operador não escolhe nem altera números.

## 5. Integridade

- Um documento emitido não pode ser alterado nem apagado no programa. Uma correção faz-se por nota de crédito e, se for o caso, nova fatura.
- O documento guarda os dados do momento da emissão; mudar um preço ou um nome depois não o afeta.
- O programa recusa emitir se o relógio do servidor estiver atrasado em relação ao último documento.
- Cada utilizador entra com a sua conta. As emissões, correções, segundas vias e alterações de configuração ficam registadas com o responsável, a data e a hora.
- A primeira impressão sai como «Original» e as seguintes identificadas como reimpressão, com o motivo.

## 6. Cálculo do IVA

Os preços de venda incluem o imposto. Para cada taxa: valor sem IVA = total ÷ (1 + taxa), arredondado ao centavo; IVA = total − valor sem IVA. O valor é depois repartido pelas linhas dessa taxa sem diferença de centavos. Exemplo a 16%: total 350,00; valor sem IVA 301,72; IVA 48,28.

## 7. Conservação e cópias

Os documentos ficam na base de dados do servidor. Há uma cópia completa por dia e cópias parciais a cada 15 minutos, verificadas, com teste de recuperação. Prazo de conservação: [confirmar com o contabilista].

## 8. Consulta e exportação

O programa lista os documentos por mês, com totais por taxa, volta a imprimir qualquer um em A4 e exporta o mês para um ficheiro CSV. O programa não comunica diretamente com a Autoridade Tributária.

## 9. Anexos

1. Fatura de exemplo em 80 mm e em A4.
2. Nota de crédito de exemplo.

Para os obter: em modo ensaio, faça uma venda e abra-a em Gestão → Finanças → Faturas emitidas. Os exemplos saem com a marca «ENSAIO».
