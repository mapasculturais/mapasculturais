app.component('entity-field-datepicker', {
    template: $TEMPLATES['entity-field-datepicker'],
    emits: ['change'],

    setup() {
        // os textos estão localizados no arquivo texts.php deste componente
        const text = Utils.getTexts('entity-field-datepicker');
        return { text };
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

        fieldType: {
            type: String,
            required: true
        },
        minDate: {
            type: [String, Date],
            default: null
        },
        maxDate: {
            type: [String, Date],
            default: null
        },
        propId: {
            type: String,
            default: ''
        }
    },

    watch: {
        model: {
            handler(value) {
                if (value) {
                    this.entity[this.prop] = new McDate(value);
                }
            }
        },

        modelDate: {
            handler(value) {
                if (value) {
                    this.dateInput = this.modelDate ? new McDate(this.modelDate).date('2-digit year') : '';
                    this.updateDateTime();
                }
            }
        },

        modelTime: {
            handler(value) {
                if (value) {
                    this.timeInput = this.modelTime ? `${this.modelTime.hours.toString().padStart(2, '0')}:${this.modelTime.minutes.toString().padStart(2, '0')}` : '';
                    this.updateDateTime();
                }
            }
        },

        dateInput(value) {
            if (!this.isDateInputFocused && value && value.length === 10) {
                this.inputValue('date');
            }
        },

        timeInput(value) {
            if (!this.isTimeInputFocused && value && value.length === 5) {
                this.inputValue('time');
            }
        }
    },

    mounted() {
        this.initializeModels();

        this.$watch(() => this.entity[this.prop], (newValue, oldValue) => {
            if (!oldValue) {
                this.initializeModels();

            }
        });
    },

    data() {
        return {
            model: '',
            modelDate: '',
            modelTime: '',
            timeInput: '',
            dateInput: '',
            isDateInputFocused: false,
            isTimeInputFocused: false,
            locale: $MAPAS.config.locale,
            dayNames: this.getDayNames($MAPAS.config.locale),
            dateTextInputOptions: { 'format': 'dd/MM/yyyy' },
            timeTextInputOptions: { 'format': 'HH:mm' },
        };
    },

    computed: {
        hasErrors() {
            let errors = this.entity.__validationErrors[this.prop] || [];
            if (errors.length > 0) {
                return true;
            } else {
                return false;
            }
        },
        errors() {
            return this.entity.__validationErrors[this.prop];
        },
        value() {
            return this.entity[this.prop]?.id ?? this.entity[this.prop];
        },
    },

    methods: {
        // Abreviações dos dias da semana (começando no domingo, weekStart = 0) no idioma da instalação
        getDayNames(locale) {
            try {
                const formatter = new Intl.DateTimeFormat(locale, { weekday: 'short' });
                // 07/01/2024 foi um domingo
                return [0, 1, 2, 3, 4, 5, 6].map((i) => {
                    const name = formatter.format(new Date(2024, 0, 7 + i)).replace('.', '');
                    return name.charAt(0).toUpperCase() + name.slice(1);
                });
            } catch (e) {
                return ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sab'];
            }
        },

        is(val) {
            return val === this.fieldType;
        },

        onChange(event, onInput) {
            if (event instanceof InputEvent) {
                setTimeout(() => onInput(event), 50);
            }
        },

        dateFormat() {
            let mcdate = this.normalizeMcDate(this.entity[this.prop]);
            if (mcdate == null || mcdate == '') {
                return '';
            }
            return mcdate ? mcdate.date('2-digit year') : '';
        },

        timeFormat() {
            let mcdate = this.normalizeMcDate(this.entity[this.prop]);
            return mcdate ? mcdate?.time('full') : '';
        },

        change(val) {
            this.entity.__validationErrors[this.prop] = [];
            if (this.maxDate && val > this.maxDate) {
                this.entity.__validationErrors[this.prop].push(this.text('Data acima do permitido'));
            }
            if (this.minDate && val < this.minDate) {
                this.entity.__validationErrors[this.prop].push(this.text('Data abaixo do permitido'));
            }
            this.$emit('change', val);
        },

        onDateChange(value) {
            this.modelDate = value;
            this.updateDateTime();
            this.change(this.modelDate);
        },

        onTimeChange(value) {
            this.modelTime = value;
            this.updateDateTime();
        },

        onDateInput() {
            if (this.modelDate && this.modelTime) {
                let datetime = new McDate(this.modelDate)._date;

                datetime.setHours(this.modelTime.hours);
                datetime.setMinutes(this.modelTime.minutes);

                this.change(datetime);
                this.$emit('change', datetime);
            }
        },

        handleBlur(type) {
            if (type === 'date' && this.dateInput?.length === 10) {
                const [day, month, year] = this.dateInput.split('/');
                if (day && month && year) {
                    this.modelDate = new McDate(`${year}-${month}-${day}`)._date;

                    // Verifica se modelTime está definido, se não, define com a hora atual
                    if (!this.modelTime) {
                        this.modelTime = {
                            hours: new Date().getHours(),
                            minutes: new Date().getMinutes(),
                            seconds: 0
                        };
                    }

                    this.updateDateTime();
                }
            } else if (type === 'time' && this.timeInput?.length === 5) {
                const [hours, minutes] = this.timeInput.split(':');
                if (hours && minutes) {
                    this.modelTime = {
                        hours: parseInt(hours, 10),
                        minutes: parseInt(minutes, 10),
                        seconds: 0
                    };
                    this.updateDateTime();
                }
            }

            if (type === 'date') {
                this.inputValue('date');
            } else if (type === 'time') {
                this.inputValue('time');
            }
        },

        inputValue(type) {
            if (!this.dateInput) {
                this.modelTime = '';
                this.modelDate = '';
                this.dateInput = '';
                this.timeInput = '';
            } else {
                if (type === 'date' && this.dateInput.length === 10) {
                    const [day, month, year] = this.dateInput.split('/');
                    this.modelDate = new McDate(`${year}-${month}-${day}`)._date;
                } else if (type === 'time' && this.timeInput.length === 5) {
                    const [hours, minutes] = this.timeInput.split(':');
                    this.modelTime = {
                        hours: parseInt(hours, 10),
                        minutes: parseInt(minutes, 10),
                        seconds: 0
                    };
                }
            }

            this.updateDateTime();
        },

        updateDateTime() {
            let datetime = this.modelDate ? new McDate(this.modelDate)._date : "";

            if (this.modelDate) {
                if (!this.modelTime) {
                    const now = new Date();
                    this.modelTime = {
                        hours: now.getHours(),
                        minutes: now.getMinutes(),
                        seconds: now.getSeconds()
                    };
                }

                if (datetime) {
                    datetime.setHours(this.modelTime.hours);
                    datetime.setMinutes(this.modelTime.minutes);
                    datetime.setSeconds(this.modelTime.seconds ?? 0);
                }
            }

            this.change(datetime);
            this.$emit('change', datetime);
        },

        normalizeMcDate(value) {
            if (!value) {
                return null;
            }

            if (value instanceof McDate) {
                return value;
            }

            if (value instanceof Date || typeof value === 'string') {
                return new McDate(value);
            }

            if (value?._date) {
                return new McDate(value._date);
            }

            if (value?.date) {
                return new McDate(value.date);
            }

            return null;
        },

        initializeModels() {
            const mcdate = this.normalizeMcDate(this.entity[this.prop]);
            this.entity[this.prop] = mcdate;

            this.model = mcdate?._date;
            this.modelDate = mcdate?._date;
            if (typeof mcdate?.time === 'function' && mcdate.time('full')) {
                let time = mcdate.time('full').split(':');
                this.modelTime = {
                    hours: time[0],
                    minutes: time[1],
                    seconds: 0
                };
            } else {
                this.modelTime = '';
            }

            this.timeInput = typeof mcdate?.time === 'function' ? mcdate.time('full') : '';
            this.dateInput = typeof mcdate?.date === 'function' ? mcdate.date('2-digit year') : '';
        },
    }
});
