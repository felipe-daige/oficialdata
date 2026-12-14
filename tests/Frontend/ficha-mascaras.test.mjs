import assert from 'node:assert/strict';
import fs from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const eventos = new Map();
const document = {
    readyState: 'loading',
    activeElement: null,
    addEventListener(tipo, callback, captura) {
        eventos.set(tipo, { callback, captura });
    },
};
const window = {};
vm.runInNewContext(fs.readFileSync(new URL('../../public/js/ficha-mascaras.js', import.meta.url), 'utf8'), { window, document });
const mascaras = window.FichaMascaras;

for (const [tipo, entrada, saida, erro] of [
    ['documento', '11144477735', '111.444.777-35', ''],
    ['documento', '11144477736', '111.444.777-36', 'Informe um CPF ou CNPJ válido.'],
    ['documento', '11111111111', '111.111.111-11', 'Informe um CPF ou CNPJ válido.'],
    ['documento', '1114447', '111.444.7', 'Faltam números no CPF ou CNPJ.'],
    ['documento', '111444777351', '11.144.477/7351', 'Faltam números no CPF ou CNPJ.'],
    ['documento', '11222333000181', '11.222.333/0001-81', ''],
    ['documento', '00000000e08g12', '00.000.000/E08G-12', ''],
    ['documento', '00000000abc147', '00.000.000/ABC1-47', ''],
    ['documento', '00000000e08', '00.000.000/E08', 'Faltam números no CPF ou CNPJ.'],
    ['documento', 'CPF: 111.444.777-35', '111.444.777-35', ''],
    ['documento', 'CNPJ: 11.222.333/0001-81', '11.222.333/0001-81', ''],
    ['documento', '111444777351234', '111444777351234', 'O CPF ou CNPJ tem números a mais.'],
    ['documento', '00000000000000', '00.000.000/0000-00', 'Informe um CPF ou CNPJ válido.'],
    ['matricula', 'Mat. 012.345-A', '012345', ''],
    ['matricula', '000', '000', 'Informe o número da matrícula.'],
    ['cartorio', '2º Ofício', '2', ''],
    ['cartorio', '12345', '123', ''],
    ['cartorio', '0', '0', 'Informe só o número do cartório, como 2.'],
    ['moeda', '2500', '2.500', ''],
    ['moeda', '2500,5', '2.500,5', ''],
    ['moeda', '1.000', '1.000', ''],
    ['moeda', '2.500,00', '2.500,00', ''],
    ['moeda', '2500.00', '2.500,00', ''],
    ['moeda', '2,500.00', '2.500,00', ''],
    ['moeda', 'R$ 3.200', '3.200', ''],
    ['moeda', '0002500', '2.500', ''],
    ['moeda', '1,5,0', '1,50', 'Informe o aluguel mensal em reais, por exemplo 2.500.'],
    ['moeda', '50', '50', 'Informe o aluguel mensal em reais, por exemplo 2.500.'],
    ['moeda', '1000000,01', '1.000.000,01', 'Confira o aluguel: o valor passou de R$ 1.000.000.'],
    ['safra', '20252026', '2025/2026', ''],
    ['safra', '202526', '2025/26', 'Informe a safra como 2025/2026.'],
    ['nome', '111.444.777-35', '111.444.777-35', 'Escreva o nome com letras, não o número do documento.'],
    ['nome', 'Maria da Silva', 'Maria da Silva', ''],
    ['nome', 'Álvaro', 'Álvaro', ''],
]) {
    test(`${tipo}: ${entrada} → ${saida}`, () => {
        assert.equal(mascaras.formatar(tipo, entrada), saida);
        assert.equal(mascaras.erro(tipo, saida), erro);
    });
}

function digitar(tipo, teclas) {
    return [...teclas].reduce((valor, tecla) => mascaras.formatar(tipo, valor + tecla), '');
}

test('preserva as letras de um CNPJ digitado tecla a tecla', () => {
    const documento = digitar('documento', '00000000E08G12');
    assert.equal(documento, '00.000.000/E08G-12');
    assert.equal(mascaras.erro('documento', documento), '');
    assert.equal(digitar('documento', 'A1234567000195'), 'A1.234.567/0001-95');
});

test('distingue o ponto decimal do separador de milhar ao digitar o aluguel', () => {
    assert.equal(digitar('moeda', '2500.50'), '2.500,50');
    assert.equal(digitar('moeda', '1800.5'), '1.800,5');
    assert.equal(digitar('moeda', '2500'), '2.500');
});

test('digita o aluguel com ponto de milhar, como no exemplo do campo', () => {
    assert.equal(digitar('moeda', '2.500'), '2.500');
    assert.equal(digitar('moeda', '2.500,00'), '2.500,00');
    assert.equal(digitar('moeda', '12.500'), '12.500');
    assert.equal(digitar('moeda', '125.000'), '125.000');
    assert.equal(mascaras.erro('moeda', digitar('moeda', '2.500')), '');
});

test('apagar o último número do aluguel tira um número, não cria centavos', () => {
    assert.equal(mascaras.formatar('moeda', '125.00'), '12.500');
    assert.equal(mascaras.formatar('moeda', '12.50'), '1.250');
    assert.equal(mascaras.formatar('moeda', '125.00', { final: true }), '12.500');
});

test('ponto decimal só quando não pode ser milhar', () => {
    assert.equal(mascaras.formatar('moeda', '2500.'), '2.500,');
    assert.equal(mascaras.formatar('moeda', '2500.5'), '2.500,5');
    assert.equal(mascaras.formatar('moeda', '2.500.'), '2.500,');
    assert.equal(mascaras.formatar('moeda', '125.'), '125');
    assert.equal(mascaras.formatar('moeda', '2.500.000'), '2.500.000');
    assert.equal(mascaras.formatar('moeda', '.5'), '0,5');
});

test('confere CPF e CNPJ com a mesma normalização do servidor', () => {
    assert.equal(mascaras.normalizarDocumento('CPF: 111.444.777-35'), '11144477735');
    assert.equal(mascaras.normalizarDocumento('00000000e08g12'), '00000000E08G12');
    assert.equal(mascaras.documentoValido('00000000e08g12'), true);
    assert.equal(mascaras.documentoValido('11144477736'), false);
    assert.equal(mascaras.documentoValido('00000000E08G1Z'), false);
});

test('recusa CNPJ e CPF inválido em campo só de CPF', () => {
    const opcoes = { aceita: 'cpf' };
    const cnpj = mascaras.formatar('documento', '11222333000181', opcoes);
    assert.equal(mascaras.erro('documento', cnpj, opcoes), 'Informe um CPF com 11 números.');
    assert.equal(mascaras.erro('documento', '11144477736', opcoes), 'Informe um CPF válido.');
    assert.equal(mascaras.erro('documento', '11144477735', opcoes), '');
});

test('limpa nome, e-mail e aluguel quando a digitação termina', () => {
    const nome = '  Maria   da  Silva ';
    assert.equal(mascaras.formatar('nome', nome), nome);
    assert.equal(mascaras.formatar('nome', nome, { final: true }), 'Maria da Silva');
    assert.equal(mascaras.formatar('email', ' Ana@Gmail.COM ', { final: true }), 'ana@gmail.com');
    assert.equal(mascaras.formatar('moeda', '2500,', { final: true }), '2.500');
});

test('confirmação compara as duas senhas', () => {
    assert.equal(mascaras.erro('confirmacao', 'abc12345', { igual: 'abc12346' }), 'As duas senhas não são iguais.');
    assert.equal(mascaras.erro('confirmacao', 'abc12345', { igual: 'abc12345' }), '');
});

function campo(valor, tipo = 'documento', extras = {}) {
    return {
        tagName: 'INPUT',
        type: 'text',
        dataset: { mascara: tipo },
        value: valor,
        matches: () => true,
        removeAttribute() {},
        closest() { return null; },
        setCustomValidity(erro) { this.erro = erro; },
        checkValidity() { return !this.erro && (!this.required || this.value !== ''); },
        reportValidity() { this.reportado = true; },
        focus() { this.focado = true; },
        ...extras,
    };
}

test('mantém o cursor no meio do CPF quando o campo está focado', () => {
    const input = campo('1114447773', 'documento', {
        selectionStart: 4,
        setSelectionRange(...selecao) { this.selecao = selecao; },
    });
    document.activeElement = input;
    mascaras.aplicar(input, false);
    document.activeElement = null;
    assert.equal(input.value, '111.444.777-3');
    assert.deepEqual(input.selecao, [5, 5]);
});

test('o evento input mantém o cursor depois do separador decimal digitado', () => {
    const input = campo('', 'moeda', {
        selectionStart: 0,
        setSelectionRange(inicio) { this.selectionStart = inicio; },
    });
    document.activeElement = input;
    try {
        for (const tecla of '2500.50') {
            const cursor = input.selectionStart;
            input.value = input.value.slice(0, cursor) + tecla + input.value.slice(cursor);
            input.selectionStart++;
            eventos.get('input').callback({ target: input });
        }
        assert.equal(input.value, '2.500,50');
        assert.equal(input.erro, '');
    } finally {
        document.activeElement = null;
    }
});

test('o evento input aceita o ponto de milhar digitado e o apagar do último número', () => {
    const input = campo('', 'moeda', {
        selectionStart: 0,
        setSelectionRange(inicio) { this.selectionStart = inicio; },
    });
    document.activeElement = input;
    try {
        for (const tecla of '2.500,00') {
            const cursor = input.selectionStart;
            input.value = input.value.slice(0, cursor) + tecla + input.value.slice(cursor);
            input.selectionStart++;
            eventos.get('input').callback({ target: input });
        }
        assert.equal(input.value, '2.500,00');
        assert.equal(input.erro, '');

        input.value = '125.00';
        input.selectionStart = 6;
        eventos.get('input').callback({ target: input });
        assert.equal(input.value, '12.500');
        assert.equal(input.selectionStart, 6);
    } finally {
        document.activeElement = null;
    }
});

test('formatar um campo sem foco preserva o foco atual', () => {
    const input = campo('1114447773', 'documento', {
        selectionStart: 4,
        setSelectionRange() { assert.fail('Campo sem foco não deve mudar a seleção'); },
    });
    mascaras.aplicar(input, false);
    assert.equal(input.value, '111.444.777-3');
});

test('inicia campos inseridos, inclusive quando a própria raiz é o campo', () => {
    const input = campo('11144477735');
    const clone = campo('', 'documento', { erro: 'erro do campo original' });
    mascaras.iniciar({ querySelectorAll: () => [input] });
    mascaras.iniciar(clone);
    assert.equal(input.value, '111.444.777-35');
    assert.equal(clone.erro, '');
});

test('coloca a máscara antes dos ouvintes do formulário e revalida a confirmação', () => {
    const original = campo('nova1234', undefined, { type: 'password', name: 'password', dataset: {} });
    const confirmacao = campo('velha1234', undefined, { dataset: { confirma: 'password' }, type: 'password' });
    original.form = confirmacao.form = {
        elements: { namedItem: () => original },
        querySelectorAll: () => [confirmacao],
    };
    assert.equal(eventos.get('input').captura, true);
    eventos.get('input').callback({ target: original });
    assert.equal(confirmacao.erro, 'As duas senhas não são iguais.');
    original.value = confirmacao.value;
    eventos.get('input').callback({ target: original });
    assert.equal(confirmacao.erro, '');
});

test('valida o valor autopreenchido e foca o primeiro inválido visível', () => {
    const oculto = campo('11144477736', 'documento', { closest: seletor => seletor === '[hidden]' ? {} : null });
    const documento = campo('11144477735');
    const nome = campo('  Maria  Silva  ', 'nome');
    const email = campo(' ANA@GMAIL.COM ', 'email');
    const form = { elements: [oculto, nome, email, documento] };

    assert.equal(mascaras.validar(form), true);
    assert.equal(nome.value, 'Maria Silva');
    assert.equal(email.value, 'ana@gmail.com');
    assert.equal(documento.value, '111.444.777-35');
    assert.equal(oculto.reportado, undefined);

    documento.value = '11144477736';
    assert.equal(mascaras.validar(form), false);
    assert.equal(documento.value, '111.444.777-36');
    assert.equal(documento.reportado, true);
    assert.equal(documento.focado, true);
});

test('ignora campos vazios em detalhes fechados e abre os ancestrais do primeiro inválido preenchido', () => {
    const externo = { open: false };
    const interno = { open: false };
    const comDetalhes = { closest: seletor => seletor === 'details:not([open])' ? [interno, externo].find(detalhe => !detalhe.open) : null };
    const documento = campo('', 'documento', { required: true, ...comDetalhes });
    const aceite = campo('1', '', { type: 'checkbox', checked: false, required: true, ...comDetalhes });
    const form = { elements: [documento, aceite] };

    assert.equal(mascaras.validar(form), true);
    assert.equal(interno.open, false);
    documento.value = '11144477736';
    assert.equal(mascaras.validar(form), false);
    assert.equal(interno.open, true);
    assert.equal(externo.open, true);
    assert.equal(documento.reportado, true);
});

test('sugere só os domínios da lista e preserva o nome da caixa', () => {
    for (const [valor, esperado] of [
        ['ana@gmail.con', 'ana@gmail.com'],
        ['ana@hotmial.com', 'ana@hotmail.com'],
        ['ana@uol.com', 'ana@uol.com.br'],
        ['Ana@Outlok.COM', 'Ana@outlook.com'],
        ['ana@gmail.com', null],
        ['ana@empresa.com.br', null],
        ['@gmail.con', null],
        ['ana@empresa@gmail.con', null],
    ]) assert.equal(mascaras.sugestaoEmail(valor), esperado, valor);
});

test('refazer a cotação preserva os dados da etapa de pagamento e só os envia ao pagar', async () => {
    const solicitante = { name: 'solicitante[documento]', value: '', focus() {} };
    const imovel = { name: 'imovel[matricula]', value: '555' };
    const painel = { hidden: true };
    const ouvintes = {};
    const form = {
        dataset: { cotar: '/cotar', pagar: '/pagar', recibo: '{"base":129,"desconto":0,"ufs":{}}' },
        entradas: () => [imovel, solicitante].map(({ name, value }) => [name, value]),
        closest: () => null,
        querySelector: seletor => seletor === '[data-pos-cotacao] input' ? solicitante : null,
        querySelectorAll(seletor) {
            if (seletor === '[data-pos-cotacao] [name]') return [solicitante];
            if (seletor === '[data-pos-cotacao]') return [painel];
            return [];
        },
        addEventListener: (tipo, callback) => { ouvintes[tipo] = callback; },
    };
    const cotar = { addEventListener: (tipo, callback) => { ouvintes[tipo] = callback; } };
    const pagar = {};
    const elementos = {
        'ficha-form': form, 'ficha-cotar': cotar, 'ficha-pagar': pagar,
        'ficha-erro': { scrollIntoView() {} }, 'recibo-linhas': { appendChild() {}, setAttribute() {}, removeAttribute() {} },
        'recibo-situacao': {}, 'recibo-nota': {},
    };
    const requisicoes = [];
    vm.runInNewContext(fs.readFileSync(new URL('../../public/js/ficha-compra.js', import.meta.url), 'utf8'), {
        document: {
            getElementById: id => elementos[id],
            querySelector: () => null,
            createElement: () => ({ dataset: {}, appendChild() {} }),
        },
        window: { location: { assign() {} } },
        setTimeout,
        clearTimeout,
        FormData: class extends Map {
            constructor(formulario) { super(formulario.entradas()); }
        },
        fetch: async (url, { body }) => {
            requisicoes.push([url, Object.fromEntries(body)]);
            return { ok: true, json: async () => ({ total: 'R$ 129,00', url: '/pedido' }) };
        },
    });

    ouvintes.click.call(cotar);
    await new Promise(setImmediate);
    solicitante.value = '111.444.777-36';
    ouvintes.input({ target: imovel });
    assert.equal(painel.hidden, true);
    ouvintes.click.call(cotar);
    await new Promise(setImmediate);
    assert.equal(solicitante.value, '111.444.777-36');
    assert.equal(painel.hidden, false);

    solicitante.value = '111.444.777-35';
    ouvintes.submit({ preventDefault() {} });
    await new Promise(setImmediate);
    assert.deepEqual(requisicoes, [
        ['/cotar', { 'imovel[matricula]': '555' }],
        ['/cotar', { 'imovel[matricula]': '555' }],
        ['/pagar', { 'imovel[matricula]': '555', 'solicitante[documento]': '111.444.777-35' }],
    ]);
});
