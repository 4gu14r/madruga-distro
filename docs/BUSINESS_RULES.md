# Regras de negócio

Este documento descreve as regras aplicadas pelo backend atual. A lógica executável está principalmente em **app/Services/Stock/**, **app/Services/Transition/**, **app/Observers/TransitionItemObserver.php**, **app/Services/SmartApp/** e **app/Services/Dashboard/**.

## Cadastro de produtos e estoque

Um produto possui categoria e preço de venda. Um produto pode ter vários registros na tabela **stocks**; o saldo físico agregado do produto é a soma das quantidades de suas linhas ativas.

É importante distinguir duas telas/conceitos:

- A listagem de estoque exibe registros de estoque individuais.
- O catálogo SmartPOS soma todas as linhas de estoque ativas do produto para calcular disponibilidade.

A condição de estoque baixo é definida por linha: **quantity <= 5**. Os registros não são agrupados pelo produto ao montar a lista de estoque baixo ou a mensagem Telegram. Portanto, duas linhas do mesmo produto podem aparecer separadamente.

## Tipos de movimentação e efeito no estoque

O efeito é aplicado pelo **TransitionItemObserver** quando uma linha de movimentação é criada, atualizada ou excluída.

| Tipo | Efeito atual por item | Observação |
| --- | --- | --- |
| PURCHASE | Entrada | Aumenta o estoque. |
| SALE | Saída | Reduz o estoque. |
| RETURN | Entrada | No código atual, devolução adiciona ao estoque. |
| ADJUSTMENT | IN aumenta; OUT reduz | A direção é armazenada em cada item. |
| TRANSFER | Nenhum efeito automático | O tipo existe, mas não há modelagem de locais/depósitos de origem e destino. |

A direção armazenada em um item é relevante para **ADJUSTMENT**. Para compra, venda e devolução, o tipo da movimentação define o sinal efetivo.

**Atenção:** TRANSFER ainda não representa uma transferência física entre dois estoques. Não use esse tipo esperando que o saldo seja debitado de um local e creditado em outro; esse fluxo não existe na modelagem atual.

## Edição e exclusão de movimentações

As movimentações são processadas dentro de transações do banco de dados. Na edição, o sistema remove logicamente as linhas antigas para estornar seus efeitos e, em seguida, persiste as linhas recalculadas. Na exclusão, os efeitos dos itens são estornados antes de a movimentação ser marcada como excluída.

A validação de saldo reservado do SmartPOS também é aplicada quando uma movimentação manual tentaria consumir estoque reservado. Se a operação deixar o saldo físico abaixo da quantidade reservada ativa, a transação é rejeitada.

## Combos

Um produto é considerado combo quando sua categoria, após normalização de acentos, espaços e caixa, é **Combo** ou **Combos**.

A composição é cadastrada em **product_components**:

- O produto principal representa o combo comercial.
- Cada componente referencia um produto que não é combo.
- A quantidade informa quantas unidades do componente existem em uma unidade do combo.
- A composição é mantida somente enquanto o produto pertence a uma categoria de combo.

Combos só podem ser vendidos. Ao registrar uma venda:

1. O backend cria uma linha principal para o combo, com a quantidade vendida e o preço de venda cadastrado.
2. A linha principal usa **affects_stock = false** e, portanto, não altera o estoque do produto combo.
3. O backend cria linhas filhas para os componentes, multiplicando a quantidade de cada componente pela quantidade de combos vendidos.
4. As linhas dos componentes têm preço zero e movimentam o estoque dos produtos componentes.
5. O subtotal comercial considera o preço da linha principal do combo, sem somar novamente os componentes.

Um combo sem composição válida é rejeitado para venda. Produtos combo não podem ser utilizados como componentes de outro combo pela seleção do formulário.

## Conversão automática de packs em unidades avulsas

A conversão está centralizada em **config/pack_conversions.php** e **app/Services/Stock/PackConversion.php**. O escopo é intencionalmente restrito às categorias listadas na configuração, atualmente **Cerveja** e **Bebida Gaseificada**.

O serviço normaliza os nomes, identifica palavras que representam packs e unidades avulsas, compara o nome base e obtém a quantidade de unidades por pack pelas regras de configuração. Exceções podem ser declaradas em **overrides**.

O sistema não inventa uma conversão quando encontra um par ausente, ambíguo ou sem quantidade configurada. Nesses casos, a conversão não é aplicada. Para conferir o cadastro real:

~~~bash
docker compose exec app php artisan packs:check
~~~

Em uma venda feita pelo sistema web, se o saldo de unidades avulsas não for suficiente, o sistema pode abrir o número mínimo de packs configurados antes da venda. A abertura é registrada como uma movimentação **ADJUSTMENT** separada: o pack sai e as unidades avulsas entram. A observação do ajuste identifica o número da venda relacionada.

Essa operação preserva o histórico: a abertura aparece como um ajuste próprio, e a venda permanece como venda. O ajuste automático e a venda também possuem registros de auditoria.

A configuração é código, não uma tela administrativa. Após alterá-la em ambiente com cache de configuração, limpe ou reconstrua o cache de configuração.

## Reservas do SmartPOS

Pedidos criados pela API SmartPOS ficam no estado **awaiting_payment** e reservam estoque por um período configurável. O padrão atual é **10 minutos**, em **config/smartapp.php**, ajustável por **SMARTAPP_ORDER_RESERVATION_MINUTES**.

A disponibilidade é calculada assim:

**saldo disponível = estoque físico - reservas de pedidos awaiting_payment ainda não expirados**

- Para produtos comuns, o estoque físico é a soma das linhas do produto.
- Para combos, a disponibilidade é limitada pelo componente mais escasso, considerando a quantidade exigida por combo.
- Para produtos com conversão configurada, o cálculo considera unidades avulsas disponíveis e packs que poderiam ser abertos.
- Combos sem composição são indisponíveis.
- Produtos sem saldo continuam no catálogo com **is_available = false**.

A reserva é persistida por pedido e produto em **smart_app_stock_reservations**. A criação do pedido bloqueia registros relevantes durante a transação para coordenar solicitações concorrentes.

Uma venda ou ajuste de saída feito pelo sistema web não pode consumir unidades reservadas por pedidos ativos. O observer bloqueia a operação quando ela reduziria o saldo abaixo do total reservado.

A reserva deixa de reduzir a disponibilidade assim que **expires_at** fica no passado. O status do pedido é atualizado para **expired** quando o pedido vencido é consultado por replay da mesma chave de idempotência; não há, no fluxo documentado, um worker de pagamento que finalize o pedido.

## Dashboard

Os indicadores são calculados em **app/Services/Dashboard/DashboardService.php**. As janelas e regras atuais são:

| Indicador | Regra implementada |
| --- | --- |
| Valor do estoque | Soma do saldo das linhas de estoque multiplicado pelo custo médio simples dos preços unitários de movimentações PURCHASE por produto. |
| Estoque baixo (KPI) | Linhas com quantidade <= 5 e atualização dentro da janela recente de 30 dias. |
| Estoque parado | Linhas com quantidade maior que zero sem atualização nos últimos 30 dias. |
| Movimentações recentes | Contagem de movimentações nos últimos 7 dias. |
| Fornecedores ativos | Fornecedores distintos com compras nos últimos 30 dias. |
| Tendência de movimentações | Contagem diária de compras e vendas nos últimos 14 dias. |
| Mais e menos vendidos | Até 5 produtos, por quantidade vendida nos últimos 14 dias. |
| Receita e gastos | Totais de SALE e PURCHASE: série diária dos últimos 7 dias e série mensal dos últimos 6 meses. |
| Principais fornecedores | Até 5 fornecedores por total comprado nos últimos 30 dias. |

O KPI de estoque baixo do dashboard possui um filtro adicional de atividade recente de 30 dias. Já o filtro da listagem com **quantity_max=5** e a lista enviada pelo Telegram usam todas as linhas ativas com quantidade menor ou igual a cinco, sem esse corte temporal. Assim, os totais podem ser diferentes sem que isso represente divergência na regra de quantidade.

Nas listas de mais e menos vendidos, o agrupamento considera linhas principais de venda; linhas de componentes geradas para combos não são contadas como produtos vendidos separadamente.

## Auditoria de movimentações

Movimentações possuem um registro agregado por evento:

- **created** guarda o snapshot completo da movimentação.
- **updated** guarda snapshots anterior e posterior.
- **deleted** guarda o snapshot anterior à exclusão lógica.

O snapshot contém dados do cabeçalho, fornecedor, observações, subtotal, produtos, quantidades, preços, direções efetivas, impacto no estoque e agrupamento de componentes de combos. O nome do produto é preservado no snapshot para que a visualização histórica não dependa do nome atual do cadastro.

Registros antigos de auditoria não são reescritos retroativamente. O novo formato se aplica às movimentações registradas após a implantação dessa implementação.