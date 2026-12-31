// Espelho de App\Support\Investigacao\ReconhecerAlvo. A decisão de gravar é sempre do servidor.
const ddds = new Set([
    11, 12, 13, 14, 15, 16, 17, 18, 19, 21, 22, 24, 27, 28, 31, 32, 33, 34, 35, 37, 38,
    41, 42, 43, 44, 45, 46, 47, 48, 49, 51, 53, 54, 55, 61, 62, 63, 64, 65, 66, 67, 68, 69,
    71, 73, 74, 75, 77, 79, 81, 82, 83, 84, 85, 86, 87, 88, 89, 91, 92, 93, 94, 95, 96, 97, 98, 99,
]);

// TribunalCnj::sigla mantém o segmento quando não há sigla no catálogo.
const estaduais = [
    null, "TJAC", "TJAL", "TJAP", "TJAM", "TJBA", "TJCE", "TJDFT", "TJES", "TJGO", "TJMA",
    "TJMT", "TJMS", "TJMG", "TJPA", "TJPB", "TJPR", "TJPE", "TJPI", "TJRJ", "TJRN", "TJRS",
    "TJRO", "TJRR", "TJSC", "TJSE", "TJSP", "TJTO",
];

function tribunal(numero) {
    const justica = numero[13];
    const regiao = Number(numero.slice(14, 16));
    const segmento = justica + "." + numero.slice(14, 16);
    if (justica === "8" && estaduais[regiao]) return estaduais[regiao];
    if (justica === "4" && regiao >= 1 && regiao <= 6) return "TRF" + regiao;
    if (justica === "5" && regiao >= 1 && regiao <= 24) return "TRT" + regiao;
    return { "3.00": "STJ", "6.00": "TSE", "9.13": "TJMMG", "9.21": "TJMRS", "9.26": "TJMSP" }[segmento] ?? segmento;
}

function cnjValido(numero) {
    const base = numero.slice(0, 7) + numero.slice(9) + "00";
    let resto = 0;
    for (const n of base) resto = (resto * 10 + Number(n)) % 97;
    return 98 - resto === Number(numero.slice(7, 9));
}

// O CNPJ usa o código ASCII menos 48, inclusive para as letras.
export function documentoValido(chave) {
    if (/^(.)\1+$/.test(chave)) return false;
    const cpf = chave.length === 11;
    for (const fim of [chave.length - 2, chave.length - 1]) {
        let soma = 0;
        for (let i = 0; i < fim; i++) {
            const peso = cpf ? fim + 1 - i : ((fim - 1 - i) % 8) + 2;
            soma += (chave.charCodeAt(i) - 48) * peso;
        }
        const resto = soma % 11;
        if (Number(chave[fim]) !== (resto < 2 ? 0 : 11 - resto)) return false;
    }
    return true;
}

function erro(valor, erro) {
    return { valor, erro };
}

function cpfOuTelefone(valor) {
    const digitos = valor.replace(/\D/g, "");
    const tamanho = digitos.length;
    const pais = digitos.startsWith("55") && [12, 13].includes(tamanho);
    const soDigitos = valor === digitos;
    const telefoneExplicito = pais || /[+()]/.test(valor) || /- ?\d{4}$/.test(valor)
        || (!soDigitos && /^\d{2}[. -]?(?:\d ?)?\d{4}[. ]?\d{4}$/.test(valor));
    if (/^\d{4,5}-\d{4}$/.test(valor)) {
        return erro(valor, "Informe o DDD antes do número do telefone.");
    }
    if (valor.startsWith("+") && !pais) {
        return erro(valor, "O telefone brasileiro usa +55. Confira o código do país, o DDD e o número.");
    }
    if (!telefoneExplicito && tamanho >= 12) {
        return erro(valor, "O CNPJ precisa de 14 posições. Confira as 12 letras ou números e os dois dígitos finais.");
    }
    if (!telefoneExplicito && valor.includes(".") && tamanho !== 11) {
        return erro(valor, "O CPF precisa de 11 dígitos. Confira se copiou todos os números.");
    }

    const cpf = !telefoneExplicito && tamanho === 11 && documentoValido(digitos) ? { tipo: "cpf", valor: digitos } : null;
    let numero = pais ? digitos.slice(2) : digitos;
    if (/^\d{2}[6-9]\d{7}$/.test(numero)) numero = numero.slice(0, 2) + "9" + numero.slice(2);
    const ddd = numero.slice(0, 2);
    const celular = /^\d{2}9\d{8}$/.test(numero);
    const fixo = /^\d{2}[2-5]\d{7}$/.test(numero);
    const repetido = /^(\d)\1+$/.test(numero);
    if ((soDigitos || telefoneExplicito) && (celular || fixo) && ddds.has(Number(ddd)) && !repetido) {
        const telefone = { tipo: "telefone", valor: numero, subtipo: celular ? "celular" : "fixo" };
        if (cpf) return { ambiguo: true, valor: digitos, candidatos: [cpf, telefone] };
        return telefone;
    }
    if (cpf) return cpf;
    if (tamanho === 11 && !telefoneExplicito && (!celular || !soDigitos || repetido)) {
        return erro(valor, "O dígito final do CPF não confere. Confira os dois últimos números.");
    }
    if (numero.length < 10 || numero.length > 11) {
        return erro(valor, "Faltam ou sobram números. Informe o DDD e mais 8 ou 9 dígitos ou o CPF completo.");
    }
    if (!ddds.has(Number(ddd))) {
        return erro(valor, "O DDD " + ddd + " não existe. Confira os dois primeiros números do telefone.");
    }
    return erro(valor, "O início do telefone não confere. Após o DDD, use 9 para celular ou 2 a 5 para fixo.");
}

function placa(valor) {
    const antiga = /\d/.test(valor[4]);
    const letras = "ABCDEFGHIJ";
    const troca = antiga ? letras[Number(valor[4])] : letras.indexOf(valor[4]);
    return {
        tipo: "placa", valor, formato: antiga ? "antiga" : "mercosul",
        equivalente: troca === -1 ? null : valor.slice(0, 4) + troca + valor.slice(5),
    };
}

function email(valor) {
    const partes = valor.split("@");
    const local = partes[0];
    if (partes.length !== 2 || local.length > 64 || !/^[a-z0-9!#$%&'*+\/=?^_`{|}~-]+(?:\.[a-z0-9!#$%&'*+\/=?^_`{|}~-]+)*$/i.test(local)) {
        return erro(valor, "Confira o texto antes do @. Use um único @ e não deixe espaços ou pontos seguidos.");
    }
    if (valor.length > 254 || !/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i.test(partes[1])) {
        return erro(valor, "Confira o domínio depois do @. Use um endereço como nome@exemplo.com.br.");
    }
    return { tipo: "email", valor: valor.toLowerCase() };
}

const separar = (chave, cortes) => cortes.reduceRight((texto, [n, sinal]) =>
    chave.length > n ? texto.slice(0, n) + sinal + texto.slice(n) : texto, chave);

// A máscara do tipo escolhido, a cada tecla. O que não cabe nela, como um nome, volta como foi digitado.
export function mascarar(tipo, texto) {
    const digitos = texto.replace(/\D/g, "");
    const chave = texto.replace(/[./ -]/g, "").toUpperCase();
    if (tipo === "cpf" && /^[\d. -]+$/.test(texto) && digitos.length <= 11) return separar(digitos, [[3, "."], [6, "."], [9, "-"]]);
    if (tipo === "cnpj" && /^[\da-z./-]+$/i.test(texto) && digitos && chave.length <= 14)
        return separar(chave, [[2, "."], [5, "."], [8, "/"], [12, "-"]]);
    if (tipo === "telefone" && /^[\d() -]+$/.test(texto) && digitos.length <= 11) {
        if (digitos.length <= 2) return digitos;
        return "(" + digitos.slice(0, 2) + ") " + separar(digitos.slice(2), [[digitos.length === 11 ? 5 : 4, "-"]]);
    }
    if (tipo === "placa" && /^(?:[A-Z]{1,3}|[A-Z]{3}\d[A-Z\d]?\d{0,2})$/.test(chave)) return /^[A-Z]{3}\d{2}/.test(chave) ? separar(chave, [[3, "-"]]) : chave;
    return texto;
}

export function reconhecer(texto) {
    const entrada = texto.replace(/\u0085/g, " ").trim();
    const valor = entrada.replace(/\s+/gu, " ");
    if (!valor) return erro(valor, "O campo está vazio. Digite ou cole um alvo.");
    if (/[\r\n;,\t]/.test(entrada)) {
        return erro(valor, "Há mais de um item. Use o cadastro em lote ou envie um por vez.");
    }
    if (valor.includes("@")) return email(valor);
    if (/^\p{L}[\p{L}\p{M}]*(?: \p{L}[\p{L}\p{M}]*)+$/u.test(valor)) return { tipo: "nome", valor };
    if (/^[a-z]{3}[ -]?\d[a-z0-9]\d{2}$/i.test(valor)) return placa(valor.replace(/[- ]/g, "").toUpperCase());

    if (/^(?:cpf|cnpj|cnj)(?: +| *: *)[a-z0-9*]/i.test(valor)) {
        return erro(valor, "Remova o rótulo antes do número. Cole apenas o CPF, CNPJ ou CNJ completo.");
    }
    if (/^\*{3}\.?\d{3}\.?\d{3}-?\*{2}$/.test(valor)) {
        return erro(valor, "O CPF está mascarado. Informe os 11 números para cadastrar a pessoa.");
    }

    const chave = valor.replace(/[./ -]/g, "").replace(/[a-z]/g, c => c.toUpperCase());
    if ((/^[A-Z0-9]{14}$/.test(chave) && /\d/.test(chave)) || valor.includes("/")) {
        if (!/^[A-Z0-9]{12}\d{2}$/.test(chave)) {
            return erro(valor, "O CNPJ precisa de 14 posições. Confira as 12 letras ou números e os dois dígitos finais.");
        }
        return documentoValido(chave)
            ? { tipo: "cnpj", valor: chave }
            : erro(valor, "Os dígitos do CNPJ não conferem. Confira os dois últimos números.");
    }
    if (/^[\d. -]+$/.test(valor) && chave.length >= 18) {
        if (chave.length !== 20) {
            return erro(valor, "O número CNJ precisa de 20 dígitos. Confira se copiou o processo inteiro.");
        }
        if (!cnjValido(chave)) {
            return erro(valor, "Os dígitos do processo não conferem. Confira os dois números após o hífen do CNJ.");
        }
        return { tipo: "processo", valor: chave, tribunal: tribunal(chave) };
    }
    if (/^\+?[\d(). -]+$/.test(valor)) return cpfOuTelefone(valor);
    if (/^[a-z]{3}[ -]?\d/i.test(valor)) {
        return erro(valor, "A sequência da placa não confere. Use ABC-1234 ou ABC1C34.");
    }
    if (/^\p{L}/u.test(valor)) {
        return erro(valor, "O nome precisa de duas ou mais palavras. Use apenas letras e espaços.");
    }
    return erro(valor, "Não reconheci o formato. Cole o dado completo, sem rótulo ou partes ocultas.");
}

export function reconhecerLista(texto, { lote = false } = {}) {
    const itens = new Map();
    for (const parte of texto.split(/[\r\n;,\t]+/)) {
        if (/^[\s\u0085]*$/u.test(parte)) continue;
        const item = reconhecer(parte);
        // O mesmo CPF pode vir com e sem máscara. Só o lote resolve a ambiguidade.
        const tipo = item.tipo ?? (item.ambiguo ? "cpf" : "entrada");
        const chave = item.formato === "antiga" ? item.equivalente : item.valor;
        const id = tipo + ":" + chave.toLowerCase();
        if (lote && item.ambiguo) {
            itens.set(id, { tipo: "cpf", valor: item.valor, aviso: "Também vale como celular" });
        } else if (!itens.has(id)) {
            itens.set(id, item);
        }
    }
    return [...itens.values()];
}
