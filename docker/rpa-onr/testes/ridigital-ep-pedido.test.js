import assert from 'node:assert/strict';
import test from 'node:test';

import { acharEnvioEP, botaoAvancarEP, executarPedidoEP, prosseguirComAnexoEP, lerConfirmacaoEP, lerProtocoloEP, prepararEP, protocolarEP, validarAlvoEP, URL_CADASTRO_ONR, telefoneDaConta } from '../src/onr/ridigital/ep-pedido.js';

const CHAVE = '00000000-0000-4000-8000-0000000000e1';
const ANEXO = { arquivo: 'anexos-onr/7/0b6f2c1e-4c3a-4f7e-9a2b-1c2d3e4f5a6b.pdf', sha256: 'a'.repeat(64) };
const alvo = (mais = {}) => ({ uf: 'sc', municipio: 'Florianópolis', cartorio: 1, servico: '1', tipo_documento: '2', data_titulo: '01/12/2026',
  livro: '', folhas: '', outorgantes: [], outorgados: [], anexo: ANEXO, captcha_token: 't'.repeat(40), chave_idempotencia: CHAVE,
  valor_autorizado: 45.3, ...mais });
const escritura = (mais = {}) => alvo({ tipo_documento: '1', outorgantes: [{ documento: '529.982.247-25', nome: 'Fulano de Tal' }],
  outorgados: [{ documento: '63.112.970/0001-07', nome: 'Empresa Compradora' }],
  tabeliao: { data_lavratura: '28/11/2026', livro: '100', folha: '10', cns: '12345', uf: 'SC', comarca: 'Florianópolis', cidade: 'Florianópolis', nome: '1º Tabelionato' },
  ...mais });

test('alvo: instrumento particular sem partes; escritura exige partes dos dois lados e o tabelionato', () => {
  assert.equal(validarAlvoEP(alvo()).uf, 'SC');
  const e = validarAlvoEP(escritura());
  assert.deepEqual(e.outorgantes, [{ documento: '52998224725', nome: 'FULANO DE TAL' }]);
  assert.equal(e.tabeliao.uf, 'SC');
  assert.equal(validarAlvoEP(escritura({ outorgados: [] })), null);
  assert.equal(validarAlvoEP(escritura({ tabeliao: { data_lavratura: '28/11/2026', uf: 'SC' } })), null);
});

test('alvo inválido: UF só da versão nova, CPF torto, data futura ou impossível, anexo fora da pasta, texto com separador', () => {
  for (const mais of [{ uf: 'AC' }, { uf: 'DF' }, { outorgantes: [{ documento: '111.111.111-11', nome: 'X Y Z' }] }, { data_titulo: '31/02/2026' },
    { data_titulo: '01/01/2099' }, { anexo: { arquivo: '../segredo.pdf', sha256: 'a'.repeat(64) } }, { livro: 'A;B' }, { servico: '3' },
    { tipo_documento: '3' }]) {
    assert.equal(validarAlvoEP(alvo(mais)), null, JSON.stringify(mais));
  }
});

test('página 2: acha o script de envio e o campo que recebe o id na configuração do uploadifive', () => {
  const html = `<script>$('#file_upload').uploadifive({ 'uploadScript': '../FlashUpload/UploadEProtocolo.aspx', 'fileType': 'application/pdf',
    'onUploadComplete': function (file, data) { if (data.search('erro=') > -1) { return false; } document.getElementById('hidIDAnexo').value = data; } });</script>`;
  assert.deepEqual(acharEnvioEP(html), { script: '../FlashUpload/UploadEProtocolo.aspx', campo: 'hidIDAnexo' });
  assert.equal(acharEnvioEP('<p>sem envio</p>'), null);
});

// 08/12/2026: a página 2 REAL, vista pela 1ª vez na 4ª prova R$ 0 (pedido 195). O id do arquivo entra com `+=` (o campo junta
// vários anexos separados por vírgula) e a tela tem DOIS "avançar": o submit do formulário e o "Prosseguir" do modal de boleto.
const PAGINA2_REAL = `<script>
        $('#file_upload').uploadifive({
            'uploadScript': '../FlashUpload/Uploadify.aspx',
            'fileType': tiposPermitidos,
            'onUploadComplete': function (file, data) {

                if (data.search("erro=") > -1) {
                    $("#file_upload").uploadifive('cancel', '*');
                    alert('Não foi possível importar o arquivo, tente novamente. Caso o problema persista, entre em contato com o ONR.');
                    document.getElementById("hidIDAnexo").value = "0";
                    return false;
                }

                for (var i = 0; i < arrayFiles.length; i++) {
                    if (file.name == arrayFiles[i].name) {
                        arrayFiles[i].idAnexo = data;
                    }
                }

                if (document.getElementById("hidIDAnexo").value !== '') {
                    document.getElementById("hidIDAnexo").value += ',';
                }

                document.getElementById("hidIDAnexo").value += data;
            },
        });
        var modelo = "<input type='submit' value='submit' />";
</script>
<div id="divBoleto"><input type="button" name="prosseguirBoleto" value="   Prosseguir   " id="prosseguirBoleto" class="button_generic_form"></div>
<input name="hidIDAnexo" type="hidden" id="hidIDAnexo">
<input type="submit" name="btnCancelar" value=" Cancelar " onclick="return confirm('Tem certeza?');" id="btnCancelar" class="button_generic_form">
<span id="spConfirmar" style="display: none;"><input type="submit" name="btnConfirmar" value=" Avançar " id="btnConfirmar" class="button_generic_form"></span>`;

// 08/12/2026 (6ª prova): o "Avançar" escondido é o postback que REGISTRA o anexo. A página 2 volta com a grade e um "Prosseguir"
// visível, que é o que leva à confirmação.
const PAGINA2_COM_ANEXO = `<script>var modelo = "<input type='submit' value='submit' />";</script>
<div id="pnlGrid"><table id="Grid"><tr class="titulo"><td>Descrição</td><td>Assinatura ICP-Brasil</td><td>Extrato</td><td>Excluir</td></tr>
<tr class="clsLinhaListPedidos1"><td>titulo</td><td>NÃO</td><td></td><td><input type="image" name="Grid:_ctl2:btnExcluir" id="Grid__ctl2_btnExcluir" src="../images/excluir.gif"></td></tr></table>
<span id="lblTotalArquivos">1 item novo</span></div>
<div id="divBoleto"><input type="button" name="prosseguirBoleto" value="   Prosseguir   " id="prosseguirBoleto" class="button_generic_form"></div>
<input type="submit" name="btnCancelar" value=" Cancelar " onclick="return confirm('Tem certeza?');" id="btnCancelar" class="botaoOutlined">
<input type="submit" name="btnProsseguir" value="  Prosseguir  " id="btnProsseguir" class="button_generic_form">
<span id="spConfirmar" style="display: none;"><input type="submit" name="btnConfirmar" value=" Avançar " id="btnConfirmar" class="button_generic_form"></span>`;

test('página 2 com o anexo registrado: segue pelo "Prosseguir" do formulário; sem item na grade, nulo', () => {
  assert.equal(prosseguirComAnexoEP(PAGINA2_COM_ANEXO), 'btnProsseguir');
  assert.equal(prosseguirComAnexoEP(PAGINA2_COM_ANEXO.replace('1 item novo', '')), null);
  assert.equal(prosseguirComAnexoEP(PAGINA2_REAL), null);
});

test('página 2 real: acha o envio com `+=` e o campo certo, não o "= 0" do caminho de erro', () => {
  assert.deepEqual(acharEnvioEP(PAGINA2_REAL), { script: '../FlashUpload/Uploadify.aspx', campo: 'hidIDAnexo' });
});

test('página 2 real: avança pelo submit do formulário, não pelo "Prosseguir" do boleto; ambíguo devolve nulo', () => {
  assert.equal(botaoAvancarEP(PAGINA2_REAL), 'btnConfirmar');
  assert.equal(botaoAvancarEP('<input type="button" id="b1" value="Prosseguir">'), 'b1');
  assert.equal(botaoAvancarEP('<input type="submit" id="a" value="Avançar"><input type="submit" id="b" value="Prosseguir">'), null);
  assert.equal(botaoAvancarEP('<p>nada</p>'), null);
});

// 08/12/2026 (8ª prova, pedido 199): a confirmação REAL, `frm_contrato_taxa.aspx`. O saldo de créditos aparece na mesma tela e é
// MAIOR que a prenotação: "o maior R$ da tela" leria R$ 317,86. O botão que paga é "Prosseguir", e o inteiro teor vem marcado "Sim".
const CONFIRMACAO_REAL = `<form name="Form1" method="post" action="./frm_contrato_taxa.aspx?cod=17090833&amp;r=" id="Form1">
<p>Créditos RI Digital</p><span>R$ 317,86</span><p>Você possui R$ <b>317,86</b> de Crédito.</p>
<h1 class="title mb-4">Novo Contrato</h1><h2 class="title5">Confirme abaixo as informações de pagamento e as condições de remessa</h2>
<tr id="rowTaxaPrenotacao"><td>Emolumentos do Cartório<span id="lblTipoTaxa"> (prenotação)</span> + ISS :</td><td><span id="lblTaxaPrenotacao">R$ 65,14</span></td></tr>
<tr style="display:none"><td>ISS:</td><td><span id="lblTaxaISS">R$ 2,55</span></td></tr>
<tr id="trValorTotal"><td><b>Valor Total:</b></td><td><b><span id="lblValorTotal">R$ 65,14</span></b></td></tr>
<select name="dpdCertIntTeor" id="dpdCertIntTeor"><option value="0">Selecione...</option><option selected="selected" value="1">Sim</option><option value="2">Não</option></select>
<input type="submit" name="btnCancelar" value=" Cancelar " onclick="return confirm('Tem certeza?');" id="btnCancelar">
<input type="submit" name="btnProsseguir" value="  Prosseguir  " onclick="desabilitarBotoes(document.Form1, true); __doPostBack('btnProsseguir','');" id="btnProsseguir">
</form>`;

test('confirmação real: o "Valor Total" (não o saldo de créditos, maior) e o "Prosseguir"; sem total ou sem botão único, para', () => {
  assert.deepEqual(lerConfirmacaoEP(CONFIRMACAO_REAL), { valor: 65.14, botao: 'btnProsseguir' });
  assert.throws(() => lerConfirmacaoEP(CONFIRMACAO_REAL.replace(/<tr id="trValorTotal">.*?<\/tr>/, '')), /confirmação/);
  assert.throws(() => lerConfirmacaoEP(CONFIRMACAO_REAL.replace(/<input type="submit" name="btnProsseguir"[^>]*>/, '')), /confirmação/);
  assert.throws(() => lerConfirmacaoEP(CONFIRMACAO_REAL.replace('</form>', '<input type="submit" id="outro" value="Concluir"></form>')), /confirmação/);
  // A página 2 de novo (com "Prosseguir") não é confirmação.
  assert.throws(() => lerConfirmacaoEP(PAGINA2_COM_ANEXO), /confirmação/);
});

function paginaConfirmacao({ url = 'https://ridigital.org.br/eProtocolo/frm_contrato_taxa.aspx?cod=17090833&r=', rotulo = 'Prosseguir', comSelect = true } = {}) {
  const ch = { click: [], inteiroTeor: null };
  return {
    ch,
    url: () => url,
    $eval: async () => rotulo,
    evaluate: async (_fn, arg) => { if (arg && 'valor' in arg) { if (!comSelect) return null; ch.inteiroTeor = arg.valor; return arg.valor; } return undefined; },
    waitForNavigation: async () => null,
    click: async (sel) => { ch.click.push(sel); },
    content: async () => '<p>Seu pedido foi realizado. Protocolo: EP12345678</p>',
  };
}

test('clique pago: só na confirmação real, inteiro teor "Não" salvo pedido expresso, e só então o "Prosseguir"', async () => {
  const p = paginaConfirmacao();
  const registrados = [];
  const r = await protocolarEP(p, { chave_idempotencia: 'k'.repeat(32) }, { botao: 'btnProsseguir', valor: 65.14 }, { registrar: async (x) => registrados.push(x) });
  assert.equal(p.ch.inteiroTeor, '2');
  assert.deepEqual(p.ch.click, ['#btnProsseguir']);
  assert.equal(r.protocolo, 'EP12345678');
  const comCertidao = paginaConfirmacao();
  await protocolarEP(comCertidao, { chave_idempotencia: 'k'.repeat(32), inteiro_teor: true }, { botao: 'btnProsseguir', valor: 65.14 });
  assert.equal(comCertidao.ch.inteiroTeor, '1');
  // Fora da tela de taxa, ou botão de outro rótulo: recusa ANTES de clicar.
  for (const errada of [paginaConfirmacao({ url: 'https://ridigital.org.br/eProtocolo/frm_cadastro_contrato_upload.aspx?idc=1' }), paginaConfirmacao({ rotulo: 'Cancelar' })]) {
    await assert.rejects(protocolarEP(errada, { chave_idempotencia: 'k'.repeat(32) }, { botao: 'btnProsseguir', valor: 65.14 }), (e) => e.antesDoClique === true);
    assert.deepEqual(errada.ch.click, []);
  }
});

// 08/12/2026 (7ª prova, pedido 198): a lista de cartórios do ONR demorou e veio vazia; o robô respondeu "este cartório não recebe
// protocolo eletrônico" para o 1º RI de Florianópolis, que recebe (a prova seguinte passou). Lista vazia é lentidão, não recusa.
test('preparo: lista de cartórios vazia é falha recuperável, não "cartório indisponível"', async () => {
  await assert.rejects(prepararEP(paginaEP({ cartorios: [] }), escritura(), { pausaMs: 1 }), (e) => {
    assert.equal(e.codigo, 'TIMEOUT');
    assert.equal(e.recuperavel, true);
    return true;
  });
});

test('protocolo só quando inequívoco', () => {
  assert.equal(lerProtocoloEP('<p>Seu pedido foi realizado. Protocolo: EP12345678</p>'), 'EP12345678');
  assert.equal(lerProtocoloEP('<p>Protocolo Eletrônico de Título</p>'), null);
});

function paginaEP({ comarcas = [['0', ''], ['5', 'FLORIANÓPOLIS - CAPITAL']], cartorios = [['1861', '01º'], ['1862', '02º']], aceita = true, telefoneApagado = false,
  dialogo = null } = {}) {
  const telas = [
    PAGINA2_REAL,
    PAGINA2_COM_ANEXO,
    CONFIRMACAO_REAL,
  ];
  const chamadas = { click: [], cliqueScript: [], valores: null };
  let url = 'about:blank';
  return {
    chamadas,
    on: (_ev, fn) => { chamadas.aoDialogo = fn; }, off: () => {},
    goto: async (u) => { url = u; },
    url: () => url,
    waitForNavigation: async () => { url = 'https://ridigital.org.br/eProtocolo/proxima.aspx'; return null; },
    $$eval: async (sel) => (sel === '#dpdcomarca option' ? comarcas : sel === '#dpd_cartorios option' ? cartorios : [['btnProsseguir2', 'Prosseguir']].map(([i]) => i)),
    evaluate: async (_fn, arg) => {
      // Telefone do apresentante, posto DEPOIS de a página preencher o resto: devolve o que ficou nos campos.
      if (arg && typeof arg === 'object' && 'ddd' in arg && 'numero' in arg) {
        chamadas.fone = arg;
        return telefoneApagado ? { ddd: '', numero: '' } : { ddd: arg.ddd, numero: arg.numero };
      }
      // Clique por script no botão escondido, como o próprio site faz depois do envio.
      if (arg && typeof arg === 'object' && 'botao' in arg) { chamadas.cliqueScript.push(arg.botao); return true; }
      if (arg && typeof arg === 'object' && !Array.isArray(arg) && 'cartorio' in arg) {
        chamadas.valores = arg;
        return { faltou: [], outorgantes: arg.outorgantes.map((p) => `CPF;${p.documento};${p.nome};|`).join(''), outorgados: aceita ? arg.outorgados.map(() => 'x|').join('') : '' };
      }
      return undefined;
    },
    click: async (sel) => {
      chamadas.click.push(sel);
      if (dialogo && sel === '#bt_prosseguir') { url = 'https://ridigital.org.br/eProtocolo/listagem_contratos.aspx'; await chamadas.aoDialogo?.({ message: () => dialogo, dismiss: async () => {} }); }
    },
    content: async () => telas.shift() ?? '<p>?</p>',
  };
}

test('preparo: página 1 preenchida pelo catálogo, título enviado e parada na confirmação sem clicar em concluir', async () => {
  const p = paginaEP();
  const envios = [];
  const r = await prepararEP(p, escritura(), { enviar: async (_page, envio, anexo) => { envios.push({ envio, anexo }); return '987654'; } });
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(r.valor, 65.14);
  assert.equal(r.botao, 'btnProsseguir');
  assert.equal(p.chamadas.valores.cartorio, '1861');
  assert.equal(p.chamadas.valores.tabeliao.ufId, '24');
  assert.deepEqual(envios[0].envio, { script: '../FlashUpload/Uploadify.aspx', campo: 'hidIDAnexo' });
  // 08/12/2026 (5ª prova): o "Avançar" mora num <span style="display: none"> e o clique de mouse falha ("Node is either not clickable");
  // o site o aciona por script (`$("#btnConfirmar").trigger("click")`), e o robô faz o mesmo.
  assert.deepEqual(p.chamadas.click, ['#bt_prosseguir', '#btnProsseguir']);
  assert.deepEqual(p.chamadas.cliqueScript, ['btnConfirmar']);
  assert.equal((await prepararEP(paginaEP(), alvo({ municipio: 'Lages' }))).estado, 'CIDADE_INDISPONIVEL');
  assert.equal((await prepararEP(paginaEP(), alvo({ cartorio: 7 }))).estado, 'CARTORIO_INDISPONIVEL');
  assert.equal((await prepararEP(paginaEP({ aceita: false }), escritura())).estado, 'DADOS_RECUSADOS');
  assert.equal((await prepararEP(paginaEP(), alvo({ captcha_token: '' }))).estado, 'PEDIDO_INVALIDO');
});

// 07/12/2026: sem créditos que cubram a prenotação, o ONR avisa no "Prosseguir" da página 1 e volta para a listagem.
test('preparo: saldo insuficiente no ONR vira falha nomeada, antes de qualquer envio de título', async () => {
  const p = paginaEP({ dialogo: 'Não foi possível continuar, saldo insuficiente! É necessário comprar mais R$ 47,28 de créditos para prosseguir!' });
  const envios = [];
  await assert.rejects(prepararEP(p, escritura(), { enviar: async () => { envios.push(1); return '1'; } }), (e) => {
    assert.match(e.message, /^SALDO_INSUFICIENTE: .*R\$ 47,28/);
    assert.equal(e.recuperavel, false);
    return true;
  });
  assert.equal(envios.length, 0);
});

function deps(mais = {}) {
  const disco = new Map();
  const log = { protocolar: 0, reservas: 0 };
  return {
    log,
    ler: async (k) => disco.get(k) ?? null,
    reservar: async (k, v) => { log.reservas += 1; if (disco.has(k)) return false; disco.set(k, v); return true; },
    gravar: async (k, v) => { disco.set(k, v); },
    liberar: async (k, v) => { disco.set(k, v); },
    permitir: true, teto: 300, dia: '2026-12-04', valorMaximo: 45.3,
    preparar: async () => ({ estado: 'SUCESSO', valor: 45.3, botao: 'btnConcluir' }),
    protocolar: async (_a, _c, _k, registrar) => { log.protocolar += 1; await registrar({ protocolo: 'EP12345678' }); return { protocolo: 'EP12345678' }; },
    ...mais,
  };
}

test('pedido: um clique por chave, portão e valor antes da reserva, dúvida depois do clique fica AMBIGUO', async () => {
  const d = deps();
  assert.equal((await executarPedidoEP(alvo(), d)).estado, 'PROTOCOLADO');
  assert.equal((await executarPedidoEP(alvo(), d)).estado, 'JA_EXISTE');
  assert.equal(d.log.protocolar, 1);
  assert.equal((await executarPedidoEP(alvo({ data_titulo: '02/12/2026' }), d)).estado, 'CHAVE_DIVERGENTE');
  assert.equal((await executarPedidoEP(alvo({ inteiro_teor: true }), d)).estado, 'CHAVE_DIVERGENTE');
  for (const [mais, estado] of [[{ permitir: false }, 'PROTOCOLO_DESLIGADO'], [{ valorMaximo: 10 }, 'COTACAO_DIVERGENTE'], [{ teto: 20 }, 'ACIMA_DO_TETO'],
    [{ preparar: async () => ({ estado: 'DADOS_RECUSADOS' }) }, 'NAO_ENVIADO']]) {
    const x = deps(mais);
    assert.equal((await executarPedidoEP(alvo(), x)).estado, estado);
    assert.equal(x.log.reservas, 0);
  }
  assert.equal((await executarPedidoEP(alvo(), deps({ protocolar: async () => ({ protocolo: null }) }))).estado, 'AMBIGUO');
  assert.equal((await executarPedidoEP(alvo(), deps({ protocolar: async () => { throw Object.assign(new Error('x'), { antesDoClique: true }); } }))).estado, 'NAO_ENVIADO');
});

test('medição da página 1 para antes do Prosseguir: nada é clicado', async () => {
  const p = paginaEP();
  const r = await prepararEP(p, escritura(), { soPagina1: true, enviar: async () => { throw new Error('não envia'); } });
  assert.equal(r.estado, 'PAGINA1_OK');
  assert.equal(r.cartorio, '01º');
  assert.deepEqual(p.chamadas.click, []);
});

// 07/12/2026: a prova R$ 0 pela API parou no "Prosseguir" com "O Campo DDD do Telefone é de preenchimento obrigatório": a
// página 1 puxa nome, e-mail e endereço do cadastro da conta para o apresentante, mas não o telefone.
test('preparo: o telefone do cadastro da conta vai para o apresentante', async () => {
  const p = paginaEP();
  const r = await prepararEP(p, escritura(), { enviar: async () => '987654', telefone: async () => ({ ddd: '67', numero: '999990000' }) });
  assert.equal(r.estado, 'SUCESSO');
  assert.deepEqual(p.chamadas.fone, { ddd: '67', numero: '999990000' });
  assert.equal(p.chamadas.valores.fone, undefined);
});

test('preparo: telefone que a página apaga de novo para antes do "Prosseguir" (07/12/2026, prova da API)', async () => {
  const p = paginaEP({ telefoneApagado: true });
  await assert.rejects(prepararEP(p, escritura(), { enviar: async () => '987654', telefone: async () => ({ ddd: '67', numero: '999990000' }) }),
    /telefone/);
  assert.deepEqual(p.chamadas.click, []);
});

test('preparo: cadastro da conta sem telefone recusa antes do "Prosseguir", sem rascunho', async () => {
  const p = paginaEP();
  const r = await prepararEP(p, escritura(), { enviar: async () => '987654', telefone: async () => null });
  assert.equal(r.estado, 'DADOS_RECUSADOS');
  assert.match(r.mensagem, /telefone/);
  assert.deepEqual(p.chamadas.click, []);
});

test('telefoneDaConta: lê DDD e número do cadastro, só dígitos; inválido é nulo; login é sessão caída', async () => {
  const pagina = (valores, urlFinal = URL_CADASTRO_ONR) => ({ goto: async () => {}, url: () => urlFinal, evaluate: async () => valores });
  assert.deepEqual(await telefoneDaConta(pagina({ ddd: '(67)', numero: '3421-0000' })), { ddd: '67', numero: '34210000' });
  assert.equal(await telefoneDaConta(pagina({ ddd: '', numero: '' })), null);
  await assert.rejects(telefoneDaConta(pagina({ ddd: '67', numero: '34210000' }, 'https://ridigital.org.br/Acesso.aspx')), /login|sess/i);
});
