(function () {
    'use strict';
    const F = window.FichaTela;

    F.definir('resultado-matricula', class extends F.Resultado {
        valores() {
            const m = this.dados.matricula;
            const perguntas = m.perguntas.map(p => ({
                ...p, visto: !!this.state.feitos[p.id], marcar: () => this.marcar(p.id)
            }));
            const donos = m.historico.slice(0, this.state.todos ? undefined : 5).map(d => ({
                ...d, iniciais: d.nome ? F.iniciais(d.nome) : '?', nome: d.nome || 'Dono não identificado',
                varios: d.links.length > 1,
                atos: d.atos.map(a => {
                    const mostrar = this.state.ato === a;
                    return {
                        ...a, mostrar, aberto: String(mostrar),
                        tom: a.etiqueta === 'Cancelada' ? 't-mat-baixa' : 't-mat-alerta',
                        abrir: () => this.setState({ ato: mostrar ? null : a })
                    };
                })
            }));
            const faltam = m.historico.length - donos.length;
            return {
                ...m, perguntas, donos, vistos: perguntas.filter(p => p.visto).length,
                mais: faltam === 1 ? 'Ver o outro dono' : faltam ? 'Ver os outros ' + faltam + ' donos' : '',
                todos: () => this.setState({ todos: true }),
                riscoClasse: m.risco ? 't-mat-alerta' : null, dataClasse: m.venceu ? 't-mat-vencida' : null,
                pdf: this.dados.pdf, verPdf: () => F.verPdf()
            };
        }
    });
})();
