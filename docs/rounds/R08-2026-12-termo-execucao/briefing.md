# Briefing — R08: Termo de execução assinado na fase de resultados

> RECORD da rodada R08 (épico #149, variante Full). Selado no fechamento da rodada; correções posteriores = adendo datado.
> Aprovado explicitamente pelo autor da demanda em 2026-12-01, após descoberta em modo aprofundado (escopo COMPOSITE).

## Problema

Quando o proponente é selecionado na publicação final de resultados, o gestor precisa exigir o envio do termo de execução assinado, com prazo controlado e acompanhamento individual. Hoje essa cobrança acontece fora da plataforma (e-mail, planilha), sem rastreabilidade por inscrição e sem vínculo com as fases seguintes (execução/prestação final de informações).

## Para quem

- **Gestor do edital**: configura a exigência, acompanha status por inscrição, prorroga prazos, dispensa manualmente e baixa os termos.
- **Proponente selecionado**: visualiza o modelo (se houver), vê o prazo e o status, anexa o termo assinado.

## Métrica de sucesso

O gestor acompanha e baixa 100% dos termos pela lista de inscritos da fase, sem controles paralelos (planilha/e-mail); o proponente envia o termo sem precisar de suporte. *(Proposta do facilitador, aprovada na descoberta; refinamento mensurável ficou como aprofundamento não demandado.)*

## Decisões da descoberta (palavras do autor da demanda, consolidadas)

| # | Decisão |
|---|---|
| 1 | **Ativação explícita**: toggle/checkbox "Exigir termo de execução assinado". Ao ativar, os campos aparecem e ficam **obrigatórios, exceto o anexo do modelo**. Ao desmarcar, pede confirmação (confirm-button) e **limpa os campos preenchidos**. |
| 2 | **Bloqueio configurável**: checkbox que, ligado, **impede a inscrição sem termo de participar da fase de execução/prestação final de informações**. |
| 3 | **Notificações ao proponente**: na **abertura do prazo**, na **prorrogação individual** e **lembrete perto do vencimento** (notificação interna + e-mail, infra RF-D2). |
| 4 | **Um único arquivo** por inscrição. |
| 5 | **Desseleção após envio**: o termo fica **guardado como histórico**; a exigência deixa de se aplicar àquela inscrição. |
| 6 | **Liberação do bloqueio**: o envio do termo libera a inscrição **automaticamente**; o gestor também pode **liberar manualmente** (dispensa). |

## Regras consolidadas (triagem + descoberta)

- A exigência aplica-se apenas a inscrições **selecionadas** na fase de Publicação Final de Resultados configurada.
- O prazo global da fase é o padrão; o **prazo individual** (quando alterado pelo gestor) prevalece sobre o global.
- Após o prazo vigente, o **upload pelo proponente é bloqueado**.
- Somente perfis com **permissão de gestão da oportunidade/fase** (`@control`) configuram, prorrogam, dispensam e baixam termos.
- Status na lista de inscritos: **Rascunho / Pendente / Perdeu prazo** — ver interpretação declarada abaixo.

## Interpretações declaradas (falsificáveis — corrigir se divergir)

1. **Semântica dos status**: a descrição original trazia duas versões ("Pendente = sem envio dentro do prazo" no escopo × "Pendente = enviado" nos critérios de aceite). **Adotada a versão dos critérios de aceite**: `Rascunho` = não enviado, dentro do prazo · `Pendente` = enviado, aguardando gestão · `Perdeu prazo` = não enviado após o fechamento vigente.
2. **Substituição do arquivo** enquanto o prazo está aberto: não especificada na descoberta — decisão adiada para o Stage 2 (desenho técnico), com padrão de referência nos anexos de formulário.
3. **Download em lote**: o escopo diz "se fizer sentido"; obrigatório é o download individual pela lista. Lote fica como decisão do Stage 2.

## Restrições

- Padrões atuais da plataforma: um arquivo por anexo, renomeado com o número da inscrição; upload privado; permissões por `@control`.
- Notificações internas + e-mail transacional já existentes (RF-D2); lembrete de vencimento por job agendado (precedente: `PublishResult`, RF-D4).
- Interface no tema atual (BaseV2), incluindo a área de configuração de publicação de resultados da fase (componente `opportunity-phase-publish-config-registration`).

## Fora de escopo (desta rodada)

1. Assinatura digital nativa / integração com provedor de assinatura.
2. Geração automática do termo a partir de template dinâmico.
3. Fluxo de rejeição/reenvio com parecer do gestor (possível fase 2).
4. Tema antigo (BaseV1).

## Âncora no estado atual (lida antes da proposta)

- Publicação de resultados: ação na fase avaliativa, dois estágios (preliminar/final) — RF-A19, J3; config na aba de publicação da fase.
- Acompanhamento do proponente: tela própria da inscrição; fases de monitoramento/prestação final importam aprovados — RF-A29, J5.
- Precedente de prazo individual + status por designação + notificação: correção de notas de recurso (RF-A30, CA-4/CA-5/CA-13).
- Precedente de colunas novas e ações em lote na lista de inscritos: RF-A30 (CA-18/CA-21).
