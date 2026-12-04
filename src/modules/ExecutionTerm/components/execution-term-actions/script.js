/**
 * execution-term-actions (T4 do épico #149 — RF-A34; QA #156/#157)
 *
 * Modal ÚNICA de ações do gestor sobre a exigência do termo de execução,
 * por inscrição, aberta pelo botão da coluna "Termo de execução" da lista
 * de inscritos da fase final (opportunity-registrations-table) via evento
 * global — interface pública documentada no init.php deste componente:
 *
 *     window.dispatchEvent(new CustomEvent('execution-term-actions:open', {
 *         detail: {
 *             registration: {id, number, executionTermDeadline?, executionTermExempt?},
 *             phaseId: <id da fase final>,
 *             onSaved?: (payload) => void,
 *         }
 *     }));
 *
 * A modal concentra (QA #156/#157, redesign aprovado pelo PO):
 * (a) o prazo GLOBAL da fase (referência, em negrito);
 * (b) o prazo INDIVIDUAL — vigente, definição/prorrogação (data/hora) e
 *     remoção (volta a vigorar o global);
 * (c) a DISPENSA da exigência e a remoção da dispensa (passos de
 *     confirmação internos da mesma modal).
 *
 * Gravação pelo controller próprio do módulo (POST /executionTerm/<ação>/{id}),
 * que exige @control na fase final e grava via Entity::save() (EntityRevision
 * para auditoria). O payload da resposta (executionTermDeadline /
 * executionTermExempt / effectiveDeadline / status) atualiza o estado local
 * e a linha da tabela (onSaved → refresh do slot).
 */

app.component('execution-term-actions', {
    template: $TEMPLATES['execution-term-actions'],

    setup() {
        // os textos estão localizados no arquivo texts.php deste componente
        const text = Utils.getTexts('execution-term-actions');
        const messages = useMessages();

        return { text, messages };
    },

    data() {
        return {
            registration: null,
            phaseId: null,
            mode: 'manage',
            deadline: null,
            deadlineTimeSet: false,
            deadlineTouched: false,
            datepickerKey: 0,
            currentDeadline: null,
            exempt: false,
            saving: false,
            onSaved: null,
        };
    },

    computed: {
        config() {
            return $MAPAS.config.executionTermActions || {};
        },

        /**
         * Contexto da fase final (prazo global de referência). A presença da
         * chave já carrega o gate de permissão (@control) — ver init.php.
         */
        context() {
            const contexts = this.config.contexts || {};

            return this.phaseId != null ? contexts[this.phaseId] ?? null : null;
        },

        globalDeadline() {
            return this.context?.windowClose ? this.formatDate(this.context.windowClose) : null;
        },

        modalTitle() {
            const titles = {
                manage: this.text('manage title'),
                exempt: this.text('exempt title'),
                removeExemption: this.text('remove exemption title'),
            };

            return titles[this.mode] || titles.manage;
        },

        deadlineError() {
            if (this.mode === 'manage' && this.deadlineTouched && !this.deadline) {
                return this.text('deadline required');
            }

            return null;
        },

        /**
         * O "Salvar prazo" do modo manage exige um novo prazo válido; as
         * demais ações (remover prazo individual, dispensar, remover
         * dispensa) são disparadas com a ação explícita e só exigem o
         * contexto carregado — ver save(action).
         */
        canSave() {
            return this.context != null
                && this.registration != null
                && !this.saving
                && this.deadline instanceof Date;
        },
    },

    mounted() {
        window.addEventListener('execution-term-actions:open', this.handleOpenEvent);
    },

    beforeUnmount() {
        window.removeEventListener('execution-term-actions:open', this.handleOpenEvent);
    },

    methods: {
        /**
         * Interface pública: detail = {registration, phaseId, onSaved?}.
         * O registration carrega o estado atual da linha
         * (executionTermDeadline / executionTermExempt) para a modal abrir
         * preenchida.
         */
        handleOpenEvent(event) {
            const { registration, phaseId, onSaved } = event?.detail || {};

            const registration_id = this.normalizeId(registration);

            if (!registration_id || !phaseId) {
                console.error('execution-term-actions: evento requer {registration, phaseId} válidos');
                return;
            }

            this.registration = {
                id: registration_id,
                number: registration?.number || `#${registration_id}`,
            };
            this.phaseId = phaseId;
            this.mode = 'manage';
            this.onSaved = typeof onSaved === 'function' ? onSaved : null;

            // Estado atual da linha (o valor pode chegar como McDate do
            // populate do SDK, string crua ou null).
            this.currentDeadline = registration?.executionTermDeadline || null;
            this.exempt = !!registration?.executionTermExempt;

            // Remonta o datepicker a cada abertura (ele guarda o valor
            // digitado em estado interno — mesmo padrão do modal de
            // designação de correção).
            this.deadline = null;
            this.deadlineTimeSet = false;
            this.deadlineTouched = false;
            this.datepickerKey++;

            this.$refs.modal?.open();
        },

        /**
         * mc-datepicker emite Date (data+hora) ou um objeto parcial com
         * `hours` enquanto só a data foi escolhida — sem hora definida, o
         * prazo vale 23:59 do dia (mesmo padrão do modal de designação).
         */
        setDeadline(value) {
            this.deadlineTouched = true;

            if (value && !(value instanceof Date) && 'hours' in value) {
                this.deadlineTimeSet = true;
                return;
            }

            if (!(value instanceof Date) || Number.isNaN(value.getTime())) {
                return;
            }

            const deadline = new Date(value);
            if (!this.deadlineTimeSet) {
                deadline.setHours(23, 59, 0, 0);
            }

            this.deadline = deadline;
        },

        /**
         * Executa uma ação do gestor sobre a inscrição:
         * - extend: define/prorroga o prazo individual (exige data válida);
         * - removeDeadline: remove o prazo individual (volta ao global);
         * - exempt / removeExemption: dispensa / remove a dispensa.
         */
        async save(action) {
            const actions = {
                extend: 'extendDeadline',
                removeDeadline: 'extendDeadline',
                exempt: 'exempt',
                removeExemption: 'removeExemption',
            };

            const success_messages = {
                extend: this.text('deadline saved'),
                removeDeadline: this.text('deadline removed'),
                exempt: this.text('exemption saved'),
                removeExemption: this.text('exemption removed'),
            };

            if (!actions[action] || !this.context || !this.registration || this.saving) {
                return;
            }

            if (action === 'extend' && !this.canSave) {
                return;
            }

            this.saving = true;

            const api = new API('registration');
            const url = Utils.createUrl('executionTerm', actions[action], { id: this.registration.id });
            const payload = action === 'extend'
                ? { deadline: this.formatPayloadDate(this.deadline) }
                : (action === 'removeDeadline' ? { deadline: '' } : {});

            try {
                const response = await api.POST(url, payload);

                if (!response.ok) {
                    throw await response.json().catch(() => ({}));
                }

                const result = await response.json().catch(() => null);

                // Atualiza o estado local com o payload recomputado pelo
                // controller (prazo individual / dispensa vigentes).
                if (result && typeof result === 'object') {
                    if ('executionTermDeadline' in result) {
                        this.currentDeadline = result.executionTermDeadline || null;
                    }
                    if ('executionTermExempt' in result) {
                        this.exempt = !!result.executionTermExempt;
                    }
                }

                this.messages.success(success_messages[action]);
                this.onSaved?.(result);
                this.$refs.modal?.close();
            } catch (error) {
                console.error('execution-term-actions:save', error);
                this.messages.error(this.backendErrorMessage(error) || this.text('save error'));
            } finally {
                this.saving = false;
            }
        },

        formatPayloadDate(date) {
            const pad = (value) => String(value).padStart(2, '0');

            return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())} `
                + `${pad(date.getHours())}:${pad(date.getMinutes())}:00`;
        },

        formatDate(value) {
            if (!value) {
                return '';
            }

            /*
                QA (#157): o prazo individual chega como instância de McDate
                (metadado datetime convertido no Entity.populate do SDK —
                a API devolve o DateTime serializado {date, timezone_type,
                timezone} e o populate embrulha em McDate). No McDate,
                `date`/`time` são MÉTODOS — o fallback genérico abaixo
                pegava a função `date` como valor, new Date(função) virava
                NaN e String(value) renderizava "[object Object]" na linha
                "Prazo individual vigente:". Ramo espelhado do
                formatExecutionTermDate da opportunity-registrations-table.
            */
            if (typeof value === 'object' && typeof value.date === 'function') {
                return `${value.date('2-digit year')} ${value.time()}`;
            }

            const raw = value instanceof Date ? value : new Date(typeof value === 'object' ? (value.date ?? value) : value);
            if (Number.isNaN(raw.getTime())) {
                return String(value);
            }

            try {
                const mcdate = new McDate(raw);
                return `${mcdate.date('2-digit year')} ${mcdate.time()}`;
            } catch (error) {
                return raw.toLocaleString();
            }
        },

        /**
         * Extrai a mensagem de erro devolvida pelo backend (shapes do
         * Controller::errorJson — mesmo tratamento do modal de
         * autoaplicação em lote).
         */
        backendErrorMessage(error) {
            const candidates = [error?.data, error?.error, error?.data?.error];

            for (const candidate of candidates) {
                if (typeof candidate === 'string' && candidate.trim()) {
                    return candidate.trim();
                }
            }

            return null;
        },

        normalizeId(value) {
            if (value == null) {
                return null;
            }

            const raw_id = typeof value === 'object' ? (value.id ?? null) : value;
            if (raw_id == null) {
                return null;
            }

            const parsed = parseInt(raw_id, 10);
            return Number.isNaN(parsed) ? null : parsed;
        },
    },
});
