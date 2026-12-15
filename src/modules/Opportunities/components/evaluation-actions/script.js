app.component('evaluation-actions', {
    template: $TEMPLATES['evaluation-actions'],
    emits: ['previousEvaluation', 'nextEvaluation'],

    props: {
        entity: {
            type: Entity,
            required: true
        },

        formData: {
            type: Object,
            required: true
        },
    },

    setup() {
        const globalState = useGlobalState();
        const messages = useMessages();
        const text = Utils.getTexts('evaluation-actions');
        return { globalState, messages, text };
    },

    mounted() {
        window.addEventListener('evaluationRegistrationList', this.getEvaluationList);
    },

    data() {
        return {
            evaluationRegistrationList: null,
            currentEvaluation: $MAPAS.config.evaluationActions?.currentEvaluation || null,
            oldEvaluation: null,
        }
    },

    computed: {
        appealScoreCorrection() {
            const configuration = $MAPAS.config.continuousEvaluationForm?.scoreCorrection;
            return configuration?.registrationId == this.entity.id ? configuration : null;
        },

        firstRegistration() {
            return this.globalState.firstRegistration;
        },

        lastRegistration() {
            return this.globalState.lastRegistration;
        },

        evaluation() {
            let evaluation = null;
            
            if($MAPAS.config.continuousEvaluationForm?.currentEvaluation) {
                const api = new API('registrationevaluation');
                evaluation = api.getEntityInstance($MAPAS.config.continuousEvaluationForm?.currentEvaluation.id);
                evaluation.populate($MAPAS.config.continuousEvaluationForm?.currentEvaluation);
            }

            return evaluation;
        }
    },

    methods: {
        buttonActionsActive(action){
            const reg = this[action]?.registrationId;
            return reg != this.entity.id;
        },

        getEvaluationList(data){
            if (data.detail.evaluationRegistrationList){
                this.evaluationRegistrationList = data.detail.evaluationRegistrationList;
            }
        },

        async requestEvaluation(action, data = {}, args = {}, controller = 'registration') {
            const api = new API(controller);
            try {
                const response = await api.POST(api.createUrl(action, args), data);
                return await response.json();
            } catch {
                return { error: true, data: this.text('error') };
            }
        },

        dispatchResponse(type, response) {
            this.oldEvaluation = this.currentEvaluation;
            this.currentEvaluation = response;
            window.dispatchEvent(new CustomEvent('responseEvaluation', { detail: { response, type } }));
        },

        dispatchErrors() {
            window.dispatchEvent(new CustomEvent('processErrors', { detail: {} }));
        },

        sendMessages (type, message) {
            this.messages[type](message);
        },

        requestAppealEvaluation(mode) {
            const allowed = this.appealScoreCorrection.approvedStatuses.includes(Number(this.formData.data.status));
            return this.requestEvaluation('saveAppealEvaluation', {
                mode,
                data: this.formData.data,
                scoreCorrections: allowed ? this.formData.scoreCorrections : {},
            }, { id: this.entity.id });
        },

        async saveEvaluation({ disableMessages = false, finish = false } = {}) {
            if (finish && this.globalState.validateEvaluationErrors) {
                return false;
            }

            const args = { id: this.entity.id };

            if (finish) {
                args.status = 'evaluated';
            }

            const request = this.appealScoreCorrection
                ? this.requestAppealEvaluation(finish ? 'evaluated' : 'draft')
                : this.requestEvaluation('saveEvaluation', this.formData, args);

            return request.then(response => {
                if (response.error) {
                    this.sendMessages('error', response.data);
                    return false;
                } else {
                    this.dispatchResponse('saveEvaluation', response);
                    if (finish) {
                        if (!disableMessages) {
                            this.sendMessages('success', this.text('finish'));
                        }
                        this.updateSummaryEvaluations('completed');
                    } else {
                        if (!disableMessages) {
                            this.sendMessages('success', this.text('success'));
                        }
                        this.updateSummaryEvaluations('started');
                    }
                    return true;
                }
            });
        },

        async sendEvaluation(){
            const args = { id: this.entity.id };

            if (!this.appealScoreCorrection && !await this.saveEvaluation({ finish: true, disableMessages: true })) {
                return false;
            }

            const request = this.appealScoreCorrection
                ? this.requestAppealEvaluation('send')
                : this.requestEvaluation('sendEvaluation', { data: this.formData }, args);

            return request.then(response => {
                if (response.error) {
                    this.sendMessages('error', response.data);
                    return false;
                } else {
                    if(this.evaluation) {
                        this.evaluation.status = 2;
                    }
                    this.dispatchResponse('sendEvaluation', response);
                    this.updateSummaryEvaluations('sent');
                    this.sendMessages('success', this.text('send'));
                    return true;
                }
            });
        },

        async finishEvaluation() {
            this.dispatchErrors();
            await this.saveEvaluation({ finish: true });
        },

        async finishEvaluationSend() {
            this.dispatchErrors();
            if (!this.globalState.validateEvaluationErrors && await this.sendEvaluation() && this.lastRegistration?.registrationid != this.entity.id) {
                this.next();
            } 
        },

        async finishEvaluationSendLater(){
            this.dispatchErrors();
            if (!this.globalState.validateEvaluationErrors && await this.saveEvaluation({ finish: true }) && this.lastRegistration?.registrationid != this.entity.id) {
                this.next();
            } 
        },

        async reopen(){
            const args = { id: this.entity.id };

            return this.requestEvaluation('reopenEvaluation', { data: this.formData }, args).then(response => {
                if (response.error) {
                    this.sendMessages('error', response.data);
                } else {
                    this.dispatchResponse('reopenEvaluation', response);
                    this.sendMessages('success', this.text('reopen'));
                    this.updateSummaryEvaluations('started');
                }
            });
        },

        previous() {
            window.dispatchEvent(new CustomEvent('previousEvaluation', { detail: { registrationId: this.entity.id } }));
        },

        next() {
            window.dispatchEvent(new CustomEvent('nextEvaluation', { detail: { registrationId: this.entity.id } }));
        },

        showActions(action) {
            let result = false;
            if (action === 'finishEvaluation' || action === 'save') {
                if (!this.currentEvaluation) {
                    return true;
                }

                const status = this.currentEvaluation.status;
                if (status < 1 || status === undefined || status == '') {
                    return true;
                }
            } else if (action === 'send' || action === 'reopen') {
                return this.currentEvaluation?.status == 1;
            }
            return false;
        },

        updateSummaryEvaluations(newStatus) {
            // remove status anterior
            if (!this.oldEvaluation) {
                this.oldEvaluation = { status: null };
            }

            switch (this.oldEvaluation.status) {
                case 0:
                    this.global.summaryEvaluations.started -= 1;
                    break;
                case 1:
                    this.global.summaryEvaluations.completed -= 1;
                    break;
                case 2:
                    this.global.summaryEvaluations.sent -= 1;
                    break;
                default:
                    this.global.summaryEvaluations.pending -= 1;
                    break;
            }

            // adiciona novo status
            switch (newStatus) {
                case 'pending':
                    if(this.evaluation) {
                        this.evaluation.status = null;
                    }
                    this.global.summaryEvaluations.pending += 1;
                    break;
                case 'started':
                    if(this.evaluation) {
                        this.evaluation.status = 0;
                    }
                    this.global.summaryEvaluations.started += 1;
                    break;
                case 'completed':
                    if(this.evaluation) {
                        this.evaluation.status = 1;
                    }
                    this.global.summaryEvaluations.completed += 1;
                    break;
                case 'sent':
                    if(this.evaluation) {
                        this.evaluation.status = 2;
                    }
                    this.global.summaryEvaluations.sent += 1;
                    break;
            }
        }
    }
});
