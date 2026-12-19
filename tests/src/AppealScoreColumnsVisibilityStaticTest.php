<?php

use PHPUnit\Framework\TestCase;

/**
 * Colunas de correção (original/corrigida/diferença) só entram nas listas
 * de avaliações e de inscritos quando a fase já tem designação.
 */
class AppealScoreColumnsVisibilityStaticTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__);
    }

    public function testEvaluationsListAddsScoreColumnsOnlyWhenDesignationExists(): void
    {
        $init = file_get_contents($this->root . '/src/modules/Opportunities/components/opportunity-evaluations-table/init.php');
        $template = file_get_contents($this->root . '/src/modules/Opportunities/components/opportunity-evaluations-table/template.php');

        $this->assertStringContainsString('opportunityHasAppealReviews($opportunity)', $init);
        $this->assertStringContainsString('if ($has_appeal_reviews)', $init);
        $this->assertStringContainsString('opportunityHasAppealReviews($opportunity)', $template);
        $this->assertStringContainsString("\$score_fields = \$has_appeal_reviews ? \", 'originalScore', 'correctedScore'\" : '';", $template);
    }

    public function testRegistrationsListAddsScoreColumnsOnlyWhenDesignationExists(): void
    {
        $init = file_get_contents($this->root . '/src/modules/Opportunities/components/opportunity-registrations-table/init.php');
        $script = file_get_contents($this->root . '/src/modules/Opportunities/components/opportunity-registrations-table/script.js');

        $this->assertStringContainsString('opportunityHasAppealReviews($phase)', $init);
        $this->assertStringContainsString('if ($has_appeal_reviews)', $init);
        $this->assertStringContainsString('appealScoreColumnsVisible === true', $script);
        $this->assertStringContainsString("['averageOriginalScore', 'averageCorrectedScore', 'scoreDifference']", $script);
    }
}
