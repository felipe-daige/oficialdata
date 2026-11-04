/** Delta WebForms é um envelope por comprimento; nunca executar JavaScript recebido. */
export const DOWNLOAD_SC = 'https://sat.sef.sc.gov.br/tax.NET/Sat.CtaCte.Web/ExibirCertidaoDebitosFiscais.ashx';
export function blocosDeltaSc(bytes) {
 const s = bytes.toString('utf8'), out = [];let p = 0;
 const campo = () => { const fim = s.indexOf('|', p);if (fim < 0) throw Error('DELTA_SC_INCOMPLETO');const r = s.slice(p, fim);p = fim + 1;return r; };
 while (p < s.length) {
  const n = campo();if (!/^\d{1,8}$/.test(n)) throw Error('DELTA_SC_INVALIDO');
  const tipo = campo(), id = campo(), len = Number(n), texto = s.slice(p, p + len);p += len;
  if (texto.length !== len || s[p++] !== '|') throw Error('DELTA_SC_TRUNCADO');out.push({ tipo, id, texto });
 }
 return out;
}
export function conferirDownloadSc(url) {
 const u = new URL(url);
 if (u.origin + u.pathname !== DOWNLOAD_SC || u.hash || u.username || u.password || [...u.searchParams.keys()].join(',') !== 'rq'
  || !u.searchParams.get('rq') || u.href.length > 8192) throw Error('DOWNLOAD_SC_FORA_CONTRATO');return u.href;
}
export function extrairDownloadSc(bytes) {
 const blocos = blocosDeltaSc(bytes), scripts = blocos.filter(b => b.tipo === 'scriptStartupBlock').map(b => {
  try { const j = JSON.parse(b.texto);return typeof j.text === 'string' ? j.text : ''; } catch { return ''; }
 });
 if (!scripts.some(s => s.includes('Certidão de débitos fiscais criada com sucesso.'))) throw Error('CONSULTA_SC_SEM_CONFIRMACAO');
 const urls = new Set();
 for (let s of scripts) {
  s = s.replace(/\\u0027/g, "'").replace(/\\u0026/g, '&').replace(/&amp;/g, '&');
  for (const m of s.matchAll(/https:\/\/[^\s"'<>\\]+/g)) if (m[0].includes('ExibirCertidaoDebitosFiscais.ashx')) urls.add(conferirDownloadSc(m[0]));
 }
 if (urls.size !== 1) throw Error('DOWNLOAD_SC_AUSENTE_OU_AMBIGUO');return [...urls][0];
}
