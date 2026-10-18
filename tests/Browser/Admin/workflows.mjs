import assert from 'node:assert/strict';

// Complementa cada jornada com escrita pelos controles da página e reload real.
export async function writes(id,{page,context,base,fixture,ids,key,credentials}) {
 async function visit(path){const r=await page.goto(base+path);assert.equal(r.status(),200);await page.locator('#app h1').first().waitFor();}
 async function save(form,button){const action=await form.getAttribute('action');await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.waitForResponse(r=>r.request().method()==='POST'&&r.url()===new URL(action,base).href),button.click()]);}
 if(id==='E02'){
  const filters=page.locator('.mobile-filter-toggle:visible').first();if(await filters.count())await filters.click();
  const form=page.locator('form').filter({has:page.locator('[name=fonte]')});await form.locator('[name=fonte]').selectOption('cnd_federal');await form.locator('[name=q]').fill('titular@admin-e2e.example');await form.locator('button[type=submit]').click();await page.waitForURL(u=>u.searchParams.get('fonte')==='cnd_federal');
  const row=page.locator('.trilha-lote-cab').filter({hasText:'#'+fixture.lote}).first();if(await row.getByRole('button').getAttribute('aria-expanded')!=='true')await row.getByRole('button').click();await row.locator('..').locator('.trilha-fontes').waitFor({state:'visible'});await page.reload();assert.equal(await page.locator('[name=fonte]').inputValue(),'cnd_federal');assert.equal(await page.locator('[name=q]').inputValue(),'titular@admin-e2e.example');
 }
 if(id==='E19'){
  for(const [query,expected] of [['Armazenamento','Armazenamento'],['Membro','Membro'],['cnd_federal','#'],['sem-resultado-998877','Nada encontrado']]){
   await page.locator('.ac-search:visible').first().click();const input=page.getByRole('textbox',{name:'Buscar destino'});const done=page.waitForResponse(r=>r.url().includes('/admin/busca?')&&new URL(r.url()).searchParams.get('q')===query);await input.fill(query);await done;await page.locator('.palette__list[aria-busy=true]').waitFor({state:'hidden'});const text=await page.locator('.palette__list').innerText();assert.ok(text.includes(expected),query+': '+text);await page.keyboard.press('Escape');
  }
 }
 if(id==='E05'){
  const user=new URL(page.url()).pathname.split('/').pop();assert.match(user,/^\d+$/);
  await visit(`/app/admin/usuarios/${user}/editar`);const form=page.locator(`form[action$="/usuarios/${user}"]`).filter({has:page.locator('[name=name]')});
  await form.locator('[name=empresa]').fill('Empresa editada '+key);await form.locator('[name=motivo]').fill('Edição sintética E2E');await save(form,form.getByRole('button',{name:'Salvar usuário'}));
  await page.reload();assert.match(await page.locator('#app').innerText(),/Empresa editada/);
  const credit=page.locator('form[action$="/creditar"]');if(await credit.count()){
   await credit.locator('[name=valor]').fill('5');await credit.locator('[name=motivo]').fill('Saldo sintético para auditar');
   // A ficha já oferece confirmação própria; o teste não cria endpoint paralelo.
   const b=credit.getByRole('button').last();await b.click();
   const modal=page.locator('[data-admin-action-confirm]');await modal.waitFor({state:'visible'});await modal.locator('[data-admin-action-confirm-close]').last().click();await modal.waitFor({state:'hidden'});await b.click();await save(credit,modal.locator('[data-admin-action-confirm-submit]'));await page.reload();assert.match(await page.locator('#app').innerText(),/5,00/);
  }
  await visit(`/app/admin/usuarios/${user}`);
  const deletion=page.locator('[data-admin-delete-form]');await deletion.locator('[name=motivo]').fill('Anonimização exclusivamente sintética');await deletion.locator('[data-admin-delete-open]').click();let dialog=deletion.locator('[data-admin-delete-modal]');await dialog.waitFor();await dialog.locator('[data-admin-delete-close]').last().click();await deletion.locator('[data-admin-delete-open]').click();await dialog.locator('[data-admin-delete-confirm]').fill('ANONIMIZAR');await save(deletion,dialog.locator('[data-admin-delete-submit]'));await page.reload();assert.match(await page.locator('#app').innerText(),/anonimizad|Usuário removido/i);
 }
 if(id==='E09'){
  for(const action of ['casar','descartar']){
   await visit('/app/admin/certidoes-quarentena');const q=ids['quarentena_'+action];const form=page.locator(`form[action$="/${q}/${action}"]`);assert.equal(await form.count(),1);
   if(action==='casar'){await form.locator('[name=pedido_id]').selectOption(String(ids.pedido_casar));await form.locator('[name=status]').selectOption('Negativa');}
   else page.once('dialog',d=>d.accept());
   await save(form,form.getByRole('button'));await page.reload();assert.equal(await page.locator(`form[action$="/${q}/${action}"]`).count(),0);
  }
 }
 if(id==='E10'){
  const pedido=ids.pedido_assistido;await visit('/app/admin/atendimento-assistido');let form=page.locator(`form[action$="/${pedido}/protocolar"]`);
  await form.locator('[name=protocolo]').fill('PROTOCOLO-E2E-'+key);await form.locator('[name=observacao]').fill('Revisão sintética sem envio externo');await save(form,form.getByRole('button'));
  await page.reload();assert.equal(await page.locator(`form[action$="/${pedido}/protocolar"] [name=protocolo]`).inputValue(),'PROTOCOLO-E2E-'+key);
  form=page.locator(`form[action$="/${pedido}/entregar"]`);await form.locator('[name=status]').selectOption('Negativa');await form.locator('[name=arquivo]').setInputFiles({name:'certidao-sintetica.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF')});await save(form,form.getByRole('button',{name:'Entregar documento',exact:true}));
  await page.reload();assert.equal(await page.locator(`form[action$="/${pedido}/protocolar"]`).count(),0);
 }
 if(id==='E11'){
  const card=page.locator('[data-card]').filter({hasText:'Tarefa E2E '+key}).first();await card.locator('details summary').click();const form=card.locator('form').first();await form.locator('[name=nota]').fill('Critério editado '+key);await save(form,form.getByRole('button').first());await page.reload();assert.match(await page.locator('#app').innerText(),/Critério editado/);
 }
 if(id==='E12'){
  await visit('/app/admin/fontes?q=cnd_federal&fonte=cnd_federal');const form=page.locator('[data-af-context] form');await form.locator('[name=preco]').fill('2.34');await save(form,form.getByRole('button',{name:'Salvar alterações'}));await page.reload();await page.locator('[data-af-context] [name=preco]').waitFor();assert.equal(Number(await page.locator('[data-af-context] [name=preco]').inputValue()),2.34);
  for(const path of ['/app/admin/provedores','/app/admin/fontes/tempos'])await visit(path);
 }
 if(id==='E13'){
  await visit(`/app/admin/planos/${fixture.plano}/editar`);let form=page.locator(`form[action$="/planos/${fixture.plano}"]`);const seats=form.locator('[name=assentos_inclusos]');await seats.fill('4');await save(form,page.getByRole('button',{name:'Salvar plano',exact:true}));await visit(`/app/admin/planos/${fixture.plano}/editar`);assert.equal(await page.locator('[name=assentos_inclusos]').inputValue(),'4');
  await visit(`/app/admin/kits/${fixture.kit}/editar`);form=page.locator(`form[action$="/kits/${fixture.kit}"]`);const name='Kit revisado '+key;await form.locator('[name=nome]').fill(name);await form.locator('[name="fontes[]"]:checked').uncheck();await form.locator('[name="fontes[]"][value="cadastro"]').check();await save(form,form.getByRole('button',{name:'Salvar kit'}));assert.ok(!new URL(page.url()).pathname.endsWith('/editar'),'Kit recusado: '+(await page.locator('#app').innerText()).slice(0,500));await visit(`/app/admin/kits/${fixture.kit}/editar`);assert.equal(await page.locator('[name=nome]').inputValue(),name);
  await visit(`/app/admin/acordos/${fixture.acordo}/editar`);form=page.locator('form[action$="/assinatura"]');await form.locator('[name="condicoes[rotulo]"]').fill('Acordo revisado '+key);await form.locator('[name=motivo]').fill('Condição sintética de validação');await save(form,form.getByRole('button',{name:/Salvar/}));await visit(`/app/admin/acordos/${fixture.acordo}/editar`);assert.equal(await page.locator('[name="condicoes[rotulo]"]').inputValue(),'Acordo revisado '+key);
  await visit('/app/admin/comercial');form=page.locator('form[action$="/comercial/minimum_deposit"]');await form.locator('[name=valor]').fill('51');await save(form,form.getByRole('button',{name:/Salvar/}));await page.reload();assert.equal(Number(await page.locator('form[action$="/comercial/minimum_deposit"] [name=valor]').inputValue()),51);
  await visit('/app/admin/cadastro');const importar=page.locator('form[action$="/cadastro/importar-padrao"]');if(await importar.count())await save(importar,importar.getByRole('button'));
  const details=page.locator('details').filter({has:page.locator('form[action$="/cadastro/opcoes"]')});if(await details.count())await details.locator('summary').click();form=page.locator('form[action$="/cadastro/opcoes"]');await form.locator('[name=slug]').fill('e2e-'+Date.now().toString().slice(-10));await form.locator('[name=label]').fill('Opção sintética '+key);await save(form,form.getByRole('button',{name:'Criar opção'}));await page.reload();assert.match(await page.locator('#app').innerText(),/Opção sintética/);
 }
 if(id==='E14'){
  const composer=page.locator('#wa-texto');await composer.fill('Rascunho sintético '+key);
  if(page.viewportSize().width<1024)await page.locator('[data-wa-voltar="lista"]:visible').click();
  await Promise.all([page.waitForResponse(r=>r.url().endsWith(`/${fixture.outra_conversa}/mensagens`)),page.locator(`[data-wa-abrir="${fixture.outra_conversa}"]`).click()]);
  if(page.viewportSize().width<1024)await page.locator('[data-wa-voltar="lista"]:visible').click();
  await Promise.all([page.waitForResponse(r=>r.url().endsWith(`/${fixture.conversa}/mensagens`)),page.locator(`[data-wa-abrir="${fixture.conversa}"]`).click()]);await page.waitForFunction(expected=>document.querySelector('#wa-texto')?.value===expected,'Rascunho sintético '+key);
  await composer.fill('[FALHAR] '+key);const failed=await Promise.all([page.waitForResponse(r=>r.request().method()==='POST'&&r.url().endsWith(`/${fixture.conversa}/enviar`)),page.getByRole('button',{name:'Enviar',exact:true}).click()]);assert.ok(failed[0].status()>=400,'Falha sintética deve retornar erro');assert.match(await composer.inputValue(),/FALHAR/);await page.getByRole('button',{name:'Enviar',exact:true}).waitFor({state:'visible'});await composer.fill('Envio recuperado '+key+' '+Date.now());const sent=await composer.inputValue();await page.getByRole('button',{name:'Enviar',exact:true}).click();await page.locator('#wa-mensagens').getByText(sent,{exact:true}).waitFor();
  await page.locator('#wa-arquivo').setInputFiles({name:'anexo-e2e.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\n%%EOF')});await page.getByRole('button',{name:'Enviar',exact:true}).click();await page.locator('#wa-mensagens').getByText('anexo-e2e.pdf',{exact:true}).last().waitFor();
 }
 if(id==='E15'){
  await visit('/app/admin/novidades');const form=page.locator('form[action$="/admin/novidades"]');const title='Novidade sintética '+key+' '+Date.now();await form.locator('[name=titulo]').fill(title);await form.locator('[name=resumo]').fill('Resumo de teste isolado');await form.locator('[name=conteudo]').fill('Conteúdo de teste isolado');await form.locator('[name=publicar_agora]').check();await save(form,form.getByRole('button'));await page.reload();await page.getByText(title,{exact:true}).first().waitFor();
 }
 if(id==='E16'){
  await visit('/app/admin/mapas');const form=page.locator('form[action$="/mapas/teto"]');await form.locator('[name=teto_mensal_reais]').fill('123.45');await save(form,form.getByRole('button'));await page.reload();assert.equal(Number(await page.locator('[name=teto_mensal_reais]').inputValue()),123.45);
  await visit('/app/admin/bases-locais');const scheduled=page.locator('form[action$="/atualizar"]').filter({has:page.locator('button[type=submit]:enabled')}).first();if(await scheduled.count())await save(scheduled,scheduled.locator('button[type=submit]').first());await page.reload();assert.match(await page.locator('#app').innerText(),/agendad|fila|executando/i);
 }
}
