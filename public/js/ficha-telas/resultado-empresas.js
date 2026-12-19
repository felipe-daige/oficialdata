(() => {
    const F = window.FichaTela;
    F.definir('resultado-empresas', class extends F.Resultado {
        valores() {
            const { sinal, empresas, base, limite, nome } = this.dados;
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            return { ...this.doEnvio(), sinal, base, limite, nome, empresas: empresas.map(item => ({ ...item, csrf })) };
        }
    });
})();
