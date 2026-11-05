import test from 'node:test';import assert from 'node:assert/strict';
import { chromeFiscalProprio } from '../ferramentas/sefaz-fiscal-supervisor.mjs';
test('supervisor fiscal só encerra processos principais dos seus perfis dedicados',()=>{
 assert(chromeFiscalProprio(['chrome','--user-data-dir=/estado/sefaz-sp/autonomia-20261105-2/perfil']));
 assert(chromeFiscalProprio(['chrome','--user-data-dir=/tmp/sefaz-se-reuso-perfil-123-321-abc']));
 for(const perfil of ['/estado/chromes/sefaz-sp-isolado-20261102/perfil','/estado/chromes/sefaz-humano-20261101-2','/tmp/login-humano/perfil']) assert(!chromeFiscalProprio(['chrome','--user-data-dir='+perfil]));
 assert(!chromeFiscalProprio(['chrome','--type=renderer','--user-data-dir=/estado/sefaz-sp/autonomia-20261105-2/perfil']));
});
