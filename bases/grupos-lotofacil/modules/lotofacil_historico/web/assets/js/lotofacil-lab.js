'use strict';

const form = document.querySelector('[data-generation]');
if (form) {
    const mode = form.elements.modo;
    const numbers = form.elements.dezenas;
    const feedback = form.querySelector('[data-feedback]');
    const previous = new Set(form.dataset.previous.split(' ').map(Number));
    const ranges = JSON.parse(form.dataset.ranges);
    const refresh = () => {
        const manual = mode.value === 'manual';
        form.querySelector('[data-manual]').hidden = !manual;
        form.querySelector('[data-quantity]').hidden = manual;
        form.querySelector('[data-ranges-note]').hidden = mode.value === 'aleatorio';
        numbers.required = manual;

        const entries = numbers.value.trim().split(/[\s,;]+/).filter(Boolean);
        const values = entries.map(Number);
        if (values.length !== 15 || new Set(values).size !== 15 ||
            entries.some((entry, index) => !/^\d{1,2}$/.test(entry) || values[index] < 1 || values[index] > 25)) {
            feedback.textContent = 'Informe 15 dezenas distintas de 01 a 25.';
            return;
        }
        const odd = values.filter(value => value % 2 === 1).length;
        const repeated = values.filter(value => previous.has(value)).length;
        const sum = values.reduce((total, value) => total + value, 0);
        const tests = {impares: odd, repetidas: repeated, soma: sum};
        const passed = Object.entries(tests).filter(([key, value]) => value >= ranges[key][0] && value <= ranges[key][1]).length;
        const status = (key, value) => value >= ranges[key][0] && value <= ranges[key][1] ? 'atende' : 'fora da faixa';
        feedback.textContent = `${odd} ímpares (${status('impares', odd)}) · ${repeated} repetidas (${status('repetidas', repeated)}) · soma ${sum} (${status('soma', sum)}) · ${passed} de 3 faixas atendidas.`;
    };
    mode.addEventListener('change', refresh);
    numbers.addEventListener('input', refresh);
    refresh();
}
