<?php

namespace OpportunityWorkplan\Services;

use MapasCulturais\App;
use MapasCulturais\Entities\Registration;
use OpportunityWorkplan\Entities\Delivery;
use OpportunityWorkplan\Entities\Goal;
use OpportunityWorkplan\Entities\Workplan;

class WorkplanService
{
    /**
     * Garante que o usuário logado pode executar a ação sobre o plano de trabalho
     * da inscrição. A permissão vem da inscrição (o plano não tem regra própria).
     *
     * As telas das fases seguintes (avaliação e prestação de informações) leem e
     * gravam o plano usando o id da inscrição da primeira fase. Por isso também vale
     * a permissão sobre a inscrição de mesmo número em outra fase do edital:
     * - visualizar: qualquer fase (avaliadores, gestores, suporte);
     * - modificar: somente fases de prestação de informações (monitoramento).
     *
     * @throws \MapasCulturais\Exceptions\PermissionDenied
     */
    public function checkRegistrationPermission(Registration $registration, string $action): void
    {
        if ($this->userCan($registration, $action)) {
            return;
        }

        // lança PermissionDenied
        $registration->checkPermission($action);
    }

    /**
     * Mesma regra de checkRegistrationPermission, sem lançar exceção.
     * Sem usuário informado, usa o usuário logado.
     */
    public function userCan(Registration $registration, string $action, $user = null): bool
    {
        if ($registration->canUser($action, $user)) {
            return true;
        }

        foreach ($this->getPhaseRegistrations($registration, $action) as $phase_registration) {
            if ($phase_registration->canUser($action, $user)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Inscrições de mesmo número nas outras fases do edital.
     *
     * @return Registration[]
     */
    protected function getPhaseRegistrations(Registration $registration, string $action): array
    {
        $app = App::i();

        $first_phase = $registration->opportunity->firstPhase ?: $registration->opportunity;

        $opportunity_ids = [];
        foreach ($first_phase->getChildren() as $child) {
            if ($action === 'view' || $child->isReportingPhase) {
                $opportunity_ids[] = $child->id;
            }
        }

        if ($action === 'view') {
            $opportunity_ids[] = $first_phase->id;
        }

        if (!$opportunity_ids) {
            return [];
        }

        $result = $app->repo(Registration::class)->findBy([
            'opportunity' => $opportunity_ids,
            'number' => $registration->number,
        ]);

        return array_values(array_filter($result, fn($r) => $r->id !== $registration->id));
    }

    public function save(Registration $registration, $workplan, $data)
    {
        $app = App::i();

        if (!$workplan) {
            $workplan = new Workplan();
        }
        $dataWorkplan = $data['workplan'];

        if (array_key_exists('projectDuration', $dataWorkplan)) {
            $workplan->projectDuration = $dataWorkplan['projectDuration'];
        }

        if (array_key_exists('culturalArtisticSegment', $dataWorkplan)) {
            $workplan->culturalArtisticSegment = $dataWorkplan['culturalArtisticSegment'];
        }
    
        $workplan->registration = $registration;
        $workplan->save(true);

        if (array_key_exists('goals', $dataWorkplan)) {
            foreach ($dataWorkplan['goals'] as $g) {
                if (!empty($g['id'])) {
                    $goal = $app->repo(Goal::class)->find($g['id']);

                    if (!$goal || $goal->workplan->id !== $workplan->id) {
                        throw new \Exception('goal not found in this workplan');
                    }
                } else {
                    $goal = new Goal();
                }

                $goal->monthInitial = $g['monthInitial'] ?? null;
                $goal->monthEnd = $g['monthEnd'] ?? null;
                $goal->title = $g['title'] ?? null;
                $goal->description = $g['description'] ?? null;
                $goal->culturalMakingStage = $g['culturalMakingStage'] ?? null;
                $goal->amount = $g['amount'] ?? null;
                $goal->workplan = $workplan;
                $goal->save(true);


                foreach ($g['deliveries'] as $d) {
                    if (!empty($d['id']) > 0) {
                        $delivery = $app->repo(Delivery::class)->find($d['id']);

                        if (!$delivery || $delivery->goal->workplan->id !== $workplan->id) {
                            throw new \Exception('delivery not found in this workplan');
                        }
                    } else {
                        $delivery = new Delivery();
                    }
    
                    $delivery->name = $d['name'] ?? null;
                    $delivery->description = $d['description'] ?? null;
                    $delivery->typeDelivery = $d['typeDelivery'] ?? null;
                    $delivery->segmentDelivery = $d['segmentDelivery'] ?? null;
                    $delivery->expectedNumberPeople = $d['expectedNumberPeople'] ?? null;
                    $delivery->generaterRevenue = $d['generaterRevenue'] ?? null;
                    $delivery->renevueQtd = $d['renevueQtd'] ?? null;
                    $delivery->unitValueForecast = $d['unitValueForecast'] ?? null;
                    $delivery->totalValueForecast = $d['totalValueForecast'] ?? null;
                    $delivery->goal = $goal;
                    $delivery->save(true);
                }  
            }      
        } 

        $workplan = $app->repo(Workplan::class)->find($workplan->id);

        return $workplan;        
    }
}