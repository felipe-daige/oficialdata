(() => {
    const root = document.querySelector('[data-api-referencia]');
    if (!root || root.dataset.inicializado) return;
    root.dataset.inicializado = '1';
    const input = root.querySelector('#api-ref-busca');
    const buttons = [...root.querySelectorAll('[data-api-filtro]')];
    const cards = [...root.querySelectorAll('[data-api-card]')];
    const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const search = new Map(cards.map(card => [card, normalize(card.dataset.apiBusca)]));
    let filter = 'todos';
    function update() {
        const terms = normalize(input.value).trim().split(/\s+/).filter(Boolean);
        let count = 0;
        cards.forEach(card => {
            card.hidden = (filter !== 'todos' && card.dataset.apiEstado !== filter)
                || !terms.every(term => search.get(card).includes(term));
            if (!card.hidden) count++;
        });
        root.querySelectorAll('[data-api-grupo]').forEach(group => {
            group.hidden = ![...group.querySelectorAll('[data-api-card]')].some(card => !card.hidden);
        });
        buttons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.apiFiltro === filter)));
        root.querySelector('[data-api-contagem]').textContent = `${count} ${count === 1 ? 'fonte encontrada' : 'fontes encontradas'}`;
        root.querySelector('.api-ref-vazio').hidden = count !== 0;
    }
    buttons.forEach(button => button.addEventListener('click', () => { filter = button.dataset.apiFiltro; update(); }));
    input.addEventListener('input', update);
    root.querySelector('[data-api-limpar]').addEventListener('click', () => { input.value = ''; filter = 'todos'; update(); input.focus(); });
    root.querySelector('.api-ref-filtros').hidden = false;
    root.querySelector('.api-ref-busca').hidden = false;
    update();
})();
