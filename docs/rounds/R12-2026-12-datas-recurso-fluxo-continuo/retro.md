# Retro — R12: Datas do recurso em fluxo contínuo

> Retrospectiva da rodada, escrita na reconciliação (2026-12-17). Registra os sinais do fluxo, não um julgamento de mérito do código. Variante Minimal: issue única #173, PR único #189.

## O processo funcionando

- **Correção cirúrgica com revisão independente.** Duas condições em um template, com a regra de referência já presente em três leitores da própria tela e no servidor. O revisor de código independente voltou a responder (o provedor estava estável) e acrescentou o que uma revisão estática do autor não vê: verificou no servidor que a fase de recurso nunca herda `isContinuousFlow`, que `registrationTo` sempre foi obrigatória nela e que limites inter-fases, jobs e sincronização não conflitam com `hasEndDate` — nenhuma rejeição nova. Veredito: aprova com ressalvas, todas documentais (precisão sobre o servidor no README e no escopo, registro do limite pré-existente em fluxo contínuo sem data final, e o critério de aceite CA-28 no PRD), acolhidas no mesmo PR.

## Desvios declarados no ato

- Nenhum. O que entrou é exatamente o escopo (duas condições, README, PRD e registro da rodada).

## Teste final com a pessoa autora

- Aprovado na primeira rodada (2026-12-17). O cenário é estreito por construção — fluxo contínuo só se liga na criação, e em fluxo contínuo o servidor recusa criar o recurso —, então a oportunidade de teste foi montada pelo facilitador por fora (recurso primeiro, fluxo contínuo depois), e a pessoa autora habilitou a data final pela interface e conferiu os campos. Depois do teste, o fluxo contínuo foi desligado na oportunidade de teste.

## Sinais para as próximas rodadas (lições)

- **"Alcance estreito" esconde um cenário de teste caro.** A estimativa da #173 era pequena (correção de duas linhas) e foi cumprida, mas montar o cenário levou mais tempo que a correção: oportunidade com recurso já criado + fluxo contínuo ligado por fora + data final habilitada. Lição: na triagem de correções condicionais, estimar também o cenário de teste e combinar quem o monta.
- **Banco de teste não cria oportunidade pela interface.** `opportunity.object_id` é NOT NULL no banco de desenvolvimento e não está mapeada no Doctrine — inserir oportunidade por `Entity::save()` falha (as linhas existentes vieram de um backup). Contorno usado: inserir as linhas de oportunidade por SQL e fazer o resto (metadados, etapa, configuração de avaliação, datas, fluxo contínuo) pela aplicação. Sinal de ferramental para o ambiente de desenvolvimento — fora desta rodada.
- **Referência órfã de recurso.** A "OP 1" do banco de teste guarda `appealPhase` apontando para uma fase de recurso excluída (id 5) — a exclusão pelo checkbox não limpo o metadado no servidor. É o provável mecanismo por trás dos avisos de erro da #185; registrar lá na triagem dessa issue.

## Sinais do ferramental

- `/tmp` da sessão foi limpo com o reinício da máquina (containers parados, arquivos temporários perdidos) — os rascunhos de comentário precisaram ser recriados.
- Os containers de desenvolvimento precisaram ser levantados de novo (`docker compose up -d` em `dev/`); o bootstrap da aplicação em CLI (com `authenticatedUser` do admin) serviu para montar o cenário e processar permissões.

## Saúde da rodada

- Houve feedback (revisão independente com ressalvas acolhidas + teste final aprovado), nenhum desvio, nenhum override e nenhum `doc-bug`. Dois sinais de ambiente/product-feedback anotados acima para as issues já existentes (#185) e para o ferramental.
