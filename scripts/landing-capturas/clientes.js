(() => {
    const pj = [
        ['MARANGONI COMÉRCIO DE ALIMENTOS LTDA', 'MARANGONI'],
        ['VERTENTE LOGÍSTICA E TRANSPORTES S.A.', 'VERTENTE LOG'],
        ['CAMPOS & IRMÃOS DISTRIBUIDORA LTDA', 'CAMPOS DISTRIBUIDORA'],
        ['NORTE SUL INDÚSTRIA METALÚRGICA LTDA', 'NORTE SUL'],
        ['ATLÂNTICA SERVIÇOS EMPRESARIAIS EIRELI', 'ATLÂNTICA'],
        ['PONTAL AGROINDUSTRIAL LTDA', 'PONTAL AGRO'],
        ['SERRA AZUL COMÉRCIO DE PEÇAS LTDA', 'SERRA AZUL'],
    ];
    const pf = ['Helena Prado', 'Ricardo Menezes', 'Camila Duarte', 'Otávio Lins', 'Beatriz Sampaio', 'Marcos Teixeira', 'Lívia Nogueira'];
    let i = 0; let j = 0;

    document.querySelectorAll('tr.cliente-row').forEach((tr) => {
        const links = [...tr.querySelectorAll('td:nth-child(2) a')];
        if (!links.length) return;
        const ehPJ = /PJ/.test(tr.querySelector('td:nth-child(2) span')?.textContent || '');
        if (ehPJ) {
            const [razao, fantasia] = pj[i++ % pj.length];
            links[0].textContent = razao;
            links[0].setAttribute('title', razao);
            if (links[1]) links[1].textContent = fantasia;
        } else {
            const nome = pf[j++ % pf.length];
            links[0].textContent = nome;
            links[0].setAttribute('title', nome);
            if (links[1]) links[1].textContent = nome;
        }
    });

    const tabela = document.querySelector('table');
    const linhas = [...document.querySelectorAll('tr.cliente-row')];
    if (!tabela || !linhas.length) return 'sem tabela';
    const corte = linhas[Math.min(3, linhas.length - 1)].getBoundingClientRect();
    const t = tabela.getBoundingClientRect();
    return [Math.round(t.x), Math.round(t.y + scrollY), Math.round(t.width), Math.round(corte.y + corte.height - t.y)].join(',');
})()
