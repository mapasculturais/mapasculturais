app.component('opportunity-phase-config-results' , {
    template: $TEMPLATES['opportunity-phase-config-results'],

    setup() {
        const text = Utils.getTexts('opportunity-phase-config-results');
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

    computed: {
        firstPhase() {
            return this.phases[0];
        },

        seals() {
            return $MAPAS.config?.opportunityPhaseConfigResults?.seals;
        },
    },

    data() {
        return {
            // set while the appeal phase is being created or removed by the appeal config component
            appealBusy: false,
        }
    },

    methods: {
        // The dates block only emits the intent: the appeal phase logic (and the canonical
        // reference it updates) belongs to the opportunity-appeal-phase-config in the phase body.
        async createAppeal() {
            this.appealBusy = true;
            try {
                await this.$refs.appealConfig?.createAppealPhase();
            } finally {
                this.appealBusy = false;
            }
        },

        async removeAppeal() {
            this.appealBusy = true;
            try {
                await this.$refs.appealConfig?.deleteAppealPhase();
            } finally {
                this.appealBusy = false;
            }
        },
    }
});