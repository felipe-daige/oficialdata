/**
 * Impressora do catálogo comercial — roda no contêiner de RPA, onde há Google Chrome.
 *
 *   NODE_PATH=/app/node_modules node imprimir.js <entrada.html> <saida.pdf>
 *
 * ## Por que não é `google-chrome --headless --print-to-pdf`
 *
 * Porque aquele caminho não sabe numerar página: o CLI só tem o `--no-pdf-header-footer`, que
 * DESLIGA, e nenhum jeito de ligar com conteúdo próprio. Cabeçalho e rodapé exigem
 * `page.pdf({ displayHeaderFooter })`, que só existe pelo protocolo — daí o puppeteer, que já
 * está instalado aqui e é o mesmo que imprime o Portal da Transparência.
 *
 * ## Por que o script mora em `resources/` e não em `docker/rpa/src/`
 *
 * `docker/rpa` é contexto de BUILD: o que está lá só entra no contêiner quando a imagem é
 * reconstruída, e reconstruir aquela imagem mexe com ONR, CND Federal, CNDT, JUCER, TJMG e MPSP.
 * `resources/` é bind-mount do app, então o `catalogo:pdf` copia este arquivo para o volume
 * compartilhado a cada geração e o que roda é sempre a versão do repositório.
 *
 * ## 🔴 Por que imprime DUAS vezes e costura
 *
 * O Chrome desenha cabeçalho e rodapé em TODAS as páginas, e não há como excluir uma. A primeira
 * versão apostou que `@page sangria{margin:0}` bastaria — a faixa de margem não existe na capa,
 * logo não haveria onde desenhar. **Era falso:** `pdftotext` da página 1 devolvia o cabeçalho e o
 * "1 / 21" normalmente, e na prateleira clara do pé da capa o rodapé caía sobre papel, visível.
 *
 * Capa e contracapa são peças fechadas: número de página numa delas é o mesmo erro de imprimir
 * "2 / 21" na capa de um livro. Então:
 *
 *   1. uma passada SEM cabeçalho, inteira — dela saem a capa e a contracapa;
 *   2. outra COM cabeçalho, só do miolo (`pageRanges`);
 *   3. `pdfunite` costura capa + miolo + contracapa.
 *
 * Custa ~3 s a mais e resolve sem polyfill. `pdfseparate` e `pdfunite` são do poppler, que já está
 * no contêiner (é o mesmo que gera as prévias em PNG).
 *
 * 🔴 **`preferCSSPageSize: true` é obrigatório:** sem ele o puppeteer impõe a própria margem a
 * todas as páginas e a página nomeada `@page sangria{margin:0}` deixa de valer — capa e contracapa
 * perderiam a sangria e o navy sairia com moldura branca.
 */
const { execFile } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { promisify } = require('node:util');

const puppeteer = require('puppeteer-core');

const executar = promisify(execFile);

// 🔴 O corpo do template nasce com `font-size:0` no Chrome: sem declarar tamanho, o cabeçalho é
// desenhado e fica invisível — o que parece "o parâmetro não funcionou".
//
// ⚠️ E **flex não vale aqui**. O template é renderizado num contexto próprio, reduzido: a primeira
// versão usava `display:flex; justify-content:space-between` e saiu "oficialdata.com.br3 / 21",
// com os dois lados colados. Tabela de uma linha é o que se comporta.
//
// A caixa do template ocupa a largura INTEIRA do papel, margens incluídas: o recuo de 15mm que
// alinha com o miolo entra como padding, e `border-box` o mantém dentro dos 100%.
//
// 🔴 **Nada de aspas duplas aqui dentro.** Este texto é interpolado em `style="…"`, e a primeira
// versão tinha `font-family:…,"Segoe UI",…`: a aspa FECHAVA o atributo no meio, e `font-size`,
// `width` e `padding` viravam lixo fora dele. O cabeçalho saía com ~1pt de altura, espremido em
// 12pt de largura na borda esquerda — e três hipóteses erradas (sangria, box-sizing, largura do
// pai) foram testadas antes de o bbox mostrar que o texto inteiro estava encolhido. Segoe UI nem
// existe no contêiner Linux; a pilha genérica basta.
const ESTILO = 'box-sizing:border-box;font-family:system-ui,sans-serif;'
    + 'font-size:7.5pt;color:#7A8CA3;width:100%;padding:0 15mm;';

const CABECALHO = `<div style="${ESTILO}text-align:right;">`
    + '<span class="title"></span>'
    + '</div>';

const RODAPE = `<div style="${ESTILO}">`
    + '<table style="width:100%;border:0;border-collapse:collapse;"><tr>'
    + '<td style="text-align:left;">oficialdata.com.br</td>'
    + '<td style="text-align:right;"><span class="pageNumber"></span> / <span class="totalPages"></span></td>'
    + '</tr></table>'
    + '</div>';

/**
 * 🔴 Neutraliza a página nomeada da sangria — e sem isto NÃO HÁ numeração.
 *
 * Medido com `pdftotext -bbox`: enquanto `@page sangria{margin:0}` coexiste com o `@page` padrão,
 * o Chrome dimensiona a faixa do cabeçalho pela MENOR margem declarada no documento, que é zero.
 * A caixa colapsa para ~12pt numa página de 595pt e o cabeçalho sai espremido na borda esquerda —
 * presente no `pdftotext`, invisível na folha. Parece parâmetro ignorado; é caixa sem largura.
 *
 * A saída existe porque a impressão já são duas passadas: a passada do MIOLO não precisa da
 * sangria (a capa e a contracapa dela são descartadas na costura), então ela roda com a regra
 * desfeita e ganha a faixa inteira. A passada das capas mantém a sangria e não tem cabeçalho.
 */
async function desfazerSangria(pagina) {
    await pagina.addStyleTag({
        content: '@page sangria { margin: 15mm 15mm 16mm }'
            // ⚠️ Sem a sangria, capa e contracapa (`height:297mm`) não cabem nos 266mm úteis e
            // transbordam: a primeira tentativa saiu com 23 páginas contra 21, e a costura pediu
            // a página 23 de um arquivo de 21. As duas são descartadas desta passada, então basta
            // que cada uma continue ocupando EXATAMENTE uma folha — cortada, tanto faz.
            + ' .capa, .cta { height: calc(297mm - 31mm) !important; overflow: hidden !important }',
    });
}

async function imprimir(pagina, arquivo, comCabecalho, intervalo = '') {
    await pagina.pdf({
        path: arquivo,
        printBackground: true,
        preferCSSPageSize: true,
        displayHeaderFooter: comCabecalho,
        headerTemplate: comCabecalho ? CABECALHO : '<span></span>',
        footerTemplate: comCabecalho ? RODAPE : '<span></span>',
        pageRanges: intervalo,
    });
}

/** Quantas páginas o PDF tem, pelo `pdfinfo` do poppler. */
async function paginas(arquivo) {
    const { stdout } = await executar('pdfinfo', [arquivo]);
    const achado = stdout.match(/^Pages:\s+(\d+)$/m);

    if (!achado) {
        throw new Error(`não consegui contar as páginas de ${arquivo}`);
    }

    return Number(achado[1]);
}

/**
 * Extrai um intervalo em arquivos de uma página só e devolve os caminhos, na ordem.
 * `pdfseparate` numera a saída pelo índice ORIGINAL, não por 1 — daí o mapa pelo intervalo.
 */
async function separar(origem, de, ate, molde) {
    await executar('pdfseparate', ['-f', String(de), '-l', String(ate), origem, `${molde}-%d.pdf`]);

    const saidas = [];
    for (let n = de; n <= ate; n += 1) {
        saidas.push(`${molde}-${n}.pdf`);
    }

    return saidas;
}

(async () => {
    const [, , entrada, saida] = process.argv;

    if (!entrada || !saida) {
        console.error('uso: node imprimir.js <entrada.html> <saida.pdf>');
        process.exit(2);
    }

    const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'catalogo-'));
    const comCabecalho = path.join(temp, 'com.pdf');
    const semCabecalho = path.join(temp, 'sem.pdf');

    const navegador = await puppeteer.launch({
        executablePath: '/usr/bin/google-chrome',
        // Perfil DENTRO do temporário desta impressão, que o `finally` apaga. Sem isto o puppeteer
        // deixa um `puppeteer_dev_chrome_profile-*` no /tmp do contêiner de RPA a cada geração —
        // e aquele /tmp é compartilhado com os robôs de ONR, CND Federal e CNDT.
        userDataDir: path.join(temp, 'perfil'),
        // O sandbox do chromium precisa de CAP_SYS_ADMIN, que este contêiner não tem. O isolamento
        // aqui é o contêiner, não o sandbox — mesma razão do `navegador.js` do RPA.
        args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-gpu'],
    });

    try {
        const pagina = await navegador.newPage();

        // `networkidle0` e não `load`: o HTML traz fontes e brasões como data URI, que o Chrome
        // decodifica depois do `load`. Imprimir antes disso sai com a fallback do sistema.
        await pagina.goto(`file://${entrada}`, { waitUntil: 'networkidle0', timeout: 60000 });

        // A ordem importa: a passada SEM cabeçalho é a que conserva a sangria das capas, e
        // `desfazerSangria()` não tem volta dentro da mesma página.
        await imprimir(pagina, semCabecalho, false);
        const total = await paginas(semCabecalho);

        if (total < 3) {
            // Peça curta demais para ter miolo: sai inteira sem numeração, que é o menor erro.
            fs.copyFileSync(semCabecalho, saida);
            console.log(`${total} página(s), sem miolo para numerar`);

            return;
        }

        await desfazerSangria(pagina);

        // 🔴 O miolo sai numa passada SÓ, por `pageRanges`, e não recortado página a página. A
        // primeira costura separava as 20 páginas do miolo com `pdfseparate`: cada arquivo de uma
        // página carregava a PRÓPRIA cópia das fontes embutidas, o `pdfunite` não deduplica, e o
        // PDF foi de 1,3 MB para 6,4 MB — pesado para anexo, que é o uso da peça. Agora são três
        // arquivos na costura, e três cópias em vez de 22.
        //
        // O Chrome numera pelo DOCUMENTO, não pelo intervalo: a primeira página deste arquivo sai
        // "2 / N", que é o que o leitor precisa ver.
        await imprimir(pagina, comCabecalho, true, `2-${total - 1}`);

        // 🔴 A costura só é válida com as MESMAS páginas no mesmo lugar nas duas passadas. Se a
        // passada numerada quebrar diferente, a página 12 dela é outro conteúdo, e o PDF sairia
        // com capítulos trocados sem erro nenhum. Falhar aqui é o que impede isso.
        const totalMiolo = await paginas(comCabecalho);
        if (totalMiolo !== total - 2) {
            throw new Error(
                `as passadas divergiram: ${total} páginas sem cabeçalho, miolo numerado com `
                + `${totalMiolo} (esperado ${total - 2}) — a costura trocaria conteúdo. `
                + 'Conferir a altura de .capa/.cta em desfazerSangria().',
            );
        }

        const [capa] = await separar(semCabecalho, 1, 1, path.join(temp, 'capa'));
        const [contracapa] = await separar(semCabecalho, total, total, path.join(temp, 'contracapa'));

        await executar('pdfunite', [capa, comCabecalho, contracapa, saida]);

        console.log(`${total} páginas · miolo numerado de 2 a ${total - 1}`);
    } finally {
        await navegador.close();
        fs.rmSync(temp, { recursive: true, force: true });
    }
})().catch((erro) => {
    console.error(erro);
    process.exit(1);
});
