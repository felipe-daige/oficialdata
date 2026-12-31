"use strict";

// Adapta o orçamento já calculado à faixa de confirmação. Valores em centavos.
// A prévia de uma ação de navegação nunca impede passar à revisão do pedido.
// Com `nota` (gavetas de consulta, 24/12/2026): Consultas e Gasto Agora, a barra da cota da
// escolha em cima (`consumo`, de `consumoDepoisEstudio`) e o aviso do cartório embaixo.
window.rodapePedidoEstudio = function ({
  botao, acao = "Consultar", quantidade = 1, custo, saldo, prazo, cota, uso = 0,
  impedimento, previa = false, alternativa, secundaria, nota, consumo, escolhidas = quantidade,
}) {
  const { formatarCentavos } = moedaEstudio;
  const link = (href, texto) => Object.assign(document.createElement("a"), { href, textContent: texto });
  const campos = [];
  const cotado = Number.isFinite(custo);
  const incluido = custo === 0;
  const temCota = cota?.limite > 0 && Number.isInteger(cota.restante);
  const periodo = cota?.diaria ? "de Hoje" : cota?.trial ? "do Teste" : "do Mês";
  const saldoAtual = saldo ?? (document.body.dataset.saldo ? Math.round(Number(document.body.dataset.saldo) * 100) : null);
  const insuficiente = custo > 0 && Number.isFinite(saldoAtual) && custo > saldoAtual;
  const excedente = temCota && cota.cheia && custo > 0 && !uso;
  // A ação que já traz a contagem ("Consultar 2 Bases") não a repete.
  const plural = quantidade > 1 && !/\d/.test(acao) ? " as " + quantidade : "";
  let principal = botao, aviso;
  let rotulo = acao + plural;

  if (!quantidade) {
    rotulo = impedimento || "Escolha uma Consulta";
  } else if (!previa && !impedimento && insuficiente) {
    const falta = formatarCentavos(custo - saldoAtual);
    aviso = { titulo: "Faltam " + falta, detalhe: "Seu saldo é " + formatarCentavos(saldoAtual) };
    principal = link("/app/investigacao/estudio#conta/saldo/depositar", "Pagar " + falta + " com Pix");
    principal.classList.add("pixPedido");
    secundaria = alternativa?.() || secundaria;
  } else if (!previa && !impedimento && excedente) {
    const parcial = cota.restante > 0 && !cota.teto_trial;
    aviso = {
      titulo: "A cota " + periodo.toLowerCase() + (parcial ? " não cobre esta consulta" : " acabou"),
      detalhe: relogioCotaEstudio(cota),
    };
    rotulo += " pelo Saldo";
    secundaria = link("/app/planos?estudio=1", "Ver Planos com Cota Maior");
  } else if (nota !== undefined) {
    if (prazo) campos.push({ rotulo: "Prazo", valor: prazo });
    else if (escolhidas > 1) campos.push({ rotulo: "Consultas", valor: escolhidas + " Escolhidas" });
    campos.push({ rotulo: "Gasto Agora", valor: cotado ? formatarCentavos(custo) : "Depende dos Dados" });
    if (incluido && uso > 0) rotulo += " pela Cota";
  } else {
    // A cota que este pedido usa vai na barra fina, com as usadas depois dele.
    if (temCota && (uso > 0 || !cotado || incluido)) consumo = window.consumoDepoisEstudio?.({ cota, uso });
    if (incluido || !cotado) {
      campos.push({ rotulo: "Valor", valor: incluido ? "Na Cota" : "Depende dos Dados", incluido });
      if (incluido) rotulo += " pela Cota";
    } else {
      campos.push({ rotulo: "Saldo Depois", valor: Number.isFinite(saldoAtual) && !insuficiente
        ? formatarCentavos(saldoAtual - custo) : "A Confirmar" });
    }
    if (campos.length < 2) campos.push({ rotulo: "Prazo", valor: prazo || "A Confirmar" });
  }
  if (aviso || !quantidade) consumo = null;
  botao.hidden = principal !== botao;
  if (botao.hidden || impedimento || !quantidade) botao.disabled = true;
  botao.textContent = impedimento || rotulo + (custo > 0 && quantidade ? ", " + formatarCentavos(custo) : "");
  // Aqui a fonte já está escolhida: o botão leva a lupa sobre a base.
  if (!impedimento && quantidade && acao.startsWith("Consultar")) botao.insertAdjacentHTML("afterbegin", window.iconeEstudio?.("consultar") || "");
  const pe = rodapePrecoEstudio({ campos, aviso, principal, secundaria, consumo });
  if (nota && !aviso && quantidade) {
    principal.before(Object.assign(document.createElement("p"), { className: "precoNota", textContent: nota }));
  }
  if (botao.hidden) {
    botao.classList.remove("precoPrincipal");
    pe.append(botao);
  }
  return pe;
};

// No Estúdio, a etapa final de Relatórios é um formulário da SPA. Preserva os
// botões originais (listeners e validações) até ao restaurar um orçamento.
window.rodapeRelatorioEstudio = function (botao, acao, total, cota) {
  const conta = botao.closest("#relatorios-container")?.querySelector("[data-estudio-saldo]");
  if (!conta) return;
  if (total == null || !Number.isFinite(Number(total))) botao.disabled = true;
  const anterior = botao.closest(".rodapePreco");
  const lugar = anterior || botao;
  const destino = lugar.parentNode;
  const proximo = lugar.nextSibling;
  const pe = rodapePedidoEstudio({
    botao, acao, custo: total == null ? null : Math.round(total * 100),
    saldo: Math.round(Number(conta.dataset.estudioSaldo) * 100), cota,
    uso: cota && !cota.cheia ? cota.peso || 1 : 0,
  });
  anterior?.remove();
  destino.insertBefore(pe, proximo);
};
