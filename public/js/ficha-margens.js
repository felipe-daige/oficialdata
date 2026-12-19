(() => {
    const form = document.querySelector('#margens-ficha');
    if (!form) return;

    const planos = [...form.querySelectorAll('[data-plano]')];
    const moeda = new Intl.NumberFormat('pt-BR', {style: 'currency', currency: 'BRL'});
    const campo = nome => form.elements.namedItem(nome).valueAsNumber;
    const valor = (plano, nome) => plano.querySelector('[data-valor="' + nome + '"]').valueAsNumber;

    function calcular() {
        const meses = Number(form.elements.intervalo.value);
        form.querySelector('[data-resumo]').textContent = meses === 3
            ? 'Bônus trimestral · média mensal na base e mês do resgate no estresse.'
            : 'Bônus mensal · custos e margens de um mês.';
        for (const plano of planos) {
            const resultado = plano.querySelector('[data-resultado]');
            if (form.querySelector('input[name]:invalid') || plano.querySelector(':invalid')) {
                resultado.textContent = 'Confira os valores destacados.';
                continue;
            }
            const preco = valor(plano, 'preco');
            const credito = valor(plano, 'credito');
            const quantidade = valor(plano, 'quantidade');
            const desconto = form.elements.regra.value === 'sempre' ? valor(plano, 'desconto') : 0;
            const avulso = credito / (1 - desconto / 100);
            const liquido = 1 - campo('taxa') / 100;
            const base = avulso * campo('uso') / 100 * campo('custo') / 100 + quantidade * campo('bonus') / meses;
            const estresse = avulso * campo('pesado') / 100 + quantidade * campo('maximo');
            resultado.replaceChildren();
            for (const [nome, custo, meta] of [['Base', base, 70], ['Estresse', estresse, 40]]) {
                const sobra = liquido * preco - custo;
                const margem = sobra / preco * 100;
                const status = margem + 1e-9 < meta ? 'Abaixo da meta' :
                    meta === 40 && margem + 1e-9 < 50 ? 'Piso atingido' : 'Meta atingida';
                const linha = document.createElement('p');
                linha.dataset.estado = status;
                const total = document.createElement('strong');
                total.textContent = moeda.format(sobra) + ' · ' + margem.toFixed(1).replace('.', ',') + '%';
                linha.append(nome + ' · ' + status, total);
                resultado.append(linha);
            }
            // O preço precisa atender às duas metas com a mesma quantidade de benefícios.
            const minimo = document.createElement('p');
            minimo.className = 'a-fina';
            const piso = (custo, alvo) => liquido > alvo ? custo / (liquido - alvo) :
                liquido === alvo && custo === 0 ? 0 : Infinity;
            const necessario = Math.max(0.01, piso(base, 0.70), piso(estresse, 0.40));
            minimo.textContent = Number.isFinite(necessario)
                ? 'Mensalidade mínima para as metas de 70% e 40% · ' + moeda.format(Math.ceil(necessario * 100 - 1e-7) / 100)
                : 'A taxa informada inviabiliza as metas.';
            resultado.append(minimo);
        }
    }

    form.addEventListener('input', calcular);
    form.addEventListener('submit', evento => evento.preventDefault());
    form.addEventListener('reset', () => requestAnimationFrame(calcular));
    form.querySelector('[data-concentrar]').addEventListener('click', () => {
        form.elements.pesado.value = '73.76';
        calcular();
        form.querySelector('[data-resumo]').scrollIntoView({block: 'center'});
    });
    form.querySelector('[data-trimestral]').addEventListener('click', () => {
        form.elements.intervalo.value = '3';
        form.elements.regra.value = 'depois';
        for (const plano of planos) {
            const [preco, credito, quantidade] = JSON.parse(plano.dataset.trimestre);
            if (preco === undefined) continue;
            for (const [chave, numero] of Object.entries({preco, credito, quantidade})) {
                plano.querySelector('[data-valor="' + chave + '"]').value = numero;
            }
        }
        calcular();
    });
    form.querySelector('[data-atual]').addEventListener('click', () => {
        form.elements.intervalo.value = '1';
        form.elements.regra.value = 'sempre';
        for (const plano of planos) {
            for (const input of plano.querySelectorAll('input')) {
                input.value = input.dataset.valor === 'quantidade' ? '0' : input.defaultValue;
            }
        }
        calcular();
    });
    calcular();
})();
