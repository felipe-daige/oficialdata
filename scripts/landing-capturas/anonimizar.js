(() => {
    // Troca todo dado identificável por equivalente fictício antes da captura.
    // Nada de número inventado: só nome, documento e número de processo mudam.
    const empresas = [
        'MARANGONI COMÉRCIO DE ALIMENTOS LTDA',
        'VERTENTE LOGÍSTICA E TRANSPORTES S.A.',
        'CAMPOS & IRMÃOS DISTRIBUIDORA LTDA',
        'NORTE SUL INDÚSTRIA METALÚRGICA LTDA',
        'ATLÂNTICA SERVIÇOS EMPRESARIAIS EIRELI',
    ];
    const pessoas = ['Helena Prado', 'Ricardo Menezes', 'Camila Duarte', 'Otávio Lins', 'Beatriz Sampaio'];
    let iE = 0; let iP = 0;

    const trocas = [
        // CNPJ e CPF
        [/\b\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}\b/g, () => '12.345.678/0001-90'],
        [/\b\d{3}\.\d{3}\.\d{3}-\d{2}\b/g, () => '123.456.789-00'],
        // número CNJ
        [/\b\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}\b/g, () => {
            const n = String(1000000 + Math.floor(Math.random() * 8999999));
            return `${n}-21.2026.8.26.0100`;
        }],
        // documento sem máscara
        [/\b\d{14}\b/g, () => '12345678000190'],
        [/\b\d{11}\b/g, () => '12345678900'],
        // nomes reais conhecidos da base
        [/HIDRATOP[^\n]{0,60}/gi, () => empresas[2]],
        [/UTIDA FOODS[^\n]{0,50}/gi, () => empresas[3]],
        [/F\. ?DEVECCHI[^\n]{0,40}/gi, () => empresas[4]],
        [/USINA CONQUISTA DO PONTAL[^\n]{0,10}/gi, () => 'PONTAL AGROINDUSTRIAL LTDA'],
        [/Ita[úu] Unibanco S\.?A\.?/gi, () => 'BANCO MERIDIANO S.A.'],
        [/\bJBS\b/g, () => 'SERRA AZUL ALIMENTOS'],
        [/\bAIVRA\b/gi, () => 'ATLÂNTICA'],
        [/Tio do Garibas/gi, () => 'Marcos Teixeira'],
        [/Valdir Rigonati/gi, () => 'Otávio Lins'],
        [/Paulo Piroli/gi, () => 'Beatriz Sampaio'],
        [/\bIrineu\b/g, () => 'Lívia Nogueira'],
        [/\bLucia\b/g, () => 'Renata Coelho'],
        [/AXIA ENERGIA S\.A\.?/gi, () => empresas[0]],
        [/\bAXIA ENERGIA\b/gi, () => empresas[0]],
        [/getnet[^\n]{0,80}?s\.a\./gi, () => empresas[1]],
        [/Guilherme Rigona\w*/gi, () => pessoas[0]],
        [/João Salomão/gi, () => pessoas[1]],
        [/Jos[eé] B\w* Baldoni/gi, () => pessoas[2]],
        [/Felipe\b/g, () => 'Ana Ribeiro'],
    ];

    const anon = (txt) => {
        let s = txt;
        for (const [re, fn] of trocas) s = s.replace(re, fn);
        return s;
    };

    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    const nos = [];
    while (walker.nextNode()) nos.push(walker.currentNode);
    let trocados = 0;
    for (const no of nos) {
        const novo = anon(no.nodeValue);
        if (novo !== no.nodeValue) { no.nodeValue = novo; trocados++; }
    }

    // razão social longa em maiúsculas que sobrou (heurística: option de cliente)
    document.querySelectorAll('option').forEach((op) => {
        const t = op.textContent.trim();
        if (/^[A-ZÀ-Ú0-9 .&\-/]{12,}$/.test(t) && !/TODOS OS CLIENTES/i.test(t)) {
            op.textContent = empresas[iE++ % empresas.length];
            trocados++;
        }
    });

    // avatar/iniciais do usuário no rodapé da sidebar
    document.querySelectorAll('[data-usuario-nome]').forEach((el) => { el.textContent = 'Ana Ribeiro'; });

    return 'trocas=' + trocados;
})()
