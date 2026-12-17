app.component('opportunity-registrations-table', {
    template: $TEMPLATES['opportunity-registrations-table'],
    props: {
        phase: {
            type: Entity,
            required: true
        },
        visibleColumns: {
            // F4 (#20): médias de nota visíveis por padrão (CA-11)
            type: Array,
            default: [
                "number",
                "agent",
                "consolidatedResult",
                "appliedPointReward",
                "score",
                "averageOriginalScore",
                "averageCorrectedScore",
                "scoreDifference",
                "status",
            ],
        },
        identifier: {
            type: String,
            required: true,
        },
        avaliableColumns: Array,
        hideFilters: Boolean,
        hideSort: Boolean,
        hideActions: Boolean,
        hideTitle: Boolean,
        hideHeader: Boolean,
        statusNotEditable: Boolean,
        /**
         * R09 (#165): repassado ao entity-table — desativa o popover
         * "Configurar colunas" e a config local (localStorage) desta
         * instância (usado na aba pública de Resultados).
         */
        disableColumnsConfig: Boolean,
    },
    setup() {
        // os textos estão localizados no arquivo texts.php deste componente
        const messages = useMessages();
        const text = Utils.getTexts('opportunity-registrations-table');

        /* 
            adiciona a definição de quotas, tiebreaker e region, 
            que são retornados pela api mas nào são metadados, 
            possibilitando a utilização na tabela 
        */

        $DESCRIPTIONS.registration['quotas'] = {
            isMetadata: false,
            isEntityRelation: false,
            required: false,
            readonly: true,
            type: "array",
            length: 255,
            label: text("Elegível para cotas"),
            isPK: false
        };

        $DESCRIPTIONS.registration['usingQuota'] = {
            isMetadata: false,
            isEntityRelation: false,
            required: false,
            readonly: true,
            type: "array",
            length: 255,
            label: text("Cotas aplicadas"),
            isPK: false
        };

        $DESCRIPTIONS.registration['tiebreaker'] = {
            isMetadata: false,
            isEntityRelation: false,
            required: false,
            readonly: true,
            type: "object",
            length: 255,
            label: text("Critérios de desempate"),
            isPK: false
        };

        $DESCRIPTIONS.registration['region'] = {
            isMetadata: false,
            isEntityRelation: false,
            required: false,
            readonly: true,
            type: "string",
            length: 255,
            label: text("Região"),
            isPK: false
        };

        /*
            Informações da classificação com cotas gravadas na fase técnica e
            espelhadas nas fases seguintes (quotaRankingData). São achatadas em
            colunas virtuais no rawProcessor.
        */
        $DESCRIPTIONS.registration['quotaRank'] = $DESCRIPTIONS.registration['quotaRank'] ?? {
            isMetadata: false,
            isEntityRelation: false,
            required: false,
            readonly: true,
            type: "integer",
            length: 255,
            label: text("Posição na classificação"),
            isPK: false
        };

        $DESCRIPTIONS.registration['quotaRankingData'] = $DESCRIPTIONS.registration['quotaRankingData'] ?? {
            isMetadata: false,
            isEntityRelation: false,
            required: false,
            readonly: true,
            type: "object",
            length: 255,
            label: text("Motivo da posição"),
            isPK: false
        };

        $DESCRIPTIONS.registration['replacedBy'] = {
            isMetadata: false,
            isEntityRelation: false,
            required: false,
            readonly: true,
            type: "string",
            length: 255,
            label: text("Substituída por"),
            isPK: false
        };

        $DESCRIPTIONS.registration['withinVacancies'] = {
            isMetadata: false,
            isEntityRelation: false,
            required: false,
            readonly: true,
            type: "string",
            length: 255,
            label: text("Dentro das vagas"),
            isPK: false
        };

        $DESCRIPTIONS.registration['belowCutoff'] = {
            isMetadata: false,
            isEntityRelation: false,
            required: false,
            readonly: true,
            type: "string",
            length: 255,
            label: text("Abaixo da nota de corte"),
            isPK: false
        };

        return { messages, text }
    },
    data() {
        const $DESC = $DESCRIPTIONS.registration;
        
        const isAffirmativePoliciesActive = $MAPAS.config.opportunityRegistrationTable.isAffirmativePoliciesActive;
        const hadTechnicalEvaluationPhase = $MAPAS.config.opportunityRegistrationTable.hadTechnicalEvaluationPhase;
        const isTechnicalEvaluationPhase = $MAPAS.config.opportunityRegistrationTable.isTechnicalEvaluationPhase;
        // fase posterior à técnica com a classificação com cotas gravada (quotaRank)
        const quotaRankingPhases = $MAPAS.config.opportunityRegistrationTable.quotaRankingPhases || {};
        const quotaRankingAvailable = !!quotaRankingPhases[this.phase.id];
        
        const defaultHeaders = $MAPAS.config.opportunityRegistrationTable.defaultHeaders;
        const default_select = $MAPAS.config.opportunityRegistrationTable.defaultSelect;
        const defaultAvailable = $MAPAS.config.opportunityRegistrationTable.defaultAvailable;
        
        let avaliableFields = defaultAvailable.length > 0 ? [...defaultAvailable] : [];
        // R06 (#131) — CA-18: "Diferença" só existe no método técnico (o da
        // fase principal, quando a fase em contexto é a de recurso).
        const appealScoreColumnsVisible = $MAPAS.config.opportunityRegistrationTable.appealScoreColumnsVisible === true;
        const appealScoreShowDifference = appealScoreColumnsVisible && $MAPAS.config.opportunityRegistrationTable.appealScoreShowDifference !== false;
        const appealScoreColumns = ['averageOriginalScore', 'averageCorrectedScore', 'scoreDifference'];
        let visible = this.visibleColumns
            .filter((column) => appealScoreColumnsVisible || !appealScoreColumns.includes(column))
            .filter((column) => appealScoreShowDifference || column !== 'scoreDifference')
            .join(',');
        let order = 'status DESC,consolidatedResult DESC';
        let consolidatedResultOrder = 'consolidatedResult';

        /*
            F1 (#17) — override 2026-09-08 (épica #7): a coluna vive na lista
            de inscritos da FASE DE RECURSO. O contexto (appealContexts) é
            injetado pelo init.php do componente
            opportunity-appeal-correction-assignment SOMENTE quando a fase em
            contexto é a própria fase de recurso ativa, com fase pai técnica,
            e o usuário tem @control na fase pai (gates espelhados de
            RegistrationAppealReview::eligibleCorrectors()) — a presença da
            chave já carrega a checagem de permissão.
        */
        const appeal_correction_config = $MAPAS.config.appealCorrectionAssignment || {};
        const appeal_context = appeal_correction_config.appealContexts?.[this.phase.id] ?? null;
        const appeal_correction_enabled = appeal_context != null;

        /*
            R06 (#134) — CA-21: botão "Autoaplicar nas designações de
            correção" + modal de seleção em lote (override 2026-11-18, teste
            manual do PR #137: a coluna de seleção inline quebrava o layout
            da tabela; rótulo ajustado no QA de 2026-11-23 para deixar claro
            que o lote MARCA a autoaplicação — o resultado aplica no envio
            da correção).
            Somente no contexto da fase de recurso com método da fase
            PRINCIPAL não-técnico (contorno D2: técnica mantém classificação
            manual). O método vem do init desta tabela (appealScoreMethod,
            resolvido via ResultFormatter::methodForOpportunity) e o
            contexto de gestor @control vem da presença de appealContexts
            (init do opportunity-appeal-correction-assignment).
        */
        const appeal_score_method = $MAPAS.config.opportunityRegistrationTable.appealScoreMethod ?? null;
        const appeal_bulk_auto_apply_enabled = appeal_correction_enabled
            && !!appeal_score_method
            && appeal_score_method !== 'technical';

        /*
            T4 (#157) — RF-A34 (épico #149): coluna "Termo de execução" com
            ações por inscrição (prorrogar prazo individual / dispensar da
            exigência). O contexto (contexts) é injetado pelo init.php do
            componente execution-term-actions SOMENTE quando a fase em
            contexto é a final, com a exigência ativa, e o usuário tem
            @control nela (ExecutionTerm\Module::isTermActionsContext) — a
            presença da chave já carrega a checagem de permissão.
        */
        const execution_term_contexts = $MAPAS.config.executionTermActions?.contexts || {};
        const execution_term_enabled = (execution_term_contexts[this.phase.id] ?? null) != null;

        const fieldTypes = ['select', 'boolean', 'checkbox', 'multiselect', 'checkboxes', 'agent-owner-field', 'agent-collective-field'];

        for(let key of Object.keys($DESC)) {
            const field = $DESC[key];

            if(key.startsWith('field_') && fieldTypes.indexOf(field.field_type) >= 0) {
                if(field.field_type == 'agent-owner-field' || field.field_type == 'agent-collective-field') {
                    const angentFieldDescription = $DESCRIPTIONS.agent[field.registrationFieldConfiguration?.config?.entityField];
                    if(angentFieldDescription) {
                        avaliableFields.push(field.registrationFieldConfiguration);
                    }
                } else {
                    avaliableFields.push(field.registrationFieldConfiguration);
                }
            }
        }

        const sortedAvaliableFields = [...avaliableFields];
        const steppedFields = sortedAvaliableFields.filter(item => item.step !== undefined);

        // Ordena por step.displayOrder e depois por displayOrder
        const sortedElements = [...steppedFields].sort((a, b) => {
            const stepSortKeyA = a.step?.displayOrder ?? Infinity;
            const stepSortKeyB = b.step?.displayOrder ?? Infinity;
            
        
            if (stepSortKeyA !== stepSortKeyB) {
                return stepSortKeyA - stepSortKeyB;
            }
        
            const displayOrderA = a.displayOrder ?? Infinity;
            const displayOrderB = b.displayOrder ?? Infinity;
        
            return displayOrderA - displayOrderB;
        });
        
        // Preenche de volta no array original mantendo os elementos que não têm step/displayOrder nas mesmas posições
        let sortedIndex = 0;
        for (let i = 0; i < sortedAvaliableFields.length; i++) {
            if (sortedAvaliableFields[i].step !== undefined) {
                sortedAvaliableFields[i] = sortedElements[sortedIndex++];
            }
        }

        avaliableFields = sortedAvaliableFields;

        if(isTechnicalEvaluationPhase){
            consolidatedResultOrder = 'consolidatedResult AS FLOAT';
        }

        const sortOptions = [
            { value: 'sentTimestamp ASC', label: this.text('enviadas há mais tempo primeiro') },
            { value: 'sentTimestamp DESC', label: this.text('enviadas há menos tempo primeiro') },
        ];

        if(this.phase.isLastPhase) {
            order = `status DESC,score DESC`;
            sortOptions.splice(0, 0, {value: 'score DESC,status DESC', label: this.text('pontuação final')});
            sortOptions.splice(0, 0, { value: `status ASC,score ASC`, label: this.text('status ascendente' )});
            sortOptions.splice(0, 0, { value: `status DESC,score DESC`, label: this.text('status descendente' )});

            if(quotaRankingAvailable) {
                order = 'quotaRank ASC,score DESC';
                sortOptions.splice(0, 0, { value: 'quotaRank ASC,score DESC', label: this.text('classificação final') });
            }

        } else { 
            sortOptions.splice(0, 0, { value: `${consolidatedResultOrder} DESC`, label: this.text('resultado das avaliações' )});
            sortOptions.splice(0, 0, { value: `status ASC,${consolidatedResultOrder} ASC`, label: this.text('status ascendente' )});
            sortOptions.splice(0, 0, { value: `status DESC,${consolidatedResultOrder} DESC`, label: this.text('status descendente' )});

            if(hadTechnicalEvaluationPhase) {
                order = 'score DESC,status DESC';
                sortOptions.splice(0, 0, {value: 'score DESC', label: this.text('pontuação final')});
            }
            
            if(isAffirmativePoliciesActive) {
                avaliableFields.splice(0,0, {
                    title: __('concorrendo por cota', 'opportunity-registrations-table'),
                    fieldName: 'eligible',
                    fieldType: 'boolean'
                });

                visible += ',eligible';
                if(isTechnicalEvaluationPhase) {
                    order = '@quota';
                    sortOptions.splice(0, 0, {value: '@quota', label: this.text('classificação final')});
                }
            }   
            
            if(quotaRankingAvailable && !isTechnicalEvaluationPhase) {
                order = 'quotaRank ASC,score DESC';
                sortOptions.splice(0, 0, { value: 'quotaRank ASC,score DESC', label: this.text('classificação final') });
            }
            
            // Exibe por padrão as faixas/linhas quando as mesmas existe e estão configuradas
            if(this.phase.registrationRanges && this.phase.registrationRanges.length > 0) {
                visible += ',range';
            }
        }

        // F1 (#17): coluna de designação de correção visível apenas no contexto elegível
        if(appeal_correction_enabled) {
            visible += ',appealCorrection';
        }

        // T4 (#157): coluna do termo de execução visível apenas no contexto elegível
        if(execution_term_enabled) {
            visible += ',executionTerm';
        }

        // bankFields: subcolunas devem aparecer por padrão (antes o campo único
        // "Dados bancários" ficava oculto até o usuário marcar; com a expansão
        // em colunas, sem isso a tabela some o campo por completo).
        for (const header of defaultHeaders) {
            if (header?.exportField && typeof header.slug === 'string' && header.slug.includes('.')) {
                visible += ',' + header.slug;
            }
        }

        return {
            quotaRankingState: null,
            sortOptions,
            filters: {},
            resultStatus:[],
            query: {
                '@opportunity': this.phase.id,
                'status': 'GTE(0)',
                '@permission': 'view'
            },
            selectedCategories: [],
            selectedProponentTypes: [],
            selectedRanges: [],
            selectedStatus: [],
            selectedAvaliation:null,
            order,
            avaliableFields,
            visible,
            appealCorrectionEnabled: appeal_correction_enabled,
            executionTermEnabled: execution_term_enabled,
            appealMainPhaseId: appeal_context?.mainPhaseId ?? null,
            appealMainRegistrations: {},
            appealScoreShowDifference,
            appealBulkAutoApplyEnabled: appeal_bulk_auto_apply_enabled,
            isAffirmativePoliciesActive,
            hadTechnicalEvaluationPhase,
            isTechnicalEvaluationPhase,
            defaultHeaders,
            default_select,
            downloadZipInLoandingEntity: null,
            statusConfirm: null,
            statusSelectKeys: {},
        }
    },

    mounted() {
        this.loadQuotaRankingStatus();
    },

    beforeUnmount() {
        clearTimeout(this.quotaRankingTimer);
    },

    computed: {
        statusDict() {
            return $MAPAS.config.opportunityRegistrationTable.registrationStatusDict;
        },
        statusEvaluation () {
            return $MAPAS.config.opportunityRegistrationTable.evaluationStatusDict;
        },
        statusEvaluationResult () {
            let evaluationType = this.phase.evaluationMethodConfiguration ? this.phase.evaluationMethodConfiguration.type?.id : null;
            return evaluationType ? this.statusEvaluation[evaluationType] : null;
        },
        status () {
            const result = {};
            for (let status of this.statusDict) {
                result[status.value] = status.label;
            }
            return result;
        },
        categories (){
            if (this.phase.registrationCategories && this.phase.registrationCategories.length > 0) {
                const result = {};
                for (let category of this.phase.registrationCategories) {
                    if (!category) {
                        continue;
                    }

                    result[category.replace(/,/g, '\\,')] = category;
                }
                return result;
            }
            return null;
        },
        proponentTypes (){
            if (this.phase.registrationProponentTypes && this.phase.registrationProponentTypes.length > 0) {
                const result = {};
                for (let proponentType of this.phase.registrationProponentTypes) {
                    result[proponentType.replace(/,/g, '\\,')] = proponentType;
                }
                return result;
            }
            return null;
        },
        ranges (){
            if (this.phase.registrationRanges && this.phase.registrationRanges.length > 0) {
                const result = {};
                for (let range of this.phase.registrationRanges) {
                    result[range.label.replace(/,/g, '\\,')] = range.label;
                }
                return result;
            }
            return null;
        },
        hasEvaluationMethodTechnical (){
            const phases = $MAPAS.opportunityPhases || [];
            let result = false;

            for (const phase of phases){
                if(phase.id == this.phase.id){
                    break;
                }

                // Fases de recurso/publicação podem ter type null e sem EMC —
                // o fallback phase.type.id derrubava a lista inteira (TypeError).
                const phaseType = phase.evaluationMethodConfiguration?.type?.id
                    ?? phase.type?.id
                    ?? phase.type;

                if(phaseType == "technical"){
                    result = true;
                    break;
                }
            }

            return result;
        },
        headers () {
            let itens = this.defaultHeaders;

            const agentIndex = itens.findIndex(item => item.slug === 'agent');

            if (agentIndex !== -1) {
                itens.splice(agentIndex + 1, 0, ...this.avaliableFields.map(item => ({
                    text: item.title,
                    value: item.fieldName
                })));
            }
            

            if(this.phase.evaluationMethodConfiguration){
                itens.splice(2,0,{ text: "Avaliação", value: "consolidatedResult"});

                if(this.isTechnicalEvaluationPhase) {
                    const evaluationMethodConfiguration = this.phase.evaluationMethodConfiguration || {};
                    const tiebreakerConfiguration = evaluationMethodConfiguration.tiebreakerCriteriaConfiguration || [];
                    const quotaConfiguration = evaluationMethodConfiguration.quotaConfiguration || {};
                    const geoQuotaConfiguration = evaluationMethodConfiguration.geoQuotaConfiguration || {};
                    
                    if(tiebreakerConfiguration?.length > 0) {
                        itens.splice(3,0,{
                            text: __('Critérios de desempate', 'opportunity-registrations-table'),
                            value: 'tiebreaker',
                        });
                    }
        
                    if(quotaConfiguration.rules?.length > 0) {
                        itens.splice(5,0,{
                            text: __('Elegível para cotas', 'opportunity-registrations-table'),
                            value: 'quotas',
                        });

                        itens.splice(6,0,{
                            text: __('Cotas aplicadas', 'opportunity-registrations-table'),
                            value: 'usingQuota',
                        });
                    }
        
                    if(geoQuotaConfiguration?.geoDivision) {
                        itens.splice(7,0,{
                            text: __('Região', 'opportunity-registrations-table'),
                            value: 'region',
                        });
                    }
                }
            }

            // Fases posteriores à técnica: o motivo da posição vem gravado (quotaRankingData),
            // visível só para quem controla ou avalia a fase.
            if(!this.isTechnicalEvaluationPhase && this.quotaRankingConfig?.canViewData) {
                const ranking_headers = [
                    { text: this.text('Elegível para cotas'), value: 'quotas' },
                    { text: this.text('Cotas aplicadas'), value: 'usingQuota' },
                    { text: this.text('Substituída por'), value: 'replacedBy' },
                    { text: this.text('Dentro das vagas'), value: 'withinVacancies' },
                    { text: this.text('Abaixo da nota de corte'), value: 'belowCutoff' },
                    { text: this.text('Critérios de desempate'), value: 'tiebreaker' },
                    { text: this.text('Região'), value: 'region' },
                ];

                for(const header of ranking_headers) {
                    if(!itens.some(item => item.value === header.value)) {
                        itens.splice(Math.min(3, itens.length), 0, header);
                    }
                }
            }

            if(this.phase.isLastPhase){
                itens.splice(2,0,{ text: "Status", value: "consolidatedResult"});
                // R09 (#165): "Resultado final" na fase final sem duplicar rótulo.
                // A instância rotula a propriedade `score` como "Resultado final"
                // (config/entities.php) — nesse caso a coluna de score JÁ É o
                // resultado final e o status mantém o rótulo "Status". Sem a
                // coluna de score (rótulo não configurado → descartada pelo loop
                // de metadados), o status assume o papel de resultado final
                // (sticky right), como no push original do upstream. A chave da
                // tradução é lowercase para bater com o texts.php (a capitalizada
                // gerava TRADUÇÃO FALTANDO no console).
                const hasScoreColumn = itens.some(item => item.value === 'score');
                const statusHeader = itens.find(item => item.value === 'status');
                if (statusHeader && !hasScoreColumn) {
                    statusHeader.text = __('resultado final', 'opportunity-registrations-table');
                    statusHeader.stickyRight = true;
                    statusHeader.width = '250px';
                }
            } else {
                itens.push({ text: __('status', 'opportunity-registrations-table'), value: "status", width: '250px', stickyRight: true})
            }

            // F1 (#17): coluna de designação de correção (recurso deferido),
            // imediatamente antes da coluna de status (sticky right). A coluna
            // também pode ser exposta no contexto de resultados pelo hook
            // component(opportunity-results-table).visibleColumns.
            if(this.appealCorrectionEnabled && !itens.some(item => item.value === 'appealCorrection')) {
                itens.splice(itens.length - 1, 0, {
                    text: __('Designar correção', 'opportunity-registrations-table'),
                    value: 'appealCorrection',
                });
            }

            // T4 (#157): coluna do termo de execução (fase final com
            // exigência ativa + gestor @control), imediatamente antes da
            // coluna de status (sticky right).
            if(this.executionTermEnabled && !itens.some(item => item.value === 'executionTerm')) {
                itens.splice(itens.length - 1, 0, {
                    text: __('Termo de execução', 'opportunity-registrations-table'),
                    value: 'executionTerm',
                });
            }

            // Pontuação final (score = avaliação + bônus). Exibir na fase técnica,
            // em fases posteriores a uma técnica, na publicação do resultado, ou
            // quando o edital tem (ou terá) fase técnica — senão o default de
            // sistema (Avaliação/Bônus/Pontuação) some na lista da 1ª fase.
            if(this.shouldShowScoreColumn) {
                if(!itens.some(item => item.value === 'score')) {
                    itens.push({
                        text: this.text('Pontuação'),
                        value: 'score',
                    });
                }
            } else {
                itens = itens.filter(item => !['score', 'appliedPointReward'].includes(item.value));
            }

            // Mantém Avaliação → Bônus → Pontuação sempre lado a lado
            itens = this.groupScoreRelatedColumns(itens);

            // eligible só faz sentido com políticas afirmativas / contexto técnico
            if(!(this.isTechnicalEvaluationPhase || this.hasEvaluationMethodTechnical)) {
                itens = itens.filter(item => item.value !== 'eligible');
            }

            if(this.avaliableColumns) {
                itens = itens.filter((item) => {
                    return this.avaliableColumns.indexOf(item.value) >= 0;
                });
            }

            return itens;
        },
        /**
         * True se qualquer fase do edital for avaliação técnica (incluindo
         * fases futuras). hadTechnicalEvaluationPhase / hasEvaluationMethodTechnical
         * só olham para trás — na 1ª fase isso escondia Pontuação mesmo com
         * fase técnica no edital (ex.: /lista-de-inscricoes/98/ com fase 107).
         */
        opportunityHasTechnicalEvaluation() {
            const phases = $MAPAS.opportunityPhases || [];
            return phases.some((phase) => {
                const typeId = phase.evaluationMethodConfiguration?.type?.id
                    ?? phase.type?.id
                    ?? phase.type;
                return typeId === 'technical';
            });
        },
        shouldShowScoreColumn() {
            return !!(
                this.isTechnicalEvaluationPhase
                || this.hasEvaluationMethodTechnical
                || this.hadTechnicalEvaluationPhase
                || this.phase.isLastPhase
                || this.opportunityHasTechnicalEvaluation
            );
        },
        quotaRankingConfig() {
            const phases = $MAPAS.config.opportunityRegistrationTable.quotaRankingPhases || {};
            return phases[this.phase.id] || null;
        },
        select() {
            let avaliableFields = this.avaliableFields.map((item) => item.fieldName);
            
            if(this.isTechnicalEvaluationPhase) {
                avaliableFields.push('usingQuota')
                avaliableFields.push('quotas')
                avaliableFields.push('tiebreaker')
            }

            let fields = [...this.default_select.split(','), ...avaliableFields];

            if(this.quotaRankingConfig) {
                fields.push('quotaRank');
            }

            if(this.quotaRankingConfig?.canViewData) {
                fields.push('quotaRankingData');
            }

            if(this.shouldShowScoreColumn && !fields.includes('score')) {
                fields.push('score');
            }
            if(this.shouldShowScoreColumn && !fields.includes('appliedPointReward')) {
                fields.push('appliedPointReward');
            }

            if(!this.shouldShowScoreColumn) {
                fields = fields.filter(item => item !== 'score' && item !== 'appliedPointReward');
            }

            if(!(this.isTechnicalEvaluationPhase || this.hasEvaluationMethodTechnical)) {
                fields = fields.filter(item => item !== 'eligible');
            }
            
            return fields.join(',');

        },
        previousPhase() {
            const phases = $MAPAS.opportunityPhases;
            const index = phases.findIndex(item => item.__objectType == this.phase.__objectType && item.id == this.phase.id) - 1;
            return phases[index];
        },
    },

    methods: {
        /**
         * Estado da classificação com cotas gravada (só para quem gerencia a fase).
         * Se estiver desatualizada ou nunca calculada, a própria rota agenda o cálculo.
         */
        async loadQuotaRankingStatus() {
            if(!this.quotaRankingConfig?.canManage) {
                return;
            }

            try {
                const api = new API();
                const url = Utils.createUrl('opportunity', 'quotaRankingStatus', {id: this.phase.id});
                const state = await api.GET(url).then(res => res.json());
                this.quotaRankingState = state;

                clearTimeout(this.quotaRankingTimer);
                if(state?.active && (state.stale || state.computing || !state.hasRanking)) {
                    this.quotaRankingTimer = setTimeout(() => this.loadQuotaRankingStatus(), 15000);
                }
            } catch (e) {
                this.quotaRankingState = null;
            }
        },

        async recalculateQuotaRanking() {
            const api = new API();
            const url = Utils.createUrl('opportunity', 'recalculateQuotaRanking', {id: this.phase.id});
            await api.POST(url, {});
            this.quotaRankingState = {...(this.quotaRankingState || {}), active: true, stale: true};
            clearTimeout(this.quotaRankingTimer);
            this.quotaRankingTimer = setTimeout(() => this.loadQuotaRankingStatus(), 5000);
        },

        quotaRankingStatusText() {
            const state = this.quotaRankingState;
            if(!state?.active) {
                return '';
            }
            if(state.computing || state.stale || !state.hasRanking) {
                return this.text('classificação recalculando');
            }
            return state.computedAt ? `${this.text('classificação atualizada em')} ${this.formatQuotaRankingDate(state.computedAt)}` : '';
        },

        /**
         * Data e hora da classificação no fuso de quem está olhando, ex.: "15/12/2026 às 12:23".
         * O servidor manda o horário em UTC com "Z" no fim (ISO 8601).
         */
        formatQuotaRankingDate(iso) {
            const date = new Date(iso);

            if(isNaN(date.getTime())) {
                return '';
            }

            // a página declara o idioma como "pt_BR" (com sublinhado), que o Intl rejeita: usa "pt-BR"
            const locale = (document.documentElement.lang || 'pt-BR').replace('_', '-');
            const dateOptions = { day: '2-digit', month: '2-digit', year: 'numeric' };
            const timeOptions = { hour: '2-digit', minute: '2-digit' };

            let day, time;

            try {
                day = date.toLocaleDateString(locale, dateOptions);
                time = date.toLocaleTimeString(locale, timeOptions);
            } catch (e) {
                // um problema de formato nunca pode derrubar a lista de inscrições
                day = date.toLocaleDateString('pt-BR', dateOptions);
                time = date.toLocaleTimeString('pt-BR', timeOptions);
            }

            return `${day} ${this.text('às')} ${time}`;
        },

        /**
         * Pipeline das linhas da lista de inscritos.
         *
         * F4 (#20): as colunas computadas de nota (averageOriginalScore,
         * averageCorrectedScore, scoreDifference) vêm da API (hook
         * ApiQuery(registration).findResult do OpportunityAppealPhase), mas o
         * Entity.populate() do SDK DESCARTA propriedades fora de
         * $PROPERTIES/$RELATIONS — com o pipeline padrão do mc-entities as
         * chaves morriam entre a resposta HTTP e o render (célula "-").
         * Com rawProcessor o fetch vira raw (mc-entities/script.js:137-140)
         * e este método povoa a entidade e copia as chaves computadas da
         * resposta bruta.
         */
        rawProcessor(rawData) {
            const registrationApi = new API('registration');
            const registration = registrationApi.getEntityInstance(rawData.id);
            registration.populate(rawData, true);

            registration.averageOriginalScore = rawData.averageOriginalScore ?? null;
            registration.averageCorrectedScore = rawData.averageCorrectedScore ?? null;
            registration.scoreDifference = rawData.scoreDifference ?? null;

            /*
                T3 (#156) — RF-A33 / QA (#157): as chaves VIRTUAIS do termo
                (executionTermStatus / executionTermFile, computadas pelo
                enrich do ApiQuery(registration).findResult) também morriam
                no populate — era a causa do status sempre null na lista do
                ambiente real, embora o enrich respondesse certo na API
                (ExecutionTermListTest consome a ApiQuery direto, sem o
                pipeline do SDK, e por isso não reproduzia). executionTermDeadline
                e executionTermExempt são metadados registrados e sobrevivem
                ao populate.
            */
            registration.executionTermStatus = rawData.executionTermStatus ?? null;
            registration.executionTermFile = rawData.executionTermFile ?? null;

            /*
                Classificação com cotas gravada na fase técnica: a posição e o
                motivo (quotaRankingData) também são descartados pelo populate.
                O motivo é achatado nas colunas virtuais da tabela, sem
                sobrescrever o que a própria fase técnica já devolve ao vivo.
            */
            registration.quotaRank = rawData.quotaRank ?? null;
            const rankingData = rawData.quotaRankingData;
            if(rankingData) {
                registration.quotas = registration.quotas ?? rankingData.quotas ?? [];
                registration.usingQuota = registration.usingQuota ?? rankingData.usingQuota ?? null;
                registration.tiebreaker = registration.tiebreaker ?? rankingData.tiebreaker ?? {};
                registration.region = registration.region ?? rankingData.region ?? null;
                registration.replacedBy = rankingData.replacedBy ? rankingData.replacedBy.number : null;
                registration.withinVacancies = rankingData.withinVacancies ? this.text('Sim') : this.text('Não');
                registration.belowCutoff = rankingData.belowCutoff ? this.text('Sim') : this.text('Não');
            }

            return registration;
        },

        /**
         * Agrupa Avaliação → Bônus por pontuação → Pontuação (nota final).
         */
        groupScoreRelatedColumns(itens) {
            const groupOrder = ['consolidatedResult', 'appliedPointReward', 'score'];
            const groupItems = [];
            const rest = [];

            for (const item of itens) {
                const key = item.value || item.slug;
                if (groupOrder.includes(key)) {
                    groupItems.push(item);
                } else {
                    rest.push(item);
                }
            }

            if (!groupItems.length) {
                return itens;
            }

            const byKey = {};
            for (const item of groupItems) {
                byKey[item.value || item.slug] = item;
            }
            const orderedGroup = groupOrder.map(key => byKey[key]).filter(Boolean);

            // Insere o bloco na posição da primeira coluna do grupo que existia
            let insertAt = itens.findIndex(item => groupOrder.includes(item.value || item.slug));
            if (insertAt < 0) {
                insertAt = Math.min(2, rest.length);
            }
            // Ajusta insertAt para o índice equivalente em `rest`
            let restInsertAt = 0;
            let seen = 0;
            for (let i = 0; i < itens.length && seen < insertAt; i++) {
                const key = itens[i].value || itens[i].slug;
                if (!groupOrder.includes(key)) {
                    restInsertAt++;
                }
                seen++;
            }

            return [
                ...rest.slice(0, restInsertAt),
                ...orderedGroup,
                ...rest.slice(restInsertAt),
            ];
        },

        getStatus(actualStatus) {
            return this.statusDict.find(status => status.value === actualStatus);
        },

        // F4 (#20): colunas de média/nota — null vira "-", números sem zeros à direita.
        // R06 (#131) — CA-18: métodos não-técnicos retornam strings de exibição
        // (rótulos do resultado no vocabulário do método) — passam direto.
        formatScoreColumn(value) {
            if (value === null || value === undefined || value === '') {
                return '-';
            }

            if (typeof value === 'string' && value.trim() !== '' && !Number.isFinite(Number(value))) {
                return value;
            }

            const number = Number(value);

            return Number.isFinite(number) ? String(parseFloat(number.toFixed(2))) : '-';
        },

        statusSelectKey(entity) {
            return this.statusSelectKeys[entity.id] || 0;
        },

        setStatus(selected, entity) {
            const currentStatus = Number(entity.status);
            const newStatus = Number(selected.value);

            if (currentStatus === 10 && newStatus !== 10) {
                this.statusConfirm = {
                    entity,
                    selected,
                    previousStatus: currentStatus,
                };
                this.$nextTick(() => this.$refs.statusConfirmModal?.open());
                return;
            }

            this.applyStatus(selected, entity);
        },

        applyStatus(selected, entity) {
            const api = new API();
            const url = Utils.createUrl('registration', 'setStatusTo', {id: entity.id});
            api.POST(url, {status: selected.value}).then(res => res.json()).then(response => {
                if(response.error) {
                    this.messages.error(this.text(response.data))
                } else {
                    entity.status = Number(selected.value);
                    this.messages.success(this.text('status alterado com sucesso'))
                }
            });
        },

        confirmStatusChange() {
            if (!this.statusConfirm) {
                return;
            }

            const { entity, selected } = this.statusConfirm;
            this.statusConfirm = null;
            this.$refs.statusConfirmModal?.close();
            this.applyStatus(selected, entity);
        },

        cancelStatusChange() {
            if (!this.statusConfirm) {
                this.$refs.statusConfirmModal?.close();
                return;
            }

            const { entity, previousStatus } = this.statusConfirm;
            entity.status = previousStatus;
            this.statusSelectKeys = {
                ...this.statusSelectKeys,
                [entity.id]: (this.statusSelectKeys[entity.id] || 0) + 1,
            };
            this.statusConfirm = null;
            this.$refs.statusConfirmModal?.close();
        },

        onStatusConfirmClose() {
            if (!this.statusConfirm) {
                return;
            }

            // Fechou pelo X / ESC / click fora → trata como cancelar.
            this.cancelStatusChange();
        },

        clearFilters(entities) {
            this.selectedStatus = [];
            this.selectedCategories = [];
            this.selectedProponentTypes = [];
            this.selectedRanges = [];
            this.selectedAvaliation = null;
            delete this.query['range'];
            delete this.query['status'];
            delete this.query['category'];
            delete this.query['proponentType'];
            delete this.query['consolidatedResult'];
            entities.refresh();
        },

        removeFilter(filter) {
            switch (filter.prop) {
                case 'status':
                    this.selectedStatus = this.selectedStatus.filter(status => status !== filter.value);
                    break;
                case 'category':
                    this.selectedCategories = this.selectedCategories.filter(category => category !== filter.value);
                    break;
                case 'proponentType':
                    this.selectedProponentTypes = this.selectedProponentTypes.filter(proponentType => proponentType !== filter.value);
                    break;
                case 'range':
                    this.selectedRanges = this.selectedRanges.filter(range => range !== filter.value);
                    break;
            }
        },

        filterByStatus(entities) {
            if (this.selectedStatus.length > 0) {
                this.query['status'] = `IN(${this.selectedStatus.toString()})`;
            } else {
                delete this.query['status'];
            }
            entities.refresh();
        },

        filterByCategories(entities) {
            if (this.selectedCategories.length > 0) {
                this.query['category'] = `IN(${this.selectedCategories.toString()})`;
            } else {
                delete this.query['category'];
            }
            entities.refresh();
        },

        filterByProponentTypes(entities) {
            if (this.selectedProponentTypes.length > 0) {
                this.query['proponentType'] = `IN(${this.selectedProponentTypes.toString()})`;
            } else {
                delete this.query['proponentType'];
            }
            entities.refresh();
        },

        filterByRanges(entities) {
            if (this.selectedRanges.length > 0) {
                this.query['range'] = `IN(${this.selectedRanges.toString()})`;
            } else {
                delete this.query['range'];
            }
            entities.refresh();
        },

        filterAvaliation(option,entities){
            this.selectedAvaliation = option.value;
            if (this.selectedAvaliation.length > 0) {
                this.query['consolidatedResult'] = `IN(${this.selectedAvaliation.toString()})`;
            } else {
                delete this.query['consolidatedResult'];
            }
            entities.refresh();
        },

        consolidatedResultToString(entity) {
            if(entity.consolidatedResult == '@tiebreaker') {
                return this.text('aguardando desempate');
            }

            if(this.phase.evaluationMethodConfiguration){
                let type = this.phase.evaluationMethodConfiguration?.type?.id || this.phase.evaluationMethodConfiguration?.type;
                if(type == "technical"){
                    return entity.consolidatedResult;
                }else{
                    return this.statusEvaluation[type][entity.consolidatedResult];
                }
            } else if (this.phase.isLastPhase) {
                return entity.consolidatedResult;
            }
            return "";
        },

        statusToString(status) {
            return this.text(status)
        },

        isFuture() {
            const phase = this.phase;
            if (phase.parent?.isContinuousFlow) {
                return false;
            }
            if (phase.isLastPhase) {
                const previousPhase = this.previousPhase;
                const date = previousPhase.evaluationTo || previousPhase.registrationTo;

                return date?.isFuture();
            } else {
                return phase.registrationFrom?.isFuture()
            }
        },

        isHappening() {
            return this.phase.registrationFrom?.isPast() && this.phase.registrationTo?.isFuture();
        },

        isPast() {
            const phase = this.phase;
            if (phase.isLastPhase) {
                return phase.publishTimestamp?.isPast();
            } else {
                return phase.registrationTo?.isPast();
            }
        },


        statusEditRegistration(registration) {
            let editableUntil = registration.editableUntil ?? null;
            let editSentTimestamp = registration.editSentTimestamp ?? null;

            if(this.phase.registrationTo?.isFuture() && registration.status === 0) {
                return false;
            }

            if(this.phase.registrationTo?.isPast() && registration.status === 0) {
                return 'notEditable';
            }

            if (!editableUntil) {
                return 'editable';
            }

            if (!editSentTimestamp && editableUntil.isFuture()) {
                return 'open';
            }

            if (registration.editableFields && editSentTimestamp) {
                return 'sent';
            }

            if (!editSentTimestamp && editableUntil.isPast()) {
                return 'missed';
            }
        },
        downloadZipInLoanding(entity) {
            if(entity.id == this.downloadZipInLoandingEntity) {
                return true;
            }

            return false;
        },
        generateOrDownloadZip(entity) {
            const apiUrl = Utils.createUrl('registration', 'createZipFiles', { id: entity.id });
            window.open(apiUrl, '_blank');
        },

        /**
         * F1 (#17) — override 2026-09-08: o botão vive na linha do recurso
         * com status Deferido (10) da lista da fase de recurso. Abre o modal
         * de designação (F2) pela interface pública documentada no init.php
         * do componente opportunity-appeal-correction-assignment, com
         * {opportunity: fase PRINCIPAL, registration: inscrição da fase
         * PRINCIPAL} — ambos derivados da linha da fase de recurso. O modal
         * decide o que exibir (designação ou acompanhamento).
         */
        async openAppealCorrectionAssignment(entity) {
            const main_registration = await this.findMainPhaseRegistration(entity);

            if (!main_registration) {
                return;
            }

            window.dispatchEvent(new CustomEvent('opportunity-appeal-correction-assignment:open', {
                detail: {
                    opportunity: { id: this.appealMainPhaseId },
                    registration: { id: main_registration.id, number: main_registration.number },
                },
            }));
        },

        /**
         * F1 (#17): deriva a inscrição da fase principal a partir da
         * inscrição da fase de recurso. A inscrição de recurso herda o
         * `number` da inscrição principal (createAppealPhaseRegistration,
         * OpportunityAppealPhase/Module.php:201) e não existe meta/relation
         * armazenada ligando as duas — o casamento por `number` na fase pai
         * é o mecanismo canônico do backend (Module.php:240-243). Uma
         * chamada por inscrição, cacheada para cliques repetidos.
         */
        async findMainPhaseRegistration(appealRegistration) {
            const appeal_registration_id = appealRegistration?.id;

            if (!appeal_registration_id || !this.appealMainPhaseId) {
                return null;
            }

            if (this.appealMainRegistrations[appeal_registration_id]) {
                return this.appealMainRegistrations[appeal_registration_id];
            }

            const api = new API('registration');

            try {
                const found = await api.find({
                    'opportunity': `EQ(${this.appealMainPhaseId})`,
                    'number': `EQ(${appealRegistration.number})`,
                    '@select': 'id,number',
                    '@permissions': 'view',
                });

                const main_registration = (found || [])[0] || null;

                if (!main_registration) {
                    throw new Error(`inscrição da fase principal não encontrada (number=${appealRegistration.number})`);
                }

                this.appealMainRegistrations[appeal_registration_id] = main_registration;

                return main_registration;
            } catch (error) {
                console.error('opportunity-registrations-table:findMainPhaseRegistration', error);
                this.messages.error(this.text('inscrição da fase principal não encontrada'));

                return null;
            }
        },

        /**
         * R06 (#134) — CA-21: abre o modal de autoaplicação em lote
         * (override 2026-11-18: a seleção saiu da tabela — coluna de
         * seleção quebrava o layout — e vive no modal
         * opportunity-appeal-bulk-auto-apply, aberto por evento global na
         * mesma interface pública do modal de designação). O modal resolve
         * a fase principal a partir do id da fase de recurso (appealContexts).
         */
        openAppealBulkAutoApply() {
            if (!this.appealBulkAutoApplyEnabled) {
                return;
            }

            window.dispatchEvent(new CustomEvent('opportunity-appeal-bulk-auto-apply:open', {
                detail: { phase: { id: this.phase.id } },
            }));
        },

        /**
         * QA (#156/#157 — épico #149) — redesign da coluna: UM botão por
         * inscrição selecionada abre a modal ÚNICA de ações do termo
         * (prorrogar prazo individual / remover prazo individual /
         * dispensar / remover dispensa) pela interface pública documentada
         * no init.php do componente execution-term-actions. O detail carrega
         * o estado atual da linha (prazo individual e dispensa) para a
         * modal abrir preenchida; após cada gravação, a linha/lista é
         * recarregada pelo refresh do slot do entity-table.
         */
        openExecutionTermActions(entity, refresh) {
            if (!this.executionTermEnabled) {
                return;
            }

            window.dispatchEvent(new CustomEvent('execution-term-actions:open', {
                detail: {
                    registration: {
                        id: entity.id,
                        number: entity.number,
                        executionTermDeadline: entity.executionTermDeadline ?? null,
                        executionTermExempt: !!entity.executionTermExempt,
                    },
                    phaseId: this.phase.id,
                    onSaved: () => refresh?.(),
                },
            }));
        },

        /**
         * QA (#156/#157): contexto da fase final (janela global do termo),
         * injetado pelo init do execution-term-actions.
         */
        executionTermContext() {
            return $MAPAS.config.executionTermActions?.contexts?.[this.phase.id] ?? null;
        },

        /**
         * QA (#156/#157): prazo VIGENTE da inscrição — o individual
         * (executionTermDeadline) prevalece sobre o global da fase
         * (windowClose do contexto) — mesma regra de Term::deadline().
         */
        executionTermEffectiveDeadline(entity) {
            return entity.executionTermDeadline || this.executionTermContext()?.windowClose || null;
        },

        /**
         * QA (#156/#157): rótulo do botão = prazo vigente formatado
         * (data/hora). Inscrição dispensada indica o estado no rótulo.
         */
        executionTermButtonLabel(entity) {
            if (entity.executionTermExempt) {
                return this.text('termo: dispensada');
            }

            const deadline = this.executionTermEffectiveDeadline(entity);

            return deadline ? this.formatExecutionTermDate(deadline) : this.text('Termo de execução');
        },

        /**
         * QA (#156/#157): a COR do botão codifica o status, no padrão da
         * coluna "Editável do proponente" (botão de texto sem borda, cor
         * semântica — _opportunity-registration-table.scss).
         *
         * Retrabalho QA (#156) — a cor neutra/preta NÃO existe para
         * pendência: por default tudo começa pendente, então o botão
         * inicia amarelo — inclusive ANTES da janela abrir (a checagem
         * client-side de windowOpen que rebaixava o draft para neutro foi
         * removida; o backend — Term::status/listData — já devolve 'draft'
         * antes da abertura). Mapeamento:
         * - pendente (draft, sem envio) → amarelo (--open);
         * - perdeu prazo (missed) → vermelho (--missed);
         * - enviado (pending) → verde (--sent);
         * - dispensada → neutro (--exempt) — estado inativo, não
         *   pendência: é o ÚNICO caso neutro remanescente.
         *
         * Status null: o enrich (Term::listData) só devolve null fora da
         * exigência — não selecionada (a coluna nem renderiza o botão) ou
         * dispensada (tratada acima). Numa linha renderizada com exigência
         * ativa, null é falha técnica (enrich não rodou / chave perdida no
         * pipeline): o fallback é o amarelo de pendente, nunca o neutro —
         * linha selecionada com exigência ativa não fica preta. O neutro
         * sem modificador só resta como fallback defensivo quando NÃO há
         * contexto de exigência ativa (a coluna sequer deveria renderizar).
         */
        executionTermButtonClass(entity) {
            if (entity.executionTermExempt) {
                return 'opportunity-registration-table__execution-term-button--exempt';
            }

            const status = entity.executionTermStatus;

            if (status === 'pending') {
                return 'opportunity-registration-table__execution-term-button--sent';
            }

            if (status === 'missed') {
                return 'opportunity-registration-table__execution-term-button--missed';
            }

            if (status === 'draft') {
                return 'opportunity-registration-table__execution-term-button--open';
            }

            // Fallback técnico (status null — ver docblock): com exigência
            // ativa a linha selecionada está pendente por definição.
            return this.executionTermContext()
                ? 'opportunity-registration-table__execution-term-button--open'
                : '';
        },

        /**
         * QA (#156/#157): ícone do botão, acompanhando a cor semântica
         * (mesmo vocabulário da coluna "Editável do proponente").
         */
        executionTermButtonIcon(entity) {
            if (entity.executionTermExempt) {
                return 'check';
            }

            const status = entity.executionTermStatus;

            if (status === 'pending') {
                return 'circle-checked';
            }

            if (status === 'missed') {
                return 'exclamation';
            }

            return 'clock';
        },

        /**
         * T4 (#157): formata o prazo vigente da linha (rótulo do botão da
         * coluna — QA #156/#157) — o valor pode chegar como McDate
         * (populate do SDK) ou string crua (contexto do init).
         */
        formatExecutionTermDate(value) {
            if (!value) {
                return '';
            }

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
         * T3 (#156) — RF-A33: URL do download em lote (ZIP) dos termos da
         * fase final (GET_executionTermsZip do controller executionTerm;
         * @control rechecado no servidor).
         */
        executionTermsZipUrl() {
            return Utils.createUrl('executionTerm', 'executionTermsZip', { id: this.phase.id });
        },
    }
});
