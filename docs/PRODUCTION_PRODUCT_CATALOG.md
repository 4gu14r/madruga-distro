# Catálogo inicial de produtos

O arquivo \`database/seeders/data/product_catalog.csv\` contém os dados transcritos da aba **Produtos** da planilha de preços inicial. A aba de custos operacionais da loja não faz parte do catálogo.

## Executar

Depois de publicar a versão e aplicar as migrations:

\`\`\`bash
php artisan migrate --force
php artisan db:seed --class="Database\\Seeders\\ProductCatalogSeeder" --force
\`\`\`

O catálogo não é executado automaticamente pelo \`DatabaseSeeder\`. A execução é explícita para evitar que uma implantação ou uma carga de dados de desenvolvimento sobrescreva o catálogo de produção.

## Regras da carga

- Categorias e produtos são atualizados pela combinação de categoria + nome; executar novamente não cria duplicatas.
- Registros existentes que estejam soft-deleted são restaurados.
- Os produtos são inseridos em ordem alfabética pelo nome, com a capitalização padronizada.
- Produtos sem preço de venda são ignorados e informados no console.
- Linhas com \`import_enabled=0\` permanecem na fonte, mas são ignoradas até revisão.
- Composições de combos são cadastradas apenas quando todos os componentes controlados por estoque são identificados na planilha.
- O copo dos combos com Baly não é incluído porque não há produto/SKU de copo no catálogo.
- O combo Jack Daniel's fica sem composição automática porque a planilha contém Jack Daniel's Maça Verde e Jack Daniel's Tradicional, sem indicar qual deles é usado.
- O Seeder não cria, altera ou calcula registros de estoque. O estoque inicial deve ser lançado pelo fluxo normal de movimentações do sistema.

Antes de executar em produção, revise os avisos apresentados pelo comando e confirme os preços sinalizados na planilha.
