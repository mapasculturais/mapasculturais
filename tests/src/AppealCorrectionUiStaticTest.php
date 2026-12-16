<?php

use PHPUnit\Framework\TestCase;

/**
 * Regressões de UI do modal de designação e do formulário de correção
 * (sem runner de componente Vue).
 */
class AppealCorrectionUiStaticTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__);
    }

    private function componentPath(string $component, string $file): string
    {
        return $this->root . '/src/modules/OpportunityAppealPhase/components/' . $component . '/' . $file;
    }

    public function testAssignmentModalExposesEvaluatorSequentialNumbersInConfig(): void
    {
        $init = file_get_contents($this->componentPath('opportunity-appeal-correction-assignment', 'init.php'));
        $template = file_get_contents($this->componentPath('opportunity-appeal-correction-assignment', 'template.php'));
        $script = file_get_contents($this->componentPath('opportunity-appeal-correction-assignment', 'script.js'));

        $this->assertStringContainsString("'evaluatorNumbers'", $init);
        $this->assertStringContainsString('getCommitteeSequentialNumber', $init);
        $this->assertStringContainsString('evaluatorSequentialNumber', $template);
        $this->assertStringContainsString('#{{ evaluatorSequentialNumber', $template);
        $this->assertStringContainsString('evaluatorNumbers', $script);
        $this->assertStringContainsString('return number ? `#${number} ${name}` : name', $script);
    }

    public function testAssignmentSaveEnabledWhenSubstitutionChanges(): void
    {
        $script = file_get_contents($this->componentPath('opportunity-appeal-correction-assignment', 'script.js'));
        $template = file_get_contents($this->componentPath('opportunity-appeal-correction-assignment', 'template.php'));

        $this->assertStringContainsString('changedSubstitutions', $script);
        $this->assertStringContainsString('substitutionChanged(slot)', $script);
        $this->assertStringContainsString('substitutionsReady', $script);
        $this->assertStringContainsString('newDesignationsReady || substitutionsReady', $script);
        $this->assertStringContainsString(':disabled="!canSave"', $template);
    }

    public function testAssignmentModalUsesCssGridForSlots(): void
    {
        $css = file_get_contents($this->componentPath('opportunity-appeal-correction-assignment', 'style.css'));

        $this->assertStringContainsString('.opportunity-appeal-correction-assignment__slot', $css);
        $this->assertStringContainsString('display: grid', $css);
        $this->assertStringContainsString('grid-template-columns', $css);
    }

    public function testCorrectionFormStripsStatusFromTechnicalPayload(): void
    {
        $script = file_get_contents($this->componentPath('opportunity-appeal-correction-evaluation', 'script.js'));

        $this->assertStringContainsString('correctionPayload()', $script);
        $this->assertStringContainsString('if (this.isTechnical)', $script);
        $this->assertStringContainsString('delete data.status', $script);
        $this->assertStringContainsString('delete this.formData.data.status', $script);
        $this->assertStringContainsString('evaluationData: this.correctionPayload()', $script);
    }

    public function testScoreCorrectionIsAvailableInTheExistingAppealForm(): void
    {
        $configuration = file_get_contents($this->componentPath('opportunity-appeal-phase-config', 'template.php'));
        $form = file_get_contents($this->root . '/src/modules/EvaluationMethodContinuous/components/continuous-evaluation-form/template.php');
        $actions = file_get_contents($this->root . '/src/modules/Opportunities/components/evaluation-actions/script.js');

        $this->assertStringContainsString('prop="allowAppealScoreCorrection"', $configuration);
        $this->assertStringContainsString('formData.data.status', $form);
        $this->assertStringContainsString('formData.data.obs', $form);
        $this->assertStringContainsString('<appeal-score-correction', $form);
        $this->assertStringContainsString("'saveAppealEvaluation'", $actions);
    }
}
