# Retro — R10: Configuração de fases — datas e recurso

> Retrospectiva da rodada, escrita na reconciliação (2026-12-16). Registra os sinais do fluxo, não um julgamento de mérito do código.

## O processo funcionando

- **Corte de escopo por estimativa, com a autora.** A avaliação de viabilidade (#169) revisou a rodada de 1–2 para 3–5 dias assistidos com os três objetivos. O custo acima do estimado foi trazido à pessoa autora e o corte foi decidido em conjunto: o objetivo 3 (Expandir/Diminuir em todas as seções internas, CA-26) saiu da rodada e virou a issue #172, com o identificador reservado. Estimativa revisada da rodada: 1,5–2,5 dias — cumprida.

## Desvios declarados no ato

- Três desvios, todos vindos das revisões de código (tarefas #176, #177 e #178) e registrados no ato em `deviations.md`, com a tripla factual e o link do documento de referência atualizado. Nenhum desvio descoberto depois do fato.

## Teste final com a autora

- Três esclarecimentos de apresentação da pessoa autora durante o teste final (2026-12-11 e 2026-12-14 ×2): título da fase acima do bloco; rótulos "Data de início", "Data do término" e "Data de publicação dos resultados" (no recurso, "Data de início" e "Data de término"); título "Datas da fase" no tamanho das outras seções; data de publicação na mesma linha; sem o texto "A publicação do resultado é opcional."; exclusão do recurso só pela checkbox (o botão "Excluir recurso" saiu do corpo, revendo a premissa D). Requisito (RF-A37), briefing e desenho atualizados no ato — o teste final com a autora funcionou como última porta de feedback.

## Achados fora do escopo

- Registrados à parte em vez de absorvidos pela rodada: #172 (Expandir/Diminuir nas seções internas — o corte acima), #173 (divergência de condições do componente do recurso em fluxo contínuo) e #182–#186 (achados do teste final e das revisões posteriores).

## Sinais do ferramental

- `gh` 2.45: sem suporte a `--type` e com falha ao editar corpo de PR — contornados pela API REST diretamente.
- Limite temporário da API do quadro (projetos) em um dos dias.
- Arquivos temporários da sessão precisaram ser limpos entre dias.
- Uma queda por tempo de especialista (análise dividida em partes menores) e uma falha de chaves do provedor na revisão (resolvida com nova tentativa).
- O PR #180 foi marcado como "merged" ao ser fechado com a branch base já avançada — lição: **fechar o PR da tarefa antes de avançar a base**.

## Saúde da rodada

- Houve feedback (revisões de código + teste final com a autora), três desvios declarados no ato e nenhum override registrado.
