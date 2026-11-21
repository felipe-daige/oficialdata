// Cliente de linha de comando da ponte CDP (/estado/cdp-ponte.mjs).
// uso: node /estado/cdp.mjs <metodo|eval> [paramsJSON|expressao]
const [, , metodo, arg] = process.argv;
const pedir = async (corpo) => {
  const r = await fetch('http://127.0.0.1:9333/', {
    method: 'POST', headers: { 'content-type': 'application/json' },
    body: JSON.stringify(corpo), signal: AbortSignal.timeout(40000),
  });
  return r.json();
};
const saida = metodo === 'eval'
  ? await pedir({ m: 'Runtime.evaluate', p: { expression: arg, returnByValue: true, awaitPromise: true } })
  : await pedir({ m: metodo, p: arg ? JSON.parse(arg) : {} });
const v = saida?.ok?.result?.value;
console.log(v !== undefined ? (typeof v === 'string' ? v : JSON.stringify(v)) : JSON.stringify(saida).slice(0, 4000));
