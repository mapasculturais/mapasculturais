<?php

namespace Test;

use Doctrine\ORM\EntityNotFoundException;
use Laminas\Diactoros\Response;
use MapasCulturais\Controllers\Opportunity as OpportunityController;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\RegistrationFieldConfiguration;
use MapasCulturais\Entities\RegistrationFileConfiguration;
use MapasCulturais\Exceptions\Halt;
use Tests\Abstract\TestCase;
use Tests\Builders\SealBuilder;
use Tests\Builders\PhasePeriods\ConcurrentEndingAfter;
use Tests\Builders\PhasePeriods\Open;
use Tests\Enums\EvaluationMethods;
use Tests\Traits\AgentBuilder;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RequestFactory;
use Tests\Traits\UserDirector;

class OpportunityModelCopyTest extends TestCase
{
    use AgentBuilder,
        OpportunityBuilder,
        RequestFactory,
        UserDirector;

    function testTermsAreCopiedInBothFlows(): void
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $source = $this->createSourceOpportunity($admin);
        $source->setTerms(['area' => ['Música', 'Teatro'], 'tag' => ['tag-de-teste']]);
        $source->save(true);

        $model = $this->generateModelFrom($source, 'Modelo com termos ' . uniqid('', true));
        $generated = $this->generateOpportunityFrom($model, $admin->profile->id);

        foreach ([$model, $generated] as $copy) {
            $terms = $copy->getTerms();
            $this->assertEqualsCanonicalizing(['Música', 'Teatro'], (array) $terms['area']);
            $this->assertEqualsCanonicalizing(['tag-de-teste'], (array) $terms['tag']);
        }
    }

    function testSealRelationsAreCopiedOnlyOnModelGeneration(): void
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $seal = (new SealBuilder)
            ->reset($admin->profile)
            ->fillRequiredProperties()
            ->save()
            ->getInstance();

        $source = $this->createSourceOpportunity($admin);
        $source->createSealRelation($seal, true, true);

        $this->assertCount(1, $source->getSealRelations());

        $model = $this->generateModelFrom($source, 'Modelo com selo ' . uniqid('', true));
        $modelSealRelations = $model->getSealRelations();

        $this->assertCount(1, $modelSealRelations);
        $this->assertSame($seal->id, $modelSealRelations[0]->seal->id);

        $generated = $this->generateOpportunityFrom($model, $admin->profile->id);

        $this->assertCount(0, $generated->getSealRelations());
    }

    function testOwnerEntityIsAppliedToGeneratedOpportunityAndItsPhases(): void
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $targetAgent = $this->agentBuilder
            ->reset($admin)
            ->fillRequiredProperties()
            ->save()
            ->getInstance();

        $source = $this->createSourceOpportunityWithEvaluationPhase($admin);
        $model = $this->generateModelFrom($source, 'Modelo para vinculo ' . uniqid('', true));
        $generated = $this->generateOpportunityFrom($model, $targetAgent->id);

        $conn = $this->app->em->getConnection();
        $rows = $conn->fetchAllAssociative(
            'SELECT id, object_type, object_id FROM opportunity WHERE id = :id OR parent_id = :id ORDER BY id',
            ['id' => $generated->id]
        );

        $this->assertNotEmpty($rows);
        foreach ($rows as $row) {
            // Na 8.0 object_type é o discriminator STI (agentopportunity), não a classe do ownerEntity.
            $this->assertSame('agentopportunity', $row['object_type'], "oportunidade {$row['id']}");
            $this->assertEquals($targetAgent->id, $row['object_id'], "oportunidade {$row['id']}");
        }
    }

    function testModelFlagsOnModelAndGeneratedOpportunity(): void
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $source = $this->createSourceOpportunity($admin);
        $model = $this->generateModelFrom($source, 'Modelo para flags ' . uniqid('', true));

        $this->assertTrue((bool) $model->getMetadata('isModel'));

        $model->setMetadata('isModelPublic', '1');
        $model->save(true);

        $generated = $this->generateOpportunityFrom($model, $admin->profile->id);

        $this->assertFalse((bool) $generated->getMetadata('isModel'));
        $this->assertFalse((bool) $generated->getMetadata('isModelPublic'));
    }

    function testGeneratedNameComesFromPostAndShortDescriptionFromModel(): void
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $source = $this->createSourceOpportunity($admin);
        $model = $this->generateModelFrom($source, 'Modelo com descricao ' . uniqid('', true), 'Descricao curta do modelo');
        $generatedName = 'Edital nomeado pelo POST ' . uniqid('', true);

        $generated = $this->generateOpportunityFrom($model, $admin->profile->id, $generatedName);

        $this->assertSame($generatedName, $generated->name);
        $this->assertSame('Descricao curta do modelo', $generated->shortDescription);
    }

    function testCopyHasNoOrphanEmptyRegistrationSteps(): void
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $source = $this->opportunityBuilder
            ->reset(owner: $admin->profile, owner_entity: $admin->profile)
            ->fillRequiredProperties()
            ->save()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->createStep('Etapa um', 0)
                ->createField('campo-um', 'text', 'Campo um')
                ->createStep('Etapa dois', 1)
                ->createField('campo-dois', 'text', 'Campo dois')
                ->done()
            ->save()
            ->refresh()
            ->getInstance();

        $model = $this->generateModelFrom($source, 'Modelo sem orfas ' . uniqid('', true));
        $generated = $this->generateOpportunityFrom($model, $admin->profile->id);

        $this->assertSame($this->countEmptySteps($source), $this->countEmptySteps($model));
        $this->assertSame($this->countEmptySteps($source), $this->countEmptySteps($generated));
    }

    function testPublicationPhaseIsSingleAndDatesFollowCopyMode(): void
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $source = $this->createSourceOpportunity($admin);
        $sourceLastPhase = $this->lastPhaseOf($source);
        $sourceLastPhase->setPublishTimestamp(new \DateTime('2030-01-15 10:00'));
        $sourceLastPhase->save(true);

        $model = $this->generateModelFrom($source, 'Modelo publicacao ' . uniqid('', true));
        $modelLastPhases = $this->allLastPhasesOf($model);

        $this->assertCount(1, $modelLastPhases);
        $this->assertSame('2030-01-15 10:00', $modelLastPhases[0]->publishTimestamp->format('Y-m-d H:i'));

        $generated = $this->generateOpportunityFrom($model, $admin->profile->id);
        $generatedLastPhases = $this->allLastPhasesOf($generated);

        $this->assertCount(1, $generatedLastPhases);
        $this->assertNull($generatedLastPhases[0]->publishTimestamp);
    }

    function testConditionalReferencesAreRemappedOnGeneratedOpportunity(): void
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $source = $this->opportunityBuilder
            ->reset(owner: $admin->profile, owner_entity: $admin->profile)
            ->fillRequiredProperties()
            ->save()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->createStep('Etapa condicional')
                ->createField('campo-controlador', 'select', title: 'Campo controlador', options: ['Sim', 'Não'])
                ->createField('campo-condicional', 'text', title: 'Campo condicional', field_condition: 'campo-controlador:Sim')
                ->done()
            ->save()
            ->refresh()
            ->getInstance();

        $sourceControllerField = array_values(array_filter(
            $source->getRegistrationFieldConfigurations(),
            fn($field) => $field->title === 'Campo controlador'
        ))[0];

        $sourceFile = new RegistrationFileConfiguration();
        $sourceFile->owner = $source;
        $sourceFile->step = $sourceControllerField->step;
        $sourceFile->title = 'Anexo condicional';
        $sourceFile->conditional = true;
        $sourceFile->conditionalField = $sourceControllerField->fieldName;
        $sourceFile->conditionalValue = 'Sim';
        $sourceFile->save(true);

        $model = $this->generateModelFrom($source, 'Modelo condicional ' . uniqid('', true));
        $modelControllerField = array_values(array_filter(
            $model->getRegistrationFieldConfigurations(),
            fn($field) => $field->title === 'Campo controlador'
        ))[0];

        $generated = $this->generateOpportunityFrom($model, $admin->profile->id);
        $generatedFields = $generated->getRegistrationFieldConfigurations();
        $generatedFieldNames = array_map(fn($field) => $field->fieldName, $generatedFields);
        $generatedConditionalField = array_values(array_filter($generatedFields, fn($field) => $field->conditional))[0];
        $generatedConditionalFile = array_values(array_filter(
            $generated->getRegistrationFileConfigurations(),
            fn($file) => $file->conditional
        ))[0];

        $this->assertContains($generatedConditionalField->conditionalField, $generatedFieldNames);
        $this->assertContains($generatedConditionalFile->conditionalField, $generatedFieldNames);
        $this->assertNotSame($modelControllerField->fieldName, $generatedConditionalField->conditionalField);
    }

    function testEvaluationConfigurationMetadataCopyAddsRegisteredDefaults(): void
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $source = $this->createSourceOpportunityWithEvaluationPhase($admin);
        $sourceConfiguration = $this->configurationOfSomePhase($source);

        $model = $this->generateModelFrom($source, 'Modelo emc meta ' . uniqid('', true));
        $modelConfiguration = $this->configurationOfSomePhase($model);

        $this->assertSame([], $this->configurationMetadataRows($sourceConfiguration->id));
        $this->assertSame(
            ['autoApplicationAllowed' => '', 'distributionConfiguration' => 'hourly', 'showExternalReviews' => ''],
            $this->configurationMetadataRows($modelConfiguration->id)
        );
    }

    function testEvaluationCommitteeRelationsAreNotCopied(): void
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $builder = $this->opportunityBuilder
            ->reset(owner: $admin->profile, owner_entity: $admin->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save();

        $builder->addEvaluationPhase(EvaluationMethods::simple)
            ->fillRequiredProperties()
            ->setEvaluationPeriod(new ConcurrentEndingAfter)
            ->setCommitteeValuersPerRegistration('comite um', 1)
            ->save()
            ->addValuers(2, 'comite um')
            ->done();

        $source = $builder->refresh()->getInstance();
        $sourceConfiguration = $this->configurationOfSomePhase($source) ?? $this->rootConfigurationOf($source);

        $this->assertNotEmpty($sourceConfiguration->getAgentRelations());

        $model = $this->generateModelFrom($source, 'Modelo comite ' . uniqid('', true));
        $modelConfiguration = $this->configurationOfSomePhase($model) ?? $this->rootConfigurationOf($model);

        $this->assertNotNull($modelConfiguration);
        $this->assertSame([], $modelConfiguration->getAgentRelations());
    }

    function testContinuousFlowFlagsAreCopied(): void
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $source = $this->createSourceOpportunity($admin);
        $source->setMetadata('isContinuousFlow', '1');
        $source->setMetadata('hasEndDate', '0');
        $source->save(true);

        $model = $this->generateModelFrom($source, 'Modelo continuo ' . uniqid('', true));
        $generated = $this->generateOpportunityFrom($model, $admin->profile->id);

        foreach ([$model, $generated] as $copy) {
            $this->assertTrue((bool) $copy->getMetadata('isContinuousFlow'));
            $this->assertFalse((bool) $copy->getMetadata('hasEndDate'));
        }
    }

    function testAppealPhaseIsRemappedOnModelAndGeneratedOpportunity(): void
    {
        $app = $this->app;
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $source = $this->createSourceOpportunityWithEvaluationPhase($admin);
        $sourceId = $source->id;

        $app->request = $this->requestFactory->mapasPOST('opportunity', 'createAppealPhase', [$sourceId], ['id' => $sourceId]);
        $app->response = new Response();

        /** @var OpportunityController $controller */
        $controller = $app->controller('opportunity');
        $controller->setRequestData(['id' => $sourceId]);

        try {
            $controller->callAction('POST', 'createAppealPhase', []);
        } catch (Halt) {
        }

        $app->em->clear();
        $source = $app->repo('Opportunity')->find($sourceId);
        $sourceAppealPhase = $source->appealPhase;
        $this->assertNotNull($sourceAppealPhase);
        $this->assertSame(
            (int) $source->id,
            (int) $sourceAppealPhase->parent->id,
            'Garantindo que o recurso da origem tem parent na fase de mérito'
        );

        $this->login($app->repo('User')->find($admin->id));
        $model = $this->generateModelFrom($source, 'Modelo com recurso ' . uniqid('', true));

        $modelAppeal = $model->appealPhase;
        $this->assertInstanceOf(Opportunity::class, $modelAppeal, 'Certificando que o modelo tem fase de recurso');
        $this->assertNotSame(
            (int) $sourceAppealPhase->id,
            (int) $modelAppeal->id,
            'Certificando que o recurso do modelo é uma entity nova'
        );
        $this->assertSame(
            (int) $model->id,
            (int) $modelAppeal->parent->id,
            'Certificando que o parent do recurso do modelo é a fase de mérito do modelo'
        );
        $this->assertSame(
            'MapasCulturais\\Entities\\Opportunity:' . $modelAppeal->id,
            (string) $this->app->em->getConnection()->fetchOne(
                "SELECT value FROM opportunity_meta WHERE object_id = :id AND key = 'appealPhase'",
                ['id' => $model->id]
            ),
            'Certificando que o metadado appealPhase do modelo aponta para o recurso clonado'
        );

        $generated = $this->generateOpportunityFrom($model, $admin->profile->id);
        $generatedAppeal = $generated->appealPhase;

        $this->assertInstanceOf(Opportunity::class, $generatedAppeal, 'Certificando que o edital gerado tem fase de recurso');
        $this->assertNotSame(
            (int) $sourceAppealPhase->id,
            (int) $generatedAppeal->id,
            'Certificando que o recurso gerado não aponta para o edital de origem'
        );
        $this->assertNotSame(
            (int) $modelAppeal->id,
            (int) $generatedAppeal->id,
            'Certificando que o recurso gerado é distinto do recurso do modelo'
        );
        $this->assertSame(
            (int) $generated->id,
            (int) $generatedAppeal->parent->id,
            'Certificando que o parent do recurso gerado é a fase de mérito do edital gerado'
        );
        $this->assertSame(
            'MapasCulturais\\Entities\\Opportunity:' . $generatedAppeal->id,
            (string) $this->app->em->getConnection()->fetchOne(
                "SELECT value FROM opportunity_meta WHERE object_id = :id AND key = 'appealPhase'",
                ['id' => $generated->id]
            ),
            'Certificando que o metadado appealPhase do edital gerado aponta para o recurso clonado'
        );

        // origem intacta após gerar modelo e edital
        $source = $app->repo('Opportunity')->find($sourceId)->refreshed();
        $this->assertSame(
            (int) $sourceAppealPhase->id,
            (int) $source->appealPhase->id
        );
        $this->assertSame(
            (int) $source->id,
            (int) $source->appealPhase->parent->id,
            'Certificando que o parent do recurso de origem não foi alterado'
        );
    }

    private function createSourceOpportunityWithVisibleEvaluationFields($owner): Opportunity
    {
        $source = $this->opportunityBuilder
            ->reset(owner: $owner->profile, owner_entity: $owner->profile)
            ->fillRequiredProperties()
            ->save()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->createStep('Etapa única')
                ->createField('campo-visivel', 'text', title: 'Campo visível')
                ->createField('campo-oculto', 'text', title: 'Campo oculto')
                ->done()
            ->save()
            ->refresh()
            ->getInstance();

        $attachment = new RegistrationFileConfiguration();
        $attachment->owner = $source;
        $attachment->step = $this->fieldTitled($source, 'Campo visível')->step;
        $attachment->title = 'Anexo visível';
        $attachment->save(true);

        $source = $source->refreshed();

        $configuration = ['agentsSummary' => 'true'];
        foreach ($source->getRegistrationFieldConfigurations() as $field) {
            $configuration[$field->fieldName] = $field->title === 'Campo oculto' ? 'false' : 'true';
        }
        foreach ($source->getRegistrationFileConfigurations() as $file) {
            $configuration[$file->fileGroupName] = 'true';
        }

        $source->avaliableEvaluationFields = $configuration;
        $source->save(true);

        return $source->refreshed();
    }

    private function fieldTitled(Opportunity $opportunity, string $title)
    {
        return array_values(array_filter(
            $opportunity->getRegistrationFieldConfigurations(),
            fn($field) => $field->title === $title
        ))[0];
    }

    private function foreignEvaluationFieldKeys(Opportunity $opportunity): array
    {
        $own = array_map(
            fn($field) => $field->fieldName,
            $opportunity->getRegistrationFieldConfigurations()
        );
        foreach ($opportunity->getRegistrationFileConfigurations() as $file) {
            $own[] = $file->fileGroupName;
        }

        return array_values(array_filter(
            array_keys($opportunity->getStoredAvaliableEvaluationFields()),
            fn($key) => preg_match('#^(field|rfc)_\d+$#', (string) $key) && !in_array($key, $own, true)
        ));
    }

    function testEvaluationFieldsConfigurationIsRemappedOnGeneratedOpportunity(): void
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $source = $this->createSourceOpportunityWithVisibleEvaluationFields($admin);

        $model = $this->generateModelFrom($source, 'Modelo com campos visíveis ' . uniqid('', true));
        $generated = $this->generateOpportunityFrom($model, $admin->profile->id);

        $this->assertSame([], $this->foreignEvaluationFieldKeys($model));
        $this->assertSame([], $this->foreignEvaluationFieldKeys($generated));
        $this->assertCount(4, $generated->getStoredAvaliableEvaluationFields());
    }

    function testEvaluationFieldsConfigurationPreservesHiddenFieldsAndNonFieldKeys(): void
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $source = $this->createSourceOpportunityWithVisibleEvaluationFields($admin);

        $model = $this->generateModelFrom($source, 'Modelo com campo oculto ' . uniqid('', true));
        $generated = $this->generateOpportunityFrom($model, $admin->profile->id);

        $configuration = $generated->getStoredAvaliableEvaluationFields();
        $hidden = $this->fieldTitled($generated, 'Campo oculto');
        $visible = $this->fieldTitled($generated, 'Campo visível');

        $this->assertSame('true', $configuration['agentsSummary'] ?? null);
        $this->assertSame('true', $configuration[$visible->fieldName] ?? null);
        $this->assertSame('false', $configuration[$hidden->fieldName] ?? null);
    }

    private function createSourceOpportunityWithEvaluationPhaseAndFields($owner): Opportunity
    {
        $builder = $this->opportunityBuilder
            ->reset(owner: $owner->profile, owner_entity: $owner->profile)
            ->fillRequiredProperties()
            ->save()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->createStep('Etapa única')
                ->createField('campo-avaliado', 'text', title: 'Campo avaliado')
                ->done()
            ->save();

        $builder->addDataCollectionPhase()
            ->setRegistrationPeriod(new Open)
            ->save()
            ->done();

        $builder->addEvaluationPhase(EvaluationMethods::simple)
            ->fillRequiredProperties()
            ->setEvaluationPeriod(new ConcurrentEndingAfter)
            ->save()
            ->done();

        return $builder->refresh()->getInstance();
    }

    private function phaseNamed(Opportunity $opportunity, string $name): Opportunity
    {
        return array_values(array_filter(
            $this->app->repo('Opportunity')->findBy(['parent' => $opportunity], ['id' => 'ASC']),
            fn(Opportunity $phase) => $phase->name === $name
        ))[0];
    }

    function testEvaluationFieldsConfigurationOfEvaluationPhaseIsRemapped(): void
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $source = $this->createSourceOpportunityWithEvaluationPhaseAndFields($admin);
        $sourceField = $this->fieldTitled($source, 'Campo avaliado');
        $sourcePhase = $this->configurationOfSomePhase($source)->opportunity;
        $evaluationPhaseName = $sourcePhase->name;
        $sourcePhase->avaliableEvaluationFields = [$sourceField->fieldName => 'true'];
        $sourcePhase->save(true);

        $model = $this->generateModelFrom($source, 'Modelo com fase avaliadora ' . uniqid('', true));
        $generated = $this->generateOpportunityFrom($model, $admin->profile->id);

        $generatedField = $this->fieldTitled($generated, 'Campo avaliado');
        $generatedPhase = $this->phaseNamed($generated, $evaluationPhaseName);

        $this->assertNotSame($sourceField->fieldName, $generatedField->fieldName);
        $this->assertSame(
            [$generatedField->fieldName => 'true'],
            $generatedPhase->getStoredAvaliableEvaluationFields()
        );
    }

    function testEvaluationFieldsConfigurationIsRemappedWhenOpportunityHasAppealPhase(): void
    {
        $app = $this->app;
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $source = $this->createSourceOpportunityWithEvaluationPhaseAndFields($admin);
        $sourceField = $this->fieldTitled($source, 'Campo avaliado');
        $sourcePhase = $this->configurationOfSomePhase($source)->opportunity;
        $evaluationPhaseName = $sourcePhase->name;
        $sourcePhase->avaliableEvaluationFields = [$sourceField->fieldName => 'true'];
        $sourcePhase->save(true);

        $sourceId = $source->id;
        $app->request = $this->requestFactory->mapasPOST('opportunity', 'createAppealPhase', [$sourceId], ['id' => $sourceId]);
        $app->response = new Response();

        /** @var OpportunityController $controller */
        $controller = $app->controller('opportunity');
        $controller->setRequestData(['id' => $sourceId]);

        try {
            $controller->callAction('POST', 'createAppealPhase', []);
        } catch (Halt) {
        }

        $app->em->clear();
        $source = $app->repo('Opportunity')->find($sourceId);
        $this->login($app->repo('User')->find($admin->id));

        $model = $this->generateModelFrom($source, 'Modelo com recurso e campos ' . uniqid('', true));
        $generated = $this->generateOpportunityFrom($model, $admin->profile->id);

        $generatedField = $this->fieldTitled($generated, 'Campo avaliado');
        $generatedPhase = $this->phaseNamed($generated, $evaluationPhaseName);

        $this->assertSame(
            [$generatedField->fieldName => 'true'],
            $generatedPhase->getStoredAvaliableEvaluationFields()
        );
    }

    private function appealPhaseOf(Opportunity $opportunity): Opportunity
    {
        return array_values(array_filter(
            $this->app->repo('Opportunity')->findBy(['parent' => $opportunity], ['id' => 'ASC']),
            fn(Opportunity $phase) => (bool) $phase->isAppealPhase
        ))[0];
    }

    function testEvaluationFieldsConfigurationOfAppealPhaseIsRemapped(): void
    {
        $app = $this->app;
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $source = $this->createSourceOpportunityWithEvaluationPhaseAndFields($admin);
        $sourceField = $this->fieldTitled($source, 'Campo avaliado');

        $sourceId = $source->id;
        $app->request = $this->requestFactory->mapasPOST('opportunity', 'createAppealPhase', [$sourceId], ['id' => $sourceId]);
        $app->response = new Response();

        /** @var OpportunityController $controller */
        $controller = $app->controller('opportunity');
        $controller->setRequestData(['id' => $sourceId]);

        try {
            $controller->callAction('POST', 'createAppealPhase', []);
        } catch (Halt) {
        }

        $app->em->clear();
        $source = $app->repo('Opportunity')->find($sourceId);
        $this->login($app->repo('User')->find($admin->id));

        $appealPhase = $this->appealPhaseOf($source);
        $appealPhaseName = $appealPhase->name;

        $ownField = new RegistrationFieldConfiguration();
        $ownField->owner = $appealPhase;
        $ownField->title = 'Campo da fase de recurso';
        $ownField->fieldType = 'text';
        $ownField->save(true);

        $appealPhase->avaliableEvaluationFields = [$sourceField->fieldName => 'true'];
        $appealPhase->save(true);

        $model = $this->generateModelFrom($source, 'Modelo com recurso ' . uniqid('', true));
        $generated = $this->generateOpportunityFrom($model, $admin->profile->id);

        $generatedField = $this->fieldTitled($generated, 'Campo avaliado');
        $generatedAppealPhase = $generated->appealPhase;
        $this->assertInstanceOf(Opportunity::class, $generatedAppealPhase);
        // o nome pode ser sincronizado com o do edital gerado ("Recurso para …"); o vínculo importa mais
        $this->assertNotSame((int) $appealPhase->id, (int) $generatedAppealPhase->id);

        $this->assertSame(
            [$generatedField->fieldName => 'true'],
            $generatedAppealPhase->getStoredAvaliableEvaluationFields()
        );
    }

    function testEvaluationFieldsConfigurationDoesNotLeakBetweenGenerations(): void
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $first = $this->createSourceOpportunityWithVisibleEvaluationFields($admin);
        $firstField = $this->fieldTitled($first, 'Campo visível');

        $firstModel = $this->generateModelFrom($first, 'Modelo anterior ' . uniqid('', true));
        $this->generateOpportunityFrom($firstModel, $admin->profile->id);

        $second = $this->createSourceOpportunityWithVisibleEvaluationFields($admin);
        $second->avaliableEvaluationFields = [$firstField->fieldName => 'true'];
        $second->save(true);

        $secondModel = $this->generateModelFrom($second, 'Modelo seguinte ' . uniqid('', true));
        $generated = $this->generateOpportunityFrom($secondModel, $admin->profile->id);

        $this->assertSame([], $generated->getStoredAvaliableEvaluationFields());
    }

    private function lastPhaseOf(Opportunity $opportunity): Opportunity
    {
        return $this->allLastPhasesOf($opportunity)[0];
    }

    /** @return Opportunity[] */
    private function allLastPhasesOf(Opportunity $opportunity): array
    {
        return array_values(array_filter(
            $this->app->repo('Opportunity')->findBy(['parent' => $opportunity], ['id' => 'ASC']),
            fn(Opportunity $phase) => (bool) $phase->getMetadata('isLastPhase')
        ));
    }

    private function configurationOfSomePhase(Opportunity $opportunity)
    {
        foreach ($this->app->repo('Opportunity')->findBy(['parent' => $opportunity], ['id' => 'ASC']) as $phase) {
            if ($configuration = $this->app->repo('EvaluationMethodConfiguration')->findOneBy(['opportunity' => $phase])) {
                return $configuration;
            }
        }

        return null;
    }

    private function rootConfigurationOf(Opportunity $opportunity)
    {
        return $this->app->repo('EvaluationMethodConfiguration')->findOneBy(['opportunity' => $opportunity]);
    }

    private function configurationMetadataRows(int $configurationId): array
    {
        $rows = $this->app->em->getConnection()->fetchAllKeyValue(
            'SELECT emcm.key, emcm.value FROM evaluationmethodconfiguration_meta emcm WHERE emcm.object_id = :id',
            ['id' => $configurationId]
        );
        ksort($rows);

        return $rows;
    }

    private function countEmptySteps(Opportunity $opportunity): int
    {
        return (int) $this->app->em->getConnection()->fetchOne(
            'SELECT count(*) FROM registration_step rs
             WHERE rs.opportunity_id = :id
             AND NOT EXISTS (SELECT 1 FROM registration_field_configuration rfc WHERE rfc.step_id = rs.id)
             AND NOT EXISTS (SELECT 1 FROM registration_file_configuration rfile WHERE rfile.step_id = rs.id)',
            ['id' => $opportunity->id]
        );
    }

    private function createSourceOpportunity($owner): Opportunity
    {
        return $this->opportunityBuilder
            ->reset(owner: $owner->profile, owner_entity: $owner->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->refresh()
            ->getInstance();
    }

    private function createSourceOpportunityWithEvaluationPhase($owner): Opportunity
    {
        $builder = $this->opportunityBuilder
            ->reset(owner: $owner->profile, owner_entity: $owner->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save();

        $builder->addDataCollectionPhase()
            ->setRegistrationPeriod(new Open)
            ->save()
            ->done();

        $builder->addEvaluationPhase(EvaluationMethods::simple)
            ->fillRequiredProperties()
            ->setEvaluationPeriod(new ConcurrentEndingAfter)
            ->save()
            ->done();

        return $builder->refresh()->getInstance();
    }

    private function generateModelFrom(Opportunity $source, string $name, string $description = 'Modelo gerado pelo teste'): Opportunity
    {
        $app = $this->app;
        $app->request = $this->requestFactory->mapasPOST('opportunity', 'generatemodel', [$source->id], ['id' => $source->id]);
        $app->response = new Response();

        /** @var OpportunityController $controller */
        $controller = $app->controller('opportunity');
        $controller->setRequestData(['id' => $source->id]);
        $controller->postData = [
            'name' => $name,
            'description' => $description,
            'entityId' => $source->id,
        ];

        try {
            $controller->ALL_generatemodel();
        } catch (Halt) {
        } catch (EntityNotFoundException) {
            // a serialização da resposta falha com proxies deste fixture; a persistência já terminou
        }

        return $app->repo('Opportunity')->findOneBy(['name' => $name])->refreshed();
    }

    private function generateOpportunityFrom(Opportunity $model, int $ownerEntityId, ?string $name = null): Opportunity
    {
        $app = $this->app;
        $name ??= 'Edital gerado ' . uniqid('', true);
        $app->request = $this->requestFactory->mapasPOST('opportunity', 'generateopportunity', [$model->id], ['id' => $model->id]);
        $app->response = new Response();

        /** @var OpportunityController $controller */
        $controller = $app->controller('opportunity');
        // o controller fica cacheado no App e o cachedOwnerEntity vazaria entre gerações no mesmo processo
        (function () { $this->cachedOwnerEntity = null; })->call($controller);
        $controller->setRequestData(['id' => $model->id]);
        $controller->postData = [
            'name' => $name,
            'entityId' => $model->id,
            'objectType' => 'agent',
            'ownerEntity' => $ownerEntityId,
        ];

        try {
            $controller->ALL_generateopportunity();
        } catch (Halt) {
        } catch (EntityNotFoundException) {
            // a serialização da resposta falha com proxies deste fixture; a persistência já terminou
        }

        return $app->repo('Opportunity')->findOneBy(['name' => $name])->refreshed();
    }
}
