app.component('opportunity-appeal-phase-config' , {
    template: $TEMPLATES['opportunity-appeal-phase-config'],

    setup() {
        const text = Utils.getTexts('opportunity-appeal-phase-config');
        return { text };
    },

    props: {
        phase: {
            type: Entity,
            required: true
        },

        phases: {
            type: Array,
            required: true
        },

        tab: {
            type: String,
        },
    },

    data() {
        return {
            phaseData: {},
            entity: null,
            moreResponse: false,
        }
    },

    mounted() {
        this.initializeAppealPhase();
    },

    computed: {
        firstPhase() {
            return this.phases[0];
        },

        lastPhase() {
            const lastPhase = this.phases[this.phases.length - 1];
            if (lastPhase.isLastPhase) {
                return lastPhase;
            }
        },

    },

    methods: {
        // The canonical appeal phase reference is opportunity.appealPhase on an evaluation phase and
        // phase.appealPhase otherwise (the same target as the createAppealPhase POST). On an
        // evaluation phase, phase.appealPhase is a legacy mirror the server also sends: kept in
        // sync by writes, never the source of truth for them (reads may still prefer it because
        // it carries the Entity instance).
        setAppealPhaseRef(value) {
            const isEvaluationPhase = this.phase?.__objectType === 'evaluationmethodconfiguration';
            const target = isEvaluationPhase ? this.phase.opportunity : this.phase;

            if (target) {
                target.appealPhase = value;
            }

            if (isEvaluationPhase) {
                this.phase.appealPhase = value;
            }
        },

        // Maps a create/delete rejection to the text of the single error notice the user must
        // see, or null when the request layer (Entity.js) already showed one:
        // - Entity.__handledError: catchErrors() already pushed the server message (5xx, 400
        //   with error, 403). handled is reported regardless of __messagesEnabled, so this
        //   assumes messages stay enabled on phase/appeal-phase entities (true today).
        // - status 0: doCatch() already pushed 'erro inesperado'. Reached by destroy(), whose
        //   await sits inside the try; POST() rejects before its try on network failure, so
        //   there it is defensive and the raw error falls through to the fallback text.
        // Uncaught server exceptions arrive as {error: true, message} (top-level), which
        // catchErrors() does not read: pre-existing generic-layer limitation.
        appealPhaseErrorMessage(error, fallbackText) {
            if (error?.[Entity.__handledError] || error?.status === 0) {
                return null;
            }

            // errorJson() payload: {error: true, data: <string | {message}>}
            const data = error?.data;
            let message = data;
            if (data && typeof data === 'object') {
                message = Array.isArray(data.message) ? data.message.join(', ') : data.message;
            }

            return typeof message === 'string' && message.trim() ? message : fallbackText;
        },

        async createAppealPhase() {
            const messages = useMessages();
        
            const target = this.phase.__objectType === 'evaluationmethodconfiguration' 
                ? this.phase.opportunity 
                : this.phase;
        
            let args = {};
        
            await target.POST('createAppealPhase', args)
                .then((data) => {
                    this.phaseData = data;

                    this.entity = Entity.fromJson(data);
                    this.setAppealPhaseRef(this.entity);

                    messages.success(this.text('Fase de recurso criada com sucesso'));
                })
                .catch((error) => {
                    const message = this.appealPhaseErrorMessage(error, this.text('Não foi possível criar a fase de recurso'));
                    if (message) {
                        messages.error(message);
                    }
                });
        },

        async initializeAppealPhase() {
            const appealPhaseRef = this.phase?.appealPhase ?? this.phase?.opportunity?.appealPhase;
            if (!appealPhaseRef?.id) {
                this.entity = null;
                return;
            }

            if (appealPhaseRef instanceof Entity) {
                this.entity = appealPhaseRef;
            } else {
                this.entity = Entity.fromJson({ '@entityType': 'opportunity', ...appealPhaseRef });
            }

            const api = new API('opportunity');
            const select = 'appealPhaseAffectsSync,showPreviousPhaseEvaluationDetails,allow_proponent_response';
            const url = api.createApiUrl('findOne', { id: `EQ(${appealPhaseRef.id})`, '@select': select });

            try {
                const response = await api.GET(url);
                const data = await response.json();

                if (!response.ok || data?.error) {
                    throw data;
                }

                const metadataFields = [
                    'appealPhaseAffectsSync',
                    'showPreviousPhaseEvaluationDetails',
                    'allow_proponent_response',
                ];

                for (const field of metadataFields) {
                    if (Object.prototype.hasOwnProperty.call(data, field)) {
                        // sem linha no banco a API devolve null; usa o default do metadado, como o backend
                        const value = data[field] ?? this.entity.$PROPERTIES[field]?.default ?? null;
                        this.entity[field] = value;
                        this.entity.__originalValues[field] = value;
                    }
                }
            } catch (error) {
                // mantém entidade já carregada das fases
            }

            this.setAppealPhaseRef(this.entity);
        },

        async deleteAppealPhase() {
            const messages = useMessages();
            const entity = this.entity;

            try {
                this.entity = null;
                await entity.destroy();
                // undefined is the "absent" state populate() leaves for an entity metadata;
                // null would be sent as appealPhase: null in the next PATCH of the phase
                this.setAppealPhaseRef(undefined);
                messages.success(this.text('Fase de recurso excluída com sucesso'));
                
            } catch (error) {
                this.entity = entity;
                const message = this.appealPhaseErrorMessage(error, this.text('Não foi possível excluir a fase de recurso'));
                if (message) {
                    messages.error(message);
                }
            }
        }

    }
});