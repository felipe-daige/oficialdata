import { evidenciasAdmin } from '../../Frontend/support/caminhos.mjs';
import {readFile,writeFile,chmod} from 'node:fs/promises';
// Sessão real obtida pelo formulário. Reuso entre viewports evita o rate limit de login;
// não remove middleware, CSRF ou autorização e não fabrica cookies.
export async function login(page, credentials, base, role='admin') {
 const runner=process.argv[1].split('/').pop().replace(/[^a-zA-Z0-9_-]/g,'-');
 const file=`${evidenciasAdmin(process.env.ADMIN_E2E_OUTPUT)}/session-${runner}-${role}.json`;
 try{
  const saved=JSON.parse(await readFile(file,'utf8'));
  if(saved.base===base){await page.context().addCookies(saved.cookies);const target=role==='admin'?'/app/admin':'/app/marketing';const r=await page.goto(base+target);if(r.status()===200&&new URL(page.url()).pathname===target){if(role==='admin')await page.getByRole('heading',{name:'Central do dia',exact:true}).waitFor();else await page.locator('#mkt-fila').waitFor();return;}}
 }catch{}
 await page.goto(base+'/login'+(role==='admin'?'?redirect=/app/admin':''));
 await page.locator('[name=email]').fill(role+'@admin-e2e.example');await page.locator('[name=password]').fill(credentials.password);await page.locator('button[type=submit]').click();
 await page.waitForURL(u=>u.pathname.startsWith('/app/'));
 if(role==='admin')await page.getByRole('heading',{name:'Central do dia',exact:true}).waitFor();
 else await page.locator('#mkt-fila').waitFor();
 await writeFile(file,JSON.stringify({base,cookies:await page.context().cookies()}));await chmod(file,0o600);
}
