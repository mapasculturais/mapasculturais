<?php

namespace Tests;

use MapasCulturais\Entities\Opportunity;
use Tests\Abstract\TestCase;

/**
 * publicityOnly é boolean opcional (default false). A coluna NOT NULL não
 * deve marcar o campo como obrigatório no formulário de criação.
 */
class OpportunityPublicityOnlyRequiredTest extends TestCase
{
    public function testPublicityOnlyIsNotMarkedRequired(): void
    {
        $metadata = Opportunity::getPropertiesMetadata();

        $this->assertArrayHasKey('publicityOnly', $metadata);
        $this->assertFalse($metadata['publicityOnly']['required']);
        $this->assertSame('boolean', $metadata['publicityOnly']['type']);
    }

    public function testRequiredOpportunityFieldsStayRequired(): void
    {
        $metadata = Opportunity::getPropertiesMetadata();

        $this->assertTrue($metadata['name']['required']);
        $this->assertTrue($metadata['_type']['required']);
        $this->assertFalse($metadata['isContinuousFlow']['required']);
    }

    public function testCreateOpportunityModalHidesPublicityOnlyRequiredMarker(): void
    {
        $template = file_get_contents(dirname(__DIR__) . '/src/modules/Entities/components/create-opportunity/template.php');

        $this->assertMatchesRegularExpression(
            '/<entity-field[^>]*prop="publicityOnly"[^>]*>/',
            $template
        );
        $this->assertMatchesRegularExpression(
            '/<entity-field[^>]*hide-required[^>]*prop="publicityOnly"|<entity-field[^>]*prop="publicityOnly"[^>]*hide-required/',
            $template
        );
    }
}
