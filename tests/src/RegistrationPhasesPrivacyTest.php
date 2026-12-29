<?php

namespace Tests;

use MapasCulturais\App;
use MapasCulturais\Definitions\FileGroup;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\RegistrationEvaluation;
use MapasCulturais\Entities\RegistrationFieldConfiguration;
use MapasCulturais\Entities\RegistrationFile;
use MapasCulturais\Entities\RegistrationFileConfiguration;
use MapasCulturais\Entities\RegistrationStep;
use MapasCulturais\Entities\User;
use OpportunityPhases\Module as OpportunityPhasesModule;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\Factory\UriFactory;
use Slim\Psr7\Headers;
use Slim\Psr7\Request;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\ConcurrentEndingAfter;
use Tests\Builders\PhasePeriods\Open;
use Tests\Enums\EvaluationMethods;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RegistrationDirector;
use Tests\Traits\UserDirector;

/**
 * Garante isolamento de privacidade entre fases da inscrição nas telas de
 * avaliação, acompanhamento, impressão e serialização JSON.
 */
class RegistrationPhasesPrivacyTest extends TestCase
{
    use OpportunityBuilder,
        RegistrationDirector,
        UserDirector;

    private const PHASE2_FILE_NAME = 'documento-sigiloso-fase2.pdf';
    private const PHASE2_FIELD_VALUE = 'SIGILO-FASE-2-NAO-PUBLICADO';
    private const PHASE1_OPINION = 'PARECER-INTERNO-FASE1-SIGILOSO';

    private User $manager;
    private User $proponent;
    private User $evaluatorPhase1;
    private User $outsider;

    private Opportunity $phase1;
    private Opportunity $phase2;

    private Registration $regPhase1;
    private Registration $regPhase2;

    private string $phase2FieldName;
    private string $phase2FileGroup;
    private string $phase2SavedFileName;

    private function buildTwoPhaseScenario(): void
    {
        $app = App::i();

        $this->manager = $this->userDirector->createUser();
        $this->outsider = $this->userDirector->createUser();

        $this->login($this->manager);

        $evalBuilder = $this->opportunityBuilder
            ->reset(owner: $this->manager->profile, owner_entity: $this->manager->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->addEvaluationPhase(EvaluationMethods::simple)
                ->setEvaluationPeriod(new ConcurrentEndingAfter)
                ->setCommitteeValuersPerRegistration('committee 1', 1)
                ->save();

        $app->disableAccessControl();
        $builder = $evalBuilder
            ->addValuers(1, 'committee 1')
            ->done();
        $app->enableAccessControl();

        $this->phase1 = $builder->getInstance();

        $this->phase2 = $builder
            ->addDataCollectionPhase()
                ->setRegistrationPeriod(new Open)
                ->save()
                ->getInstance();

        $app->disableAccessControl();

        // Etapa, campo de texto e anexo obrigatórios na fase 2
        $step = new RegistrationStep;
        $step->opportunity = $this->phase2;
        $step->name = 'Etapa 1 Fase 2';
        $step->save(true);

        $fieldConfig = new RegistrationFieldConfiguration;
        $fieldConfig->owner = $this->phase2;
        $fieldConfig->step = $step;
        $fieldConfig->title = 'Campo sigiloso da fase 2';
        $fieldConfig->fieldType = 'text';
        $fieldConfig->save(true);
        $this->phase2FieldName = $fieldConfig->fieldName;

        $fileConfig = new RegistrationFileConfiguration;
        $fileConfig->owner = $this->phase2;
        $fileConfig->step = $step;
        $fileConfig->title = 'Anexo sigiloso da fase 2';
        $fileConfig->save(true);
        $this->phase2FileGroup = $fileConfig->fileGroupName;

        $app->enableAccessControl();

        // Inscrição enviada na fase 1 pelo proponente
        $this->regPhase1 = $this->registrationDirector->createSentRegistration(
            $this->phase1,
            data: ['projectName' => 'Projeto Fase 1']
        );
        $this->proponent = $this->regPhase1->owner->user;

        // Distribui avaliação para a avaliadora da fase 1
        $this->login($this->manager);
        $this->phase1->evaluationMethodConfiguration->redistributeCommitteeRegistrations();
        $this->regPhase1 = $this->regPhase1->refreshed();

        $valuerIds = array_keys($this->regPhase1->valuers);
        $this->assertCount(1, $valuerIds);
        $this->evaluatorPhase1 = $app->repo('User')->find($valuerIds[0]);

        // Avaliadora da fase 1 registra um parecer (ainda sem publicação)
        $app->disableAccessControl();
        $evaluation = new RegistrationEvaluation;
        $evaluation->user = $this->evaluatorPhase1;
        $evaluation->registration = $this->regPhase1;
        $evaluation->evaluationData = ['status' => '10', 'obs' => self::PHASE1_OPINION];
        $evaluation->status = RegistrationEvaluation::STATUS_SENT;
        $evaluation->save(true);

        // Gestora marca fase 1 como selecionada (sem publicar) e cria a inscrição da fase 2
        $this->regPhase1->status = Registration::STATUS_APPROVED;
        $this->regPhase1->save(true);

        /** @var OpportunityPhasesModule $phasesModule */
        $phasesModule = $app->modules['OpportunityPhases'];
        $this->regPhase2 = $phasesModule->createPhaseRegistration($this->phase2, $this->regPhase1);

        // Proponente preenche campo, anexa PDF e envia fase 2; gestora seleciona fase 2 sem publicar
        $this->phase2->registerRegistrationMetadata();
        $fieldName = $this->phase2FieldName;
        $this->regPhase2->$fieldName = self::PHASE2_FIELD_VALUE;
        $this->regPhase2->status = Registration::STATUS_APPROVED;
        $this->regPhase2->save(true);

        // Cria registro de arquivo privado anexado à inscrição da fase 2
        $app->registerFileGroup(
            'registration',
            new FileGroup($this->phase2FileGroup, ['application/pdf'], 'Arquivo inválido', true, null, true)
        );

        $tmpFile = tempnam(sys_get_temp_dir(), 'reg_phase2_');
        file_put_contents($tmpFile, "%PDF-1.4\n%fake pdf\n");

        $file = new RegistrationFile([
            'name' => self::PHASE2_FILE_NAME,
            'type' => 'application/pdf',
            'tmp_name' => $tmpFile,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($tmpFile),
        ]);
        $file->owner = $this->regPhase2;
        $file->group = $this->phase2FileGroup;
        $file->private = true;
        $file->save(true);
        $this->phase2SavedFileName = $file->name;

        $app->enableAccessControl();

        $this->processJobs();
        $this->processPCache();

        $this->regPhase1 = $this->regPhase1->refreshed();
        $this->regPhase2 = $this->regPhase2->refreshed();
    }

    /**
     * Executa uma requisição GET in-process e retorna [statusCode, body].
     *
     * @return array{0: int, 1: string}
     */
    private function httpGet(?User $user, string $path): array
    {
        $app = App::i();
        while (!$app->isAccessControlEnabled()) {
            $app->enableAccessControl();
        }

        $user ? $this->login($user) : $this->logout();
        $app->reset();
        $app->view->jsObject = [];

        $uri = (new UriFactory)->createUri("http://localhost/{$path}");
        $headers = new Headers();
        $request = new Request('GET', $uri, $headers, [], [], (new StreamFactory)->createStream(''));

        ob_start();
        try {
            $app->run($request, false);
        } finally {
            $output = ob_get_clean();
        }

        return [$app->response->getStatusCode(), $app->response->getBody() . $output];
    }

    public function testEvaluatorOfPhase1CannotSeePhase2InEvaluationSingleOrPrint(): void
    {
        $this->buildTwoPhaseScenario();
        $app = App::i();

        // Sanidade: avaliadora da fase 1 tem view na fase 1 e NÃO tem view na fase 2
        $this->login($this->evaluatorPhase1);
        $this->assertTrue($this->regPhase1->canUser('view'));
        $this->assertFalse($this->regPhase2->canUser('view'));

        // 1. Acesso direto à fase 2 retorna 403
        [$statusPhase2] = $this->httpGet($this->evaluatorPhase1, "registration/view/{$this->regPhase2->id}");
        $this->assertSame(403, $statusPhase2);

        // 2. Tela de avaliação da fase 1 (cenário relatado pelo usuário)
        [$statusEval, $bodyEval] = $this->httpGet($this->evaluatorPhase1, "registration/evaluation/{$this->regPhase1->id}");
        $this->assertSame(200, $statusEval);
        $evalRegistrationPhases = $app->view->jsObject['registrationPhases'] ?? [];
        $this->assertArrayNotHasKey($this->phase2->id, $evalRegistrationPhases);
        $this->assertStringNotContainsString($this->phase2SavedFileName, $bodyEval);
        $this->assertStringNotContainsString(self::PHASE2_FIELD_VALUE, $bodyEval);

        // 3. Tela single da fase 1 acessada pela avaliadora
        [$statusSingle, $bodySingle] = $this->httpGet($this->evaluatorPhase1, "registration/view/{$this->regPhase1->id}");
        $this->assertSame(200, $statusSingle);

        $singleRegistrationPhases = $app->view->jsObject['registrationPhases'] ?? [];
        $this->assertArrayHasKey($this->phase1->id, $singleRegistrationPhases);
        $this->assertArrayNotHasKey($this->phase2->id, $singleRegistrationPhases);

        $shouldDisplay = $app->view->jsObject['config']['registrationResults']['shouldDisplayEvaluationResults'] ?? [];
        $this->assertArrayNotHasKey($this->regPhase2->id, $shouldDisplay);

        $evalTab = $app->view->jsObject['config']['registrationEvaluationTab'] ?? null;
        if ($evalTab !== null) {
            $this->assertSame([], $evalTab['valuers'] ?? []);
            $this->assertSame([], $evalTab['evaluations'] ?? []);
        }

        $this->assertStringNotContainsString($this->phase2SavedFileName, $bodySingle);
        $this->assertStringNotContainsString(self::PHASE2_FIELD_VALUE, $bodySingle);
        $this->assertStringNotContainsString(self::PHASE1_OPINION, $bodySingle);

        // opportunityPhases não deve expor a comissão (relatedAgents/agentRelations) da EMC para quem não controla a oportunidade
        $opportunityPhases = $app->view->jsObject['opportunityPhases'] ?? [];
        foreach ($opportunityPhases as $phase) {
            if (($phase->{'@entityType'} ?? null) === 'evaluationmethodconfiguration') {
                $this->assertObjectNotHasProperty('relatedAgents', $phase);
                $this->assertObjectNotHasProperty('agentRelations', $phase);
            }
        }

        // 4. Tela de impressão da fase 1 acessada pela avaliadora não deve incluir a fase 2
        [$statusPrint, $bodyPrint] = $this->httpGet($this->evaluatorPhase1, "registration/registrationPrint/{$this->regPhase1->id}");
        $this->assertSame(200, $statusPrint);
        $printRegistrationPhases = $app->view->jsObject['registrationPhases'] ?? [];
        $this->assertArrayNotHasKey($this->phase2->id, $printRegistrationPhases);
        $this->assertStringNotContainsString(":id=\"{$this->regPhase2->id}\"", $bodyPrint);
        $this->assertStringNotContainsString($this->phase2SavedFileName, $bodyPrint);
        $this->assertStringNotContainsString(self::PHASE2_FIELD_VALUE, $bodyPrint);
    }

    public function testRegistrationJsonSerializeRespectsViewPermissionAndPublication(): void
    {
        $this->buildTwoPhaseScenario();
        $app = App::i();

        // 1. Avaliadora sem permissão na fase 2 (não publicada, status 10): retorna vazio
        $this->login($this->evaluatorPhase1);
        $this->assertSame([], $this->regPhase2->jsonSerialize());

        // 2. Proponente (tem view) antes da publicação: status mascarado como STATUS_SENT (1)
        $this->login($this->proponent);
        $proponentBeforePublish = $this->regPhase2->jsonSerialize();
        $this->assertSame(Registration::STATUS_SENT, $proponentBeforePublish['status']);
        $this->assertSame(self::PHASE2_FIELD_VALUE, $proponentBeforePublish[$this->phase2FieldName]);
        $this->assertArrayHasKey($this->phase2FileGroup, $proponentBeforePublish['files']);

        // 3. Gestora (@control) antes da publicação: vê status real (10), campos e arquivos
        $this->login($this->manager);
        $managerBeforePublish = $this->regPhase2->jsonSerialize();
        $this->assertSame(Registration::STATUS_APPROVED, $managerBeforePublish['status']);
        $this->assertSame(self::PHASE2_FIELD_VALUE, $managerBeforePublish[$this->phase2FieldName]);
        $this->assertArrayHasKey($this->phase2FileGroup, $managerBeforePublish['files']);

        // 4. Após publicar resultado da fase 2:
        $app->disableAccessControl();
        $this->phase2 = $this->phase2->refreshed();
        $this->phase2->publishedRegistrations = true;
        $this->phase2->save(true);
        $app->enableAccessControl();
        $this->regPhase2 = $this->regPhase2->refreshed();

        // Proponente passa a ver o status publicado (10)
        $this->login($this->proponent);
        $proponentAfterPublish = $this->regPhase2->jsonSerialize();
        $this->assertSame(Registration::STATUS_APPROVED, $proponentAfterPublish['status']);

        // Avaliadora (sem view na fase 2) vê apenas dados públicos mínimos — nunca files, field_* ou agentRelations
        $this->login($this->evaluatorPhase1);
        $evaluatorAfterPublish = $this->regPhase2->jsonSerialize();
        $this->assertSame($this->regPhase2->id, $evaluatorAfterPublish['id']);
        $this->assertSame(Registration::STATUS_APPROVED, $evaluatorAfterPublish['status']);
        $this->assertArrayNotHasKey('files', $evaluatorAfterPublish);
        $this->assertArrayNotHasKey('agentRelations', $evaluatorAfterPublish);
        $this->assertArrayNotHasKey('spaceRelation', $evaluatorAfterPublish);
        $this->assertArrayNotHasKey($this->phase2FieldName, $evaluatorAfterPublish);
    }

    public function testProponentCannotSeeUnpublishedEvaluationsOrStatusOnSingleView(): void
    {
        $this->buildTwoPhaseScenario();
        $app = App::i();

        [$status, $body] = $this->httpGet($this->proponent, "registration/view/{$this->regPhase1->id}");
        $this->assertSame(200, $status);

        // Não pode vazar pareceres nem comissão via registrationEvaluationTab
        $evalTab = $app->view->jsObject['config']['registrationEvaluationTab'] ?? null;
        if ($evalTab !== null) {
            $this->assertSame([], $evalTab['valuers'] ?? []);
            $this->assertSame([], $evalTab['evaluations'] ?? []);
        }
        $this->assertStringNotContainsString(self::PHASE1_OPINION, $body);

        // Proponente continua vendo suas fases, mas com status mascarado (1) antes da publicação
        $registrationPhases = $app->view->jsObject['registrationPhases'] ?? [];
        $this->assertArrayHasKey($this->phase1->id, $registrationPhases);
        $this->assertArrayHasKey($this->phase2->id, $registrationPhases);
        $this->assertSame(Registration::STATUS_SENT, $registrationPhases[$this->phase1->id]['status']);
        $this->assertSame(Registration::STATUS_SENT, $registrationPhases[$this->phase2->id]['status']);
    }

    public function testRegistrationPrintBlocksUnauthorizedUser(): void
    {
        $this->buildTwoPhaseScenario();

        [$status, $body] = $this->httpGet($this->outsider, "registration/registrationPrint/{$this->regPhase1->id}");
        $this->assertSame(403, $status);
        $this->assertStringNotContainsString($this->phase2SavedFileName, $body);
        $this->assertStringNotContainsString(self::PHASE2_FIELD_VALUE, $body);
    }

    public function testManagerKeepsFullAccessOnSingleView(): void
    {
        $this->buildTwoPhaseScenario();
        $app = App::i();

        [$status, $body] = $this->httpGet($this->manager, "registration/view/{$this->regPhase1->id}");
        $this->assertSame(200, $status);

        $registrationPhases = $app->view->jsObject['registrationPhases'] ?? [];
        $this->assertArrayHasKey($this->phase1->id, $registrationPhases);
        $this->assertArrayHasKey($this->phase2->id, $registrationPhases);
        $this->assertSame(Registration::STATUS_APPROVED, $registrationPhases[$this->phase1->id]['status']);
        $this->assertSame(Registration::STATUS_APPROVED, $registrationPhases[$this->phase2->id]['status']);
        $this->assertArrayHasKey($this->phase2FileGroup, $registrationPhases[$this->phase2->id]['files']);

        $evalTab = $app->view->jsObject['config']['registrationEvaluationTab'] ?? [];
        $this->assertArrayHasKey($this->phase1->id, $evalTab['valuers'] ?? []);
        $this->assertArrayHasKey($this->evaluatorPhase1->id, $evalTab['valuers'][$this->phase1->id] ?? []);
        $this->assertArrayHasKey($this->evaluatorPhase1->id, $evalTab['evaluations'][$this->phase1->id] ?? []);
        $this->assertNotEmpty($evalTab['evaluations'][$this->phase1->id][$this->evaluatorPhase1->id]['status'] ?? '');

        // Gestora continua recebendo relatedAgents/agentRelations nas EMCs de opportunityPhases
        $opportunityPhases = $app->view->jsObject['opportunityPhases'] ?? [];
        $foundEmc = false;
        foreach ($opportunityPhases as $phase) {
            if (($phase->{'@entityType'} ?? null) === 'evaluationmethodconfiguration') {
                $foundEmc = true;
                $this->assertObjectHasProperty('relatedAgents', $phase);
                $this->assertObjectHasProperty('agentRelations', $phase);
            }
        }
        $this->assertTrue($foundEmc);
    }
}
