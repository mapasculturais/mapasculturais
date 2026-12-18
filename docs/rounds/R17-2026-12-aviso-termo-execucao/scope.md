# Scope — R17: Aviso vazio ao desativar o termo de execução

> Registro da rodada (record) — variante Minimal, issue única #184 (a issue é o briefing). Criado em 2026-12-18; selado na reconciliação.

## Requisitos alterados

- Nenhum requisito do PRD. O RF-A31 já diz que desmarcar a exigência "exige confirmação e limpa os campos preenchidos"; a correção faz a confirmação mostrar o aviso do que será removido, como o template sempre pretendeu. O README do componente `execution-term-config` passa a dizer que a confirmação exibe o aviso, e que é a limpeza dos metadados que o servidor garante.

## Requisitos introduzidos

- Nenhum requisito novo de produto.

## Descontinuados

- Nenhum.

## Fora de escopo da rodada

1. Mudanças no `mc-confirm-button` e nos demais usos (varredura: nenhum outro uso com o mesmo erro).
2. A lógica de `disableRequirement()` (limpeza dos metadados e do documento-modelo).
3. #186 (estilos órfãos da configuração de fases).

## Critérios de aceite

Os quatro critérios da issue #184, na redação confirmada na triagem de 2026-12-18:

1. Desmarcar "Exigir termo de execução assinado" abre a confirmação com o aviso completo, do jeito que está escrito no template.
2. Os botões seguem como hoje: "Sim, desativar" desativa a exigência e limpa a configuração; "Não" fecha sem alterar nada.
3. A correção se limita ao template do componente `execution-term-config` (o aviso no slot de mensagem do `mc-confirm-button`) e a uma linha no README do componente.
4. Nada mais muda: ativar a exigência e o restante da configuração do termo seguem iguais.
