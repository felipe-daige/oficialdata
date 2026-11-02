/** Fixture Chromium com submissão inteiramente interceptada; nenhuma certidão real. */
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { capturarAtoPe } from '../src/sefaz-pe/ato.mjs';
const puppeteer = createRequire('/app/package.json')('puppeteer-core');
const pdf = Buffer.from('%PDF-1.4\nfixture local, não certidão\n%%EOF');
const url = 'https://atendimento.sefaz.pe.gov.br/fixture-ato';
let posts = 0, inesperadas = 0, marcadores = 0;
const html = `<!doctype html><h1>Certidão Negativa</h1>
<form><input ng-model="filtro"><button type="button" ng-click="filtrar()">Pesquisar</button></form>
<script>
const scope={selectedOption:'2',filtro:'',isValid:false,result:null,showResponse:false};
scope.executeFaaS=async function(nome,request){
 const r=await fetch('/fixture-faas',{method:'POST',body:JSON.stringify(request)});
 scope.result=(await r.json()).response.data;scope.showResponse=true;
 document.querySelector('form').remove();
};
scope.certidaoNegativa=function(){return scope.executeFaaS('IntegracaoSefazCertidao',{
 data:{tp:scope.selectedOption,nuDoc:scope.filtro.replace(/[.\\/\\-]/g,'')}
})};
scope.filtrar=function(){if(scope.isValid)scope.certidaoNegativa()};
window.angular={element:()=>({scope:()=>scope})};
document.querySelector('input').addEventListener('input',e=>{
 scope.filtro=e.target.value;scope.isValid=scope.filtro.replace(/[.\\/\\-]/g,'')==='63112970000107';
});
document.querySelector('button').addEventListener('click',()=>scope.filtrar());
</script>`;
const browser = await puppeteer.launch({ executablePath: '/usr/bin/google-chrome', headless: true,
  args: ['--no-sandbox', '--disable-background-networking', '--disable-component-update',
    '--no-first-run', '--no-default-browser-check'] });
try {
  const page = await browser.newPage();
  await page.setRequestInterception(true);
  page.on('request', req => {
    if (req.url() === url) return req.respond({ status: 200, contentType: 'text/html', body: html });
    if (req.url() === 'https://atendimento.sefaz.pe.gov.br/fixture-faas' && req.method() === 'POST') {
      posts++;
      assert.deepEqual(JSON.parse(req.postData()).data, { tp: '2', nuDoc: '63112970000107' });
      return req.respond({ status: 200, contentType: 'application/json',
        body: JSON.stringify({ response: { data: { base64: pdf.toString('base64') } } }) });
    }
    if (req.url() === 'https://atendimento.sefaz.pe.gov.br/favicon.ico') return req.respond({ status: 204 });
    inesperadas++;return req.abort();
  });
  await page.goto(url);
  const adapter = { avaliar: expr => page.evaluate(expr) };
  const opcoes = { confirmo: true, timeout: 5000, marcarInicio: async () => { marcadores++; } };
  const r = await capturarAtoPe(adapter, '63112970000107', opcoes);
  assert.deepEqual(r.bytes, pdf);
  assert.equal(posts, 1);
  assert.equal(marcadores, 1);
  assert.equal(inesperadas, 0);
  // Mesmo com o form removido pelo retorno, os bytes foram preservados e não há reenvio.
  await assert.rejects(capturarAtoPe(adapter, '63112970000107', opcoes));
  assert.equal(posts, 1);
  // Uma SPA pode redesenhar o formulário sem criar outro window. Isso não libera o marker.
  await page.evaluate(() => {
    document.body.insertAdjacentHTML('beforeend', '<form><input ng-model="filtro"><button type="button" ng-click="filtrar()">Pesquisar</button></form>');
    const scope = window.angular.element(document.querySelector('button')).scope();
    scope.filtro = '';scope.result = null;scope.isValid = false;scope.showResponse = false;
  });
  await assert.rejects(capturarAtoPe(adapter, '63112970000107', opcoes), /PREFLIGHT/);
  assert.equal(posts, 1);
  // Entrada regular nova preserva o browser/sessão e cria contexto de documento separado.
  await page.goto(url);
  const outro = await capturarAtoPe(adapter, '63112970000107', opcoes);
  assert.deepEqual(outro.bytes, pdf);
  assert.equal(posts, 2);assert.equal(marcadores, 2);assert.equal(inesperadas, 0);
  console.log(JSON.stringify({ chrome_real: true, fixture_interceptada: true, posts_locais: posts,
    pdf_original_capturado: true, formulario_removido_apos_resposta: true, sem_reenvio: true,
    reuso_spa_recusado: true, entrada_nova_isola_contexto: true,
    requisicoes_liberadas_para_origem: 0, veredito: r.veredito, gate_aberto: false }));
} finally { await browser.close(); }
