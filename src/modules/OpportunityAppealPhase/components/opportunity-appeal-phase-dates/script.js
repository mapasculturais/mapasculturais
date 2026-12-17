app.component('opportunity-appeal-phase-dates', {
    template: $TEMPLATES['opportunity-appeal-phase-dates'],

    emits: ['create', 'remove'],

    props: {
        phase: {
            type: Entity,
            required: true
        },

        phases: {
            type: Array,
            required: true
        },

        busy: {
            type: Boolean,
            default: false
        },
    },

    computed: {
        // Canonical appeal phase reference, the same the owner (opportunity-appeal-phase-config)
        // reads and writes: phase.appealPhase, or phase.opportunity.appealPhase on an evaluation
        // phase. Only an Entity instance is usable by entity-field; anything else counts as absent.
        appealPhase() {
            const appealPhase = this.phase.appealPhase ?? this.phase.opportunity?.appealPhase;
            return appealPhase instanceof Entity ? appealPhase : null;
        },

        firstPhase() {
            return this.phases[0];
        },

        // The creation is not offered in continuous flow: the server refuses it
        canCreate() {
            return !this.appealPhase && !this.firstPhase?.isContinuousFlow;
        },

        fromDateMin() {
            return this.phase.publishTimestamp || this.phase.registrationFrom || this.phase.evaluationMethodConfiguration?.evaluationFrom;
        },

        fromDateMax() {
            return null;
        },

        toDateMin() {
            return this.appealPhase?.registrationFrom || this.appealPhase?.evaluationMethodConfiguration?.evaluationFrom;
        },

        toDateMax() {
            return null;
        },
    },

    methods: {
        // The checkbox mirrors the canonical reference and keeps no state of its own: it is
        // unchecked again right after the click and only shows up as checked once the owner
        // fills in the reference, so a failed creation does not leave it marked.
        requestCreate(event) {
            event.target.checked = false;
            this.$emit('create');
        },
    }
});
