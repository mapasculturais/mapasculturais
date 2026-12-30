app.component('entity-field', {
    template: $TEMPLATES['entity-field'],
    emits: ['change', 'save'],

    setup(props) {
        const propId = Vue.useId();
        const text = Utils.getTexts('entity-field');
        return { propId, text };
    },

    data() {         
        let description, 
            value = this.entity[this.prop];

        description = this.entity.$PROPERTIES[this.prop] || {};
        
        if (description.type == 'array' && !(value instanceof Array)) {
            if (!value) {
                value = [];
            } else {
                value = [value];
            }
        }
        
        // Garantir que custom-table é sempre um array
        if (description.registrationFieldConfiguration?.fieldType === 'custom-table') {
            if (typeof value === 'string') {
                try {
                    value = JSON.parse(value);
                } catch(e) {
                    value = [];
                }
            }
            if (!Array.isArray(value)) {
                value = [];
            }
            this.entity[this.prop] = value;
        }
        
        let isAdmin = function() {
            let result = false;
            $MAPAS.currentUserRoles.forEach(function(item){
                if(item.toLowerCase().match('admin')){
                    result = true;
                    return;
                }
            })

            return result;
        }

        if(this.entity.__objectType === "agent" && this.prop === "type" && !isAdmin()){
            
            var typeOptions = {};
            var optionsOrder = [];
            Object.keys(description.options).forEach(function(item, index){
                if(item != 1){
                    typeOptions[index] = description.options[item];
                    optionsOrder.push(parseInt(index));
                }
            });
            description.options = typeOptions;
            description.optionsOrder = optionsOrder;
        }

        let fieldType = this.type || description.field_type || description.type;

        if(this.type == 'textarea' || (description.type == 'text' && description.field_type === undefined)) {
            fieldType = 'textarea';
        }

        // Tratamento especial para campos de galeria/vídeos/downloads
        if(description.registrationFieldConfiguration?.config?.entityField) {
            const entityField = description.registrationFieldConfiguration.config.entityField;
            if(entityField === '@gallery') {
                fieldType = 'gallery';
            } else if(entityField === '@videos') {
                fieldType = 'videos';
            } else if(entityField === '@downloads') {
                fieldType = 'downloads';
            }
        }

        if (!description.min) {
            description.min = 0;
        }

        /**
         * Aqui podemos passar alguns itens que eventualmente não queremos que sejam listados em alguma tela
         */
        if (this.entity.removeOptions && description.options) {
            const removedOptions = [];
            const { removeOptions } = this.entity;
        
            description.options = Object.fromEntries(
                Object.entries(description.options).filter(([key, value]) => {
                    const optionFound = removeOptions.includes(value);
                    if (optionFound) {
                        removedOptions.push(parseInt(key));
                    }

                    return !optionFound;
                })
            );
        
            description.optionsOrder = Array.isArray(description.optionsOrder)
                ? description.optionsOrder.filter(key => !removedOptions.includes(key))
                : Object.values(description.optionsOrder).filter(item => !removedOptions.includes(item));
        }

        return {
            __timeout: null,
            description: description,
            fieldType,
            currencyValue: this.entity[this.prop],
            readonly: false,
            selectedOptions: [],
        }
    },

    props: {
        entity: {
            type: Entity,
            required: true
        },
        prop: {
            type: String,
            required: true
        },
        label: {
            type: String,
            default: null
        },
        placeholder: {
            type: String
        },
        type: {
            type: String,
            default: null
        },
        hideLabel: {
            type: Boolean,
            default: false
        },
        hideDescription: {
            type: Boolean,
            default: false
        },
        hideRequired: {
            type: Boolean,
            default: false
        },
        // Issue #32: sobrescreve, quando informado (true/false), a marcação de
        // obrigatório vinda da descrição da propriedade (description.required).
        // null (default) mantém o comportamento atual baseado na descrição.
        required: {
            type: Boolean,
            default: null
        },
        debounce: {
            type: Number,
            default: 0
        },
        classes: {
            type: [String, Array, Object],
            required: false
        },
        min: {
            type: [ Number, String, Date ],
            default: null
        },
        max: {
            type: [ Number, String, Date ],
            default: null
        },

        maxLength: {
            type: Number,
            default: null
        },

        fieldDescription: {
            type: String,
            default: null
        },
        autosave: {
            type: Number,
        },
        disabled: {
            type: Boolean,
            default: false
        },
        mask: {
            type: String,
            default: null,
        },

        maxOptions: {
            type: Number,
            default: 0
        },

        descriptionFirst: {
            type: Boolean,
            default: false
        },

        editable: {
            type: Boolean,
            default: false
        },

        preserveOrder: {
            type: Boolean,
            default: false
        },
        registrationFieldConfiguration: {
            type: Object,
            default: null
        },
        titleModal: {
            type: String,
            required: false,
            default: 'Anexar'
        },
        groupName: {
            type: String,
            required: false,
        },
        icon: {
            type: String,
            default: '',
        }
    },

    created() {
        this.isReadonly();

        window.addEventListener(
            "entitySave",
            this.isReadonly
        );

        if (this.isMultiSelect()) {
            if (!this.entity[this.prop]) {
                this.entity[this.prop] = [];
            } else if (typeof this.entity[this.prop] !== 'object') {
                this.entity[this.prop] = this.entity[this.prop].split(';');
            }
            
            this.selectedOptions[this.prop] = [...this.entity[this.prop]];
        }

        // Inicializar dados da tabela customizável
        if (this.is('custom-table')) {
            if (!this.entity[this.prop]) {
                this.entity[this.prop] = [];
            } else if (!Array.isArray(this.entity[this.prop])) {
                // Se não for array, tentar fazer parse
                if (typeof this.entity[this.prop] === 'string') {
                    try {
                        this.entity[this.prop] = JSON.parse(this.entity[this.prop]);
                    } catch(e) {
                        this.entity[this.prop] = [];
                    }
                } else {
                    this.entity[this.prop] = [];
                }
            }
            
            // Remover linhas que não são objetos válidos (arrays vazios, null, etc)
            this.entity[this.prop] = this.entity[this.prop].filter(row => {
                return row && typeof row === 'object' && !Array.isArray(row);
            });
            
            // Adicionar linhas mínimas se necessário
            const minRows = this.description.registrationFieldConfiguration?.config?.minRows || 0;
            while (this.entity[this.prop].length < minRows) {
                this.entity[this.prop].push({});
            }
        }
    },

    mounted() {
        if(this.is('textarea')) {
            this.$refs.textarea.style.height = "auto";
            this.$refs.textarea.style.height = (this.$refs.textarea.scrollHeight +10) + "px";
        }
    },

    beforeUnmount() {
        // Detach the global "entitySave" listener registered in created().
        // Fields are destroyed and re-created on tab switch / collapsible toggle,
        // so without this the stale listeners would pile up on window.
        window.removeEventListener(
            "entitySave",
            this.isReadonly
        );
    },

    computed: {
        fieldMasks() {
            return $MAPAS.config.fieldMasks;
        },
        hasErrors() {
            const bag = this.entity.__validationErrors;
            const errors = (bag && typeof bag === 'object' && !Array.isArray(bag))
                ? (bag[this.prop] || [])
                : [];

            // Para campos @location, deixamos a sinalização visual por conta
            // do componente de endereço, que destaca apenas os subcampos faltando.
            if (errors.length > 0 && this.is('location')) {
                return false;
            }

            return errors.length > 0;
        },
        errors() {
            const bag = this.entity.__validationErrors;
            if (!bag || typeof bag !== 'object' || Array.isArray(bag)) {
                return undefined;
            }
            return bag[this.prop];
        },
        value() {
            if (this.is('file')) {
                return this.fileEntity?.files?.[this.resolvedGroupName]
                    || this.entity[this.prop]?.id
                    || this.entity[this.prop];
            }

            return this.entity[this.prop]?.id ?? this.entity[this.prop];
        },
        tableData() {
            if (this.is('custom-table')) {
                return this.entity[this.prop] || [];
            }
            return [];
        },
        entitiesFildTypes() {
            return ['agent-owner-field', 'agent-collective-field']
        },
        fileGroupTypes() {
            return ['@gallery', '@downloads']
        },
        metaListTypes() {
            return ['@videos', '@links']
        },
        isFileGroup() {
            let registrationFieldConfiguration = this.description.registrationFieldConfiguration;
            if(registrationFieldConfiguration?.config?.entityField) {
                return this.fileGroupTypes().includes(registrationFieldConfiguration.config.entityField);
            }
            return false;
        },
        isMetaList() {
            let registrationFieldConfiguration = this.description.registrationFieldConfiguration;
            if(registrationFieldConfiguration?.config?.entityField) {
                return this.metaListTypes().includes(registrationFieldConfiguration.config.entityField);
            }
            return false;
        },
        registrationFieldConfig() {
            return this.registrationFieldConfiguration
                || this.description?.registrationFieldConfiguration
                || null;
        },
        /**
         * Anexos type=file do agente vivem em Agent.files[file_group], não na inscrição.
         * No formulário de inscrição, entity-file deve apontar para o owner/coletivo.
         */
        fileEntity() {
            if (!this.is('file') || this.entity.__objectType !== 'registration') {
                return this.entity;
            }

            const fieldType = this.registrationFieldConfig?.fieldType;
            if (fieldType === 'agent-owner-field') {
                return this.entity.owner || this.entity;
            }

            if (fieldType === 'agent-collective-field') {
                const collective = this.entity.relatedAgents?.coletivo?.[0]
                    || this.entity.agentRelations?.coletivo?.[0]?.agent;

                return collective || this.entity;
            }

            return this.entity;
        },
        /**
         * Resolve o FileGroup do anexo (ex.: docs-cpf) a partir do prop, da config
         * do campo @ ou da descrição do metadado no Agent.
         */
        resolvedGroupName() {
            if (this.groupName) {
                return this.groupName;
            }

            if (this.description?.file_group) {
                return this.description.file_group;
            }

            const entityField = this.registrationFieldConfig?.config?.entityField;
            const agentField = entityField || (this.entity.__objectType === 'agent' ? this.prop : null);
            const agentDescription = agentField ? ($DESCRIPTIONS.agent?.[agentField] || null) : null;

            return agentDescription?.file_group || this.groupName;
        },
    },
    
    methods: {
        isRadioChecked(value, optionValue) {
            if(value == optionValue) {
                return true;
            }

            if(value == null && this.description?.default) {
                return optionValue == this.description?.default;
            }
            
            return false;            
        },
        propExists(){
            return !! this.entity.$PROPERTIES[this.prop];
        },

        change(event, now) {
            clearTimeout(this.__timeout);
            const currentValue = this.entity[this.prop];
            let oldValue = (currentValue === null || currentValue === undefined || currentValue === '')
                ? null
                : JSON.parse(JSON.stringify(currentValue));
            
            this.__timeout = setTimeout(() => {
               if(this.is('date') || this.is('datetime') || this.is('time')) {
                    if(event) {
                        this.entity[this.prop] = new McDate(event);
                    } else {
                        this.entity[this.prop] = '';
                    }

                    this.$emit('change', {entity: this.entity, prop: this.prop, oldValue: oldValue, newValue: event});
                } else if(this.is('currency')) {
                    this.entity[this.prop] = this.currencyValue;
                    this.$emit('change', {entity: this.entity, prop: this.prop, oldValue: oldValue, newValue: event.target.checked});
                } else if(this.is('checkbox')) {
                    this.entity[this.prop] = event.target.checked;
                    this.$emit('change', {entity: this.entity, prop: this.prop, oldValue: oldValue, newValue: event.target.checked});
                } else if (this.is("bankFields")) {
                    let fieldEmpty = false;

                    if(this.description.required){
                        Object.keys(event).forEach(field => {
                            if(!event[field]){
                                fieldEmpty = true;
                            }
                        });
                    }

                    if(!fieldEmpty){
                        this.entity.__validationErrors = {};
                        this.entity[this.prop] = event;

                        this.$emit('change', {entity: this.entity, prop: this.prop, oldValue: oldValue, newValue: event});
                    }else {
                        this.entity.__validationErrors = {
                            ...this.entity.__validationErrors,
                            [this.prop]:  ['Os dados bancarios são obrigatorios'],
                        }
                    }
                    
                } else if (this.is('multiselect') || this.is('checklist')) {
                    if (this.entity[this.prop] === '' || !this.entity[this.prop]) {
                        this.entity[this.prop] = []
                    } else if (typeof this.entity[this.prop] !== 'object') {
                        this.entity[this.prop] = this.entity[this.prop].split(";");
                    }

                    let value = event.target ? event.target.value : event; 
                    let index = this.entity[this.prop].indexOf(value);

                    if(value == "@NA") {
                        if (index < 0) {
                            this.entity[this.prop] = ["@NA"];
                        } else {
                            this.entity[this.prop].splice(index, 1);
                        }
                    } else {
                        const ndIndex = this.entity[this.prop].indexOf("@NA");

                        if (ndIndex >= 0) {
                            this.entity[this.prop].splice(ndIndex, 1);
                        }

                        if (index >= 0) {
                            this.entity[this.prop].splice(index, 1);
                        } else {
                            if(!this.isMultiSelect() && !this.maxOptions || this.entity[this.prop].length < this.maxOptions) {
                                this.entity[this.prop].push(value)
                            } else {
                                this.entity[this.prop].push(value)
                            }
                        }
                    }

                    this.$emit('change', {entity: this.entity, prop: this.prop, oldValue: oldValue, newValue: value});
                } else if(this.is('links')) { 
                    this.entity[this.prop] = event; 

                    this.$emit('change', {entity: this.entity, prop: this.prop, oldValue: oldValue, newValue: event});
                } else if(this.is('municipio')) {
                    this.entity[this.prop] = event; 

                    this.$emit('change', {entity: this.entity, prop: this.prop, oldValue: oldValue, newValue: event});
                } else {
                    this.entity[this.prop] = event.target.value;
                    this.$emit('change', {entity: this.entity, prop: this.prop, oldValue: oldValue, newValue: event.target.value});
                }

                if (this.autosave && (now || JSON.stringify(this.entity[this.prop]) != JSON.stringify(oldValue))) {
                    this.entity.save(this.autosave).then(() => {
                        this.$emit('save', this.entity);
                    });
                }

            }, this.debounce);


            if(this.is('textarea') && event.target) {
                event.target.style.height = "auto";
                event.target.style.height = (event.target.scrollHeight + 20) + "px";
            }
        },

        is(type) {
            if (type == 'location') {
                let fieldConfig = this.description.registrationFieldConfiguration?.config;
                return fieldConfig?.entityField == '@location';
            }
            if (type == 'gallery') {
                let fieldConfig = this.description.registrationFieldConfiguration?.config;
                return fieldConfig?.entityField == '@gallery';
            }
            if (type == 'videos') {
                let fieldConfig = this.description.registrationFieldConfiguration?.config;
                return fieldConfig?.entityField == '@videos';
            }
            if (type == 'downloads') {
                let fieldConfig = this.description.registrationFieldConfiguration?.config;
                return fieldConfig?.entityField == '@downloads';
            }
            return this.fieldType == type;
        },

        isMultiSelect() {
            let registrationFieldConfiguration = this.description.registrationFieldConfiguration
            
            if (this.is('multiselect')) {
                if(registrationFieldConfiguration?.fieldType && this.entitiesFildTypes.includes(registrationFieldConfiguration?.fieldType)) {
                    const config = registrationFieldConfiguration?.config;
                    return (config?.viewMode === 'tag') || (!config?.viewMode && this.description.optionsOrder?.length > 15);
                } else {
                    return true;
                }
            } else if (this.is('checklist')) {
                const config = registrationFieldConfiguration?.config;
                return (config?.viewMode === 'tag') || (!config?.viewMode && this.description.optionsOrder?.length > 15);
            } else {
                return false;
            }
        },

        isReadonly() {
            const userPermission = this.entity.currentUserPermissions?.modifyReadonlyData;
            const lockedFieldSeals = this.entity.__lockedFieldSeals;
            const fieldSealStatuses = this.entity.__fieldSealStatuses || {};
            const hasUnlockedSealStatus = (fieldSealStatuses[this.prop] || []).some((seal) => seal?.isUnlocked);

            if(this.entity.__objectType == "registration") {
                const editableFields = this.entity.editableFields || [];
                const allowedFields = this.entity.allowedFields;

                // Metadados da abertura de edição pelo gestor — nunca entram em
                // editableFields (só field_*/rfc_*/etc.). Sem esta exceção, o modal
                // "Configurar campos editáveis" trava a data limite assim que há
                // campos selecionados e impede reabrir prazo perdido.
                const fieldEditConfigProps = ['editableUntil', 'editableFields', 'editSentTimestamp'];
                const isFieldEditConfigProp = fieldEditConfigProps.includes(this.prop);

                // Se estamos no modo suporte (allowedFields definido), marca como readonly
                // campos que estão em allowedFields mas não em editableFields
                if (!isFieldEditConfigProp) {
                    if (Array.isArray(allowedFields) && allowedFields.length > 0) {
                        if (allowedFields.includes(this.prop) && !editableFields.includes(this.prop) && !userPermission) {
                            this.readonly = true;
                            return this.readonly;
                        }
                    } else if(editableFields.length > 0 && !editableFields.includes(this.prop) && !userPermission) {
                        this.readonly = true;
                        return this.readonly;
                    }
                }
            }

            if(this.entity.__objectType == "registration" && this.description.registrationFieldConfiguration) {
                const registrationConfig = this.description.registrationFieldConfiguration;
                
                if(registrationConfig.fieldType == 'agent-owner-field' && registrationConfig.config?.entityField) {
                    const agentFieldName = registrationConfig.config.entityField;
                    
                    if($DESCRIPTIONS.agent && $DESCRIPTIONS.agent[agentFieldName]) {
                        const agentDescription = $DESCRIPTIONS.agent[agentFieldName];
                        
                        if(agentDescription.readonly) {
                            this.readonly = !hasUnlockedSealStatus && !(userPermission || !this.value);
                            return this.readonly;
                        }
                    }
                }
            }

            if(this.description.readonly) {
                this.readonly = !hasUnlockedSealStatus && !(userPermission || !this.value);
            }

            if(!hasUnlockedSealStatus && lockedFieldSeals && lockedFieldSeals[this.prop]) {
                this.readonly = true;
            }

            const lockedFields = this.entity.__lockedFields || [];

            if(!hasUnlockedSealStatus && lockedFields.includes(this.prop)) {
                this.readonly = true;
            }

            return this.readonly;
        },

        validateTableCell(row, columnIndex, column) {
            const value = row[`col${columnIndex}`];
            
            // Campo obrigatório vazio — inválido
            if (column.required === 'true') {
                if (value === null || value === undefined || value === '') {
                    return false;
                }
            }

            // Se vazio e não obrigatório — válido
            if (value === null || value === undefined || value === '') {
                return true;
            }

            // Validação de formato por tipo (feedback visual na célula)
            switch (column.type) {
                case 'cpf': {
                    const digits = String(value).replace(/\D/g, '');
                    if (digits.length !== 11 || /^(\d)\1+$/.test(digits)) return false;
                    let sum = 0;
                    for (let i = 0; i < 9; i++) sum += parseInt(digits[i]) * (10 - i);
                    let r = (sum * 10) % 11;
                    if (r === 10 || r === 11) r = 0;
                    if (r !== parseInt(digits[9])) return false;
                    sum = 0;
                    for (let i = 0; i < 10; i++) sum += parseInt(digits[i]) * (11 - i);
                    r = (sum * 10) % 11;
                    if (r === 10 || r === 11) r = 0;
                    return r === parseInt(digits[10]);
                }
                case 'email':
                    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value));
                case 'number':
                    return !isNaN(Number(value)) && String(value).trim() !== '';
            }

            return true;
        },

        getCellValidationClass(row, columnIndex, column) {
            const value = row[`col${columnIndex}`];
            
            // Não mostrar erro em campos vazios não obrigatórios
            if (!value && column.required !== 'true') {
                return '';
            }
            
            const isValid = this.validateTableCell(row, columnIndex, column);
            return isValid ? '' : 'invalid-cell';
        },

        validateCustomTable() {
            // Validação básica apenas de campos obrigatórios
            // Backend faz validações de formato (CPF, email, número)
            if (!this.is('custom-table')) return true;
            
            const tableData = this.entity[this.prop];
            const columns = this.description.registrationFieldConfiguration?.config?.columns || [];
            
            if (!Array.isArray(tableData) || tableData.length === 0) {
                return true;
            }
            
            for (let rowIndex = 0; rowIndex < tableData.length; rowIndex++) {
                const row = tableData[rowIndex];
                
                for (let colIndex = 0; colIndex < columns.length; colIndex++) {
                    const column = columns[colIndex];
                    const value = row[`col${colIndex}`];
                    
                    // Verificar apenas campo obrigatório vazio
                    if (column.required === 'true') {
                        if (value === null || value === undefined || value === '') {
                            const messages = useMessages();
                            const errorMessage = this.text('Campo obrigatório não preenchido')
                                .replace('{{columnName}}', column.name)
                                .replace('{{rowNumber}}', rowIndex + 1);
                            messages.error(errorMessage);
                            return false;
                        }
                    }
                }
            }
            
            return true;
        },

        addRow() {
            if (this.is('custom-table')) {
                // Garantir que é um array
                if (!Array.isArray(this.entity[this.prop])) {
                    this.entity[this.prop] = [];
                }
                
                const maxRows = this.description.registrationFieldConfiguration?.config?.maxRows;
                
                if (!maxRows || maxRows <= 0 || this.entity[this.prop].length < maxRows) {
                    this.entity[this.prop].push({});
                    this.updateTableData();
                }
            }
        },

        removeRow(index) {
            if (this.is('custom-table')) {
                // Garantir que é um array
                if (!Array.isArray(this.entity[this.prop])) {
                    this.entity[this.prop] = [];
                    return;
                }
                
                const minRows = this.description.registrationFieldConfiguration?.config?.minRows || 0;
                
                if (this.entity[this.prop].length > minRows) {
                    this.entity[this.prop].splice(index, 1);
                    this.updateTableData();
                }
            }
        },

        updateTableData() {
            if (this.is('custom-table')) {
                // Cancelar save anterior
                if (this._saveTimeout) {
                    clearTimeout(this._saveTimeout);
                }
                
                // Aguardar 2 segundos antes de salvar (debounce)
                this._saveTimeout = setTimeout(() => {
                    // Validar dados antes de salvar
                    if (!this.validateCustomTable()) {
                        this._saveTimeout = null;
                        return; // Não salva se houver erros de validação
                    }
                    
                    // Obter configuração de colunas para processar tipos
                    const columns = this.description.registrationFieldConfiguration?.config?.columns || [];
                    
                    // CRÍTICO: Criar uma cópia SIMPLES do array, sem Proxy
                    const plainData = this.entity[this.prop]
                        .filter(row => row && typeof row === 'object' && !Array.isArray(row))
                        .map(row => {
                            const plainRow = {};
                            for (const key in row) {
                                if (key.substring(0, 2) !== '$$') {
                                    let value = row[key];
                                    
                                    // Processar campos numéricos: converter string vazia para null
                                    if (key.startsWith('col')) {
                                        const colIndexMatch = key.match(/^col(\d+)$/);
                                        if (colIndexMatch) {
                                            const colIndex = parseInt(colIndexMatch[1]);
                                            const column = columns[colIndex];
                                            
                                            if (column && column.type === 'number') {
                                                // Converter para número ou null se vazio
                                                if (value === '' || value === null || value === undefined) {
                                                    value = null;
                                                } else {
                                                    const numValue = Number(value);
                                                    value = isNaN(numValue) ? null : numValue;
                                                }
                                            }
                                        }
                                    }
                                    
                                    plainRow[key] = value;
                                }
                            }
                            return plainRow;
                        });
                    
                    // Substituir por objetos simples
                    this.entity[this.prop] = plainData;
                    
                    // CRÍTICO: Forçar __originalValues para [] para garantir que data(true) envie tudo
                    if (!this.entity.__originalValues) {
                        this.entity.__originalValues = {};
                    }
                    this.entity.__originalValues[this.prop] = [];
                    
                    // Garantir que o campo seja marcado como modificado
                    if (!this.entity.__changedKeys) {
                        this.entity.__changedKeys = [];
                    }
                    if (!this.entity.__changedKeys.includes(this.prop)) {
                        this.entity.__changedKeys.push(this.prop);
                    }
                    
                    // Salvar (erros 400 são esperados durante preenchimento parcial)
                    // Snapshot do erro anterior: pode ter sido gerado por validação explícita ("Validar")
                    const previousFieldError = this.entity.__validationErrors?.[this.prop];
                    this.entity.save().then(() => {
                        this._customTableSaveTimeout = null;
                    }).catch(() => {
                        this._customTableSaveTimeout = null;
                        // Auto-save não deve sobrescrever o estado de validação explícita.
                        // Restaura o erro anterior (ou remove se não havia nenhum).
                        if (this.entity.__validationErrors) {
                            if (previousFieldError !== undefined) {
                                this.entity.__validationErrors[this.prop] = previousFieldError;
                            } else {
                                delete this.entity.__validationErrors[this.prop];
                            }
                        }
                    });
                }, 2000);
            }
        }
    },
});