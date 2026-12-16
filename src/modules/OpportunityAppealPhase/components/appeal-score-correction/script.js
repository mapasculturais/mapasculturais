app.component('appeal-score-correction', {
    template: $TEMPLATES['appeal-score-correction'],

    props: {
        configuration: { type: Object, required: true },
        corrections: { type: Object, required: true },
        editable: { type: Boolean, required: true },
    },

    methods: {
        grade(evaluation, criterion) {
            return this.corrections[evaluation.id]?.[criterion.id] ?? evaluation.grades[criterion.id];
        },

        updateGrade(evaluation, criterion, value) {
            const changes = this.corrections[evaluation.id] ?? {};
            if (value !== '' && Number(value) === Number(evaluation.grades[criterion.id])) {
                delete changes[criterion.id];
            } else {
                changes[criterion.id] = value;
            }

            if (Object.keys(changes).length) {
                this.corrections[evaluation.id] = changes;
            } else {
                delete this.corrections[evaluation.id];
            }
        },

        total(evaluation) {
            let total = 0;
            for (const criterion of this.configuration.criteria) {
                const grade = this.grade(evaluation, criterion);
                if (grade === '' || grade == null || Number(grade) < criterion.min || Number(grade) > criterion.max ||
                    (criterion.scoreOptions && !criterion.scoreOptions.includes(Number(grade)))) {
                    return '–';
                }
                total += Number(grade) * criterion.weight;
            }
            return new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 }).format(total);
        },
    },
});
