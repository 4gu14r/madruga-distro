# Versões, changelog e publicação

## Deploy não é release

O Render acompanha a branch `main`. Quando uma alteração chega à `main`, o Render pode criar um deploy automaticamente. Isso não exige uma tag nem uma GitHub Release.

O Madruga Distro deve criar releases apenas em marcos relevantes do produto. Não crie uma release para cada deploy, correção pequena ou merge.

- **Deploy:** disponibiliza um commit em produção.
- **Tag Git:** identifica exatamente um commit, por exemplo `v0.1.0`.
- **GitHub Release:** registra oficialmente essa versão e suas notas.
- **CHANGELOG.md:** mantém o histórico de mudanças do produto dentro do repositório.

## Versionamento

Use tags no formato `vMAJOR.MINOR.PATCH`:

- **MAJOR:** mudança incompatível, especialmente em contratos públicos da API.
- **MINOR:** funcionalidade nova compatível com os contratos existentes.
- **PATCH:** correção de bug ou ajuste compatível.

Enquanto o produto estiver na fase inicial, use versões `0.x.y`. A primeira versão publicada pode ser `v0.1.0`, quando houver um conjunto de funcionalidades que faça sentido disponibilizar como marco. Reserve `v1.0.0` para quando os principais fluxos e contratos estiverem estáveis.

## Fluxo de publicação

1. Integre funcionalidades e correções em `dev` por pull requests. Os checks do GitHub Actions precisam passar antes do merge.
2. Quando houver um marco de publicação, atualize `CHANGELOG.md` em uma PR para `dev`: transforme o conteúdo de `Unreleased` em uma seção com a versão e a data, e crie uma nova seção `Unreleased`.
3. Abra uma PR de promoção de `dev` para `main`. Não envie features diretamente para `main`.
4. Aguarde os checks aplicáveis e promova o commit validado. O Render acompanha `main`; configure **After CI Checks Pass** somente quando o CI estiver executando e publicando checks para commits dessa branch.
5. Siga [o procedimento operacional](OPERATIONS.md): aplique migrations necessárias de forma controlada, faça backup quando houver alteração estrutural e verifique o health check `/up`, os logs e os fluxos críticos.
6. Depois de confirmar que o commit está em produção, crie a GitHub Release apontando a tag para **o mesmo commit implantado** em `main`. Use o formato `vMAJOR.MINOR.PATCH` e a opção de gerar notas automaticamente.
7. Confira as notas geradas antes de publicar a release. A configuração em `.github/release.yml` agrupa os pull requests por categoria.

A tag deve apontar para o commit que realmente foi implantado. Criar uma tag não exige um novo commit e, por si só, não precisa disparar outro deploy.

## Changelog e notas da release

- `CHANGELOG.md` é atualizado na preparação da publicação, antes da promoção para `main`.
- As notas automáticas do GitHub são geradas a partir dos pull requests incluídos entre a tag anterior e a nova versão.
- Use os labels `enhancement`, `bug`, `dependencies`, `documentation`, `chore` e `ci` para classificar as PRs.
- Aplique o label `skip-changelog` quando uma PR não representar uma mudança que deva aparecer nas notas.
- Revise as notas geradas. Elas são uma primeira versão, não substituem a revisão humana do changelog.

## Dependências

O Dependabot monitora Composer, npm, GitHub Actions e Docker semanalmente. As atualizações normais são direcionadas para `dev`, revisadas e validadas pelo CI. Não habilite auto-merge de dependências nesta fase.

O arquivo `.github/dependabot.yml` precisa estar na branch padrão do repositório para o Dependabot ativar as atualizações de versão. Como `main` é a branch padrão, a configuração preparada em `dev` só começará a operar depois de chegar à `main`.

**Importante sobre atualizações de segurança:** o `target-branch: dev` vale para atualizações de versão. Os pull requests de segurança do Dependabot continuam sendo direcionados à branch padrão (`main`). Ative Dependabot alerts e security updates nas configurações do GitHub e revise esses PRs separadamente.

## Configuração do Render

No serviço web do Render, use **Settings → Auto-Deploy → After CI Checks Pass** para aguardar os checks do GitHub antes de implantar.

Não habilite essa opção enquanto a branch acompanhada pelo Render não produzir checks de CI. O Render não dispara o deploy se nenhum check for detectado ou se algum check falhar. Consulte a documentação de [deploys do Render](https://render.com/docs/deploys).

## Limites

- Uma release não substitui backup, migration, smoke test nem verificação pós-deploy.
- Não publique uma release antes de confirmar qual commit está em produção.
- Não crie tags em branches de feature ou em commits que não tenham sido implantados.
- Não faça merge automático de atualizações de dependências sem revisão e CI verde.
