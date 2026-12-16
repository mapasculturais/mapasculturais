<?php

use MapasCulturais\i;

?>
<section class="field col-12">
    <h3 class="field__label"><?= i::__('Corrigir notas por critério') ?></h3>

    <details v-for="evaluation in configuration.evaluations" :key="evaluation.id" :open="!!corrections[evaluation.id]">
        <summary>
            {{ evaluation.label }} · <?= i::__('Total') ?> {{ total(evaluation) }}
        </summary>

        <p v-if="evaluation.blocked"><?= i::__('Esta avaliação já tem uma correção em andamento.') ?></p>
        <fieldset v-else class="grid-12" :disabled="!editable">
            <label v-for="criterion in configuration.criteria.filter(item => evaluation.grades[item.id] != null)" :key="criterion.id" class="field col-12">
                <span class="field__label">{{ criterion.title }}</span>
                <select v-if="criterion.scoreOptions" :value="grade(evaluation, criterion)"
                    @change="updateGrade(evaluation, criterion, $event.target.value)">
                    <option v-for="score in criterion.scoreOptions" :key="score" :value="score">{{ score }}</option>
                </select>
                <input v-else type="number" step="any" :min="criterion.min" :max="criterion.max"
                    :value="grade(evaluation, criterion)" @input="updateGrade(evaluation, criterion, $event.target.value)">
            </label>
        </fieldset>
    </details>
</section>
