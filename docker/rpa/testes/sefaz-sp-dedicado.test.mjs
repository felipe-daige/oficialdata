import test from 'node:test';import assert from 'node:assert/strict';
import { conferirBaseDedicadoSp, conferirChromeDedicadoSp, conferirEndpointDedicadoSp, processoRegistradoSp } from '../src/sefaz-sp/dedicado.mjs';
test('SP após reinício ignora PID reutilizado e recusa argv divergente no mesmo processo',()=>{
 const m={inicio:'100'};
 assert.equal(processoRegistradoSp(m,null,()=>assert.fail()),false);
 assert.equal(processoRegistradoSp(m,{inicio:'200',argv:['outro']},()=>assert.fail()),false);
 assert.throws(()=>processoRegistradoSp(m,{inicio:'100',argv:['outro']},()=>false),/IDENTIDADE_DIVERGENTE/);
 assert(processoRegistradoSp(m,{inicio:'100',argv:['chrome']},()=>true));
});
test('SP processo zumbi ou morto não ocupa navegador, mesmo com PID e início antigos',()=>{
 for(const estado of['Z','X'])assert.equal(processoRegistradoSp({inicio:'100'},{inicio:'100',estado,argv:[]},()=>assert.fail('zumbi não possui argv ativo')),false);
 assert(processoRegistradoSp({inicio:'100'},{inicio:'100',estado:'S',argv:['chrome']},()=>true));
});
test('SP recusa porta antiga ocupada por outro navegador ou socket externo', () => {
 const a='38539\n/devtools/browser/abc-123';
 assert(conferirEndpointDedicadoSp(a,{webSocketDebuggerUrl:'ws://127.0.0.1:38539/devtools/browser/abc-123'}));
 for(const url of ['ws://127.0.0.1:38539/devtools/browser/abc-456','ws://externo.example:38539/devtools/browser/abc-123','ws://127.0.0.1:38540/devtools/browser/abc-123','wss://127.0.0.1:38539/devtools/browser/abc-123']) assert(!conferirEndpointDedicadoSp(a,{webSocketDebuggerUrl:url}));
});
test('SP laboratório recusa perfis humanos, caminhos relativos e displays compartilhados', () => {
 assert.equal(conferirBaseDedicadoSp('/estado/sefaz-sp/autonomia-20261105', ':108').perfil, '/estado/sefaz-sp/autonomia-20261105/perfil');
 for (const b of ['/estado/chromes/sefaz-sp-isolado-20261102/perfil','/estado/chromes/sefaz-humano-20261101-2','/tmp/sp','/estado/sefaz-sp/autonomia-20261105/../perfil']) assert.throws(()=>conferirBaseDedicadoSp(b,':108'));
 for(const d of [':90',':0','localhost:108',':108;echo x']) assert.throws(()=>conferirBaseDedicadoSp('/estado/sefaz-sp/autonomia-20261105',d));
});
test('SP reconexão exige perfil exato, porta loopback e processo principal do Chrome', () => {
 const p='/estado/sefaz-sp/autonomia-20261105/perfil',a=['/usr/bin/google-chrome','--user-data-dir='+p,'--remote-debugging-port=0','--remote-debugging-address=127.0.0.1'];
 assert(conferirChromeDedicadoSp(a,p));assert(!conferirChromeDedicadoSp(a,p+'-outro'));
 assert(!conferirChromeDedicadoSp(a.map(x=>x.replace('127.0.0.1','0.0.0.0')),p));assert(!conferirChromeDedicadoSp([...a,'--type=renderer'],p));
});
