app.component('opportunity-results-table', {
    template: $TEMPLATES['opportunity-results-table'],

    data() {
        return {
            visibleColumns: $MAPAS.config.opportunityResultsTable.visibleColumns,
            columns: $MAPAS.config.opportunityResultsTable.columns,
        };
    },

    computed: {
        lastPhase() {
            // Phases after the final publication (e.g. receipt) make
            // opportunityPhases[length - 1] not be the isLastPhase item.
            const phases = $MAPAS.opportunityPhases || [];
            return phases.find((phase) => phase && phase.isLastPhase);
        }
    },
});
