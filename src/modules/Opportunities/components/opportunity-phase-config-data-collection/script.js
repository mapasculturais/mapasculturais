app.component('opportunity-phase-config-data-collection' , {
    template: $TEMPLATES['opportunity-phase-config-data-collection'],

    setup() {
        const text = Utils.getTexts('opportunity-phase-config-data-collection');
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
        }
    },

    data() {
        return {
            enablingEndDate: false,
        };
    },

    computed: {
        index() {
            return this.phases.indexOf(this.phase);
        },

        previousPhase() {
            return this.phases[this.index - 1];
        },

        nextPhase() {
            return this.phases[this.index + 1];
        },

        fromDateMin() {
            if(this.phase.isFirstPhase) {
                return null;
            }
            return this.previousPhase.evaluationFrom || this.previousPhase.registrationFrom;
        },

        fromDateMax() {
            let date;

            // se a data final da fase está definida, a data inicial não pode ser maior que a data final
            if (this.phase.registrationTo) {
                date = this.phase.registrationTo;

            // senão, se a próxima fase é a última fase, a data inicial não pode ser maior que a data de publicação final dos resultados
            } else if(this.nextPhase.isLastPhase) {
                date = this.nextPhase.publishTimestamp;
            
            // senão, a data inicial não pode ser maior que a data final da próxima fase
            } else {
                date = this.nextPhase.registrationTo || this.nextPhase.evaluationTo;
            }

            return date;
        },

        toDateMin(){
            let date;

            // se a data inicial da fase está definida, a data final não pode ser menor que a data inicial
            if (this.phase.registrationFrom) {
                date = this.phase.registrationFrom;

            // senão, a data inicial não pode ser enor que a data inicial da fase anterior
            } else if(this.previousPhase) {
                date = this.previousPhase.registrationFrom || this.previousPhase.evaluationFrom;
            }

            return date;
        },

        toDateMax() {
            let date;
            
            if (this.nextPhase.isLastPhase) {
                date = this.nextPhase.publishTimestamp;
            } else {
                date = this.nextPhase.registrationTo || this.nextPhase.evaluationTo;
            }

            return date;
        },

        firstPhase() {
            return this.phases[0];
        },

        // Whether the publication date (dates-only instance of opportunity-phase-publish-date-config)
        // is rendered on the same grid row as the phase dates: the instance exists and the component
        // shows the date (outside a continuous flow while the results are not published, or in the
        // last phase of a continuous flow with an end date)
        publishDateInline() {
            return this.nextPhase?.__objectType != 'evaluationmethodconfiguration' && (
                (!this.phase.publishedRegistrations && !this.firstPhase?.isContinuousFlow) ||
                (this.firstPhase?.isContinuousFlow && this.firstPhase?.hasEndDate && this.phase.isLastPhase)
            );
        },

        confirmDeleteMessage () {
            if (this.phase?.isReportingPhase) {
                return this.text('confirma exclusao de fase de prestacao');
            } else {
                return this.text('confirma exclusao de fase');
            }
        },

        seals() {
            return $MAPAS.config?.opportunityPhaseConfigDataCollection?.seals;
        },

        canEnableEndDate() {
            return this.phase.isFirstPhase
                && this.firstPhase?.isContinuousFlow
                && !this.firstPhase?.hasEndDate;
        },

        hasRegistrations() {
            return this.phase.totalRegistrations > 0;
        },

        canDelete() {
            return this.phase.currentUserPermissions?.remove && !this.hasRegistrations;
        },

        deleteTooltip() {
            if (this.hasRegistrations) {
                return this.text('tooltip_nao_pode_excluir_inscricoes');
            }
            return '';
        },
    },

    methods: {
        incrementRegistrationTo() {
            const registrationFrom = this.firstPhase.registrationFrom;
            if (!registrationFrom?._date) {
                return null;
            }

            const newDate = new Date(registrationFrom._date);
            newDate.setDate(newDate.getDate() + 2);

            return new McDate(newDate);
        },

        isContinuousFlowPlaceholderDate(date) {
            if (!date?._date) {
                return true;
            }

            return date._date.getFullYear() >= 2100;
        },

        async syncEvaluationPhasesEndDate(targetEndDate) {
            if (!targetEndDate) {
                return;
            }

            for (const phase of this.phases) {
                if (phase.__objectType !== 'evaluationmethodconfiguration') {
                    continue;
                }

                if (this.isContinuousFlowPlaceholderDate(phase.evaluationTo)) {
                    phase.evaluationTo = targetEndDate;
                }

                await phase.save();
            }
        },

        async enableEndDate() {
            if (!this.canEnableEndDate || this.enablingEndDate) {
                return;
            }

            const messages = useMessages();
            const firstPhase = this.firstPhase;

            this.enablingEndDate = true;

            try {
                firstPhase.hasEndDate = true;
                firstPhase.continuousFlow = null;
                firstPhase.publishedRegistrations = false;
                firstPhase.registrationTo = null;

                if (firstPhase.registrationFrom?._date) {
                    firstPhase.registrationTo = this.incrementRegistrationTo();
                }

                await firstPhase.save();

                for (const phase of this.phases) {
                    phase.hasEndDate = true;

                    if (phase.__objectType === 'opportunity') {
                        phase.continuousFlow = null;
                    } else if (phase.__objectType === 'evaluationmethodconfiguration' && phase.opportunity) {
                        phase.opportunity.hasEndDate = true;
                        phase.opportunity.continuousFlow = null;
                    }
                }

                await this.syncEvaluationPhasesEndDate(firstPhase.registrationTo);

                messages.success(this.text('data final habilitada com sucesso'));
            } catch (e) {
                messages.error(this.text('nao foi possivel habilitar data final'));
            } finally {
                this.enablingEndDate = false;
            }
        },
        removeEvaluationPhase (item) {
            if (item.evaluationMethodConfiguration?.id) {
                const evaluationId = item.evaluationMethodConfiguration.id;
                const evaluationIndex = this.phases.findIndex((phase) => {
                    return phase.__objectType === 'evaluationmethodconfiguration' && phase.id == evaluationId;
                });
                if (evaluationIndex >= 0) {
                    this.phases.splice(evaluationIndex, 1);
                }
            }
        },
        async deletePhase (item, index) {
            const messages = useMessages();
            try{
                await item.destroy();
                this.phases.splice(index, 1);
                if (this.phase?.isReportingPhase) {
                    this.removeEvaluationPhase(item);
                }
            } catch (e) {
                messages.error(this.text('nao foi possivel remover fase'));
            }
        },
    }
});