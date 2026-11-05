import { ENTRADA_RR } from './medicao.mjs';
export function conferirDownloadRr(url) {
  const u = new URL(url);
  if (u.origin !== new URL(ENTRADA_RR).origin || u.pathname !== '/cnd/servlet/aprc_util_geradownload'
    || u.username || u.password || u.hash || !/^\?[A-Za-z0-9_+/%=-]{30,2000}$/.test(u.search)) throw Error('DOWNLOAD_RR_FORA_CONTRATO');
  return u.href;
}
export function extrairDownloadRr(bytes) {
  const j = JSON.parse(bytes.toString('utf8'));
  if (!Array.isArray(j.gxCommands) || j.gxCommands.length !== 1 || !j.gxCommands[0]?.redirect
    || typeof j.gxCommands[0].redirect.url !== 'string') throw Error('EMISSAO_RR_SEM_REDIRECT_UNICO');
  const url = j.gxCommands[0].redirect.url;
  if (!url.startsWith('aprc_util_geradownload?')) throw Error('REDIRECT_RR_DIVERGENTE');
  return conferirDownloadRr(new URL(url, ENTRADA_RR).href);
}
