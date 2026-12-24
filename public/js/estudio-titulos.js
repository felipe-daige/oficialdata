"use strict";

// Só para a apresentação de nomes, títulos e rótulos nos dois Estúdios.
// O valor original continua sendo a chave de busca, agrupamento e envio.
(() => {
    const ligacoes = new Set([
        "a", "as", "o", "os", "ao", "aos", "à", "às", "de", "da", "das", "do", "dos",
        "e", "ou", "em", "no", "na", "nos", "nas", "com", "para", "por", "sem", "sob",
        "sobre", "entre", "pelo", "pela", "pelos", "pelas", "até",
    ]);
    const siglas = new Set([
        "CPF", "CNPJ", "PF", "PJ", "RG", "CIN", "CNH", "CTPS", "PIS", "PASEP", "NIT",
        "CEP", "UF", "OAB", "CNJ", "DJEN", "DJE", "ONR", "CNDT", "CND", "CRF", "PDF",
        "FGTS", "INSS", "ICMS", "ISS", "RFB", "PGFN", "SEFAZ", "TCU", "CGU", "MPF",
        "CNS", "CNM", "CNAE", "NIRE", "PGR", "CENPROT", "CADIN", "SIGEF", "CAR", "CCIR", "CIB", "SNCR", "CAFIR",
        "CEIS", "CNEP", "IBGE", "IBAMA", "INPI", "BNDES", "ANVISA", "SICAF",
        "RI", "RIP", "IE", "MPT", "OFAC", "ONU", "ICIJ", "JUCESP", "AVCB", "CEAT", "PEP", "SCPC",
        "CONPRESP", "CONDEPHAAT", "IPHAN", "CETESB", "SPU", "BCB", "SQL",
        "IRPF", "IRPJ", "ITR", "IPTU", "ITBI", "ISSQN", "SPED", "XML", "IPVA",
        "CRLV", "RENAVAM", "DETRAN", "DPVAT", "DDD", "SAJ", "CAC", "CDA", "DOU",
        "STF", "STJ", "TST", "TSE", "TRF", "TRT", "TJ", "TRE", "MP", "AGU", "INCRA",
        "SA", "ME", "MEI", "EPP", "EIRELI", "LTDA", "CIA", "SPE", "SS", "BB", "CEF",
        "AC", "AL", "AP", "AM", "BA", "CE", "DF", "ES", "GO", "MA", "MT", "MS", "MG",
        "PA", "PB", "PR", "PE", "PI", "RJ", "RN", "RS", "RO", "RR", "SC", "SP", "SE", "TO",
    ]);

    globalThis.tituloEstudio = (valor) => {
        const texto = String(valor ?? "").trim();
        if (!texto || /[<>@]|:\/\//.test(texto) || /\.(?:pdf|docx?|xlsx?|png|jpe?g|csv|xml|zip|txt)$/i.test(texto))
            return texto;

        // Preserva identificadores inteiros (inclusive CNPJ alfanumérico) e a pontuação
        // de iniciais, nomes compostos, D'Ávila e S.A.
        return texto.replace(/[\p{L}\p{M}\d./_-]+/gu, (parte, inicio) => {
            if (/\d/.test(parte)) {
                // Sigla com número de região (TRF3, TRT2) sobe inteira; identificador fica como veio.
                const regiao = parte.match(/^(\p{L}+)(\d{1,2})$/u);
                return regiao && siglas.has(regiao[1].toUpperCase()) ? parte.toUpperCase() : parte;
            }
            // e-mail vira E-mail; e-SAJ, com sigla, fica como está.
            const composto = parte.match(/^[eE]-(\p{Ll}+)$/u);
            if (composto) return "E-" + composto[1];
            return parte.replace(/[\p{L}\p{M}]+/gu, (palavra, pos) => {
                const i = inicio + pos;
                const minuscula = palavra.toLowerCase();
                const maiuscula = palavra.toUpperCase();
                const inicial = palavra.length === 1 &&
                    (/[.'’/]/.test(texto[i + 1] || "") || /[./]/.test(texto[i - 1] || ""));
                if (palavra === "e" && texto[i + 1] === "-") return palavra;
                if (i && !inicial && ligacoes.has(minuscula) && !/[×·:|]\s*$/u.test(texto.slice(0, i)))
                    return minuscula;
                // Plural de sigla já escrito assim (PDFs, CPFs, UFs) fica como está.
                if (/^\p{Lu}{2,}s$/u.test(palavra) && siglas.has(palavra.slice(0, -1))) return palavra;
                if (siglas.has(maiuscula) || /^(?:TJ[A-Z]{2}|X{0,2}(?:IV|IX|V?I{0,3}))$/.test(maiuscula)) return maiuscula;
                // Grafias deliberadamente mistas, como OficialData e eSocial.
                if (/^\p{Lu}?\p{Ll}+\p{Lu}\p{Ll}+$/u.test(palavra)) return palavra;
                return minuscula[0].toUpperCase() + minuscula.slice(1);
            });
        });
    };
})();
