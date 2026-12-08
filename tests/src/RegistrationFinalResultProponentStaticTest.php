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
 * Execução (container dev, tests/ não é montado — copiar antes):
 * docker exec dev-mapas-run-<hash> mkdir -p /var/www/tests/src
 * docker cp tests/src/RegistrationFinalResultProponentStaticTest.php \
 *   dev-mapas-run-<hash>:/var/www/tests/src/
 * docker exec -w /var/www dev-mapas-run-<hash> \
 *   php vendor/bin/phpunit tests/src/RegistrationFinalResultProponentStaticTest.php
 */
class RegistrationFinalResultProponentStaticTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        // Convenção do repo (harness oficial): tests/src é montado EM
        // /var/www/tests, então dirname(__DIR__) é a raiz. Layouts ad hoc
        // (arquivo em /var/www/tests/src/) precisam de um nível a mais.
        $root = dirname(__DIR__);
        if (!is_dir($root . '/src')) {
            $root = dirname(__DIR__, 2);
        }
        $this->root = $root;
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

    public function testResultsTabWhitelistCoversManagerSelectableColumns(): void
    {
        // R09 (#165) — aceite: o gestor marcou data de envio, média original e
        // média corrigida na fase final e a aba pública descartava as colunas
        // silenciosamente (whitelist sem esses values).
        $init = file_get_contents($this->root . '/src/modules/Opportunities/components/opportunity-results-table/init.php');

        $this->assertStringContainsString("'sentTimestamp'", $init);
        $this->assertStringContainsString("'averageOriginalScore'", $init);
        $this->assertStringContainsString("'averageCorrectedScore'", $init);
        $this->assertStringContainsString("'consolidatedResult'", $init);
    }

    public function testLastPhaseStatusHeaderIsRelabeledNotDuplicated(): void
    {
        // R09 (#165) — na fase final, a instância rotula a propriedade `score`
        // como "Resultado final" (config/entities.php). Se a coluna de score
        // existe, ela É o resultado final e o status mantém "Status" (a
        // versão anterior re-rotulava incondicionalmente e a tabela ficava
        // com DUAS colunas "Resultado final"). Sem score, o status assume o
        // papel de resultado final. A chave da tradução é lowercase para
        // bater com o texts.php.
        $script = file_get_contents($this->root . '/src/modules/Opportunities/components/opportunity-registrations-table/script.js');

        $this->assertStringContainsString("itens.some(item => item.value === 'score')", $script);
        $this->assertStringContainsString("itens.find(item => item.value === 'status')", $script);
        $this->assertStringContainsString("if (statusHeader && !hasScoreColumn)", $script);
        $this->assertStringContainsString("__('resultado final', 'opportunity-registrations-table')", $script);
        // a chave capitalizada gerava TRADUÇÃO FALTANDO no console
        $this->assertStringNotContainsString("__('Resultado final', 'opportunity-registrations-table')", $script);
    }

    public function testResultsTabDisablesLocalColumnsConfig(): void
    {
        // R09 (#165) — decisão do aceite: a precedência da config local NÃO foi
        // ratificada — a aba pública não oferece escolha de colunas e ignora a
        // config local (localStorage), consumindo apenas o padrão global.

        $resultsTemplate = file_get_contents($this->root . '/src/modules/Opportunities/components/opportunity-results-table/template.php');
        $this->assertStringContainsString('disable-columns-config', $resultsTemplate);

        $registrationsScript = file_get_contents($this->root . '/src/modules/Opportunities/components/opportunity-registrations-table/script.js');
        $this->assertStringContainsString('disableColumnsConfig: Boolean', $registrationsScript);

        $registrationsTemplate = file_get_contents($this->root . '/src/modules/Opportunities/components/opportunity-registrations-table/template.php');
        $this->assertStringContainsString(':disable-columns-config="disableColumnsConfig"', $registrationsTemplate);

        $entityTableScript = file_get_contents($this->root . '/src/modules/Entities/components/entity-table/script.js');
        $this->assertStringContainsString('disableColumnsConfig: Boolean', $entityTableScript);
        // created() ignora a config local quando o gate está ativo
        $this->assertStringContainsString('this.disableColumnsConfig ? null : this.getLocalColumnsConfig()', $entityTableScript);
        // persistência local não executa com o gate ativo
        $this->assertStringContainsString('if (this.disableColumnsConfig) {', $entityTableScript);

        $entityTableTemplate = file_get_contents($this->root . '/src/modules/Entities/components/entity-table/template.php');
        // popover "Configurar colunas" ocultado na instância com o gate
        $this->assertStringContainsString('<mc-popover v-if="!disableColumnsConfig">', $entityTableTemplate);
    }
}
