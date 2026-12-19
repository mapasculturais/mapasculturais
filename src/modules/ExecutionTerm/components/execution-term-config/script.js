app.component('execution-term-config', {
    template: $TEMPLATES['execution-term-config'],

    setup() {
        const text = Utils.getTexts('execution-term-config');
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
    },

    data() {
        return {
            required: !!this.phase.executionTermRequired,
        };
    },

    computed: {
        requiredError() {
            const errors = this.phase.__validationErrors?.executionTermRequired || [];
            return errors[0] || null;
        },
    },

    methods: {
        enableRequirement() {
            this.required = true;
            this.phase.executionTermRequired = true;

            // Com a janela incompleta o servidor rejeita o save (validação
            // por campo); o erro é exibido junto ao toggle e os campos
            // continuam visíveis para o preenchimento.
            this.phase.save().catch(() => {});
        },

        disableRequirement() {
            this.required = false;

            this.phase.executionTermRequired = false;
            this.phase.executionTermWindowOpen = null;
            this.phase.executionTermWindowClose = null;
            this.phase.executionTermBlocksProgression = false;

            const modelFile = this.phase.files?.executionTermModel;
            const removal = modelFile ? modelFile.delete() : Promise.resolve();

            removal.finally(() => {
                this.phase.save().catch(() => {});
            });
        },
    },
});
