# Scope — R08: Termo de execução assinado na fase de resultados

> Editável dentro da rodada; imutável após o fechamento. Épico #149 (variante Full). Briefing: `briefing.md` (aprovado em 2026-12-01).

## Requisitos introduzidos

- **RF-A31** — Configuração da exigência de termo de execução (toggle explícito; janela obrigatória; modelo opcional; desmarcar limpa com confirmação)
- **RF-A32** — Envio do termo pelo proponente selecionado (modelo, prazo vigente, status, arquivo único, bloqueio fora do prazo)
- **RF-A33** — Status do termo (Rascunho/Pendente/Perdeu prazo) e download individual na lista de inscritos — *nota Stage 2 (2026-12-01): o download em lote entrou no escopo pela avaliação de viabilidade (#151), e a substituição do arquivo dentro do prazo foi permitida (ADR-0020).*
- **RF-A34** — Prazo individual (prorrogação, prevalece sobre o global) e dispensa manual
- **RF-A35** — Bloqueio de progressão para fase de execução/prestação final (liberação automática no envio ou por dispensa)
- **RF-A36** — Notificações do termo (abertura do prazo, prorrogação, lembrete de vencimento)
- **Jornada J10** — Termo de execução assinado (gestor e proponente selecionado), em `docs/reference/jornadas.md`

## Requisitos alterados

- **RF-A29 / J5** (fases de acompanhamento e prestação final) — **antes:** aprovados/selecionados são importados para as fases de execução/prestação final sem condição adicional. **agora:** com o bloqueio de termo ligado na fase final (RF-A35), inscrições sem termo e sem dispensa não são importadas; envio ou dispensa torna elegível. Comportamento sem a exigência configurada permanece idêntico.
- **RF-A18** (fase de execução) — mesma condição de bloqueio do RF-A35 na criação de pedidos de execução.

## Descontinuados

- Nenhum.

## Fora de escopo da rodada

1. Assinatura digital nativa / integração com provedor de assinatura.
2. Geração automática do termo a partir de template dinâmico.
3. Fluxo de rejeição/reenvio com parecer do gestor (possível fase 2).
4. Tema BaseV1.
5. ~~Download em lote de termos~~ — **entrou no escopo no Stage 2** (2026-12-01): incluído na rodada pela avaliação de viabilidade (#151), justificado pela métrica de sucesso do briefing (baixar 100% dos termos pela lista).
6. ~~Substituição do arquivo enviado dentro do prazo~~ — **permitida no Stage 2** (ADR-0020, item 2): o file group `executionTerm` é `unique` e a substituição automática dentro do prazo vigente é nativa do subsistema de uploads, coerente com os anexos de formulário.

## Interpretações declaradas (ver briefing)

- Semântica dos status adotada pela versão dos critérios de aceite da demanda (Rascunho = não enviado no prazo; Pendente = enviado; Perdeu prazo = não enviado após fechamento).
