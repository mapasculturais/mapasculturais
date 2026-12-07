app.component('opportunity-phases-config', {
    template: $TEMPLATES['opportunity-phases-config'],
    
    // define os eventos que este componente emite
    emits: ['newPhase', 'newDataCollectionPhase', 'newEvaluationPhase'],

    props: {
        entity: {
            type: Entity,
            required: true
        },
        tab: {
            type: String,
        },
    },

    setup() { 
        // os textos estão localizados no arquivo texts.php deste componente 
        const text = Utils.getTexts('opportunity-phases-config')
        return { text }
    },

    async created() {
        if($MAPAS.opportunityPhases && $MAPAS.opportunityPhases.length > 0) {
            this.phases = $MAPAS.opportunityPhases;
        } else {
            const api = new OpportunitiesAPI();
            this.phases = await api.getPhases(this.entity.id);
        }
    },

    data() {
        return {
            phases: [],
            evaluationMethods: $MAPAS.config.evaluationMethods,
            evaluationTypes: $DESCRIPTIONS.evaluationmethodconfiguration.type.options
        }
    },

    computed: {
        finalReportingPhase() {
            return this.phases.find((phase) => phase.isFinalReportingPhase);
        },

        firstPhase() {
            return this.phases[0];
        },

        lastPhase() {
            return this.phases.findLast((phase) => phase.isLastPhase);
        },

        lastPhaseIndex() {
            return this.phases.findLastIndex((phase) => phase.isLastPhase);
        },

        hasExecutionPhase() {
            return this.phases.some(p => p.isExecutionPhase);
        },
    },
    
    methods: {
        async refreshPhasePermissions(phase) {
            if (!phase?.id) {
                return;
            }

            try {
                if (phase.__objectType === 'evaluationmethodconfiguration') {
                    const api = new OpportunitiesAPI();
                    const phases = await api.getPhases(this.entity.id);
                    const refreshed = phases.find((item) => {
                        return item.__objectType === phase.__objectType && item.id === phase.id;
                    });

                    if (refreshed?.currentUserPermissions) {
                        phase.currentUserPermissions = refreshed.currentUserPermissions;
                    }
                } else {
                    const refreshedPhase = await phase.API.findOne(phase.id, 'currentUserPermissions');
                    phase.currentUserPermissions = refreshedPhase.currentUserPermissions;
                }
            } catch (error) {
                console.error('Erro ao atualizar permissões da fase:', error);
            }
        },

        async addInPhases (phase) {
            this.phases.splice(this.lastPhaseIndex, 0, phase);
            await this.refreshPhasePermissions(phase);
        },

        async addReportingPhases (event) {
            const { collectionPhase, evaluationPhase } = event;
            this.phases.splice(this.phases.length, 0, collectionPhase, evaluationPhase);

            await this.refreshPhasePermissions(collectionPhase);
            await this.refreshPhasePermissions(evaluationPhase);
        },

        addExecutionPhases ({ collectionPhase, evaluationPhase }) {
            this.phases.splice(this.lastPhaseIndex + 1, 0, collectionPhase, evaluationPhase);
        },

        /**
         * Retorna a fase de recurso associada ao item do stepper, conforme a
         * origem dos dados: no item da fase de avaliação o recurso chega em
         * item.opportunity.appealPhase; no item da fase final de publicação
         * (recurso anexado direto na publicação) chega em item.appealPhase.
         */
        appealPhaseOf(item) {
            if (item.__objectType === 'evaluationmethodconfiguration') {
                return item.opportunity?.appealPhase;
            }

            if (item.isLastPhase) {
                return item.appealPhase;
            }

            return null;
        },

        showPublishTimestamp(phase) {
            const previousPhase = this.getPreviousPhase(phase);
            const nextPhase = this.getNextPhase(phase);

            if (phase.isLastPhase) {
                return true;
            } else if (phase.__objectType == 'opportunity' && nextPhase?.__objectType != 'evaluationmethodconfiguration' && phase.publishTimestamp) {
                return true;
            } else if (phase.__objectType == 'evaluationmethodconfiguration' && previousPhase.__objectType == 'opportunity' && previousPhase.publishTimestamp) {
                return true;
            } else {
                return false;
            }
        },

        publishTimestamp(phase) {
            const _phase = phase.__objectType == "evaluationmethodconfiguration" ? phase.opportunity : phase;
            if(!_phase.publishTimestamp) {
                return null;
            }

            if (phase.__objectType == 'opportunity') {
                return phase.publishTimestamp;
            } 
            
            if (phase.__objectType == 'evaluationmethodconfiguration') {
                return phase.opportunity.publishTimestamp;
            }
        },

        getPreviousPhase(phase) {
            const index = this.phases.indexOf(phase);
            return this.phases[index - 1];
        },

        getNextPhase(phase) {
            const index = this.phases.indexOf(phase);
            return this.phases[index + 1];
        },

        showButtons() {
            const lastPhase = this.phases[this.phases.length - 1];
            
            if(lastPhase.publishedRegistrations || (lastPhase.publishTimestamp && lastPhase.publishTimestamp.isPast())) {
                return false;
            } else {
                return true;
            }
        },
    },
});
