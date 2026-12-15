<?php

namespace ExecutionTerm\Controllers;

use DateTime;
use Exception;
use MapasCulturais\App;
use MapasCulturais\Controller;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\i;
use ExecutionTerm\Term;

/**
 * Ações do gestor sobre a exigência do termo de execução, por inscrição
 * (T4 do épico #149 — RF-A34; ADR-0020).
 *
 * NOTA (autoloader de módulos, App.php:741-747): o nome da classe NÃO pode
 * repetir o namespace do módulo (o autoloader faz str_replace do namespace
 * pelo diretório em TODAS as ocorrências — "ExecutionTerm\Controllers\ExecutionTerm*"
 * geraria caminho inválido e 404). Por isso "TermActions".
 *
 * - POST /executionTerm/extendDeadline/{id}   → prazo individual de envio
 *   (metadado `executionTermDeadline`; prevalece sobre o global da fase —
 *   `Term::deadline()`). Payload vazio/`deadline` em branco remove o prazo
 *   individual e devolve a vigência ao global.
 * - POST /executionTerm/exempt/{id}           → dispensa manual da exigência
 *   (metadado `executionTermExempt`; remove a pendência e libera a
 *   progressão — a reimportação automática se pluga no hook
 *   `entity(Registration).save:after` na T5).
 * - POST /executionTerm/removeExemption/{id}  → desfaz a dispensa.
 *
 * Decisão de endpoint (T4): controller próprio em vez do PATCH genérico da
 * API de registration. O PATCH_single autoriza por `canUser('modify')` NA
 * INSCRIÇÃO, sem distinção por campo — abriria brecha para o próprio
 * proponente gravar `executionTermExempt`/`executionTermDeadline` em
 * qualquer janela de edição da inscrição (ex.: "abrir para edição"). Aqui a
 * permissão é sempre `@control` na fase final, com validação de domínio e
 * payload restrito aos dois metadados.
 *
 * Segurança: todas as ações exigem autenticação e `@control` na fase final
 * (oportunidade da inscrição) — a permissão é checada ANTES de qualquer
 * validação de domínio, para não vencer informação sobre a inscrição.
 *
 * Gravação: `Entity::save()` dentro de disableAccessControl() — mesmo
 * padrão canônico de `Registration::_setStatusTo()` (Registration.php:1154),
 * porque inscrições fora de rascunho não têm canUser('modify') nem para
 * gestores. O ciclo de domínio completo é preservado: EntityRevision
 * (ACTION_MODIFIED com os metadados no snapshot — auditoria exigida pelo
 * RF-A34) e hooks `save:*`.
 */
class TermActions extends Controller
{
    /**
     * Download em lote (ZIP) dos termos de execução enviados na fase final
     * (T3 — RF-A33), no padrão de Registration::GET_createZipFiles
     * (Controllers/Registration.php:986-1074): autenticação + permissão +
     * ZipArchive temporário + headers + readfile + unlink + exit.
     *
     * GET /executionTerm/executionTermsZip/{id} — {id} é a FASE FINAL
     * (oportunidade), não a inscrição. O ZIP inclui somente as inscrições
     * com termo presente (as ausentes não bloqueiam o lote), uma entrada
     * por inscrição nomeada "{number} - {nome do arquivo}".
     *
     * Segurança: exige autenticação e `@control` na fase final — checado
     * ANTES de qualquer validação de domínio.
     */
    function GET_executionTermsZip()
    {
        $this->requireAuthentication();

        $app = App::i();

        $opportunity_id = (int) ($this->data['id'] ?? $this->urlData['id'] ?? 0);
        if (!$opportunity_id) {
            $this->errorJson(i::__('O ID da fase é obrigatório.'), 400);
        }

        /** @var Opportunity|null $opportunity */
        $opportunity = $app->repo('Opportunity')->find($opportunity_id);
        if (!$opportunity) {
            $this->errorJson(i::__('Fase não encontrada.'), 404);
        }

        $opportunity->checkPermission('@control');

        if (!$opportunity->isLastPhase || !$opportunity->executionTermRequired) {
            $this->errorJson(i::__('Esta fase não é a fase final com exigência de termo de execução ativa.'), 400);
        }

        $zip_path = Term::buildTermsZip($opportunity);
        if (!$zip_path) {
            $this->errorJson(i::__('Não há termos de execução enviados nesta fase.'), 400);
        }

        $filename = preg_replace('/[^a-zA-Z0-9_\-.]/', '_', 'termos-execucao-' . $opportunity->id . '-' . uniqid()) . '.zip';

        // Cabeçalhos para forçar download (mesmo padrão de GET_createZipFiles)
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . basename($filename) . '"');
        header('Content-Length: ' . filesize($zip_path));
        header('Pragma: public');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Expires: 0');

        // Envia e remove o arquivo temporário
        readfile($zip_path);
        unlink($zip_path);
        exit;
    }

    /**
     * Define (ou limpa) o prazo individual de envio do termo.
     *
     * Payload: { deadline: "Y-m-d H:i:s" | "" } — string vazia/ausente
     * remove o prazo individual (volta a vigorar o global da fase).
     */
    function POST_extendDeadline()
    {
        $this->requireAuthentication();

        $registration = $this->requestedControlledRegistration();

        if (!Term::applies($registration)) {
            $this->errorJson(i::__('A exigência do termo de execução não se aplica a esta inscrição (somente inscrições selecionadas e não dispensadas).'), 400);
        }

        $raw = trim((string) ($this->postData['deadline'] ?? ''));

        if ($raw === '') {
            $registration->executionTermDeadline = null;
        } else {
            $deadline = null;
            try {
                $deadline = new DateTime($raw);
            } catch (Exception) {
                $this->errorJson(i::__('Data e hora de prazo inválida.'), 400);
            }

            $registration->executionTermDeadline = $deadline;
        }

        $this->saveRegistration($registration);

        $this->json($this->payload($registration));
    }

    /**
     * Dispensa a inscrição da exigência do termo: a pendência some da lista
     * e a progressão é liberada (a reimportação nas fases de acompanhamento
     * é plugada na T5 via hook `entity(Registration).save:after`).
     */
    function POST_exempt()
    {
        $this->requireAuthentication();

        $registration = $this->requestedControlledRegistration();

        if (!Term::applies($registration)) {
            $this->errorJson(i::__('A exigência do termo de execução não se aplica a esta inscrição (somente inscrições selecionadas e não dispensadas).'), 400);
        }

        $registration->executionTermExempt = true;
        $this->saveRegistration($registration);

        $this->json($this->payload($registration));
    }

    /**
     * Desfaz a dispensa manual — a exigência volta a se aplicar à inscrição
     * (se ainda selecionada). Mesma permissão e auditoria da dispensa.
     */
    function POST_removeExemption()
    {
        $this->requireAuthentication();

        $registration = $this->requestedControlledRegistration();

        if (!$registration->executionTermExempt) {
            $this->errorJson(i::__('Esta inscrição não está dispensada da exigência do termo de execução.'), 400);
        }

        $registration->executionTermExempt = false;
        $this->saveRegistration($registration);

        $this->json($this->payload($registration));
    }

    /**
     * Grava a inscrição pelo ciclo de domínio completo (Entity::save() →
     * EntityRevision + hooks save:*), com o access control desligado APENAS
     * para o save — a permissão (@control na fase final) já foi checada
     * explicitamente antes das validações de domínio. Inscrições fora de
     * rascunho não têm canUser('modify') nem para gestores; é o mesmo
     * padrão de Registration::_setStatusTo().
     */
    private function saveRegistration(Registration $registration): void
    {
        $app = App::i();

        $app->disableAccessControl();
        $registration->save(true);
        $app->enableAccessControl();
    }

    /**
     * Inscrição alvo da ação, com a permissão checada ANTES das validações
     * de domínio (não-gestor recebe 403 sem vencer informação sobre a
     * inscrição ou a configuração da fase).
     */
    private function requestedControlledRegistration(): Registration
    {
        $app = App::i();

        $registration_id = (int) ($this->data['id'] ?? $this->urlData['id'] ?? 0);
        if (!$registration_id) {
            $this->errorJson(i::__('O ID da inscrição é obrigatório.'), 400);
        }

        /** @var Registration|null $registration */
        $registration = $app->repo('Registration')->find($registration_id);
        if (!$registration) {
            $this->errorJson(i::__('Inscrição não encontrada.'), 404);
        }

        $registration->opportunity->checkPermission('@control');

        $opportunity = $registration->opportunity;
        if (!$opportunity->isLastPhase || !$opportunity->executionTermRequired) {
            $this->errorJson(i::__('Esta inscrição não pertence a uma fase final com exigência de termo de execução ativa.'), 400);
        }

        return $registration;
    }

    /**
     * Estado resultante consumido pelo modal (execution-term-actions):
     * metadados brutos + prazo vigente e status derivado recomputados.
     */
    private function payload(Registration $registration): array
    {
        $individual = $registration->executionTermDeadline;
        $deadline = Term::deadline($registration);

        return [
            'registration' => $registration->id,
            'executionTermDeadline' => $individual instanceof DateTime ? $individual->format('Y-m-d H:i:s') : ($individual ?: null),
            'executionTermExempt' => (bool) $registration->executionTermExempt,
            'effectiveDeadline' => $deadline?->format('Y-m-d H:i:s'),
            'status' => Term::status($registration),
        ];
    }
}
