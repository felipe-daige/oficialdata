import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

// Botão único "Buscar processos": um campo que reconhece número CNJ, CPF/CNPJ ou OAB e segue para
// o fluxo certo. Spec: docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §Busca única.
const codigo = readFileSync(new URL('../../public/js/busca-processos.js', import.meta.url), 'utf8');

function tela(oabLiberado = '1') {
    const elementos = new Map(), clicados = [], eventos = [], navegacoes = [];
    function elemento(id) {
        const el = {
            id, value: '', textContent: '', disabled: false, hidden: false, style: {}, dataset: {}, listeners: {},
            classList: { add() {}, remove() {}, toggle() {} },
            addEventListener(tipo, fn) { this.listeners[tipo] = fn; },
            dispatchEvent(e) { eventos.push([id, e.type]); },
            click() { clicados.push(id); },
            focus() {}, setAttribute() {},
        };
        elementos.set(id, el);
        return el;
    }
    ['modal-buscar-processos', 'btn-buscar-processos', 'input-buscar-processos', 'reconhecido-buscar-processos',
        'btn-continuar-buscar-processos', 'bloco-oab-buscar-processos', 'btn-novo-processo', 'input-numero-processo',
        'btn-buscar-documento', 'input-documento-busca'].forEach(elemento);
    elementos.get('modal-buscar-processos').dataset.oabLiberado = oabLiberado;
    const contexto = {
        window: { modalPainel() {}, navigateTo(u) { navegacoes.push(u); } },
        document: { getElementById: (id) => elementos.get(id) || null, querySelector: () => null, addEventListener() {} },
        Event: class { constructor(type) { this.type = type; } },
        fetch: async () => ({ ok: true, json: async () => ({ ok: true, id: 5 }) }),
        setTimeout: (fn) => fn(),
    };
    contexto.window.document = contexto.document;
    vm.runInNewContext(codigo, contexto);
    return { w: contexto.window, el: (id) => elementos.get(id), clicados, eventos, navegacoes };
}

test('reconhece número CNJ com e sem máscara', () => {
    const { w } = tela();
    for (const v of ['1000744-04.2026.8.26.0022', '10007440420268260022', ' 1000744-04.2026.8.26.0022 ']) {
        const r = w.BuscaProcessos.reconhecer(v);
        assert.equal(r.tipo, 'cnj', v);
        assert.equal(r.valor, '10007440420268260022');
    }
});

test('reconhece CPF e CNPJ, inclusive o alfanumérico', () => {
    const { w } = tela();
    assert.deepEqual(w.BuscaProcessos.reconhecer('123.456.789-09').tipo, 'cpf');
    assert.deepEqual(w.BuscaProcessos.reconhecer('12.345.678/0001-95').tipo, 'cnpj');
    assert.deepEqual(w.BuscaProcessos.reconhecer('12.ABC.345/01DE-35').tipo, 'cnpj');
});

test('reconhece OAB nas grafias do cliente', () => {
    const { w } = tela();
    for (const v of ['SP 117.177', '117177/SP', 'OAB/SP 117.177', 'sp117177', 'SP 017177']) {
        const r = w.BuscaProcessos.reconhecer(v);
        assert.equal(r.tipo, 'oab', v);
        assert.equal(r.uf, 'SP');
        assert.equal(r.numero, v === 'SP 017177' ? '17177' : '117177');
    }
});

test('não chuta o que não reconhece', () => {
    const { w } = tela();
    for (const v of ['', '12345', 'XX117177', 'SP', 'processo do joão', '1000744-04.2026']) {
        assert.equal(w.BuscaProcessos.reconhecer(v), null, v);
    }
});

test('número CNJ abre o modal de número JÁ preenchido', () => {
    const t = tela();
    t.w.iniciarBuscaProcessos();
    t.el('input-buscar-processos').value = '1000744-04.2026.8.26.0022';
    t.el('input-buscar-processos').listeners.input();
    t.el('btn-continuar-buscar-processos').listeners.click();

    assert.deepEqual(t.clicados, ['btn-novo-processo']);
    assert.equal(t.el('input-numero-processo').value, '1000744-04.2026.8.26.0022');
    assert.deepEqual(t.eventos.at(-1), ['input-numero-processo', 'input']);
});

test('CPF/CNPJ abre o modal de documento JÁ preenchido', () => {
    const t = tela();
    t.w.iniciarBuscaProcessos();
    t.el('input-buscar-processos').value = '12.345.678/0001-95';
    t.el('input-buscar-processos').listeners.input();
    t.el('btn-continuar-buscar-processos').listeners.click();

    assert.deepEqual(t.clicados, ['btn-buscar-documento']);
    assert.equal(t.el('input-documento-busca').value, '12.345.678/0001-95');
});

test('texto não reconhecido deixa o botão desabilitado', () => {
    const t = tela();
    t.w.iniciarBuscaProcessos();
    t.el('input-buscar-processos').value = 'qualquer coisa';
    t.el('input-buscar-processos').listeners.input();

    assert.equal(t.el('btn-continuar-buscar-processos').disabled, true);
});

test('OAB: acompanhar leva à tela com o modal de estados da OAB nova', async () => {
    const t = tela();
    t.w.iniciarBuscaProcessos();
    t.el('input-buscar-processos').value = 'MS 9.223';
    t.el('input-buscar-processos').listeners.input();
    t.el('btn-continuar-buscar-processos').listeners.click();
    await new Promise((r) => setImmediate(r));
    assert.deepEqual(t.navegacoes, ['/app/oab?estados=5']);
});

test('OAB fora da janela (quem não é admin): reconhece, mas avisa que está em breve e não segue', () => {
    const t = tela('0');
    t.w.iniciarBuscaProcessos();
    t.el('input-buscar-processos').value = 'MS 9.223';
    t.el('input-buscar-processos').listeners.input();

    assert.equal(t.el('btn-continuar-buscar-processos').disabled, true);
    assert.match(t.el('reconhecido-buscar-processos').textContent, /em breve/i);
});

test('formata os quatro tipos sem perder zeros ou letras', () => {
    const {w} = tela();
    for (const [entrada,esperado] of [
        ['00123456789','001.234.567-89'], ['00000000000191','00.000.000/0001-91'],
        ['12abc34501de35','12.ABC.345/01DE-35'], ['10007440420268260022','1000744-04.2026.8.26.0022'],
        ['OAB/SP 0017177','SP 0017177'], ['0017177/SP','0017177/SP'],
    ]) {
        assert.equal(w.BuscaProcessos.formatar(entrada),esperado);
        assert.equal(w.BuscaProcessos.formatar(esperado),esperado,'formatar novamente conserva o valor');
    }
});

test('digitar CNJ passa por 11 e 14 digitos sem truncar nem impedir os proximos', () => {
    const t=tela();const campo=t.el('input-buscar-processos');
    const numero='10007440420268260022';
    for(let i=0;i<numero.length;i++) {
        campo.value+=numero[i];campo.listeners.input();
        assert.equal(campo.value.replace(/\D/g,''),numero.slice(0,i+1));
    }
    assert.equal(campo.value,'1000744-04.2026.8.26.0022');
    assert.equal(campo.dataset.tipoReconhecido,'cnj');
    t.el('btn-continuar-buscar-processos').listeners.click();
    assert.deepEqual(t.clicados,['btn-novo-processo']);
});

test('entrada desconhecida ou longa continua corrigivel sem truncamento', () => {
    const {w}=tela();
    for(const entrada of ['Processo do João','123456789012345678901','OAB/XX 123456','12ABC34501DE3']) {
        assert.equal(w.BuscaProcessos.formatar(entrada),entrada);
    }
});

test('formatacao conserva caret e selecao ao inserir pontuacao', () => {
    const t=tela();const campo=t.el('input-buscar-processos');
    campo.setSelectionRange=(a,b)=>{campo.selectionStart=a;campo.selectionEnd=b;};
    campo.value='00123456789';campo.setSelectionRange(4,7);campo.listeners.input();
    assert.equal(campo.value,'001.234.567-89');
    assert.equal(campo.selectionStart,5);assert.equal(campo.selectionEnd,9);
});

test('backspace junto ao separador remove caractere e permite continuar corrigindo', () => {
    const t=tela();const campo=t.el('input-buscar-processos');let preveniu=false;
    campo.setSelectionRange=(a,b)=>{campo.selectionStart=a;campo.selectionEnd=b;};
    campo.value='001.234.567-89';campo.setSelectionRange(4,4);
    campo.listeners.keydown({key:'Backspace',preventDefault(){preveniu=true;}});
    assert.equal(preveniu,true);assert.equal(campo.value,'0023456789');assert.equal(campo.selectionStart,2);
});

test('composicao de teclado e preservada ate terminar', () => {
    const t=tela();const campo=t.el('input-buscar-processos');
    campo.value='00123456789';campo.listeners.input();
    campo.listeners.compositionstart();campo.value='00000000000191';campo.listeners.input();
    t.el('btn-continuar-buscar-processos').listeners.click();
    assert.equal(t.el('btn-continuar-buscar-processos').disabled,true);assert.deepEqual(t.clicados,[]);
    assert.equal(campo.value,'00000000000191');campo.listeners.compositionend();
    assert.equal(campo.value,'00.000.000/0001-91');
});

// Colar vários números: o <input> de texto apaga as quebras de linha, então a colagem de uma lista
// vira uma sequência de dígitos. O paste precisa ser interceptado ANTES, com o texto original.
function colar(t, texto) {
    const chamadas = [];
    t.w.LoteCnj = { contar: (x) => (x.match(/\d{7}-?\d{2}\.?\d{4}\.?\d\.?\d{2}\.?\d{4}/g) || []).length, abrir: (x) => chamadas.push(x) };
    let preveniu = false;
    t.w.iniciarBuscaProcessos();
    t.el('input-buscar-processos').listeners.paste({ clipboardData: { getData: () => texto }, preventDefault() { preveniu = true; } });
    return { chamadas, preveniu: () => preveniu };
}

test('colar dois CNJ abre o drawer do lote com o texto original e não deixa o campo receber', () => {
    const t = tela();
    const texto = '1000744-04.2026.8.26.0022\n5001234-56.2025.4.03.6100';
    const r = colar(t, texto);
    assert.equal(r.preveniu(), true);
    assert.deepEqual(r.chamadas, [texto]);
});

test('colar um CNJ só segue o fluxo de hoje', () => {
    const t = tela();
    const r = colar(t, '1000744-04.2026.8.26.0022');
    assert.equal(r.preveniu(), false);
    assert.deepEqual(r.chamadas, []);
});

// Acervo com caixa única (27/10/2026): o número do processo administrativo do TJGO (PROAD, 15
// dígitos) também entra pela caixa e segue para a consulta gratuita, que antes só tinha um link.
test('reconhece número PROAD de 15 dígitos e não o mascara como CNJ', () => {
    const { w } = tela();
    const r = w.BuscaProcessos.reconhecer('202402000485357');
    assert.equal(r.tipo, 'proad');
    assert.equal(r.valor, '202402000485357');
    assert.equal(w.BuscaProcessos.formatar('202402000485357'), '202402000485357');
    // Com pontuação de CNJ são 15 dígitos de um CNJ incompleto, não PROAD.
    assert.equal(w.BuscaProcessos.reconhecer('1000744-04.2026.8.2'), null);
});

test('PROAD segue para a consulta do TJGO já com o número', () => {
    const t = tela();
    t.w.iniciarBuscaProcessos();
    t.el('input-buscar-processos').value = '202402000485357';
    t.el('input-buscar-processos').listeners.input();
    assert.equal(t.el('btn-continuar-buscar-processos').disabled, false);
    assert.equal(t.el('btn-continuar-buscar-processos').textContent, 'Consultar PROAD');
    assert.match(t.el('reconhecido-buscar-processos').textContent, /PROAD/);
    t.el('btn-continuar-buscar-processos').listeners.click();
    assert.deepEqual(t.navegacoes, ['/app/processos/proad-tjgo?numero_proad=202402000485357']);
    assert.deepEqual(t.clicados, []);
});

test('o rótulo padrão do botão é o da tela (acervo diz Buscar; painel, Continuar)', () => {
    const t = tela();
    t.el('btn-continuar-buscar-processos').dataset.rotulo = 'Buscar';
    t.w.iniciarBuscaProcessos();
    t.el('input-buscar-processos').value = '1000744-04.2026.8.26.0022';
    t.el('input-buscar-processos').listeners.input();
    assert.equal(t.el('btn-continuar-buscar-processos').textContent, 'Buscar');

    const p = tela();
    p.w.iniciarBuscaProcessos();
    p.el('input-buscar-processos').value = '1000744-04.2026.8.26.0022';
    p.el('input-buscar-processos').listeners.input();
    assert.equal(p.el('btn-continuar-buscar-processos').textContent, 'Continuar');
});

test('a ajuda da caixa vazia é a da tela quando ela traz uma (data-vazio)', () => {
    const t = tela();
    t.el('reconhecido-buscar-processos').dataset.vazio = 'Também aceita o número PROAD do TJGO.';
    t.w.iniciarBuscaProcessos();
    t.el('input-buscar-processos').listeners.input();
    assert.equal(t.el('reconhecido-buscar-processos').textContent, 'Também aceita o número PROAD do TJGO.');

    const p = tela();
    p.w.iniciarBuscaProcessos();
    assert.equal(p.el('reconhecido-buscar-processos').textContent, 'Identificamos o tipo de busca automaticamente.');
});

test('digitar PROAD dígito a dígito passa pela máscara de CNPJ e termina reconhecido, sem pontuação', () => {
    const t = tela();
    const campo = t.el('input-buscar-processos');
    for (const d of '202402000485357') { campo.value += d; campo.listeners.input(); }
    assert.equal(campo.value, '202402000485357');
    assert.equal(campo.dataset.tipoReconhecido, 'proad');
});
