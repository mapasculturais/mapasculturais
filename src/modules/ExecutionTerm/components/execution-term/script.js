app.component('execution-term', {
    template: $TEMPLATES['execution-term'],

    setup() {
        const text = Utils.getTexts('execution-term');
        return { text };
    },

    data() {
        // Contexto injetado pelo servidor no $MAPAS.executionTerm somente
        // quando a exigência se aplica à inscrição (ExecutionTerm\Term::context).
        const term = $MAPAS.executionTerm || {};

        return {
            term,
            currentFile: term.file || null,
            status: term.status || null,
            processing: false,
            errorMessage: null,
        };
    },

    computed: {
        statusText() {
            const texts = {
                draft: this.text('statusDraft'),
                pending: this.text('statusPending'),
                missed: this.text('statusMissed'),
            };
            return texts[this.status] || '';
        },

        alertType() {
            const types = {
                draft: 'warning',
                pending: 'success',
                missed: 'danger',
            };
            return types[this.status] || 'warning';
        },

        buttonLabel() {
            return this.currentFile ? this.text('viewTerm') : this.text('sendTerm');
        },
    },

    methods: {
        async upload(file) {
            if (!file || this.processing) {
                return;
            }

            this.processing = true;
            this.errorMessage = null;

            const data = new FormData();
            data.append('executionTerm', file);

            const url = Utils.createUrl('registration', 'upload', [this.term.registrationId]);

            try {
                const res = await fetch(url, { method: 'POST', body: data });
                const body = await res.json();

                if (!res.ok || body.error) {
                    // errorJson do backend: {error: true, data: mensagem | {grupo: mensagem}}
                    const error = typeof body?.data === 'string'
                        ? body.data
                        : (body?.data?.executionTerm || this.text('uploadError'));
                    this.errorMessage = error;
                    return;
                }

                const uploaded = body.executionTerm;
                this.currentFile = uploaded instanceof Array ? uploaded[0] : uploaded;
                this.status = 'pending';

                // Reseta o seletor de arquivo (o mc-file escuta o evento
                // global 'mcFileClear' — ver Components/mc-file).
                window.dispatchEvent(new Event('mcFileClear'));
            } catch (error) {
                this.errorMessage = this.text('uploadError');
            } finally {
                this.processing = false;
            }
        },
    },
});
