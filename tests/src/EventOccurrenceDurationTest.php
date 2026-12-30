<?php

namespace Tests;

use MapasCulturais\Entities\EventOccurrence;
use Tests\Abstract\TestCase;
use Tests\Traits\EventDirector;
use Tests\Traits\RequestFactory;
use Tests\Traits\SpaceDirector;
use Tests\Traits\UserDirector;

/**
 * A hora final de uma ocorrência é calculada no servidor a partir da duração, em minutos.
 * O formulário de criação (create-occurrence) precisa enviá-la, senão a hora final é
 * gravada igual à inicial (issue #3700).
 */
class EventOccurrenceDurationTest extends TestCase
{
    use EventDirector,
        RequestFactory,
        SpaceDirector,
        UserDirector;

    /** Cria uma ocorrência com o mesmo payload enviado pelo componente create-occurrence */
    private function createOccurrence(array $payload): EventOccurrence
    {
        $user = $this->userDirector->createUser();
        $this->login($user);

        $event = $this->eventDirector->createEvent($user->profile);
        $space = $this->spaceDirector->createSpace($user->profile);

        $request = $this->requestFactory->POST('eventOccurrence', 'index', payload: $payload + [
            'eventId' => $event->id,
            'spaceId' => $space->id,
            'space' => $space->id,
            'startsOn' => '2027-10-15',
            'frequency' => 'once',
            'description' => 'Dia 15 de Outubro de 2027',
            'price' => 'Gratuito',
            'priceInfo' => '',
        ]);

        $this->assertStatus200($request, 'A criação da ocorrência deve retornar status 200.');

        $this->app->em->clear();
        $occurrences = $this->app->repo('EventOccurrence')->findBy(['eventId' => $event->id]);
        $this->assertCount(1, $occurrences);

        return $occurrences[0];
    }

    function testEndTimeIsPersisted()
    {
        $occurrence = $this->createOccurrence(['startsAt' => '14:00', 'endsAt' => '16:00', 'duration' => 120]);

        $this->assertSame('2027-10-15 14:00', $occurrence->startsAt->format('Y-m-d H:i'));
        $this->assertSame('2027-10-15 16:00', $occurrence->endsAt->format('Y-m-d H:i'));
        $this->assertSame('16:00', $occurrence->rule->endsAt);
        $this->assertSame(120, $occurrence->rule->duration);
    }

    function testEndTimeOnTheNextDayIsPersisted()
    {
        $occurrence = $this->createOccurrence(['startsAt' => '20:00', 'endsAt' => '04:00', 'duration' => 480]);

        $this->assertSame('2027-10-15 20:00', $occurrence->startsAt->format('Y-m-d H:i'));
        $this->assertSame('2027-10-16 04:00', $occurrence->endsAt->format('Y-m-d H:i'));
        $this->assertSame('04:00', $occurrence->rule->endsAt);
    }

    function testCreateOccurrenceComponentSendsDuration()
    {
        $source_root = realpath(__DIR__ . '/../../src') ?: realpath(__DIR__ . '/../src');
        $script = file_get_contents($source_root . '/modules/Entities/components/create-occurrence/script.js');

        // Entity.data() só envia as propriedades descritas em $DESCRIPTIONS
        $this->assertStringContainsString('$DESCRIPTIONS.eventoccurrence.duration', $script);
        $this->assertStringContainsString("this.newOccurrence['duration'] = this.duration;", $script);
    }
}
