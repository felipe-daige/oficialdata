import { mkdir, open, readFile, rename, unlink } from 'node:fs/promises';
import { join } from 'node:path';

/** Intenção em disco antes do ato, fsync antes de devolver. Nunca expira para permitir retry. */
export function estadoPedidosVm(raiz = '/estado/onr/vm/pedidos') {
  const arquivo = chave => {
    if (!/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i.test(chave)) throw new Error('chave VM inválida');
    return join(raiz, `${chave}.json`);
  };
  const sincronizarDiretorio = async () => { const d = await open(raiz, 'r'); try { await d.sync(); } finally { await d.close(); } };
  const persistir = async (path, valor, modo) => {
    const f = await open(path, modo, 0o600);
    try { await f.writeFile(JSON.stringify(valor)); await f.sync(); } finally { await f.close(); }
  };
  return {
    async ler(chave) {
      try { return JSON.parse(await readFile(arquivo(chave), 'utf8')); }
      catch (e) { if (e.code === 'ENOENT') return null; throw e; }
    },
    async reservar(chave, valor) {
      const path = arquivo(chave);
      if (!/^[a-f0-9]{64}$/.test(valor.identidade)) throw new Error('identidade VM inválida');
      await mkdir(raiz, { recursive: true });
      // Duas chaves/finalidades/dias do mesmo imóvel também são perigosos. A intenção não expira;
      // uma reserva parcialmente gravada exige reconciliação humana, nunca outro ato.
      const imovel = valor.imovel ?? valor.identidade;
      if (!/^[a-f0-9]{64}$/.test(imovel)) throw new Error('imóvel VM inválido');
      try {
        await persistir(join(raiz, `${imovel}.reserva`), { chave }, 'wx');
        await sincronizarDiretorio();
        await persistir(path, valor, 'wx');
        await sincronizarDiretorio();
        return true;
      } catch (e) { if (e.code === 'EEXIST') return false; throw e; }
    },
    /** Solta a reserva do imóvel SÓ quando ela é desta chave, depois de gravar o desfecho sem ato. */
    async liberar(chave, valor) {
      const imovel = valor.imovel ?? valor.identidade;
      if (!/^[a-f0-9]{64}$/.test(imovel)) throw new Error('imóvel VM inválido');
      await this.gravar(chave, valor);
      const reserva = join(raiz, `${imovel}.reserva`);
      try {
        if (JSON.parse(await readFile(reserva, 'utf8')).chave !== chave) return;
        await unlink(reserva);
        await sincronizarDiretorio();
      } catch (e) { if (e.code !== 'ENOENT') throw e; }
    },
    async gravar(chave, valor) {
      const path = arquivo(chave);
      await persistir(`${path}.tmp`, valor, 'w');
      await rename(`${path}.tmp`, path);
      await sincronizarDiretorio();
    },
  };
}
