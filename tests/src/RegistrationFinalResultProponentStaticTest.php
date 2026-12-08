<?php

use PHPUnit\Framework\TestCase;

/**
 * R09 (#165) — Exibir resultado final publicado ao proponente.
 *
 * Cobertura estática dos gates alterados:
 *
 * (A) Tela de acompanhamento da inscrição: a caixa "Resultado final" renderiza
 *     no item da fase final quando a lastPhase está publicada, lendo a flag e
 *     a inscrição da própria lastPhase.
 *
 * (B) Aba Resultados da single da oportunidade: consome a config global de
 *     colunas salva pelo gestor na tabela de inscrições da publicação final
 *     (chave opportunity-findRegistrations-<lastPhaseId>-registrationsList) e
 *     não descarta mais a coluna de agente (mismatch owner.name).
 *
 * Execução:
 * docker compose -f tests/docker-compose.yml exec -w /var/www mapas \
 *   /var/www/vendor/bin/phpunit /var/www/tests/RegistrationFinalResultProponentStaticTest.php
 */
class RegistrationFinalResultProponentStaticTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__);
    }

    public function testTimelineGateReadsFinalPublishFlagFromLastPhaseItem(): void
    {
        $script = file_get_contents($this->root . '/src/modules/Opportunities/components/opportunity-phases-timeline/script.js');

        // R09 (#165): o item da fase final tem gate explícito pela flag da lastPhase
        $this->assertStringContainsString('if (item.isLastPhase)', $script);
        $this->assertStringContainsString('return isTruthyFlag(item.publishedRegistrations);', $script);
    }

    public function testFinalResultBoxIsNotSuppressedOnLastPhaseItem(): void
    {
        $template = file_get_contents($this->root . '/src/modules/Opportunities/components/registration-status/template.php');

        // O box "Resultado final" não pode mais ser suprimido no item da fase final
        $this->assertStringNotContainsString('v-if="!phase.isLastPhase && publishState.final"', $template);
        $this->assertStringContainsString('v-if="publishState.final"', $template);

        // O box "Resultado preliminar" permanece suprimido na fase final
        $this->assertStringContainsString('<div v-if="!phase.isLastPhase" class="opportunity-phases-timeline__box">', $template);
    }

    public function testResultsTabConsumesManagerGlobalColumnsKey(): void
    {
        $template = file_get_contents($this->root . '/src/modules/Opportunities/components/opportunity-results-table/template.php');

        // Identifier alinhado à chave que a UI do gestor grava
        // (opportunity-findRegistrations-<lastPhaseId>-registrationsList)
        $this->assertStringContainsString('identifier="registrationsList"', $template);
        $this->assertStringNotContainsString('identifier="registrationsResults"', $template);
    }

    public function testResultsTabAvailableColumnsUsesAgentHeaderValue(): void
    {
        $init = file_get_contents($this->root . '/src/modules/Opportunities/components/opportunity-results-table/init.php');

        // A coluna de agente tem value 'owner?.name' — a lista de colunas
        // disponíveis (avaliableColumns) precisa desse valor exato, senão a
        // coluna é silenciosamente descartada da aba Resultados.
        $this->assertStringContainsString("'owner?.name'", $init);
        $this->assertStringNotContainsString("'owner.name'", $init);

        // A lista de visíveis por padrão segue no vocabulário de slugs ('agent')
        $this->assertStringContainsString("'agent'", $init);
    }
}
