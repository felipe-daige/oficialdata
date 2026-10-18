import {createRequire} from 'node:module';
import {pathToFileURL} from 'node:url';
const require=createRequire(import.meta.url);
let modulePath=process.env.ADMIN_PLAYWRIGHT_MODULE;
if(!modulePath){
 try{modulePath=require.resolve('playwright');}
 catch{modulePath=require.resolve('../../../video/node_modules/playwright');}
}
const loaded=await import(pathToFileURL(modulePath).href);
export const chromium=loaded.chromium || loaded.default?.chromium;
if(!chromium) throw new Error('O módulo informado não exporta o Chromium do Playwright.');
