"use strict";

// O servidor informa instantes Unix. Medir apenas o tempo decorrido no navegador
// mantém a contagem independente de ajustes no relógio ou no fuso da pessoa.
(() => {
  // Na SPA a referência fica na view, pois o carregador recria o script sem atributos.
  const dados = document.querySelector("[data-relogio-cota]")?.dataset.relogioCota;
  if (!dados) return;
  if (window.relogioCotaEstudio) {
    window.relogioCotaEstudio.sincronizar(JSON.parse(dados));
    return;
  }
  const movimento = matchMedia("(prefers-reduced-motion: reduce)");
  const data = new Intl.DateTimeFormat("pt-BR", { timeZone: "America/Sao_Paulo", day: "2-digit", month: "2-digit" });
  const dois = n => String(n).padStart(2, "0");
  const dia = 86400000;
  let inicio = performance.now();
  let { agora, diaria, ciclo, trial } = JSON.parse(dados);

  class RelogioCota extends HTMLElement {
    connectedCallback() {
      this.setAttribute("role", "timer");
      this.setAttribute("aria-live", "off");
      movimento.addEventListener("change", this.atualizar);
      this.atualizar();
    }

    disconnectedCallback() {
      clearTimeout(this.timer);
      movimento.removeEventListener("change", this.atualizar);
    }

    atualizar = () => {
      clearTimeout(this.timer);
      const hoje = this.hasAttribute("diaria");
      const fim = hoje ? diaria : ciclo;
      const falta = (fim - agora) * 1000 - (performance.now() - inicio);
      const renova = this.hasAttribute("renova");
      const teste = !hoje && trial;
      if (falta <= 0) {
        this.textContent = teste ? "Teste Encerrado" : "Confira a Cota Novamente";
        return;
      }

      let texto, passo;
      if (hoje) {
        const segundos = Math.ceil(falta / 1000);
        const horas = Math.floor(segundos / 3600);
        const minutos = Math.floor(segundos / 60) % 60;
        if (movimento.matches || renova) {
          texto = segundos < 60 ? "menos de 1 min" : `${horas} h ${minutos} min`;
          passo = Math.min(60000, falta);
        } else {
          texto = [horas, minutos, segundos % 60].map(dois).join(":");
          passo = falta % 1000 || 1000;
        }
        texto += " (00:00)";
      } else {
        const dias = Math.ceil(falta / dia);
        texto = dias + (dias === 1 ? " Dia" : " Dias") + " (" + data.format(fim * 1000) + ")";
        passo = falta % dia || dia;
      }
      this.textContent = (teste ? "Fim do Teste em " : renova ? "Renova em " : "Volta em ") + texto;
      this.timer = setTimeout(this.atualizar, passo);
    };
  }
  customElements.define("od-relogio-cota", RelogioCota);
  window.relogioCotaEstudio = function (cota, renova = false) {
    const relogio = document.createElement("od-relogio-cota");
    relogio.toggleAttribute("diaria", cota.diaria);
    relogio.toggleAttribute("renova", renova);
    return relogio;
  };
  // Uma nova leitura do servidor pode atravessar a meia-noite ou mudar o ciclo.
  window.relogioCotaEstudio.sincronizar = referencia => {
    // Voltar pelo histórico pode reapresentar a mesma hora ou uma leitura anterior.
    if (referencia.agora <= agora) return;
    inicio = performance.now();
    ({ agora, diaria, ciclo, trial } = referencia);
    document.querySelectorAll("od-relogio-cota").forEach(relogio => relogio.atualizar());
  };
})();
