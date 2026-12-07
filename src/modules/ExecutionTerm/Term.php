<?php

namespace ExecutionTerm;

use DateTime;
use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\RegistrationFile;

/**
 * Regras de domínio do termo de execução por inscrição (ADR-0020).
 *
 * O estado do termo é DERIVADO (não persistido): combina a exigência ativa
 * na fase final, a seleção vigente da inscrição, a dispensa manual
 * (metadado `executionTermExempt` — T4), o arquivo anexado e o prazo
 * vigente (individual — metadado `executionTermDeadline`, T4 — com
 * fallback ao global `executionTermWindowClose` da fase final).
 */
class Term
{
    const GROUP = 'executionTerm';

    const STATUS_DRAFT = 'draft';
    const STATUS_PENDING = 'pending';
    const STATUS_MISSED = 'missed';

    /**
     * A exigência se aplica à inscrição? (RF-A32 + regra de desseleção)
     *
     * Somente inscrição selecionada (status 10) na fase final de uma
     * oportunidade com a exigência ativa. Inscrição desselecionada após o
     * envio: a exigência deixa de se aplicar e o arquivo permanece como
     * histórico (não é removido).
     */
    public static function applies(Registration $registration): bool
    {
        $opportunity = $registration->opportunity;
        if (!$opportunity) {
            return false;
        }

        if (!$opportunity->isLastPhase || !$opportunity->executionTermRequired) {
            return false;
        }

        if ($registration->status !== Registration::STATUS_APPROVED) {
            return false;
        }

        // Dispensa manual (executionTermExempt — T4): a guarda de metadado
        // registrado protege a leitura caso o módulo esteja pela metade
        // (metadado não registrado lança exceção no acesso). A leitura é
        // pelo getMetadata (valor bruto persistido, serializado como
        // '1'/'0'): o magic getter filtra metadados PRIVADOS para quem não
        // tem viewPrivateData (Traits/EntityMetadata.php:133-147) e a
        // dispensa sumiria dependendo de quem executa — a regra de domínio
        // não pode depender do usuário corrente.
        if (self::isMetadataRegistered('executionTermExempt')) {
            $exempt = $registration->getMetadata('executionTermExempt');
            if ($exempt === '1' || $exempt === true || $exempt === 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * Inscrição da fase final correspondente à inscrição informada (mesmo
     * número), que é onde o termo é anexado e onde vigora a seleção.
     */
    public static function lastPhaseRegistration(Registration $registration): ?Registration
    {
        /** @var Registration|null $last_phase_registration */
        $last_phase_registration = $registration->lastPhase;

        return $last_phase_registration ?: null;
    }

    /**
     * Arquivo do termo anexado (grupo único — no máximo um).
     */
    public static function file(Registration $registration): ?RegistrationFile
    {
        $app = App::i();

        /** @var RegistrationFile|null */
        return $app->repo('RegistrationFile')->findOneBy([
            'owner' => $registration,
            'group' => self::GROUP,
        ]);
    }

    /**
     * Prazo vigente: o individual (`executionTermDeadline` — T4) prevalece
     * sobre o global (`executionTermWindowClose` da fase final). Sem valor
     * individual (ou sem o metadado registrado), cai no global sem quebrar.
     */
    public static function deadline(Registration $registration): ?DateTime
    {
        if (self::isMetadataRegistered('executionTermDeadline')) {
            // Leitura pelo getMetadata (valor bruto persistido): o magic
            // getter filtra metadados PRIVADOS para quem não tem
            // viewPrivateData (Traits/EntityMetadata.php:133-147) e o prazo
            // individual cairia silenciosamente para o global da fase —
            // ex.: computaria "rascunho" em vez de "perdeu prazo" quando o
            // usuário corrente não tem a permissão (jobs, CLI, terceiros).
            $individual = $registration->getMetadata('executionTermDeadline');

            if ($individual instanceof DateTime) {
                return $individual;
            }

            if ($individual) {
                return new DateTime((string) $individual);
            }
        }

        $close = $registration->opportunity->executionTermWindowClose;

        return $close instanceof DateTime ? $close : ($close ? new DateTime((string) $close) : null);
    }

    /**
     * Abertura da janela de envio (sempre global da fase final).
     */
    public static function windowOpen(Registration $registration): ?DateTime
    {
        $open = $registration->opportunity->executionTermWindowOpen;

        return $open instanceof DateTime ? $open : ($open ? new DateTime((string) $open) : null);
    }

    /**
     * A janela de envio está aberta agora?
     */
    public static function isWindowOpen(Registration $registration): bool
    {
        $now = new DateTime();
        $open = self::windowOpen($registration);
        $close = self::deadline($registration);

        if ($open && $now < $open) {
            return false;
        }

        if ($close && $now > $close) {
            return false;
        }

        return true;
    }

    /**
     * Status derivado (ADR-0020, item 1 — não armazenado):
     * - 'pending' (Pendente): arquivo presente;
     * - 'missed' (Perdeu prazo): sem arquivo e prazo vigente fechado;
     * - 'draft' (Rascunho): sem arquivo e prazo vigente aberto;
     * - null: exigência não se aplica (não selecionada, dispensada ou sem
     *   exigência ativa).
     */
    public static function status(Registration $registration): ?string
    {
        if (!self::applies($registration)) {
            return null;
        }

        if (self::file($registration)) {
            return self::STATUS_PENDING;
        }

        $deadline = self::deadline($registration);
        if ($deadline && new DateTime() > $deadline) {
            return self::STATUS_MISSED;
        }

        return self::STATUS_DRAFT;
    }

    /**
     * Contexto da exigência para a tela de acompanhamento da inscrição
     * (componente execution-term): documento-modelo, prazo vigente, status e
     * arquivo atual. Retorna null quando a exigência não se aplica.
     */
    public static function context(Registration $registration): ?array
    {
        if (!self::applies($registration)) {
            return null;
        }

        $app = App::i();
        $model = $registration->opportunity->getFile('executionTermModel');
        $file = self::file($registration);

        $is_owner = false;
        $profile = $app->user->profile ?? null;
        if ($profile && $registration->owner && $profile->id === $registration->owner->id) {
            $is_owner = true;
        }

        return [
            'registrationId' => $registration->id,
            'status' => self::status($registration),
            'windowOpen' => self::windowOpen($registration)?->format('d/m/Y H:i'),
            'deadline' => self::deadline($registration)?->format('d/m/Y H:i'),
            'windowIsOpen' => self::isWindowOpen($registration),
            'isOwner' => $is_owner,
            'model' => $model ? ['url' => $model->url, 'name' => $model->name] : null,
            'file' => $file ? ['id' => $file->id, 'name' => $file->name, 'url' => $file->url] : null,
        ];
    }

    /**
     * Guarda para leitura dos metadados da T4: metadado não registrado
     * lança exceção no acesso (Traits/EntityMetadata.php:330).
     */
    private static function isMetadataRegistered(string $metakey): bool
    {
        return (bool) App::i()->getRegisteredMetadataByMetakey($metakey, Registration::class);
    }

    // ================= T3 (RF-A33): status derivado e downloads na lista =================

    /**
     * Dados do termo EM LOTE para a lista de inscritos da fase final
     * (T3 — RF-A33), alimentando as chaves virtuais `executionTermStatus`
     * e `executionTermFile` do @select (computadas pelo hook
     * `ApiQuery(registration).findResult` — precedente
     * OpportunityAppealPhase\Module::enrichRegistrationScoreColumns).
     *
     * A semântica é a mesma de Term::status(), recomputada com os dados
     * pré-carregados em consultas em lote (sem N+1): exigência ativa na
     * fase final + seleção vigente + dispensa + arquivo + prazo vigente
     * (individual com fallback ao global).
     *
     * @param array<int> $registration_ids
     * @return array<int,array{status:?string,file:?array{id:int,name:string,url:string}}>
     */
    public static function listData(array $registration_ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $registration_ids)));
        if (!$ids) {
            return [];
        }

        $app = App::i();
        $em = $app->em;

        // Inscrições + fase a que pertencem
        $registration_rows = $em->createQuery('
                SELECT r.id AS id, r.status AS status, o.id AS opportunity_id
                FROM MapasCulturais\Entities\Registration r
                JOIN r.opportunity o
                WHERE r.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getArrayResult();

        $opportunity_ids = array_values(array_unique(array_map(fn ($row) => (int) $row['opportunity_id'], $registration_rows)));
        if (!$opportunity_ids) {
            return [];
        }

        // Configuração das fases (lote): fase final + exigência + fechamento
        // global da janela de envio.
        $opportunity_meta = ['isLastPhase' => [], 'executionTermRequired' => [], 'executionTermWindowClose' => []];
        $meta_rows = $em->createQuery("
                SELECT IDENTITY(m.owner) AS owner_id, m.key AS meta_key, m.value
                FROM MapasCulturais\Entities\OpportunityMeta m
                WHERE m.key IN ('isLastPhase', 'executionTermRequired', 'executionTermWindowClose')
                AND m.owner IN (:ids)")
            ->setParameter('ids', $opportunity_ids)
            ->getArrayResult();

        foreach ($meta_rows as $meta_row) {
            $opportunity_meta[$meta_row['meta_key']][(int) $meta_row['owner_id']] = $meta_row['value'];
        }

        // Metadados das inscrições (lote): dispensa e prazo individual.
        $exempt_ids = [];
        $individual_deadlines = [];
        $registration_meta_rows = $em->createQuery("
                SELECT IDENTITY(m.owner) AS owner_id, m.key AS meta_key, m.value
                FROM MapasCulturais\Entities\RegistrationMeta m
                WHERE m.key IN ('executionTermExempt', 'executionTermDeadline')
                AND m.owner IN (:ids)")
            ->setParameter('ids', $ids)
            ->getArrayResult();

        foreach ($registration_meta_rows as $meta_row) {
            $owner_id = (int) $meta_row['owner_id'];
            if ($meta_row['meta_key'] === 'executionTermExempt') {
                if ($meta_row['value'] === '1') {
                    $exempt_ids[$owner_id] = true;
                }
            } elseif ($meta_row['value'] !== null && $meta_row['value'] !== '') {
                $individual_deadlines[$owner_id] = new DateTime($meta_row['value']);
            }
        }

        // Arquivos do termo (lote): grupo único — o de maior id por inscrição.
        $file_rows = $em->createQuery('
                SELECT f.id AS file_id, f.name AS name, IDENTITY(f.owner) AS owner_id
                FROM MapasCulturais\Entities\RegistrationFile f
                WHERE f.group = :group AND f.owner IN (:ids)
                ORDER BY f.id DESC')
            ->setParameter('group', self::GROUP)
            ->setParameter('ids', $ids)
            ->getArrayResult();

        $files_by_owner = [];
        foreach ($file_rows as $file_row) {
            $owner_id = (int) $file_row['owner_id'];
            if (!isset($files_by_owner[$owner_id])) {
                $file_id = (int) $file_row['file_id'];
                $files_by_owner[$owner_id] = [
                    'id' => $file_id,
                    'name' => $file_row['name'],
                    // Grupo registrado como privado (ADR-0020, item 2): a URL
                    // é a rota file/privateFile, que checa canUser(view) no
                    // arquivo — o gestor com @control e o dono acessam.
                    'url' => $app->createUrl('file', 'privateFile', [$file_id]),
                ];
            }
        }

        $now = new DateTime();
        $result = [];

        foreach ($registration_rows as $row) {
            $id = (int) $row['id'];
            $opportunity_id = (int) $row['opportunity_id'];

            $is_last_phase = ($opportunity_meta['isLastPhase'][$opportunity_id] ?? null) === '1';
            $required = ($opportunity_meta['executionTermRequired'][$opportunity_id] ?? null) === '1';
            $applies = ((int) $row['status'] === Registration::STATUS_APPROVED)
                && $is_last_phase
                && $required
                && !isset($exempt_ids[$id]);

            $file = $files_by_owner[$id] ?? null;

            // Prazo vigente: o individual prevalece sobre o global da fase
            // (mesma regra de Term::deadline()).
            $deadline = $individual_deadlines[$id] ?? null;
            if (!$deadline) {
                $global_close = $opportunity_meta['executionTermWindowClose'][$opportunity_id] ?? null;
                $deadline = $global_close ? new DateTime($global_close) : null;
            }

            $status = null;
            if ($applies) {
                if ($file) {
                    $status = self::STATUS_PENDING;
                } elseif ($deadline && $now > $deadline) {
                    $status = self::STATUS_MISSED;
                } else {
                    $status = self::STATUS_DRAFT;
                }
            }

            $result[$id] = [
                'status' => $status,
                // O link de download só é exposto para inscrições sob a
                // exigência (desselcionada mantém o arquivo como histórico,
                // mas não aparece na coluna).
                'file' => $applies ? $file : null,
            ];
        }

        return $result;
    }

    /**
     * Monta o ZIP com os termos de execução enviados na fase final
     * (T3 — RF-A33): somente inscrições com termo presente entram no
     * arquivo (as ausentes não bloqueiam o lote). O nome da entrada é o
     * número da inscrição + o nome do arquivo — o arquivo já é renomeado
     * no insert para "{number} - {uniqid} - termo-execucao.{ext}"
     * (ADR-0020, item 3), então o prefixo só é reaplicado defensivamente.
     *
     * @return string|null caminho do ZIP temporário a ser enviado e
     *         removido pelo chamador; null quando não há termos.
     */
    public static function buildTermsZip(Opportunity $opportunity): ?string
    {
        $app = App::i();

        $file_rows = $app->em->createQuery('
                SELECT f.id AS file_id, f.name AS name, r.number AS number, r.id AS registration_id
                FROM MapasCulturais\Entities\RegistrationFile f
                JOIN f.owner r
                WHERE f.group = :group AND r.opportunity = :opportunity
                ORDER BY r.id ASC, f.id DESC')
            ->setParameter('group', self::GROUP)
            ->setParameter('opportunity', $opportunity)
            ->getArrayResult();

        if (!$file_rows) {
            return null;
        }

        // Grupo único: uma entrada por inscrição (o arquivo mais recente).
        $entries = [];
        foreach ($file_rows as $row) {
            $registration_id = (int) $row['registration_id'];
            if (isset($entries[$registration_id])) {
                continue;
            }

            $file = $app->repo('RegistrationFile')->find((int) $row['file_id']);
            $path = $file?->path;
            if (!$path || !is_file($path)) {
                continue;
            }

            $name = str_starts_with($row['name'], "{$row['number']} - ")
                ? $row['name']
                : "{$row['number']} - {$row['name']}";

            $entries[$registration_id] = [$name, $path];
        }

        if (!$entries) {
            return null;
        }

        $tmp_zip_path = sys_get_temp_dir() . '/' . uniqid('execution-terms-zip_') . '.zip';

        $zip = new \ZipArchive();
        if ($zip->open($tmp_zip_path, \ZipArchive::CREATE) !== true) {
            return null;
        }

        foreach ($entries as [$name, $path]) {
            $zip->addFile($path, $name);
        }
        $zip->close();

        return is_file($tmp_zip_path) ? $tmp_zip_path : null;
    }

    // ================= T5 (RF-A35): bloqueio de progressão (ADR-0021) =================

    /**
     * O bloqueio de progressão está ativo na oportunidade? Exige a fase
     * final com a exigência ligada e o checkbox `executionTermBlocksProgression`.
     */
    public static function blocksProgression($opportunity): bool
    {
        return (bool) $opportunity
            && (bool) $opportunity->isLastPhase
            && (bool) $opportunity->executionTermRequired
            && (bool) $opportunity->executionTermBlocksProgression;
    }

    /**
     * A inscrição está bloqueada para progredir (execução/prestação final)?
     *
     * Bloqueada = exigência se aplica (selecionada na fase final, sem
     * dispensa) + bloqueio ativo na fase + sem arquivo do termo enviado.
     */
    public static function isBlocked(Registration $registration): bool
    {
        if (!self::applies($registration)) {
            return false;
        }

        if (!self::blocksProgression($registration->opportunity)) {
            return false;
        }

        return !self::file($registration);
    }

    /**
     * Filtro em lote dos candidatos à importação entre fases (ADR-0021,
     * item 2) — consumidor do hook
     * `OpportunityPhases.importPreviousPhaseRegistrations.candidates`.
     *
     * Remove os candidatos bloqueados: selecionados (status 10) na fase
     * final de origem, com exigência e bloqueio ativos, SEM arquivo no
     * grupo executionTerm E SEM dispensa (executionTermExempt = '1').
     *
     * Só atua quando a fase de origem é a última fase com bloqueio ativo;
     * nos demais casos (incl. checkbox desligado) devolve a lista intacta.
     * Consultas em lote (uma por critério), sem N+1.
     *
     * @param array $candidate_ids ids das inscrições candidatas na fase de origem
     * @param mixed $previous_phase fase de origem dos candidatos
     */
    public static function filterBlockedCandidates(array $candidate_ids, $previous_phase): array
    {
        if (!$candidate_ids || !($previous_phase instanceof \MapasCulturais\Entities\Opportunity)) {
            return $candidate_ids;
        }

        if (!self::blocksProgression($previous_phase)) {
            return $candidate_ids;
        }

        $app = App::i();

        // A exigência só alcança inscrições SELECIONADAS (status 10) na fase
        // final (mesmo recorte de Term::applies); as demais seguem o fluxo.
        $approved_ids = $app->em->createQuery('
                SELECT r.id FROM MapasCulturais\Entities\Registration r
                WHERE r.id IN (:ids) AND r.status = 10')
            ->setParameter('ids', $candidate_ids)
            ->getSingleColumnResult();

        if (!$approved_ids) {
            return $candidate_ids;
        }

        // Com termo enviado (grupo único executionTerm)
        $with_term = $app->em->createQuery('
                SELECT IDENTITY(f.owner) FROM MapasCulturais\Entities\RegistrationFile f
                WHERE f.group = :group AND f.owner IN (:ids)')
            ->setParameter('group', self::GROUP)
            ->setParameter('ids', $approved_ids)
            ->getSingleColumnResult();

        // Dispensadas pelo gestor (executionTermExempt = '1')
        $exempt = $app->em->createQuery("
                SELECT IDENTITY(m.owner) FROM MapasCulturais\Entities\RegistrationMeta m
                WHERE m.key = 'executionTermExempt' AND m.value = '1' AND m.owner IN (:ids)")
            ->setParameter('ids', $approved_ids)
            ->getSingleColumnResult();

        $released = array_flip(array_map('strval', array_merge($with_term, $exempt)));

        $blocked = [];
        foreach ($approved_ids as $id) {
            if (!isset($released[(string) $id])) {
                $blocked[(string) $id] = true;
            }
        }

        if (!$blocked) {
            return $candidate_ids;
        }

        return array_values(array_filter($candidate_ids, fn($id) => !isset($blocked[(string) $id])));
    }
}
