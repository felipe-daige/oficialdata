(function () {
    'use strict';
    const F = window.FichaTela;

    F.definir('resultado-matricula', class extends F.Resultado {
        // No computador o primeiro ato já vem aberto e o papel ocupa a largura toda; no celular ele abre na própria linha.
        constructor(dados, pagina) {
            super(dados, pagina);
            this.largo = window.matchMedia('(min-width: 1001px)');
            if (this.largo.matches) this.state.ato = dados.matricula.historico.flatMap(d => d.atos)[0] || null;
        }
        aoMontar() { this.largo.addEventListener('change', () => this.pinta()); }
        valores() {
            const m = this.dados.matricula, largo = this.largo.matches;
            // Vermelho no dono atual só quando há perigo. Sem isso, dono comum parecia problema.
            const perigo = m.risco || m.aviso;
            const perguntas = m.perguntas.map(p => ({
                ...p, visto: !!this.state.feitos[p.id], marcar: () => this.marcar(p.id)
            }));
            const donos = m.historico.slice(0, this.state.todos ? undefined : 5).map((d, i) => ({
                ...d, classe: 't-mat-dono' + (i ? '' : perigo ? ' t-mat-hoje t-mat-perigo' : ' t-mat-hoje'),
                papel: largo ? d.atos.filter(a => a === this.state.ato) : [],
                iniciais: d.nome ? F.iniciais(d.nome) : '?', nome: d.nome || 'Dono não identificado',
                varios: d.links.length > 1,
                atos: d.atos.map(a => {
                    const mostrar = this.state.ato === a;
                    return {
                        ...a, papel: mostrar && !largo ? [a] : [], aberto: String(mostrar),
                        tom: a.etiqueta === 'Cancelada' ? 't-mat-baixa' : 't-mat-alerta',
                        abrir: () => this.setState({ ato: mostrar ? null : a })
                    };
                })
            }));
            const faltam = m.historico.length - donos.length;
            return {
                ...m, perguntas, donos, vistos: perguntas.filter(p => p.visto).length,
                temAtos: m.historico.some(d => d.atos.length),
                mais: faltam === 1 ? 'Ver o outro dono' : faltam ? 'Ver os outros ' + faltam + ' donos' : '',
                todos: () => this.setState({ todos: true }),
                riscoClasse: m.risco ? 't-mat-alerta' : null, dataClasse: m.venceu ? 't-mat-vencida' : null,
                pdf: this.dados.pdf, verPdf: () => F.verPdf()
            };
        }
    });
})();
