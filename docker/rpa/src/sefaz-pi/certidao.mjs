import { createHash } from 'node:crypto';
import { appendFile, mkdir, readFile, writeFile } from 'node:fs/promises';
import { dirname, isAbsolute, join } from 'node:path';
import { setTimeout as esperar } from 'node:timers/promises';

const ORIGEM = 'https://siatweb.sefaz.pi.gov.br';
const ENTRADA = ORIGEM + '/portal-publico/aplicacao/certido/103';
const API = ORIGEM + '/certidao-ws/certidao/publico';
const SOLICITAR = '/situacao-fiscal-tributaria/solicitacao-certidao';
const FILTRO = '/consultas/consultar-solicitacao-certidao';
const SITEKEY = '6Ld0XmgpAAAAAKAKil0rjRGYTMcJz_oFhmEFbmYs';
const MAX_PDF = 5 * 1024 * 1024;
const LIMITE_TOKENS = 3;
const CONFLITO_VIGENTE = 'Existe uma solicitação aprovada e não vencida para este CPF/CNPJ';
const sha = bytes => createHash('sha256').update(bytes).digest('hex');
const falha = (codigo, campos) => ({ estado: 'FALHA', codigo, recuperavel: false, ...campos });

export function conferirIntencaoPi(c) {
    const documento = String(c?.documento ?? '').replace(/[.\/-]/g, '');
    const digito = pesos => {
        const resto = pesos.reduce((soma, peso, i) => soma + peso * Number(documento[i]), 0) % 11;
        return resto < 2 ? 0 : 11 - resto;
    };
    const pesos = documento.length === 14 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [10, 9, 8, 7, 6, 5, 4, 3, 2];
    if (!/^(\d{11}|\d{14})$/.test(documento) || /^(\d)\1+$/.test(documento)
        || digito(pesos) !== Number(documento.at(-2))
        || digito([pesos[0] === 5 ? 6 : 11, ...pesos]) !== Number(documento.at(-1))
        || !/^[1-9]\d{0,15}$/.test(String(c?.responsavel_id ?? ''))
        || !/^[a-f0-9]{8}-[a-f0-9]{4}-[45][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i.test(c?.pedido_id ?? '')
        || Object.keys(c).some(k => !['documento', 'pedido_id', 'responsavel_id'].includes(k))) {
        throw Error('INTENCAO_PI_INVALIDA');
    }
    return { documento, pedido_id: c.pedido_id.toLowerCase(), responsavel_id: String(c.responsavel_id) };
}

const gravar = (dir, nome, bytes) => writeFile(join(dir, nome), bytes, { flag: 'wx', mode: 0o600 });

async function abrirTela(page, rota, timeout) {
    await page.evaluate(async rota => {
        const nuxt = window.$nuxt;
        if (nuxt.$route.path !== rota) await nuxt.$router.push(rota);
    }, rota);
    await page.waitForFunction(rota => location.pathname === '/certidao' + rota, { timeout }, rota);
    const widget = await page.waitForFunction(() => document.querySelector('iframe[src*="recaptcha"][src*="/anchor"]'),
        { timeout }).catch(() => null);
    if (!widget) return false;
    await widget.dispose();
    return page.evaluate(sitekey => Array.from(document.querySelectorAll('iframe[src*="recaptcha"][src*="/anchor"]'))
        .some(frame => new URL(frame.src).searchParams.get('k') === sitekey), SITEKEY);
}

function dataPi(valor) {
    const partes = /^(\d{2})\/(\d{2})\/(\d{4})(?: (\d{2}:\d{2}:\d{2}))?$/.exec(valor ?? '');
    if (!partes) return null;
    const [, dia, mes, ano, hora = '00:00:00'] = partes;
    const iso = ano + '-' + mes + '-' + dia + 'T' + hora;
    const data = new Date(iso + 'Z');
    return !Number.isNaN(+data) && data.toISOString().slice(0, 19) === iso ? iso : null;
}

export function selecionarVigentePi(itens, documento, agora) {
    const hoje = new Date(agora - 3 * 3600000).toISOString().slice(0, 10);
    return itens.flatMap(item => {
        if (item?.documento !== documento || item.situacao !== 'APROVADA' || String(item.idTipoCertidao) !== '1'
            || !item.caminhoArquivoCertidao || !/^\d{8,20}$/.test(String(item.id ?? ''))) return [];
        const emissao = dataPi(item.emissao);
        const validade = dataPi(item.validade);
        return emissao && validade && emissao.slice(0, 10) <= hoje && validade.slice(0, 10) >= hoje ? [{ item, emissao }] : [];
    }).sort((a, b) => b.emissao.localeCompare(a.emissao))[0]?.item ?? null;
}

async function chamarOrigem(page, metodo, caminho, documento, token, id) {
    return page.evaluate(async ({ metodo, url, documento, token, id }) => {
        const api = window.$nuxt.$api;
        const config = { headers: { tcr: token }, timeout: 20000 };
        try {
            const r = metodo === 'post'
                ? await api.post(url, { documento }, config)
                : await api.get(url, { ...config, params: { page: 0, size: 10, documento, ...(id ? { id } : {}) } });
            return { status: r.status, data: r.data };
        } catch (e) {
            return { status: e.response?.status ?? null, data: e.response?.data ?? null };
        }
    }, { metodo, url: API + caminho, documento, token, id });
}

async function baixarPdf(page, caminho) {
    let url;
    try { url = new URL(caminho); } catch { return null; }
    if (url.origin !== ORIGEM || url.username || url.password || !url.pathname.startsWith('/novosiat/publico/')) return null;

    const base64 = await page.evaluate(async ({ url, limite }) => {
        const blob = await window.$nuxt.$api.$get(url, { responseType: 'blob', timeout: 25000 });
        if (!(blob instanceof Blob) || blob.size > limite || await blob.slice(0, 5).text() !== '%PDF-') return null;
        return new Promise((resolve, reject) => {
            const leitor = new FileReader();
            leitor.onload = () => resolve(leitor.result.split(',')[1]);
            leitor.onerror = reject;
            leitor.readAsDataURL(blob);
        });
    }, { url: url.href, limite: MAX_PDF });
    if (typeof base64 !== 'string' || base64.length > Math.ceil(MAX_PDF / 3) * 4) return null;
    const pdf = Buffer.from(base64, 'base64');
    return pdf.length <= MAX_PDF && pdf.subarray(0, 5).toString() === '%PDF-' ? pdf : null;
}

export function criarAtendimentoPi({ base, emitir = false, autorizar, captcha, comChrome, dormir = esperar,
    timeoutNavegacao = 25000, auditar = () => {}, agora = Date.now } = {}) {
    const pasta = id => join(base, sha('PI:' + id));

    const recuperar = async corpo => {
        let p;
        try { p = conferirIntencaoPi(corpo); } catch { return falha('INTENCAO_PI_INVALIDA'); }
        if (!isAbsolute(base ?? '')) return falha('BASE_PI_INVALIDA');
        try {
            const dir = pasta(p.pedido_id);
            const reserva = JSON.parse(await readFile(join(dir, 'reserva.json'), 'utf8'));
            if (reserva.documento !== p.documento || reserva.responsavel_id !== p.responsavel_id) {
                return falha('INTENCAO_PI_CONFLITANTE');
            }
            const meta = JSON.parse(await readFile(join(dir, 'resultado.json'), 'utf8'));
            if (meta.estado !== 'SUCESSO') return meta;
            const pdf = await readFile(join(dir, 'original.pdf'));
            if (sha(pdf) !== meta.sha256) return falha('RESULTADO_PI_DIVERGENTE');
            return { ...meta, pdf_base64: pdf.toString('base64'), emissao_nova: false, recuperacao: 'RESULTADO_GRAVADO' };
        } catch {
            return falha('PI_SEM_RESULTADO_GRAVADO');
        }
    };

    return { recuperar, async consultar(corpo) {
        let p;
        try { p = conferirIntencaoPi(corpo); } catch { return falha('INTENCAO_PI_INVALIDA'); }
        if (!isAbsolute(base ?? '')) return falha('BASE_PI_INVALIDA');
        const dir = pasta(p.pedido_id);
        if (!emitir || !autorizar || !captcha) return recuperar(corpo);
        await mkdir(base, { recursive: true, mode: 0o700 });
        try { await mkdir(dir, { mode: 0o700 }); } catch (e) {
            if (e.code === 'EEXIST') return recuperar(corpo);
            return falha('RESERVA_PI_INDISPONIVEL');
        }
        await gravar(dir, 'reserva.json', JSON.stringify({ ...p, reservado_em: new Date().toISOString() }));

        let etapa = 'FORMULARIO', custo = 0, tokens = 0, reservou = false;
        const resolver = async (page, acao) => {
            if (tokens >= LIMITE_TOKENS) return null;
            tokens++;
            const inicio = Date.now();
            const leitura = await captcha(page.url(), SITEKEY);
            custo += Number(leitura.custo_usd) || 0;
            auditar(acao, { custo_usd: leitura.custo_usd, ms: Date.now() - inicio, codigo: leitura.codigo ?? null });
            return leitura.token;
        };
        const origem = async (page, nome, ...args) => {
            const inicio = Date.now();
            const resposta = await chamarOrigem(page, ...args);
            auditar(nome, { ...resposta, ms: Date.now() - inicio });
            return resposta;
        };
        let resultado;
        try {
            resultado = await comChrome('sefaz-pi-certidao', async page => {
                await page.goto(ENTRADA, { waitUntil: 'domcontentloaded', timeout: timeoutNavegacao });
                await page.waitForFunction(() => location.pathname.startsWith('/certidao/') && window.$nuxt?.$api && window.$nuxt?.$router,
                    { timeout: timeoutNavegacao });
                if (!await abrirTela(page, SOLICITAR, timeoutNavegacao)) return falha('ORIGEM_MUDOU');
                // Até três tokens previstos, com reserva no livro antes da primeira tarefa paga.
                etapa = 'AUTORIZACAO';
                if (!await autorizar(p)) return falha('PI_TETO_CAPTCHA_ATINGIDO');
                reservou = true;
                etapa = 'CAPTCHA_SOLICITAR';
                const token = await resolver(page, etapa);
                if (!token) return falha('PI_CAPTCHA_INDISPONIVEL');
                etapa = 'SOLICITAR';
                await gravar(dir, 'envio.json', JSON.stringify({ iniciado_em: new Date().toISOString() }));
                const envio = await origem(page, etapa, 'post', '/solicitar/situacaoFiscal', p.documento, token);
                const id = String(envio.data?.id ?? '');
                const vigente = envio.status === 409 && envio.data?.message === CONFLITO_VIGENTE;
                if (!vigente && (envio.status !== 201 || !/^\d{8,20}$/.test(id))) {
                    return falha('PI_SOLICITACAO_RECUSADA', { http_origem: envio.status });
                }

                etapa = 'FILTRO';
                if (!await abrirTela(page, FILTRO, timeoutNavegacao)) return falha('ORIGEM_MUDOU', { id });
                for (const atraso of vigente ? [0] : [5000, 20000]) {
                    await dormir(atraso);
                    const tokenFiltro = await resolver(page, 'CAPTCHA_FILTRO');
                    if (!tokenFiltro) return falha('PI_CAPTCHA_INDISPONIVEL', { id });
                    const consulta = await origem(page, etapa, 'get', '/filtro', p.documento, tokenFiltro, vigente ? null : id);
                    if (consulta.status !== 200 || !Array.isArray(consulta.data?.content)) {
                        return falha('PI_FILTRO_FALHOU', { id, http_origem: consulta.status });
                    }
                    const item = vigente
                        ? selecionarVigentePi(consulta.data.content, p.documento, agora())
                        : consulta.data.content.find(it => String(it?.id) === id && it?.documento === p.documento);
                    if (item?.situacao !== 'APROVADA' || !item.caminhoArquivoCertidao) continue;

                    etapa = 'PDF';
                    const pdf = await baixarPdf(page, item.caminhoArquivoCertidao);
                    if (!pdf) return falha('PI_PDF_INVALIDO', { id: String(item.id) });
                    await gravar(dir, 'original.pdf', pdf);
                    return { estado: 'SUCESSO', id: String(item.id), especieCertidao: item.especieCertidao ?? null,
                        emissao: item.emissao ?? null, validade: item.validade ?? null, tipoSolicitacao: item.tipoSolicitacao ?? null,
                        formato_original: 'PDF', pdf_tipo: 'ORIGINAL', sha256: sha(pdf), reemissao_vigente: vigente };
                }
                return vigente ? falha('PI_VIGENTE_NAO_ENCONTRADA') : falha('NAO_EMITIU_AUTOMATICA', { id });
            });
        } catch {
            resultado = falha(etapa === 'FORMULARIO' ? 'ORIGEM_MUDOU' : 'PI_ATENDIMENTO_INTERROMPIDO', { etapa });
        }
        resultado.custo_usd = Number(custo.toFixed(6));
        resultado.tokens = tokens;
        // O livro reserva o pior caso antes do 1º token; aqui devolve a sobra pelo custo real (21/12/2026).
        if (reservou) await autorizar.conciliar?.(p, resultado.custo_usd)?.catch(() => undefined);
        await gravar(dir, 'resultado.json', JSON.stringify(resultado));
        if (resultado.estado !== 'SUCESSO') return resultado;
        const gravado = await recuperar(corpo);
        if (gravado.estado !== 'SUCESSO') return gravado;
        return { ...gravado, emissao_nova: !resultado.reemissao_vigente,
            recuperacao: resultado.reemissao_vigente ? 'CERTIDAO_VIGENTE' : null };
    } };
}

/** Reserva conservadora por intenção. O atendente serializa os pedidos do PI na fila própria. */
export function criarAutorizacaoAutonomaPi({ livro, tetoUsd = 3, reservaUsd = 0.02 * LIMITE_TOKENS,
    agora = Date.now, ler = readFile, anexar = appendFile }) {
    const autorizar = async p => {
        const mes = new Date(agora() - 3 * 3600000).toISOString().slice(0, 7);
        const bruto = await ler(livro, 'utf8').catch(e => {
            if (e.code === 'ENOENT') return '';
            throw e;
        });
        const linhas = bruto.split('\n').filter(Boolean).map(l => JSON.parse(l));
        const reserva = l => Number.isFinite(l?.reserva_usd) && l.reserva_usd > 0;
        const ajuste = l => Number.isFinite(l?.ajuste_usd) && l.ajuste_usd <= 0 && l.reserva_usd === undefined;
        if (linhas.some(l => !/^\d{4}-\d{2}$/.test(l?.mes) || (!reserva(l) && !ajuste(l)))) {
            throw Error('LIVRO_PI_INVALIDO');
        }
        const gasto = linhas.filter(l => l.mes === mes)
            .reduce((total, l) => total + (reserva(l) ? l.reserva_usd : l.ajuste_usd), 0);
        if (!Number.isFinite(tetoUsd) || tetoUsd <= 0 || gasto + reservaUsd > tetoUsd + 1e-9) return false;
        await anexar(livro, JSON.stringify({ mes, pedido_id: p.pedido_id, reserva_usd: reservaUsd }) + '\n', { mode: 0o600 });
        return true;
    };
    // Conciliação: só devolve (ajuste <= 0). Gasto acima da reserva não acontece com o teto de tokens.
    autorizar.conciliar = async (p, custoUsd) => {
        const real = Number(custoUsd);
        if (!Number.isFinite(real) || real < 0) return false;
        const devolver = Number(Math.min(0, real - reservaUsd).toFixed(6));
        if (devolver === 0) return false;
        const mes = new Date(agora() - 3 * 3600000).toISOString().slice(0, 7);
        await anexar(livro, JSON.stringify({ mes, pedido_id: p.pedido_id, ajuste_usd: devolver }) + '\n', { mode: 0o600 });
        return true;
    };
    return autorizar;
}

export function criarCaptchaPi({ chave, fetchImpl = fetch, dormir = esperar, agora = Date.now } = {}) {
    if (typeof chave !== 'string' || chave.length < 16) throw Error('CAPTCHA_PI_SEM_CHAVE');
    const api = async (rota, dados) => {
        const r = await fetchImpl('https://api.2captcha.com/' + rota, {
            method: 'POST', redirect: 'error', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ clientKey: chave, ...dados }), signal: AbortSignal.timeout(10000),
        });
        return r.json();
    };
    return async (websiteURL, websiteKey) => {
        const criada = await api('createTask', { task: { type: 'RecaptchaV2TaskProxyless', websiteURL, websiteKey } }).catch(() => null);
        if (!criada?.taskId || criada.errorId) return { token: null, custo_usd: null, codigo: criada?.errorCode ?? 'CAPTCHA_PI_TASK_RECUSADA' };
        for (const fim = agora() + 90000; agora() < fim;) {
            await dormir(5000);
            const r = await api('getTaskResult', { taskId: criada.taskId }).catch(() => null);
            if (r?.errorId) return { token: null, custo_usd: null, codigo: r.errorCode };
            if (r?.status === 'ready') {
                const token = r.solution?.gRecaptchaResponse;
                return { token: typeof token === 'string' && token.length > 20 ? token : null,
                    custo_usd: /^\d+(?:\.\d+)?$/.test(r.cost ?? '') ? r.cost : null };
            }
        }
        return { token: null, custo_usd: null, codigo: 'CAPTCHA_PI_TEMPO_ESGOTADO' };
    };
}

let atendimento;
async function atual() {
    if (!atendimento) {
        const { comChromeHonesto } = await import('../navegador-honesto.js');
        const base = process.env.RPA_SEFAZ_PI_ATOS_DIR ?? '/estado/sefaz-pi-api/atos';
        const chave = process.env.RPA_SEFAZ_PI_CAPTCHA_CHAVE;
        const autonomo = process.env.RPA_SEFAZ_PI_AUTONOMO === '1' && typeof chave === 'string' && chave.length >= 16;
        atendimento = criarAtendimentoPi({
            base, emitir: process.env.RPA_SEFAZ_PI_EMITIR === 'true',
            autorizar: autonomo ? criarAutorizacaoAutonomaPi({
                livro: join(dirname(base), 'autonomo-livro.jsonl'), tetoUsd: Number(process.env.RPA_SEFAZ_PI_TETO_USD_MES ?? 3),
            }) : null,
            captcha: autonomo ? criarCaptchaPi({ chave }) : null,
            comChrome: (rotulo, fn) => comChromeHonesto(rotulo, fn, ['--headless=new']),
        });
    }
    return atendimento;
}
export async function pedirCertidaoPi(c) { return (await atual()).consultar(c); }
export async function recuperarCertidaoPi(c) { return (await atual()).recuperar(c); }
