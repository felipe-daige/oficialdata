import { EventEmitter } from 'node:events';
import { runInNewContext } from 'node:vm';
import test from 'node:test';import assert from 'node:assert/strict';import {mkdtemp,readFile,readdir,rm}from'node:fs/promises';
import{tmpdir}from'node:os';import{join}from'node:path';import{randomUUID,createHash}from'node:crypto';
import{criarAtendimentoAm}from'../src/sefaz-am/certidao.mjs';
import{abrirIntencaoAm,conferirIntencaoAm,gravarPrivadoAm,registradorPrivadoAm}from'../src/sefaz-am/arquivos.mjs';
import{criarServidorEstadual}from'../src/sefaz-estaduais/servidor.mjs';
import{criarRegistroPedidos}from'../src/sefaz-estaduais/pedidos.mjs';
import { ENTRADA_AM } from '../src/sefaz-am/medicao.mjs';
import{emFila}from'../src/fila.js';
const pedido=()=>({documento:'63112970000107',responsavel_id:'42',pedido_id:randomUUID()});
const hash=b=>createHash('sha256').update(b).digest('hex');
async function fixture(t){const base=await mkdtemp(join(tmpdir(),'am-checkpoint-'));t.after(()=>rm(base,{recursive:true,force:true}));return base;}
test('AM libera o mesmo pedido antes do POST e o preserva após o POST', async t => {
  const base = await fixture(t), p = pedido();
  const atos = join(base, 'atos'), pedidos = join(base, 'pedidos');
  const pasta = join(atos, hash('AM:' + p.pedido_id));
  const logs = [], enviados = [], bloqueados = [];
  let navegadores = 0;
  const requestId = 'post-emissor';
  const eventoPost = {
    requestId,
    request: {
      url: ENTRADA_AM,
      method: 'POST',
      postData: new URLSearchParams({
        nrDocumento: p.documento, method: 'emitir', 'g-recaptcha-response': 'token-ficticio',
      }).toString(),
    },
  };
  const atendimento = await criarAtendimentoAm({
    base: atos, token: 'token-interno-testes',
    registrarFalha: (_mensagem, contexto) => logs.push(contexto),
    comChrome: async (_rotulo, executar) => {
      navegadores++;
      assert.ok((await readdir(pasta)).includes('reserva.json'));
      const cdp = new EventEmitter();
      let concluirPost;
      const postTratado = new Promise(resolve => { concluirPost = resolve; });
      cdp.send = async (comando, dados) => {
        if (dados?.requestId !== requestId) return;
        if (comando === 'Fetch.continueRequest') enviados.push(requestId);
        if (comando === 'Fetch.failRequest') bloqueados.push(requestId);
        concluirPost();
      };
      cdp.detach = async () => {};
      const frame = {
        url: () => 'https://sistemas.sefaz.am.gov.br/GAE/html/recaptcha-script.html',
        waitForFunction: async () => {},
        click: async () => {
          if (navegadores === 2) {
            cdp.emit('Fetch.requestPaused', eventoPost);
            await postTratado;
          }
          throw Error('Falha simulada no acionamento');
        },
      };
      const page = {
        target: () => ({ createCDPSession: async () => cdp }),
        goto: async () => {},
        $eval: async seletor => seletor === '#csCompleto' ? false : p.documento,
        evaluate: async () => {},
        type: async () => {},
        frames: () => [frame],
        close: async () => {},
      };
      try {
        return await executar(page, { cookies: async () => [] });
      } finally {
        if (navegadores === 1) {
          cdp.emit('Fetch.requestPaused', eventoPost);
          await postTratado;
        }
      }
    },
  });
  const servidor = criarServidorEstadual({
    token: 'token-interno-testes', ufs: ['AM'],
    am: atendimento.consultar, registrar: criarRegistroPedidos(pedidos), fila: emFila,
  });
  await new Promise(resolve => servidor.listen(0, '127.0.0.1', resolve));
  t.after(async () => {
    servidor.closeAllConnections();
    await new Promise(resolve => servidor.close(resolve));
  });
  const pedir = async () => (await fetch('http://127.0.0.1:' + servidor.address().port + '/sefaz-am/certidao', {
    method: 'POST', headers: { Authorization: 'Bearer token-interno-testes' }, body: JSON.stringify(p),
  })).json();

  assert.deepEqual(await pedir(), { estado: 'FALHA', codigo: 'AM_NADA_ENVIADO', posts: 0, recuperavel: true });
  assert.deepEqual(enviados, []);
  assert.deepEqual(bloqueados, [requestId]);
  assert.deepEqual(await readdir(atos), []);
  assert.deepEqual(await readdir(pedidos), []);

  assert.equal((await pedir()).codigo, 'ATO_AM_A_CONFERIR_SEM_REPETICAO');
  assert.deepEqual(enviados, [requestId]);
  assert.equal(JSON.parse(await readFile(join(pasta, 'post.json'), 'utf8')).documento, p.documento);
  assert.equal((await atendimento.consultar(p)).codigo, 'INTENCAO_AM_INVALIDA_OU_JA_RESERVADA');
  assert.equal((await pedir()).codigo, 'PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO');
  assert.equal(navegadores, 2);
  assert.deepEqual(logs.slice(0, 2).map(log => log.posts), [0, 1]);
});
test('AM recuperação confere dono alvo e hashes sem navegador ou rede',async t=>{
 const base=await fixture(t),p=pedido(),plano=conferirIntencaoAm(p),dir=await abrirIntencaoAm(base,plano,true);
 const html=Buffer.from('Certidão Nº: 12345678 Data: 03/11/2026 Válida até: 03/12/2026 CERTIDÃO NEGATIVA DE DÉBITOS CNPJ: 63.112.970/0001-07 SEFAZ Dívida Ativa do Estado PGE não foram identificados débitos fiscais em atraso','latin1'),pdf=Buffer.from('%PDF-local');
 await gravarPrivadoAm(dir,'original.html',html);await gravarPrivadoAm(dir,'impressao.pdf',pdf);
 await gravarPrivadoAm(dir,'resultado.json',JSON.stringify({estado:'SUCESSO',posts:1,html_sha256:hash(html),sha256:hash(pdf)}));
 const a=await criarAtendimentoAm({base,token:'token-interno-testes',comChrome:()=>assert.fail('Não abrir navegador')});
 const r=await a.recuperar(p);assert.equal(r.estado,'SUCESSO');assert.equal(r.recuperacao,'ARQUIVO_LOCAL_SEM_ORIGEM');assert.equal(r.html_base64,html.toString('base64'));
 assert.equal((await a.recuperar({...p,responsavel_id:'43'})).estado,'FALHA');
 assert.equal((await a.recuperar({...p,documento:'44230464000160'})).estado,'FALHA');
});
test('AM contexto de sessão e cookies não ficam em texto claro no checkpoint',async t=>{
 const base=await fixture(t),p=pedido(),dir=await abrirIntencaoAm(base,conferirIntencaoAm(p),true);
 await registradorPrivadoAm(dir,'token-interno-testes')('SESSAO',{cookies:[{name:'sessao',value:'COOKIE_PRIVADO_TESTE'}]});
 const s=await readFile(join(dir,'1-SESSAO.enc'),'utf8');assert.equal(s.includes('COOKIE_PRIVADO_TESTE'),false);assert.equal(JSON.parse(s).versao,1);
});

test('AM queda após gravar HTML e PDF recupera somente artefatos sem rede ou novo desafio',async t=>{
 const base=await fixture(t),p=pedido(),dir=await abrirIntencaoAm(base,conferirIntencaoAm(p),true);
 const html=Buffer.from('Certidão Nº: 12345678 Data: 03/11/2026 Válida até: 03/12/2026 CERTIDÃO NEGATIVA DE DÉBITOS CNPJ: 63.112.970/0001-07 SEFAZ Dívida Ativa do Estado PGE não foram identificados débitos fiscais em atraso','latin1');
 await gravarPrivadoAm(dir,'original.html',html);await gravarPrivadoAm(dir,'impressao.pdf',Buffer.from('%PDF-local'));await gravarPrivadoAm(dir,'post.json',JSON.stringify({documento:p.documento}));
 const a=await criarAtendimentoAm({base,token:'token-interno-testes',comChrome:()=>assert.fail('Sem navegador')});
 const r=await a.recuperar(p);assert.equal(r.estado,'SUCESSO');assert.equal(r.recuperacao,'ARQUIVO_LOCAL_SEM_ORIGEM');assert.equal(r.formato_original,'HTML');
 assert.equal((await a.consultar(p)).codigo,'INTENCAO_AM_INVALIDA_OU_JA_RESERVADA');
});

test('AM lote HTTP local20 usa fila serial real sem cruzar pedidos; duplicatas e outras rotas recusadas',async t=>{
 const base=await fixture(t);let ativos=0,pico=0,atos=0;
 const s=criarServidorEstadual({token:'token-interno-testes',ufs:['AM'],registrar:criarRegistroPedidos(base),fila:emFila,
  am:async p=>{ativos++;pico=Math.max(pico,ativos);atos++;await new Promise(r=>setTimeout(r,2));ativos--;return{estado:'SUCESSO',documento:p.documento,responsavel_id:p.responsavel_id};}});
 await new Promise(r=>s.listen(0,'127.0.0.1',r));t.after(async()=>{s.closeAllConnections();await new Promise(r=>s.close(r));});
 const url='http://127.0.0.1:'+s.address().port,headers={Authorization:'Bearer token-interno-testes'};
 const pedir=async p=>(await fetch(url+'/sefaz-am/certidao',{method:'POST',headers,body:JSON.stringify(p)})).json();
 const pedidos=Array.from({length:20},(_,i)=>({...pedido(),documento:i%2?'44230464000160':'63112970000107',responsavel_id:String(42+i%2)}));
 const resultados=await Promise.all(pedidos.map(pedir));resultados.forEach((r,i)=>{assert.equal(r.documento,pedidos[i].documento);assert.equal(r.responsavel_id,pedidos[i].responsavel_id);});
 assert.equal(atos,20);assert.equal(pico,1);
 for(const r of await Promise.all(pedidos.map(pedir)))assert.equal(r.codigo,'PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO');
 assert.equal((await pedir({...pedidos[0],documento:'44230464000160'})).codigo,'PEDIDO_ID_CONFLITANTE');assert.equal(atos,20);
 for(const uf of['SP','PE','DF'])assert.equal((await fetch(url+'/sefaz-'+uf.toLowerCase()+'/certidao',{method:'POST',headers})).status,404);
 assert.equal((await fetch(url+'/estado')).status,401);
});

test('AM desativa o observador da máscara antes de digitar todos os dígitos do CNPJ', async t => {
  const base = await fixture(t);
  const p = { ...pedido(), documento: '12345678000190' };
  const cdp = Object.assign(new EventEmitter(), { send: async () => {}, detach: async () => {} });
  const logs = [];
  let vigiaMascara = true;
  let valor = '';
  let chegouAoCaptcha = false;
  const window = {
    jQuery: seletor => ({
      unmask() {
        // O plugin cancela o intervalo somente pela chave usada na chamada a mask().
        if (seletor === '.mascara-cpfcnpj') vigiaMascara = false;
      },
    }),
    removerMascara() { window.jQuery('#nrDocumento').unmask(); },
  };
  const page = {
    target: () => ({ createCDPSession: async () => cdp }),
    goto: async () => {},
    evaluate: async fn => runInNewContext(`(${fn})()`, { window }),
    type: async (seletor, documento) => {
      assert.equal(seletor, '#nrDocumento');
      // A máscara reinstalada durante a digitação pode alterar o resultado do preenchimento.
      valor = vigiaMascara ? '12.346.700/0901-85' : documento;
    },
    $eval: async (seletor, fn) => fn(seletor === '#csCompleto' ? { checked: false } : { value: valor }),
    frames: () => { chegouAoCaptcha = true; return []; },
    close: async () => {},
  };
  const atendimento = await criarAtendimentoAm({
    base, token: 'token-interno-testes', comChrome: async (_rotulo, executar) => executar(page),
    registrarFalha: (_mensagem, contexto) => logs.push(contexto),
  });

  const resultado = await atendimento.consultar(p);

  assert.equal(valor, p.documento);
  assert.equal(chegouAoCaptcha, true);
  assert.equal(resultado.codigo, 'AM_NADA_ENVIADO');
  assert.deepEqual(logs, [{
    evento: 'SEFAZ_AM_FALHA', etapa: 'captcha', codigo: 'CAPTCHA_AM_AUSENTE', posts: 0,
  }]);
  assert.deepEqual(await readdir(base), []);
});

test('AM registra etapa e código de falha do navegador sem expor a exceção', async t => {
  const base = await fixture(t);
  const p = pedido();
  const logs = [];
  const atendimento = await criarAtendimentoAm({
    base, token: 'token-interno-testes',
    comChrome: async () => { throw Error('erro privado com ' + p.documento); },
    registrarFalha: (_mensagem, contexto) => logs.push(contexto),
  });

  assert.equal((await atendimento.consultar(p)).codigo, 'AM_NADA_ENVIADO');
  assert.deepEqual(logs, [{
    evento: 'SEFAZ_AM_FALHA', etapa: 'navegador', codigo: 'ERRO_AM_NA_ETAPA', posts: 0,
  }]);
});
