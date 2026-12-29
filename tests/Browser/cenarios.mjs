const filtros = new Map();

function normalizar(tema) {
    if (tema === "light") return "claro";
    if (tema === "dark") return "escuro";
    return tema;
}

function filtrar(lista, nome, valor) {
    const pedido = process.env[nome];
    if (!pedido) return lista;

    if (!filtros.has(nome)) {
        const valores = pedido.split(",").map(item => normalizar(item.trim()));
        filtros.set(nome, { valores, disponiveis: new Set(), encontrou: false });
    }
    const filtro = filtros.get(nome);
    return lista.filter(item => {
        const atual = String(valor(item));
        filtro.disponiveis.add(atual);
        const incluir = filtro.valores.includes(normalizar(atual));
        if (incluir) filtro.encontrou = true;
        return incluir;
    });
}

export function larguras(lista) {
    return filtrar(lista, "ESTUDIO_LARGURA", item => Array.isArray(item) ? item[0] : item);
}

export function temas(lista) {
    return filtrar(lista, "ESTUDIO_TEMA", item => Array.isArray(item) ? item[1] : item);
}

// Cada arquivo roda em um processo. Uma lista vazia pode ter correspondência em outro laço.
if (process.env.ESTUDIO_LARGURA || process.env.ESTUDIO_TEMA) {
    process.once("exit", codigo => {
        if (codigo !== 0) return;
        for (const nome of ["ESTUDIO_LARGURA", "ESTUDIO_TEMA"]) {
            if (!process.env[nome]) continue;
            const filtro = filtros.get(nome);
            if (!filtro) {
                console.warn(`Filtro ${nome} ignorado: este teste não tem laço filtrável para ele.`);
            } else if (!filtro.encontrou) {
                console.error(`Nenhum cenário para ${nome}=${process.env[nome]}. Valores disponíveis: ${[...filtro.disponiveis].join(", ")}.`);
                process.exitCode = 1;
            }
        }
    });
}
