# Regras de proteção das branches

Este repositório usa:

- `dev`: integração contínua e desenvolvimento.
- `main`: versão promovida para produção.

As duas branches devem receber alterações por Pull Request. A branch de funcionalidade só deve ser mesclada depois que todos os checks obrigatórios passarem.

## Estado esperado

Crie um único ruleset de branches para os padrões `dev` e `main`:

| Configuração | Valor |
| --- | --- |
| Ruleset name | Protect main and dev |
| Enforcement status | Active |
| Target branches | Include by pattern: `dev` e `main` |
| Require a pull request before merging | Enabled |
| Required approvals | 0 |
| Require conversation resolution | Enabled |
| Require status checks to pass | Enabled |
| Require branches to be up to date | Enabled |
| Restrict deletions | Enabled |
| Block force pushes | Enabled |

Não configure aprovação obrigatória. O projeto possui um único mantenedor; exigir uma segunda pessoa bloquearia o fluxo normal de trabalho.

## Checks obrigatórios

Depois da atualização do workflow de CI, selecione estes nomes exatamente como aparecem na aba **Checks** de um Pull Request:

1. `Docker image builds`
2. `Complete application test suite (SQLite)`
3. `Complete application test suite (PostgreSQL)`
4. `Database compatibility (SQLite)`
5. `Database compatibility (PostgreSQL)`
6. `Frontend production build`
7. `Frontend unit tests`

Não adicione ESLint como check obrigatório. O lint automático não faz parte deste fluxo neste momento.

## Como configurar no GitHub

1. Abra o repositório **4gu14r/madruga-distro** no GitHub.
2. Clique em **Settings**.
3. Na barra lateral, abra **Rules** e depois **Rulesets**.
4. Clique em **New ruleset** e escolha **New branch ruleset**.
5. No nome, informe **Protect main and dev**.
6. Em **Enforcement status**, selecione **Active**.
7. Em **Target branches**, inclua os padrões **dev** e **main**.
8. Em **Branch rules**, habilite:
   - **Restrict deletions**;
   - **Require a pull request before merging**;
   - **Require conversation resolution before merging**;
   - **Require status checks to pass**;
   - **Block force pushes**.
9. Dentro de **Require a pull request before merging**, deixe o número de aprovações obrigatórias em **0**.
10. Em **Require status checks to pass**, adicione os sete checks da lista acima.
11. Habilite **Require branches to be up to date before merging**.
12. Revise o resumo da regra e clique em **Create ruleset**.

O GitHub pode levar algum tempo para oferecer um check na lista antes de ele ter sido executado pelo menos uma vez. Nesse caso, execute primeiro a CI de uma Pull Request, volte ao ruleset e selecione o check disponível.

## Excluir automaticamente branches de trabalho

A proteção de exclusão se aplica às branches de destino protegidas (`dev` e `main`). Ela não deve impedir a limpeza das branches de funcionalidade após o merge.

Para o GitHub excluir a branch de trabalho ao mesclar um PR:

1. Em **Settings**, abra **General**.
2. Localize a seção **Pull Requests**.
3. Habilite **Automatically delete head branches**.
4. Salve a configuração, se o GitHub solicitar.

## Verificação final

Depois de salvar:

- Em **Settings → Rules → Rulesets**, confirme que o ruleset aparece como **Active**.
- Confirme que `dev` e `main` aparecem como branches correspondentes.
- Abra uma PR de teste e confira que os sete checks são exigidos.
- Confirme que uma PR com check pendente ou com falha não pode ser mesclada.
- Confirme que uma PR com todos os checks aprovados pode ser mesclada.
- Após mesclar uma PR de teste, confirme que a branch de trabalho foi excluída automaticamente.

A configuração só é considerada concluída depois dessa verificação no GitHub. Este documento descreve a configuração desejada; a presença deste arquivo não ativa o ruleset por si só.
