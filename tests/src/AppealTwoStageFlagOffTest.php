<?php

namespace Tests;

use DateTime;
use MapasCulturais\App;
use MapasCulturais\Entities\EvaluationMethodConfiguration;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\ConcurrentEndingAfter;
use Tests\Builders\PhasePeriods\Open;
use Tests\Enums\EvaluationMethods;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RegistrationDirector;
use Tests\Traits\RequestFactory;
use Tests\Traits\UserDirector;

/**
 * Com APPEAL_TWO_STAGE_PUBLISH desligada, recurso e publicação seguem o fluxo de estágio único.
 * Cobre também o "Pontuação: NaN": o JSON da inscrição envia o consolidado como evaluationResultValue.
 *
 * Não há runner de Vue nesta suíte; as telas são verificadas pelo código-fonte.
 */
class AppealTwoStageFlagOffTest extends TestCase
{
    use OpportunityBuilder,
        RegistrationDirector,
        RequestFactory,
        UserDirector;

    private const COMPONENTS = 'src/modules/Opportunities/components/';

    private mixed $original_flag;

    protected function setUp(): void
    {
        parent::setUp();
        $this->original_flag = $_ENV['APPEAL_TWO_STAGE_PUBLISH'] ?? null;
        unset($_ENV['APPEAL_TWO_STAGE_PUBLISH']);
    }

    protected function tearDown(): void
    {
        unset($_ENV['APPEAL_TWO_STAGE_PUBLISH']);
        if ($this->original_flag !== null) {
            $_ENV['APPEAL_TWO_STAGE_PUBLISH'] = $this->original_flag;
        }
        parent::tearDown();
    }

    /** @return array{opportunity: Opportunity, registration: Registration, appealPhase: Opportunity} */
    private function createScenario(): array
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $this->opportunityBuilder
            ->reset(owner: $admin->profile, owner_entity: $admin->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->addEvaluationPhase(EvaluationMethods::technical)
                ->fillRequiredProperties()
                ->setEvaluationPeriod(new ConcurrentEndingAfter)
                ->save()
                ->done()
            ->save();

        /** @var Opportunity $opportunity */
        $opportunity = $this->opportunityBuilder->getInstance();
        $registration = $this->registrationDirector->createSentRegistration($opportunity, data: []);

        $app = App::i();
        $app->disableAccessControl();

        $class = $opportunity->getSpecializedClassName();
        /** @var Opportunity $appeal_phase */
        $appeal_phase = new $class();
        $appeal_phase->parent = $opportunity;
        $appeal_phase->status = Opportunity::STATUS_APPEAL_PHASE;
        $appeal_phase->name = 'Fase de recurso';
        $appeal_phase->ownerEntity = $opportunity->ownerEntity;
        $appeal_phase->owner = $opportunity->owner;
        $appeal_phase->registrationCategories = $opportunity->registrationCategories;
        $appeal_phase->registrationRanges = $opportunity->registrationRanges;
        $appeal_phase->registrationProponentTypes = $opportunity->registrationProponentTypes;
        $appeal_phase->isDataCollection = true;
        $appeal_phase->isAppealPhase = true;
        $appeal_phase->registrationFrom = new DateTime('-1 day');
        $appeal_phase->registrationTo = new DateTime('+1 day');
        $appeal_phase->save(true);

        $opportunity->appealPhase = $appeal_phase;
        $opportunity->save(true);

        $configuration = new EvaluationMethodConfiguration();
        $configuration->opportunity = $appeal_phase;
        $configuration->type = 'continuous';
        $configuration->save(true);

        $app->enableAccessControl();

        return ['opportunity' => $opportunity, 'registration' => $registration, 'appealPhase' => $appeal_phase];
    }

    private function requestAppeal(array $scenario): int
    {
        $this->login($scenario['registration']->owner->user);

        $app = App::i();
        $app->reset();
        $app->run($this->requestFactory->POST('opportunity', 'createAppealPhaseRegistration', [$scenario['opportunity']->id], [
            'registration_id' => $scenario['registration']->id,
        ]), false);

        return $app->response->getStatusCode();
    }

    private function countAppeals(array $scenario): int
    {
        return App::i()->repo('Registration')->count([
            'opportunity' => $scenario['appealPhase']->id,
            'number' => $scenario['registration']->number,
        ]);
    }

    private function source(string $path): string
    {
        $root = dirname(__DIR__);
        if (!is_dir($root . '/src/modules')) {
            $root = dirname(__DIR__, 2);
        }

        return file_get_contents("{$root}/{$path}");
    }

    function testFlagOffAllowsAppealWithoutPreliminaryResult(): void
    {
        $scenario = $this->createScenario();

        $this->assertSame(200, $this->requestAppeal($scenario));
        $this->assertSame(1, $this->countAppeals($scenario));
    }

    function testRepeatedAppealRequestDoesNotDuplicate(): void
    {
        $scenario = $this->createScenario();

        $this->requestAppeal($scenario);
        $this->assertSame(200, $this->requestAppeal($scenario));
        $this->assertSame(1, $this->countAppeals($scenario));
    }

    function testExplicitFalseFlagAllowsAppeal(): void
    {
        $_ENV['APPEAL_TWO_STAGE_PUBLISH'] = 'false';

        $this->assertSame(200, $this->requestAppeal($this->createScenario()));
    }

    function testFlagOnRejectsAppealWithoutPreliminaryResult(): void
    {
        $_ENV['APPEAL_TWO_STAGE_PUBLISH'] = 'true';
        $scenario = $this->createScenario();

        $this->assertSame(403, $this->requestAppeal($scenario));
        $this->assertSame(0, $this->countAppeals($scenario));
    }

    function testFlagOnAllowsAppealWithPreliminaryResult(): void
    {
        $_ENV['APPEAL_TWO_STAGE_PUBLISH'] = 'true';
        $scenario = $this->createScenario();

        $app = App::i();
        $app->disableAccessControl();
        $scenario['opportunity']->publishedPreliminaryRegistrations = true;
        $scenario['opportunity']->save(true);
        $app->enableAccessControl();

        $this->assertSame(200, $this->requestAppeal($scenario));
        $this->assertSame(1, $this->countAppeals($scenario));
    }

    function testFlagOnlyTurnsOnWithAffirmativeValues(): void
    {
        $module = App::i()->modules['OpportunityAppealPhase'];

        foreach (['true' => true, 'TRUE' => true, '1' => true, 'false' => false, '0' => false, '' => false, 'off' => false, 'no' => false, 'desativada' => false] as $value => $expected) {
            $_ENV['APPEAL_TWO_STAGE_PUBLISH'] = (string) $value;
            $this->assertSame($expected, $module->isTwoStagePublishEnabled(), "Valor da flag: '{$value}'");
        }
    }

    function testTurningFlagOffHidesPreliminaryResultAlreadyPublished(): void
    {
        $_ENV['APPEAL_TWO_STAGE_PUBLISH'] = 'true';
        ['opportunity' => $opportunity, 'registration' => $registration] = $this->createScenario();

        $app = App::i();
        $app->disableAccessControl();
        $opportunity->publishedPreliminaryRegistrations = true;
        $opportunity->save(true);
        $app->enableAccessControl();

        $module = $app->modules['OpportunityAppealPhase'];
        $this->assertTrue($opportunity->areRegistrationResultsPublished());

        unset($_ENV['APPEAL_TWO_STAGE_PUBLISH']);
        $this->assertFalse($opportunity->areRegistrationResultsPublished());

        $this->login($registration->owner->user);
        $this->assertFalse($registration->canUser('viewConsolidatedResult'));

        $rows = [['id' => $registration->id, 'preliminaryResultSnapshot' => '7.00']];
        $module->enrichPreliminaryResultSnapshot($rows);
        $this->assertNull($rows[0]['preliminaryResultSnapshot']);
    }

    function testConsolidatedResultReachesProponentOnlyAfterPublication(): void
    {
        ['opportunity' => $opportunity, 'registration' => $registration] = $this->createScenario();
        $app = App::i();

        $this->login($registration->owner->user);
        $this->assertArrayNotHasKey('evaluationResultValue', $registration->jsonSerialize(), 'Nota não pode vazar antes da publicação');

        $app->disableAccessControl();
        $opportunity->publishedRegistrations = true;
        $opportunity->save(true);
        $app->enableAccessControl();

        $json = $app->repo('Registration')->find($registration->id)->jsonSerialize();
        $this->assertArrayHasKey('evaluationResultValue', $json);
        $this->assertArrayHasKey('evaluationResultString', $json);
    }

    function testFrontendKeepsVirtualResultFields(): void
    {
        foreach ([
            'src/modules/Opportunities/assets/js/OpportunitiesAPI.js',
            self::COMPONENTS . 'appeal-previous-evaluation-results/script.js',
        ] as $path) {
            $script = $this->source($path);
            $this->assertStringContainsString('evaluationResultValue', $script, $path);
            $this->assertStringContainsString('evaluationResultString', $script, $path);
        }
    }

    function testRegistrationStatusDoesNotRenderRawResults(): void
    {
        $template = $this->source(self::COMPONENTS . 'registration-status/template.php');
        $script = $this->source(self::COMPONENTS . 'registration-status/script.js');

        $this->assertStringNotContainsString('registration.consolidatedResult', $template);
        $this->assertStringNotContainsString('{{currentEvaluationResult}}', $template);
        $this->assertStringContainsString('qualificationLabel(currentEvaluationResult)', $template);
        $this->assertStringContainsString('Number.isFinite(parsed)', $script);
        $this->assertStringContainsString("'Resultado da fase:'", $template);
    }

    /** Executa o template PHP, como o servidor faz, e devolve o HTML sem comentários. */
    private function renderRegistrationStatus(): string
    {
        $path = (new \ReflectionClass(\Opportunities\Module::class))->getFileName();
        $file = dirname($path) . '/components/registration-status/template.php';

        $view = new class {
            function import(string $components): void {}

            function render(string $file, App $app): string
            {
                ob_start();
                include $file;
                return ob_get_clean();
            }
        };

        return preg_replace('/<!--.*?-->/s', '', $view->render($file, App::i()));
    }

    function testProponentScreenWithFlagOffShowsOnlyScoreAndPhaseStatus(): void
    {
        foreach ([null, 'false', 'off'] as $value) {
            unset($_ENV['APPEAL_TWO_STAGE_PUBLISH']);
            if ($value !== null) {
                $_ENV['APPEAL_TWO_STAGE_PUBLISH'] = $value;
            }

            $html = $this->renderRegistrationStatus();

            $this->assertStringContainsString('Resultado da fase:', $html);
            $this->assertStringContainsString('formatNote(currentEvaluationResult)', $html);
            $this->assertStringContainsString('Solicitar recurso', $html);

            foreach (['Válido', 'Inválido', 'qualificationLabel', 'Resultado preliminar:', 'Resultado final:', 'preliminarySnapshotValue'] as $hidden) {
                $this->assertStringNotContainsString($hidden, $html, "Não deveria aparecer com a flag desligada: {$hidden}");
            }
            $this->assertSame(preg_match_all('/<div\b/', $html), substr_count($html, '</div>'));
        }
    }

    function testProponentScreenWithFlagOnShowsBothStages(): void
    {
        $_ENV['APPEAL_TWO_STAGE_PUBLISH'] = 'true';
        $html = $this->renderRegistrationStatus();

        foreach (['Resultado preliminar:', 'Resultado final:', 'Válido', 'Inválido', 'qualificationLabel(preliminarySnapshotValue)', 'qualificationLabel(currentEvaluationResult)', 'formatNote(currentEvaluationResult)'] as $visible) {
            $this->assertStringContainsString($visible, $html);
        }
        $this->assertStringNotContainsString('Resultado da fase:', $html);
        $this->assertSame(preg_match_all('/<div\b/', $html), substr_count($html, '</div>'));
    }

    function testTimelineWithFlagOffUsesSingleStageRule(): void
    {
        $script = $this->source(self::COMPONENTS . 'opportunity-phases-timeline/script.js');

        // O retorno do estágio único precisa vir antes das regras do preliminar e da fase final.
        $this->assertMatchesRegularExpression(
            '/if \(!\$MAPAS\.config\.appealTwoStagePublish\) \{\s*'
            . 'return phaseOpportunity\.publishedRegistrations && \(isRegistrationOnly \|\| isEvaluation\) \|\| allowProponentResponse;\s*\}'
            . '[\s\S]*if \(item\.isLastPhase\) \{\s*return isTruthyFlag[\s\S]*source\.publishedPreliminaryRegistrations/',
            $script
        );
    }

    function testAppealButtonFollowsStatusWithFlagOffAndPreliminaryWithFlagOn(): void
    {
        $script = $this->source(self::COMPONENTS . 'registration-status/script.js');

        $this->assertMatchesRegularExpression(
            '/if \(!\$MAPAS\.config\.appealTwoStagePublish\) \{[^}]*'
            . 'return this\.registration\.status > 1\s*&& this\.registration\.status <= 10\s*&& this\.registration\.status !== 9;\s*\}'
            . '\s*return this\.publishState\.preliminary\s*&& this\.registration\.status !== 9;/',
            $script
        );
    }

    function testEvaluationDetailsUseAvailableFields(): void
    {
        $technical = $this->source('src/modules/EvaluationMethodTechnical/layouts/parts/technical/evaluations-details.php');
        $this->assertStringNotContainsString('registration.consolidatedResult', $technical);
        $this->assertStringNotContainsString('registration.score', $technical);
        $this->assertStringContainsString('consolidatedResultLabel', $technical);
        $this->assertStringContainsString('evaluationTotalScore(evaluation)', $technical);

        $component = 'src/modules/EvaluationMethodQualification/components/evaluation-qualification-detail/';
        $this->assertStringNotContainsString('registration.consolidatedResult', $this->source($component . 'template.php'));
        $this->assertStringContainsString('evaluationResultValue', $this->source($component . 'script.js'));
    }

    function testManagerScreenHasSingleStageButtonsAndMessages(): void
    {
        $component = self::COMPONENTS . 'opportunity-phase-publish-config-registration/';
        $template = $this->source($component . 'template.php');

        $this->assertSame(1, preg_match(
            '/<\?php if \(!\$appeal_two_stage\): \?>(.*?)<\?php else: \?>(.*?)<\?php endif; \?>/s',
            $template,
            $branches
        ));
        $this->assertStringContainsString('Publicar Resultados', $branches[1]);
        $this->assertStringNotContainsString('preliminar', $branches[1]);
        $this->assertStringContainsString('Publicar resultado preliminar', $branches[2]);

        // Os dois ramos precisam fechar o mesmo número de divs.
        foreach ([1, 2] as $branch) {
            $html = preg_replace('/<!--.*?-->/s', '', str_replace($branches[0], $branches[$branch], $template));
            $this->assertSame(preg_match_all('/<div\b/', $html), substr_count($html, '</div>'));
        }

        $texts = $this->source($component . 'texts.php');
        $script = $this->source($component . 'script.js');
        foreach (['sucesso_publicar', 'sucesso_despublicar'] as $key) {
            $this->assertStringContainsString("'{$key}'", $texts);
            $this->assertStringContainsString("'{$key}'", $script);
        }
    }
}
