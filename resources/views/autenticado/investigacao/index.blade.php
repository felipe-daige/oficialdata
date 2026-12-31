<x-abas-pagina familia="investigacao" atual="investigacoes" :cabecalho="false" class="px-4 pt-4 sm:px-6" />
<link rel="stylesheet" href="{{ asset('css/placa-veiculo.css') }}?v={{ filemtime(public_path('css/placa-veiculo.css')) }}">
@php
    /**
     * Investigações salvas + a porta para abrir uma nova.
     *
     * ⚠️ Abrir uma investigação NÃO consulta e NÃO cobra: o canvas desenha o que já foi consultado.
     * Ampliar a rede é clique dentro dele, com preço à vista. A prévia desta tela obedece à mesma
     * regra — `GrafoService::derivarLocal()` não gasta nem chamada gratuita nova.
     *
     * ⚠️ Todo CSS específico desta tela mora no <style> ANTES da marcação, com prefixo `invl-`, pelo mesmo
     * motivo do canvas: classe Tailwind INÉDITA numa blade não sai no CSS servido sem
     * `npm run build`, e `public/build/` não está no git. O que já existe no bundle continua sendo
     * usado à vontade.
     *
     * Spec: docs/produtos/investigacao/README.md
     */
    $investigacoes = $investigacoes ?? [];
    $sugestoes = $sugestoes ?? [];
    $precoPlanoLabel = function (array $dados): string {
        if (isset($dados['cota']['rotulo'])) {
            return \Illuminate\Support\Facades\Blade::render('<x-selo-consumo :cota="$cota" />', ['cota' => $dados['cota']]);
        }
        $preco = (float) ($dados['preco'] ?? 0);
        $cheio = (float) ($dados['preco_cheio'] ?? $preco);
        $original = $cheio > $preco
            ? '<span class="text-sm text-gray-500 line-through">'.\App\Support\Dinheiro::brl($cheio).'</span> '
            : '';
        $efetivo = $preco <= 0
            ? '<strong style="color: var(--ui-tint-green-text)">Incluso</strong>'
            : '<strong>'.\App\Support\Dinheiro::brl($preco).'</strong>';

        return $original.$efetivo;
    };
@endphp

{{-- 🔴 O <style> vem ANTES da marcação. No fim do arquivo (onde morava até 2026-09-25) o
     navegador pintava campo, portas, prévia e lista SEM estilo enquanto os ~146 KB da página
     ainda chegavam — o mesmo "HTML solto que pisca" já corrigido no canvas. --}}
<style>
/* Lista de investigações — CSS nativo da view, prefixo `invl-`.
   Cor SEMPRE em hex explícito: Tailwind v4 compila cor para `oklch()` e nem todo browser
   renderiza (regra dura do design system). */

.invl-kicker {
    display: block; color: var(--ui-text-muted); font-size: 14px; font-weight: 700;
    letter-spacing: .1em; text-transform: uppercase;
}
.invl-mono { font-variant-numeric: tabular-nums; }
.invl-link {
    color: var(--ui-action); font-weight: 600; text-decoration: underline; background: none;
    border: 0; padding: 0; cursor: pointer; font-size: inherit;
}

/* ── Abrir ────────────────────────────────────────────────────────────── */
.invl-abrir {
    margin-bottom: 14px; padding: 14px 16px 12px;
    background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: 8px;
}
.invl-abrir-topo { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
.invl-abrir-dica { color: var(--ui-tint-green-text); font-size: 14px; font-weight: 650; }
.invl-busca-linha { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 8px; }

.invl-combo { position: relative; flex: 1 1 300px; min-width: 240px; }
.invl-combo-lupa {
    position: absolute; left: 11px; top: 50%; width: 16px; height: 16px; margin-top: -8px;
    color: var(--ui-text-faint); pointer-events: none;
}
.invl-combo-campo {
    width: 100%; min-height: 42px; padding: 9px 66px 9px 34px;
    color: var(--ui-text); background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 7px;
    font-size: 14px; line-height: 1.35;
}
.invl-combo-campo::placeholder { color: var(--ui-text-faint); }
.invl-combo-campo:focus { outline: none; border-color: var(--ui-action); box-shadow: 0 0 0 3px rgba(30,70,121,.14); }
.invl-combo-campo-solto { padding-left: 12px; padding-right: 12px; }
.invl-nome-mascarado .invl-combo-todos, .invl-nome-mascarado .invl-combo-limpar { display: none; }
.invl-combo-limpar {
    position: absolute; right: 36px; top: 50%; display: grid; place-items: center;
    width: 22px; height: 22px; margin-top: -11px; color: var(--ui-text-faint);
    background: var(--ui-surface-strong); border: 0; border-radius: 50%; cursor: pointer; font-size: 16px; line-height: 1;
}
.invl-combo-limpar:hover { color: var(--ui-text); background: var(--ui-surface-strong); }
.invl-combo-limpar:not([hidden]) ~ .invl-combo-todos { border-left: 1px solid var(--ui-border-soft); }
.invl-combo-todos {
    position: absolute; right: 6px; top: 50%; display: grid; place-items: center;
    width: 26px; height: 26px; margin-top: -13px; padding: 0 0 0 2px; color: var(--ui-text-muted);
    background: none; border: 0; border-radius: 5px; cursor: pointer;
}
.invl-combo-todos svg { width: 16px; height: 16px; }
.invl-combo-todos:hover { color: var(--ui-action); background: var(--ui-surface-muted); }
.invl-combo-todos.is-aberto { color: var(--ui-action); }
.invl-combo-todos.is-aberto svg { transform: rotate(180deg); }
.invl-nome-mascarado { flex: 1 1 260px; min-width: 240px; }

/* ═══ Começar só pelo nome ═══
   Linha de altura fixa: o bloco antigo crescia no fluxo e empurrava a tela durante a digitação. */
.invl-por-nome {
    display: flex; align-items: center; gap: 10px; min-height: 44px;
    margin-top: 10px; padding: 6px 8px 6px 10px;
    color: var(--ui-text-muted); font-size: 14px; line-height: 1.4;
    background: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft); border-radius: 8px;
}
/* 🔴 `display:flex` vence o atributo `hidden`. Sem esta linha o convite deixa de sumir e passa a
   dizer "nada casa com" com o campo vazio, acima da lista que acabou de achar o cliente. */
.invl-por-nome[hidden] { display: none; }
.invl-por-nome-icone {
    display: grid; place-items: center; flex: 0 0 auto; width: 26px; height: 26px;
    color: var(--ui-action); background: var(--ui-tint-action-bg); border-radius: 7px;
}
.invl-por-nome-icone svg { width: 15px; height: 15px; }
.invl-por-nome-texto { flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; }
.invl-por-nome strong { color: var(--ui-text); font-weight: 700; }
.invl-por-nome-botao {
    display: inline-flex; align-items: center; gap: 6px; flex: 0 0 auto;
    min-height: 30px; padding: 5px 11px; white-space: nowrap; cursor: pointer;
    color: var(--ui-action); background: var(--ui-surface);
    border: 1px solid var(--ui-action); border-radius: 6px;
    font-size: 14px; font-weight: 650; line-height: 1.3;
}
.invl-por-nome-botao:hover { color: #fff; background: var(--ui-action-solido); border-color: var(--ui-action-solido); }
.invl-por-nome-botao:focus-visible { outline: 3px solid rgba(30,70,121,.28); outline-offset: 2px; }
.invl-por-nome-botao svg { width: 13px; height: 13px; flex: 0 0 auto; }
/* No celular o rótulo pode ter 34 caracteres ("Descobrir de quem é este telefone") e não cabe ao
   lado do texto: o botão desce inteiro em vez de espremer a frase em duas colunas de 90px. */
@media (max-width: 560px) {
    .invl-por-nome { flex-wrap: wrap; }
    .invl-por-nome-botao { width: 100%; justify-content: center; min-height: 38px; }
}
.invl-escolha-tipo { cursor: pointer; }
.invl-escolha-tipo:hover { border-color: var(--ui-border-strong); background: var(--ui-surface-muted); }
.invl-escolha-tipo.is-escolhido { border-color: var(--ui-action); background: var(--ui-surface-muted); }

/* ═══ Modal: abrir sem documento ═══
   A decisão pessoa × empresa e qualquer recusa precisam ser legíveis antes de uma busca que pode
   ser paga. Por isso o modal tem hierarquia própria, seleção inequívoca e alerta em bloco. */
/* 🔴 Altura máxima + corpo rolável: com placa, finalidade e candidatos o cartão passava da tela
   do celular, e o fundo `fixed` centralizado cortava o topo e os botões sem rolagem nenhuma.
   Topo e ações ficam presos; quem rola é o meio. `dvh` acompanha a barra do navegador móvel. */
.invl-modal-nome-cartao {
    display: flex; flex-direction: column; max-height: calc(100vh - 24px); max-height: calc(100dvh - 24px);
    width: 100%; max-width: 480px; background: var(--ui-surface); overflow: hidden;
    border: 1px solid var(--ui-border); border-radius: 12px;
    box-shadow: 0 20px 46px rgba(15,23,42,.24);
    animation: invl-modal-entra .14s ease-out;
}
/* Cabeçalho no padrão canônico de modal (`x-modal-cabecalho`, 2026-09-29): faixa navy, título
   18/20px branco, X de 44px com borda. O ícone de contexto fica, em placa translúcida. */
.invl-modal-nome-topo {
    display: flex; align-items: flex-start; gap: 12px; padding: 16px;
    background: var(--ui-action-solido, #1e4679);
}
.invl-modal-nome-icone {
    display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto;
    width: 36px; height: 36px; color: #fff; background: rgba(255,255,255,.14); border-radius: 9px;
}
.invl-modal-nome-icone svg { width: 20px; height: 20px; }
.invl-modal-nome-topo-texto { flex: 1 1 auto; min-width: 0; }
.invl-modal-nome-titulo { margin: 0; color: #fff; font-size: 18px; font-weight: 700; line-height: 1.3; }
.invl-modal-nome-subtitulo { margin: 4px 0 0; color: #bfd4ec; font-size: 14px; line-height: 1.5; }
@media (min-width: 640px) {
    .invl-modal-nome-topo { padding: 18px 24px; }
    .invl-modal-nome-titulo { font-size: 20px; }
}
.invl-modal-nome-x { flex: 0 0 auto; }
.invl-modal-nome-corpo {
    padding: 16px; display: flex; flex-direction: column; gap: 13px;
    flex: 1 1 auto; min-height: 0; overflow-y: auto; overscroll-behavior: contain;
}
.invl-modal-nome-topo, .invl-modal-nome-acoes { flex: 0 0 auto; }
.invl-modal-nome-alvo { padding: 11px 12px; background: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft); border-radius: 9px; }
.invl-modal-nome-alvo-rotulo {
    display: block; color: var(--ui-text-muted); font-size: 14px; font-weight: 750;
    letter-spacing: .09em; text-transform: uppercase;
}
.invl-modal-nome-alvo-valor {
    margin: 3px 0 0; color: var(--ui-text); font-size: 14px; font-weight: 750;
    line-height: 1.35; overflow-wrap: anywhere;
}
.invl-modal-nome-alvo-explica { margin: 4px 0 0; color: var(--ui-text-soft); font-size: 14px; line-height: 1.5; }
.invl-modal-nome-opcao {
    position: relative; display: flex; align-items: center; gap: 10px; width: 100%; min-height: 76px;
    padding: 11px 35px 11px 11px; text-align: left; background: var(--ui-surface);
    border: 1px solid var(--ui-border); border-radius: 9px;
}
.invl-modal-nome-opcao-icone {
    display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto;
    width: 34px; height: 34px; color: var(--ui-action); background: var(--ui-surface-muted); border-radius: 8px;
}
.invl-modal-nome-opcao-icone.is-empresa { color: var(--ui-tint-green-text); background: var(--ui-tint-green-bg); }
.invl-modal-nome-opcao-icone svg { width: 19px; height: 19px; }
.invl-modal-nome-opcao-texto { min-width: 0; }
.invl-modal-nome-opcao-titulo { display: block; color: var(--ui-text); font-size: 14px; font-weight: 700; line-height: 1.3; }
.invl-modal-nome-opcao-explica { display: block; margin-top: 3px; color: var(--ui-text-muted); font-size: 14px; line-height: 1.4; }
.invl-modal-nome-opcao-check {
    display: none; position: absolute; top: 10px; right: 10px; width: 19px; height: 19px;
    align-items: center; justify-content: center; color: #fff; background: var(--ui-action-solido);
    border-radius: 999px; font-size: 14px; font-weight: 800;
}
.invl-modal-nome-opcao.is-escolhido { border-width: 2px; padding: 10px 34px 10px 10px; box-shadow: 0 0 0 3px rgba(30,70,121,.09); }
.invl-modal-nome-opcao.is-escolhido .invl-modal-nome-opcao-check { display: inline-flex; }
.invl-modal-nome-erro {
    display: flex; align-items: flex-start; gap: 10px; padding: 11px 12px;
    color: var(--ui-tint-red-text); background: var(--ui-tint-red-bg); border: 1px solid var(--ui-tint-red-border); border-radius: 9px;
    font-size: 14px; line-height: 1.45;
}
.invl-modal-nome-erro[hidden] { display: none; }
.invl-modal-nome-erro strong { display: block; color: var(--ui-tint-red-text); font-size: 14px; }
.invl-modal-nome-erro [data-alvo-nome-erro-texto] { display: block; margin-top: 2px; }
.invl-modal-nome-erro-icone {
    display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto;
    width: 22px; height: 22px; color: #fff; background: var(--ui-surface-strong); border-radius: 999px;
    font-size: 14px; font-weight: 800;
}
.invl-modal-nome-acoes {
    display: flex; justify-content: flex-end; gap: 9px; padding: 13px 16px;
    border-top: 1px solid var(--ui-border-soft); background: var(--ui-surface-muted);
}
.invl-modal-nome-btn {
    display: inline-flex; align-items: center; justify-content: center; min-height: 42px;
    padding: 9px 17px; border-radius: 8px; font-size: 14px; font-weight: 700; cursor: pointer;
}
.invl-modal-nome-btn:focus-visible { outline: 3px solid rgba(30,70,121,.22); outline-offset: 2px; }
.invl-modal-nome-btn:disabled { opacity: .45; cursor: not-allowed; }
.invl-modal-nome-btn-cancelar { color: var(--ui-text-soft); background: var(--ui-surface); border: 1px solid var(--ui-border); }
.invl-modal-nome-btn-cancelar:hover { color: var(--ui-text); background: var(--ui-surface-strong); border-color: var(--ui-border-strong); }
.invl-modal-nome-btn-confirmar { min-width: 185px; color: #fff; background: var(--ui-action-solido); border: 1px solid var(--ui-action); }
.invl-modal-nome-btn-confirmar:hover:not(:disabled) { background: var(--ui-action-solido); }
@media (max-width: 560px) {
    .invl-modal-nome-acoes { flex-direction: column-reverse; }
    .invl-modal-nome-btn { width: 100%; min-height: 46px; }
}

/* ═══ Identificação do alvo ═══
   Nasce fechado e só abre quando o documento está fechado e o nome é desconhecido. O fundo
   levemente destacado separa "o que estou abrindo" de "quem é" sem virar um segundo formulário. */
.invl-identificacao {
    margin-top: 14px; padding: 14px; border: 1px solid var(--ui-border-soft); border-radius: 10px;
    background: var(--ui-surface-muted); display: flex; flex-direction: column; gap: 12px;
}
.invl-identificacao-topo { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
.invl-identificacao-dica { color: var(--ui-text-muted); font-size: 14px; }
.invl-identificacao-campos { display: flex; flex-wrap: wrap; gap: 12px; }
.invl-campo-bloco { display: flex; flex-direction: column; gap: 4px; flex: 1 1 200px; min-width: 180px; }
.invl-campo-bloco--largo { flex: 2 1 320px; }
.invl-rotulo { color: var(--ui-text-soft); font-size: 14px; font-weight: 700; letter-spacing: .02em; }
.invl-opcional {
    color: var(--ui-text-faint); font-size: 14px; font-weight: 700; letter-spacing: .07em;
    text-transform: uppercase; margin-left: 4px;
}
.invl-dica { color: var(--ui-text-muted); font-size: 14px; line-height: 1.45; margin: 2px 0 0; }
/* Data de nascimento: `input[type=date]` chega com desenho NATIVO e, com a mesma classe do campo
   de nome ao lado, saía diferente — texto do formato em cor de texto digitado (campo vazio com
   cara de preenchido), ícone de calendário preto e um spinner que ninguém pediu. */
/* Sem `appearance: none`: no iOS ele desmonta o desenho do campo de data e o texto sobe para o
   canto. O que precisava sumir some abaixo, peça por peça. */
.invl-campo-data.is-vazio { color: var(--ui-text-faint); }
.invl-campo-data::-webkit-datetime-edit { padding: 0; }
.invl-campo-data::-webkit-inner-spin-button { display: none; }
.invl-campo-data::-webkit-calendar-picker-indicator {
    margin-left: 6px; padding: 2px; opacity: .45; cursor: pointer;
}
.invl-campo-data::-webkit-calendar-picker-indicator:hover { opacity: .85; }

/* Descoberta paga: mora sob o campo de nome, em duas linhas (ação, depois a explicação). Botão
   discreto — moldura clara e altura menor que a dos campos — porque a ação principal do bloco é
   digitar o nome; esta é a saída de quem não sabe. */
.invl-descoberta { display: flex; flex-direction: column; align-items: flex-start; gap: 3px; margin-top: 6px; }
.invl-descoberta-nota { color: var(--ui-text-muted); font-size: 14px; line-height: 1.45; }
.invl-botao-secundario {
    display: inline-flex; align-items: center; gap: 7px; padding: 5px 8px 5px 10px;
    border: 1px solid var(--ui-border-soft); border-radius: 6px; background: var(--ui-surface); color: var(--ui-text-soft);
    font-size: 14px; font-weight: 600; line-height: 1.35; cursor: pointer;
}
.invl-botao-secundario:hover:not(:disabled) { border-color: var(--ui-border-soft); background: var(--ui-surface-muted); color: var(--ui-text); }
.invl-botao-secundario:disabled { opacity: .5; cursor: not-allowed; }
/* Preço À VISTA, sempre: a ação cobra no clique, sem confirmação depois. */
.invl-preco-selo {
    padding: 1px 7px; border-radius: 999px; background: var(--ui-surface-muted); color: var(--ui-action);
    font-size: 14px; font-weight: 700; font-variant-numeric: tabular-nums;
}
/* Campo que o servidor recusou: a mensagem já aparece em `#inv-erro`, e a borda diz ONDE. */
.invl-campo-erro { border-color: var(--ui-border-strong) !important; }
.invl-nome-mascarado .invl-combo-lupa { display: none; }

.invl-botao-primario {
    display: inline-flex; align-items: center; justify-content: center; gap: 6px;
    min-height: 42px; padding: 9px 18px; color: #fff; background: var(--ui-action-solido);
    border: 1px solid var(--ui-action-solido); border-radius: 7px; cursor: pointer;
    font-size: 14px; font-weight: 650; white-space: nowrap;
}
.invl-botao-primario:hover { background: var(--ui-action-solido); }
.invl-botao-primario:disabled { opacity: .55; cursor: not-allowed; }
.invl-botao-primario:focus-visible { outline: 3px solid rgba(30,70,121,.28); outline-offset: 2px; }

.invl-portas { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin: 10px 0 0; }
.invl-portas-rotulo { color: var(--ui-text-muted); font-size: 13px; font-weight: 650; margin-right: 2px; }
.invl-porta {
    display: inline-flex; align-items: baseline; gap: 6px; min-height: 32px; padding: 5px 10px;
    color: var(--ui-text); background: var(--ui-surface); border: 1px solid var(--ui-border);
    border-radius: 999px; cursor: pointer; font-size: 13px; line-height: 1.2;
}
.invl-porta:hover, .invl-porta.is-ativa { border-color: var(--ui-action-solido); }
.invl-porta.is-ativa { box-shadow: inset 0 0 0 1px var(--ui-action-solido); }
.invl-porta:focus-visible { outline: 3px solid rgba(30,70,121,.28); outline-offset: 2px; }
.invl-porta-rotulo { font-weight: 650; }
.invl-porta-preco { color: var(--ui-text-muted); font-size: 12px; }
.invl-porta-preco strong { font-weight: 650; }
.invl-porta-preco .line-through { font-size: 11px; }
.invl-semente-contexto {
    display: flex; flex-direction: column; gap: 2px; margin: 0 0 8px; padding: 8px 10px;
    background: var(--ui-surface-muted, var(--ui-surface)); border: 1px solid var(--ui-border); border-radius: 7px;
    font-size: 13px; color: var(--ui-text);
}
.invl-semente-contexto span:first-child { font-weight: 650; }
.invl-semente-aviso {
    margin: 0 0 8px; padding: 8px 10px; font-size: 13px; line-height: 1.45;
    background: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text);
    border-radius: 7px;
}
.invl-entrada-modal { margin-top: 4px; font-size: 16px; }
/* Celular: as seis portas em faixa que rola de lado, como os atalhos. Quebradas em três linhas
   elas empurravam a lista salva para baixo da dobra. O corte da última porta é o convite. */
@media (max-width: 620px) {
    .invl-portas { flex-wrap: nowrap; overflow-x: auto; overscroll-behavior-x: contain; scrollbar-width: none; padding-bottom: 2px; }
    .invl-portas::-webkit-scrollbar { display: none; }
    .invl-portas-rotulo { flex: 0 0 auto; }
    .invl-porta { flex: 0 0 auto; min-height: 38px; white-space: nowrap; }
}
.invl-entrada-dica { margin: 6px 0 0; color: var(--ui-text-muted); font-size: 13px; line-height: 1.45; }
.invl-entrada-dica.is-alerta { color: var(--ui-tint-amber-text); }
.invl-ajuda { margin: 8px 0 0; color: var(--ui-text-muted); font-size: 14px; line-height: 1.55; max-width: 78ch; }
.invl-erro { margin: 8px 0 0; color: var(--ui-tint-red-text); font-size: 14px; font-weight: 600; }
.invl-erro[hidden] { display: none; }
.invl-erro-abertura {
    max-width: 78ch; padding: 10px 12px; color: var(--ui-tint-red-text); background: var(--ui-tint-red-bg);
    border: 1px solid var(--ui-tint-red-border); border-left: 4px solid var(--ui-tint-red-border); border-radius: 8px;
    font-size: 14px; font-weight: 650; line-height: 1.45;
}

/* ── Sugestões (combobox) ─────────────────────────────────────────────── */
.invl-sugestoes {
    position: absolute; z-index: 30; left: 0; right: 0; top: calc(100% + 5px);
    max-height: 340px; overflow-y: auto; padding: 4px;
    background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 8px;
    box-shadow: 0 12px 28px rgba(15,23,42,.14);
}
.invl-sugestoes[hidden] { display: none; }
.invl-sugestao {
    display: flex; align-items: center; gap: 10px; width: 100%; padding: 8px 9px;
    background: none; border: 0; border-radius: 6px; cursor: pointer; text-align: left;
}
.invl-sugestao:hover, .invl-sugestao.is-ativa { background: var(--ui-surface-muted); }
.invl-sugestao-icone {
    display: grid; place-items: center; width: 30px; height: 30px; flex: 0 0 auto;
    color: var(--ui-text-soft); background: var(--ui-surface-strong); border-radius: 7px; font-size: 14px; font-weight: 750;
}
.invl-sugestao-icone.is-pf { color: var(--ui-action); background: var(--ui-tint-action-bg); }
.invl-sugestao-icone.is-pj { color: var(--ui-tint-green-text); background: var(--ui-tint-green-bg); }
.invl-sugestao-texto { min-width: 0; flex: 1 1 auto; }
/* `display: block` explícito: são `<span>` (o pai é um `<button>`, que não pode conter `<p>`), e
   sem isso nome e documento saíam colados na MESMA linha. */
.invl-sugestao-nome {
    display: block; margin: 0; color: var(--ui-text); font-size: 14px; font-weight: 650; line-height: 1.3;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.invl-sugestao-sub {
    display: block; margin: 1px 0 0; color: var(--ui-text-muted); font-size: 14px; line-height: 1.35;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.invl-sugestao-marca {
    flex: 0 0 auto; padding: 3px 7px; border-radius: 999px;
    font-size: 14px; font-weight: 700; letter-spacing: .03em; white-space: nowrap;
}
.invl-sugestao-marca.is-quadro { color: var(--ui-action); background: var(--ui-tint-action-bg); }
.invl-sugestao-marca.is-novo { color: var(--ui-tint-amber-text); background: var(--ui-tint-amber-bg); }
.invl-sugestao-marca.is-cadastro { color: var(--ui-text-soft); background: var(--ui-surface-strong); }
.invl-sugestoes-vazio { padding: 12px 10px; color: var(--ui-text-muted); font-size: 14px; }
/* Fica colado no topo enquanto a lista rola: com 60 linhas, um cabeçalho que sobe leva embora a
   única pista de que a lista está truncada. */
.invl-sugestoes-topo {
    display: block; position: sticky; top: -4px; z-index: 1; margin: -4px -4px 2px; padding: 8px 10px 7px;
    color: var(--ui-text-muted); background: var(--ui-surface-muted); border-bottom: 1px solid var(--ui-border-soft);
    font-size: 14px; font-weight: 700; letter-spacing: .07em; text-transform: uppercase;
}
.invl-sugestoes-rodape {
    margin: 3px -4px -4px; padding: 8px 10px; color: var(--ui-tint-amber-text); background: var(--ui-tint-amber-bg);
    border-top: 1px solid var(--ui-tint-amber-border); font-size: 14px; line-height: 1.45;
}

/* ── Atalhos ──────────────────────────────────────────────────────────── */
.invl-atalhos { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-top: 11px; padding-top: 11px; border-top: 1px dashed var(--ui-border-soft); }
.invl-atalhos-rotulo { color: var(--ui-text-faint); font-size: 14px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; margin-right: 2px; }
.invl-atalhos-lista { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; flex: 1 1 auto; min-width: 0; }
.invl-atalho {
    display: inline-flex; flex-direction: column; align-items: flex-start; gap: 1px;
    max-width: 240px; padding: 5px 10px; background: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft);
    border-radius: 999px; cursor: pointer; text-align: left;
}
.invl-atalho:hover { background: var(--ui-surface-muted); border-color: var(--ui-border-soft); }
.invl-atalho-nome { color: var(--ui-text); font-size: 14px; font-weight: 600; max-width: 220px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.invl-atalho-conta { color: var(--ui-text-muted); font-size: 14px; }

/* ── Prévia ───────────────────────────────────────────────────────────── */
.invl-previa {
    margin-bottom: 14px; background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: 8px;
    box-shadow: 0 4px 14px rgba(30,70,121,.07); overflow: hidden;
}
.invl-previa[hidden] { display: none; }
.invl-previa-cabecalho {
    display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 9px;
    padding: 9px 14px; background: var(--ui-surface-muted); border-bottom: 1px solid var(--ui-border-soft);
}
.invl-previa-identidade { display: flex; align-items: center; gap: 11px; min-width: 0; }
.invl-previa-badge {
    display: grid; place-items: center; width: 32px; height: 32px; flex: 0 0 auto;
    color: var(--ui-action); background: var(--ui-tint-action-bg); border-radius: 9px; font-size: 14px; font-weight: 750;
}
.invl-previa-titulo { min-width: 0; }
.invl-previa-nome { margin: 0; color: var(--ui-text); font-size: 14px; font-weight: 700; line-height: 1.25; }
.invl-previa-sub { margin: 2px 0 0; color: var(--ui-text-muted); font-size: 14px; display: flex; flex-wrap: wrap; gap: 6px; }
.invl-previa-acoes { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.invl-previa-estado { color: var(--ui-action); font-size: 14px; font-weight: 600; }
.invl-previa-estado[hidden] { display: none; }

.invl-previa-corpo { display: grid; grid-template-columns: minmax(200px, 260px) 1fr; gap: 0; }
.invl-previa-numeros { display: flex; flex-direction: column; gap: 1px; padding: 9px 14px; background: var(--ui-surface); }
.invl-numero { display: flex; align-items: baseline; gap: 8px; padding: 3px 0; border-bottom: 1px dashed var(--ui-border-soft); }
.invl-numero:last-child { border-bottom: 0; }
.invl-numero-valor { color: var(--ui-text); font-size: 15px; font-weight: 750; line-height: 1; min-width: 30px; font-variant-numeric: tabular-nums; }
.invl-numero-rotulo { color: var(--ui-text-soft); font-size: 14px; line-height: 1.3; }
.invl-numero-detalhe { color: var(--ui-text-faint); font-size: 14px; }
.invl-numero.is-zero .invl-numero-valor { color: var(--ui-text-faint); }
.invl-numero.is-zero .invl-numero-rotulo { color: var(--ui-text-faint); }

.invl-mini {
    margin: 0; padding: 8px 10px 6px; background: var(--ui-surface-muted); border-left: 1px solid var(--ui-border-soft);
    background-image: radial-gradient(circle, #dfe6ee 1px, transparent 1px); background-size: 20px 20px;
    display: flex; flex-direction: column; justify-content: center; min-width: 0;
}
/* A altura sai da proporção do viewBox, que o próprio JS escolhe por largura — mas com teto.
   Sem o teto, `width:100%` num painel de 1150 px estica o viewBox de 680 e a figura sai em
   escala 1,7×: cards de 60 px de altura, uma miniatura que empurra os passos e o botão para
   fora da primeira dobra. Com o teto ela para de crescer e sobra fundo pontilhado nas laterais,
   que é o mesmo fundo da moldura. O teto NÃO vale no estreito: lá o viewBox tem a largura do
   painel, a escala já é ~1 e cortar a altura devolveria a caixa-letra que tornou a figura
   ilegível no celular. */
.invl-mini svg { display: block; width: 100%; height: auto; max-height: 248px; }
@media (max-width: 1100px) { .invl-mini svg { max-height: none; } }
.invl-mini-legenda { order: 2; margin-top: 4px; color: var(--ui-text-faint); font-size: 14px; text-align: right; }
/* Verbete das cores. Sem ele, cinco tons de card e nada na tela dizendo qual é bem e qual é
   hipótese — o desenho pedia uma chave que só existia na cabeça de quem escreveu o canvas. */
.invl-mini-classes { order: 1; display: flex; flex-wrap: wrap; gap: 4px 10px; margin: 6px 0 0; padding: 0; list-style: none; }
.invl-mini-classes li { display: inline-flex; align-items: center; gap: 4px; color: var(--ui-text-muted); font-size: 14px; font-weight: 600; }
.invl-mini-ponto { width: 9px; height: 9px; border: 1px solid; border-radius: 3px; }
.invl-mini-vazio { padding: 26px 12px; color: var(--ui-text-muted); font-size: 14px; text-align: center; line-height: 1.6; }

.invl-previa-passos { display: flex; flex-wrap: wrap; align-items: center; gap: 7px; padding: 8px 14px; border-top: 1px solid var(--ui-border-soft); background: var(--ui-surface-muted); }
.invl-previa-passos[hidden] { display: none; }
.invl-passos-lista { display: flex; flex-wrap: wrap; gap: 6px; }
.invl-passo {
    display: inline-flex; align-items: baseline; gap: 6px; padding: 4px 9px;
    background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: 999px;
    color: var(--ui-text-soft); font-size: 14px;
}
.invl-passo strong { color: var(--ui-text); font-weight: 700; font-variant-numeric: tabular-nums; }
.invl-passo.is-gratis strong { color: var(--ui-tint-green-text); }
.inv-preco-plano { display: inline-flex; align-items: baseline; gap: 5px; white-space: nowrap; }
.inv-preco-original { color: var(--ui-text-faint); font-size: 1em; font-weight: 600; text-decoration: line-through; }
.inv-preco-efetivo { color: inherit; font-weight: 800; }
.inv-preco-efetivo.is-incluso { color: var(--ui-tint-green-text); }
.invl-botao-secundario .inv-preco-original { color: var(--ui-text-faint); }
.invl-passo.is-indisponivel { opacity: .5; }
.invl-previa-rodape { margin: 0; padding: 9px 16px; border-top: 1px solid var(--ui-border-soft); color: var(--ui-tint-amber-text); background: var(--ui-tint-amber-bg); font-size: 14px; line-height: 1.5; }
.invl-previa-rodape[hidden] { display: none; }

/* Fantasma da prévia. Mesma moldura, mesmas colunas e quase a mesma altura do painel real —
   é o que faz a troca não empurrar a lista de investigações para baixo. O brilho é o único
   sinal de vida; `prefers-reduced-motion` já mata toda animação da tela lá em cima. */
.invl-esqueleto {
    margin-bottom: 14px; background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: 8px; overflow: hidden;
}
.invl-esqueleto[hidden] { display: none; }
.invl-esq-cabecalho {
    display: flex; align-items: center; gap: 10px;
    padding: 9px 14px; background: var(--ui-surface-muted); border-bottom: 1px solid var(--ui-border-soft);
}
.invl-esq-titulo { display: flex; flex-direction: column; gap: 5px; flex: 1 1 auto; min-width: 0; }
.invl-esq-corpo { display: grid; grid-template-columns: minmax(180px, 240px) 1fr; }
.invl-esq-numeros { display: flex; flex-direction: column; gap: 14px; padding: 12px 14px; }
/* `min-height` casada com o teto do SVG real (248 px): é o que faz a troca do fantasma pelo
   painel não empurrar a lista de investigações para baixo. */
.invl-esq-mini {
    display: flex; flex-wrap: wrap; align-content: center; justify-content: center; gap: 10px;
    min-height: 248px; padding: 14px 12px; background: var(--ui-surface-muted); border-left: 1px solid var(--ui-border-soft);
    background-image: radial-gradient(circle, #e6ecf3 1px, transparent 1px); background-size: 20px 20px;
}
@media (max-width: 1100px) {
    .invl-esq-corpo { grid-template-columns: 1fr; }
    .invl-esq-mini { border-left: 0; border-top: 1px solid var(--ui-border-soft); min-height: 360px; }
}
.invl-esq-bloco {
    display: block; border-radius: 5px; background: var(--ui-tint-action-bg);
    background-image: linear-gradient(90deg, #eef2f7 0%, #f8fbfe 50%, #eef2f7 100%);
    background-size: 200% 100%; animation: invl-brilho 1.15s linear infinite;
}
.invl-esq-badge { flex: 0 0 auto; width: 32px; height: 32px; border-radius: 8px; }
.invl-esq-linha { height: 11px; }
.invl-esq-fina { height: 8px; }
.invl-esq-botao { flex: 0 0 auto; width: 104px; height: 30px; border-radius: 7px; }
.invl-esq-card { height: 30px; border-radius: 7px; }
.invl-esq-passos { display: flex; flex-wrap: wrap; gap: 7px; padding: 9px 14px; border-top: 1px solid var(--ui-border-soft); }
.invl-esq-pilula { height: 22px; border-radius: 999px; }
.invl-esq-raiz { height: 34px; background: var(--ui-tint-action-bg); background-image: linear-gradient(90deg, #e2e9f4 0%, #f1f5fb 50%, #e2e9f4 100%); }
@keyframes invl-brilho { to { background-position: -200% 0; } }

/* ── Lista ────────────────────────────────────────────────────────────── */
.invl-lista { background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: 8px; overflow: hidden; }
.invl-lista-barra {
    display: flex; flex-wrap: wrap; align-items: center; gap: 8px;
    padding: 10px 12px; background: var(--ui-surface-muted); border-bottom: 1px solid var(--ui-border-soft);
}
.invl-filtro-campo { position: relative; flex: 1 1 220px; min-width: 190px; }
.invl-filtro-campo .invl-combo-campo { min-height: 36px; padding: 7px 12px 7px 32px; font-size: 14px; }
.invl-filtro-campo .invl-combo-lupa { width: 15px; height: 15px; margin-top: -7px; }

.invl-chips { display: flex; flex-wrap: wrap; gap: 4px; }
/* Os três controles da barra têm de medir o MESMO. O `<select>` sai de 40px pelo contrato do
   design system (ver o opt-out na markup) e o chip não tinha altura própria: a linha vinha com
   31px / 36px / 40px, e o select ficava visivelmente fora do prumo. 36px para todos. */
.invl-chip {
    display: inline-flex; align-items: center; min-height: 36px;
    padding: 0 13px; color: var(--ui-text-soft); background: var(--ui-surface); border: 1px solid var(--ui-border-soft);
    border-radius: 999px; cursor: pointer; font-size: 14px; font-weight: 600; white-space: nowrap;
}
.invl-chip:hover { border-color: var(--ui-border-soft); background: var(--ui-surface-muted); }
.invl-chip.is-ativo { color: #fff; background: var(--ui-action-solido); border-color: var(--ui-action-solido); }
.invl-chip[hidden] { display: none; }

.invl-select {
    min-height: 36px; height: 36px; padding: 0 30px 0 10px; color: var(--ui-text-soft); background: var(--ui-surface);
    border: 1px solid var(--ui-border); border-radius: 7px; font-size: 14px; font-weight: 500;
    line-height: 34px; cursor: pointer;
}
.invl-select:focus { outline: none; border-color: var(--ui-action); box-shadow: 0 0 0 3px rgba(30,70,121,.14); }

.invl-lista-contagem { margin: 0; padding: 7px 14px 0; color: var(--ui-text-faint); font-size: 14px; }
.invl-lista-contagem[hidden] { display: none; }

.invl-cabecalho, .invl-linha {
    display: grid; align-items: center;
    grid-template-columns: minmax(180px, 2.2fr) 150px minmax(150px, 1.5fr) minmax(130px, 1.2fr) 122px 108px;
    gap: 10px; padding: 9px 14px;
}
.invl-cabecalho {
    color: var(--ui-text-faint); font-size: 14px; font-weight: 700; letter-spacing: .09em;
    text-transform: uppercase; border-bottom: 1px solid var(--ui-border-soft); background: var(--ui-surface);
}
.invl-linha { border-bottom: 1px solid var(--ui-border-soft); }
.invl-linha:last-child { border-bottom: 0; }
.invl-linha:hover { background: var(--ui-surface-muted); }
.invl-linha[hidden] { display: none; }
.invl-celula { min-width: 0; }
/* Uma linha só: nome longo corta em reticências e o selo de Pessoa/Empresa fica ao lado,
   nunca embaixo. Sem `nowrap` o selo caía para a 2ª linha e cada card ficava de altura
   diferente, que era o que quebrava o alinhamento da lista. */
.invl-celula-nome { display: flex; flex-wrap: nowrap; align-items: center; gap: 6px; min-width: 0; }
.invl-linha-nome {
    min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
    color: var(--ui-text); font-size: 14px; font-weight: 650; line-height: 1.3;
}
.invl-celula-nome .invl-tipo { flex: 0 0 auto; }
.invl-linha-nome:hover { color: var(--ui-action); text-decoration: underline; }
.invl-celula-doc { color: var(--ui-text-soft); font-size: 14px; }
.invl-celula-data { color: var(--ui-text-muted); font-size: 14px; text-align: right; }
.invl-celula-acoes { display: flex; align-items: center; justify-content: flex-end; gap: 10px; }
.invl-abrir-linha { color: var(--ui-action); font-size: 14px; font-weight: 650; }
.invl-abrir-linha:hover { text-decoration: underline; }
.invl-excluir-linha { color: var(--ui-text-faint); background: none; border: 0; cursor: pointer; font-size: 14px; font-weight: 600; }
.invl-excluir-linha:hover { color: var(--ui-tint-red-text); }
.invl-vazio { color: var(--ui-text-faint); font-size: 14px; }
.invl-rotulo-movel { display: none; }

.invl-tipo { padding: 2px 7px; border-radius: 999px; font-size: 14px; font-weight: 700; letter-spacing: .03em; white-space: nowrap; }
.invl-tipo-pj { color: var(--ui-tint-green-text); background: var(--ui-tint-green-bg); }
.invl-tipo-pf { color: var(--ui-action); background: var(--ui-tint-action-bg); }
.invl-tipo-hipotese { color: var(--ui-tint-amber-text); background: var(--ui-tint-amber-bg); }

.invl-pilulas { display: flex; flex-wrap: wrap; gap: 4px; }
.invl-pilula {
    padding: 2px 7px; color: var(--ui-text-soft); background: var(--ui-surface-strong); border-radius: 4px;
    font-size: 14px; font-weight: 600; white-space: nowrap;
}
.invl-pilula-empresa { color: var(--ui-tint-green-text); background: var(--ui-tint-green-bg); }
.invl-pilula-bem { color: var(--ui-action); background: var(--ui-tint-action-bg); }
.invl-pilula-consulta { color: var(--ui-text-soft); background: var(--ui-surface-strong); }
.invl-pilula-nota { color: var(--ui-tint-amber-text); background: var(--ui-tint-amber-bg); }
.invl-pilula-vazio { color: var(--ui-text-faint); background: transparent; font-weight: 500; padding-left: 0; }

.invl-sem-resultado { margin: 0; padding: 26px 14px; color: var(--ui-text-muted); font-size: 14px; text-align: center; }
.invl-sem-resultado[hidden] { display: none; }

/* ── Estreito ─────────────────────────────────────────────────────────── */
@media (max-width: 1100px) {
    .invl-previa-corpo { grid-template-columns: 1fr; }
    .invl-mini { border-left: 0; border-top: 1px solid var(--ui-border-soft); }
}
@media (max-width: 900px) {
    .invl-cabecalho { display: none; }
    .invl-linha {
        grid-template-columns: 1fr; gap: 7px; padding: 12px 14px;
        border-bottom: 1px solid var(--ui-border-soft);
    }
    .invl-celula-doc, .invl-celula-acervo, .invl-celula-trabalho, .invl-celula-data {
        display: flex; align-items: baseline; gap: 8px; text-align: left;
    }
    .invl-rotulo-movel {
        display: block; flex: 0 0 96px; color: var(--ui-text-faint); font-size: 14px; font-weight: 700;
        letter-spacing: .08em; text-transform: uppercase;
    }
    .invl-celula-acoes { justify-content: flex-start; padding-top: 3px; }
    .invl-lista-barra { gap: 7px; }
    .invl-filtro-campo { flex: 1 1 100%; }
}
@media (max-width: 620px) {
    .invl-abrir { padding: 12px 12px 11px; }
    .invl-busca-linha { gap: 7px; }
    .invl-combo, .invl-nome-mascarado { flex: 1 1 100%; min-width: 0; }
    .invl-botao-primario { flex: 1 1 100%; min-height: 46px; }
    .invl-previa-cabecalho { align-items: flex-start; }
    .invl-previa-acoes { width: 100%; }
    .invl-previa-acoes .invl-botao-primario { flex: 1 1 100%; }

    /* 🔴 Campo com fonte < 16px faz o iOS DAR ZOOM ao focar, e o zoom não volta sozinho: a
       pessoa digita o nome do alvo e a tela fica presa ampliada, com a lista fora do quadro.
       16px no campo é o preço de não perder o enquadramento. Vale para busca, filtro e select. */
    .invl-combo-campo { font-size: 16px; }
    .invl-filtro-campo .invl-combo-campo { min-height: 44px; font-size: 16px; }
    .invl-select { font-size: 16px; }

    /* ── Atalhos: faixa que rola de lado ──
       Empilhados, seis atalhos mediam 283px — uma tela de celular inteira ANTES da lista salva,
       que é o que a pessoa veio ver. Em faixa o bloco inteiro mede 81px, e o corte do segundo
       atalho à direita é o próprio convite para arrastar. */
    .invl-atalhos-rotulo { flex: 1 1 100%; margin-bottom: 1px; }
    .invl-atalhos-lista {
        flex-wrap: nowrap; overflow-x: auto; overscroll-behavior-x: contain;
        scroll-snap-type: x proximity; scrollbar-width: none;
        /* Sem sangria de margem negativa: ela deixava o PAI com 12px roláveis de lado — um
           arrasto lateral fantasma na tela inteira, para ganhar 12px de estética. */
        padding-bottom: 3px;
    }
    .invl-atalhos-lista::-webkit-scrollbar { display: none; }
    .invl-atalho { flex: 0 0 auto; max-width: 74vw; scroll-snap-align: start; }

    /* ── Barra da lista: dedo, não ponteiro ── */
    .invl-chips { width: 100%; }
    .invl-chip { flex: 1 1 auto; justify-content: center; min-height: 40px; }
    .invl-ordenar, .invl-select { width: 100%; min-height: 44px; height: 44px; line-height: 42px; }

    /* ═══ A linha vira cartão ═══
       O layout de ≤900px repete quatro rótulos (DOCUMENTO / O QUE JÁ TEM / SEU TRABALHO / ÚLTIMA
       MEXIDA) em CADA linha: com 13 investigações são 52 rótulos e 172px por linha — 2.230px de
       rolagem para ler 13 nomes. As pílulas já dizem o que são ("5 empresas", "20 bens",
       "135 nós arranjados"), então no celular o rótulo é redundância paga em polegada. Sem
       rótulo, o conteúdo flui numa faixa só e a linha medida caiu de 172px para 148px (a tela
       inteira, de 3.136px para 2.633px em 390px).
       Grid vira FLEX aqui de propósito: com grid cada célula ocupa uma faixa inteira, e o que
       aperta o cartão é justamente as pílulas de acervo e de trabalho dividirem a mesma linha
       quando cabem. */
    .invl-linha {
        display: flex; flex-wrap: wrap; align-items: center;
        gap: 5px 8px; padding: 11px 12px;
    }
    .invl-rotulo-movel { display: none; }
    .invl-celula-nome { flex: 1 1 100%; }
    /* Nome longo QUEBRA em vez de virar reticências: no celular sobra altura e falta largura, e
       "MARIA APARECIDA DOS S…" não distingue duas irmãs na mesma lista. Duas linhas de teto para
       o cartão não virar parágrafo. */
    .invl-linha-nome {
        display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
        white-space: normal; overflow: hidden; overflow-wrap: anywhere;
        font-size: 14.5px; line-height: 1.28;
    }
    .invl-celula-doc { flex: 0 1 auto; }
    /* A data fecha a última linha de pílulas, encostada à direita. Tentar prendê-la ao documento
       (com `order`) foi pior: sobrando espaço, a primeira pílula subia junto e a data ficava no
       MEIO da linha, entre o CPF e o acervo. */
    .invl-celula-data { flex: 1 1 auto; justify-content: flex-end; text-align: right; }
    .invl-celula-acervo, .invl-celula-trabalho { flex: 0 1 auto; }
    /* Ações em barra própria: `Abrir` e `Excluir` mediam ~20px de altura, metade do alvo de
       toque, e ficavam a 8px um do outro — errar o dedo aqui abre o modal de EXCLUIR. */
    .invl-celula-acoes {
        flex: 1 1 100%; gap: 8px; justify-content: stretch;
        margin-top: 3px; padding-top: 8px; border-top: 1px dashed var(--ui-border-soft);
    }
    .invl-abrir-linha {
        flex: 1 1 auto; display: inline-flex; align-items: center; justify-content: center;
        min-height: 40px; padding: 0 14px; border: 1px solid var(--ui-border); border-radius: 8px;
        background: var(--ui-surface); font-size: 14px;
    }
    .invl-excluir-linha {
        flex: 0 0 auto; display: inline-flex; align-items: center; justify-content: center;
        min-height: 40px; padding: 0 12px; font-size: 14px;
    }
}

/* Modal em tela baixa: sem teto de altura o corpo cresce além da janela e o botão de confirmar
   fica FORA do alcance — o overlay não rola, só o documento atrás dele. */
#modal-alvo-por-nome > div, #modal-excluir-investigacao > .invl-modal-cartao {
    max-height: calc(100dvh - 32px); overflow-y: auto; overscroll-behavior: contain;
}
/* O "×" media 10,6 × 20px — alvo de ponteiro, não de dedo, e é a única saída do modal no
   celular (não há Esc no teclado virtual). As margens negativas devolvem o espaço tomado, para
   o cabeçalho do modal continuar com a mesma altura.

   🔴 O seletor aqui é o do "×" e SÓ dele. Enquanto ele era `[data-inv-excluir-fechar]`, pegava
   também o botão "Manter" do rodapé (que carregava o mesmo atributo): o botão herdava
   `margin: -9px -12px -9px 0`, subia 9px e vazava 12px para fora do cartão, saindo cortado pela
   borda direita do modal. Por isso o "×" tem atributo próprio (`data-inv-excluir-x`) e o botão
   seguro tem o dele (`data-inv-excluir-manter`). */
#modal-alvo-por-nome .invl-modal-nome-x,
#modal-excluir-investigacao .invl-modal-x {
    display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto;
    width: 44px; height: 44px; color: #fff; font-size: 22px; line-height: 1;
    border: 1px solid rgba(255,255,255,.3); border-radius: 8px; background: transparent; cursor: pointer;
}
#modal-alvo-por-nome .invl-modal-nome-x:hover,
#modal-excluir-investigacao .invl-modal-x:hover { background: rgba(255,255,255,.1); }
#modal-alvo-por-nome .invl-modal-nome-x:focus-visible,
#modal-excluir-investigacao .invl-modal-x:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }

/* ── Modal de exclusão ────────────────────────────────────────────────────
   Peça própria (o design system não tem modal destrutivo) com os tokens dele:
   #b91c1c destrutivo, #b45309/#fffbeb âmbar de atenção, cor SEMPRE em hex. */
.invl-modal-cartao {
    width: 100%; max-width: 480px; background: var(--ui-surface);
    border: 1px solid var(--ui-border); border-radius: 12px; overflow: hidden;
    box-shadow: 0 18px 40px rgba(15,23,42,.22);
    animation: invl-modal-entra .14s ease-out;
}
@keyframes invl-modal-entra {
    from { opacity: 0; transform: translateY(6px) scale(.985); }
    to   { opacity: 1; transform: none; }
}
@media (prefers-reduced-motion: reduce) { .invl-modal-cartao { animation: none; } }

/* Faixa navy como todo modal; o destrutivo fica na placa vermelha do ícone e no botão. */
.invl-modal-topo {
    display: flex; align-items: flex-start; gap: 12px;
    padding: 16px; background: var(--ui-action-solido, #1e4679);
}
.invl-modal-icone {
    flex: 0 0 auto; display: inline-flex; align-items: center; justify-content: center;
    width: 36px; height: 36px; border-radius: 9px;
    background: #b91c1c; color: #fff;
}
.invl-modal-icone svg { width: 17px; height: 17px; }
.invl-modal-topo-texto { flex: 1 1 auto; min-width: 0; }
.invl-modal-titulo {
    color: #fff; font-size: 18px; font-weight: 700; line-height: 1.3;
}
.invl-modal-subtitulo { color: #bfd4ec; font-size: 14px; margin-top: 4px; }
@media (min-width: 640px) {
    .invl-modal-topo { padding: 18px 24px; }
    .invl-modal-titulo { font-size: 20px; }
}

.invl-modal-corpo { padding: 14px 16px; display: flex; flex-direction: column; gap: 12px; }

.invl-modal-alvo {
    padding: 9px 12px; background: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft); border-radius: 8px;
}
.invl-modal-alvo-rotulo {
    display: block; color: var(--ui-text-faint); font-size: 14px; font-weight: 700;
    letter-spacing: .09em; text-transform: uppercase;
}
.invl-modal-alvo-nome {
    color: var(--ui-text); font-size: 14px; font-weight: 700; line-height: 1.3;
    margin-top: 2px; overflow-wrap: anywhere;
}
.invl-modal-alvo-doc { color: var(--ui-text-muted); font-size: 14px; margin-top: 1px; }

/* Perde × fica: comparação, então lado a lado. Empilha só quando a coluna fica estreita demais
   para as duas frases (~150px cada). */
.invl-modal-balanco { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
@media (max-width: 560px) { .invl-modal-balanco { grid-template-columns: 1fr; } }
.invl-modal-perde, .invl-modal-fica {
    padding: 9px 11px; border-radius: 8px; font-size: 14px; line-height: 1.5;
}
.invl-modal-perde { background: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text); }
.invl-modal-fica { background: var(--ui-surface); border: 1px solid var(--ui-border-soft); color: var(--ui-text-muted); }
.invl-modal-bloco-rotulo {
    font-size: 14px; font-weight: 700; letter-spacing: .07em; text-transform: uppercase;
    margin-bottom: 3px;
}
.invl-modal-perde .invl-modal-bloco-rotulo { color: var(--ui-tint-amber-text); }
.invl-modal-fica .invl-modal-bloco-rotulo { color: var(--ui-text-faint); }

.invl-modal-rodape-nota { color: var(--ui-text-faint); font-size: 14px; line-height: 1.5; }
.invl-modal-erro { color: var(--ui-tint-red-text); font-size: 14px; }

.invl-modal-acoes {
    display: flex; justify-content: flex-end; gap: 8px;
    padding: 12px 16px; border-top: 1px solid var(--ui-border-soft); background: var(--ui-surface-muted);
    border-radius: 0 0 10px 10px;
}
.invl-modal-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 7px;
    min-height: 40px; padding: 0 16px; border-radius: 8px;
    font-size: 14px; font-weight: 600; cursor: pointer;
    transition: background-color .12s, color .12s, border-color .12s;
}
.invl-modal-btn:focus-visible { outline: 2px solid var(--ui-action); outline-offset: 2px; }
.invl-modal-btn:disabled { opacity: .5; cursor: not-allowed; }
.invl-modal-btn-excluir { background: var(--ui-surface); border: 1px solid var(--ui-tint-red-border); color: var(--ui-tint-red-text); }
.invl-modal-btn-excluir:hover:not(:disabled) { background: var(--ui-surface-strong); color: #fff; }
.invl-modal-btn-manter { background: var(--ui-action-solido); border: 1px solid var(--ui-action); color: #fff; }
.invl-modal-btn-manter:hover { background: var(--ui-action-solido); }
/* Giro do estado "Excluindo…": a exclusão passa por uma ida ao servidor, e sem sinal de
   movimento o segundo clique parece a única saída. */
.invl-modal-giro {
    width: 13px; height: 13px; border: 2px solid currentColor; border-top-color: transparent;
    border-radius: 50%; animation: invl-modal-gira .6s linear infinite;
}
@keyframes invl-modal-gira { to { transform: rotate(360deg); } }

/* No toque os dois botões viram blocos de largura inteira, e o SEGURO fica em cima: lado a lado
   eles ficavam a 8px um do outro, e errar o dedo aqui apaga trabalho manual. */
@media (max-width: 560px) {
    .invl-modal-acoes { flex-direction: column-reverse; }
    .invl-modal-btn { width: 100%; min-height: 44px; }
}

/* ═══ Modal de abertura — revisão de 2026-09-25 ═══
   Antes: quatro caixas cinza empilhadas (dado, card que parecia botão, ressalva, parágrafo da
   LGPD), todas com o mesmo peso. Agora uma hierarquia só: o DADO no topo, em tamanho de leitura,
   uma linha de status que diz se foi entendido, um resumo de duas linhas, a finalidade e, no
   rodapé, preço ao lado da ação. O único ornamento é a placa Mercosul, e ela informa o formato.
   Fica no FIM do <style> de propósito: vence as regras antigas sem precisar de especificidade. */
.invl-modal-nome-cartao { border-radius: 14px; max-width: 480px; }
.invl-modal-nome-topo {
    align-items: center; gap: 12px; padding: 18px 20px 14px;
    background: var(--ui-surface); border-bottom: 0;
}
.invl-modal-nome-icone {
    display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto;
    width: 40px; height: 40px; border-radius: 11px;
    color: var(--ui-tint-action-text); background: var(--ui-tint-action-bg);
    border: 1px solid var(--ui-tint-action-border);
}
.invl-modal-nome-icone svg { width: 21px; height: 21px; }
.invl-modal-nome-titulo { font-size: 17px; font-weight: 750; letter-spacing: -.01em; }
.invl-modal-nome-subtitulo { margin-top: 2px; font-size: 14px; }
.invl-modal-nome-corpo { padding: 4px 20px 18px; gap: 16px; }

/* O dado: sem caixa cinza em volta quando a pessoa digita aqui (porta). Aberto pelo campo
   principal, continua o eco discreto de antes. */
#modal-alvo-por-nome[data-porta]:not([data-porta=""]) .invl-modal-nome-alvo {
    padding: 0; background: none; border: 0;
}
#modal-alvo-por-nome .invl-modal-nome-alvo-rotulo {
    font-size: 13px; font-weight: 650; letter-spacing: 0; text-transform: none; color: var(--ui-text-soft);
}

.invl-entrada-campo {
    position: relative; display: flex; align-items: stretch; margin-top: 6px;
    background: var(--ui-surface); border: 1.5px solid var(--ui-border-strong); border-radius: 10px;
    transition: border-color .12s ease, box-shadow .12s ease;
}
.invl-entrada-campo:focus-within { border-color: var(--ui-action); box-shadow: 0 0 0 4px var(--ui-focus, rgba(30,70,121,.16)); }
.invl-entrada-prefixo {
    display: none; align-items: center; padding: 0 0 0 14px;
    color: var(--ui-text-muted); font-size: 18px; font-weight: 650; font-variant-numeric: tabular-nums;
}
#modal-alvo-por-nome[data-porta="telefone"] .invl-entrada-prefixo { display: inline-flex; }
.invl-entrada-modal {
    flex: 1 1 auto; min-width: 0; margin: 0; padding: 12px 14px; border: 0; outline: 0; background: transparent;
    color: var(--ui-text); font-size: 18px; font-weight: 600; line-height: 1.3; border-radius: 10px;
}
.invl-entrada-modal::placeholder { color: var(--ui-text-faint); font-weight: 500; }
#modal-alvo-por-nome[data-porta="telefone"] .invl-entrada-modal { font-size: 20px; font-variant-numeric: tabular-nums; letter-spacing: .02em; }

/* Linha de status: neutra → entendido (verde) → formato errado (âmbar). */
.invl-entrada-dica {
    display: flex; align-items: flex-start; gap: 7px; margin: 8px 0 0;
    color: var(--ui-text-muted); font-size: 13px; line-height: 1.45;
}
#modal-alvo-por-nome[data-porta="placa"] .invl-entrada-dica { justify-content: center; text-align: center; }
.invl-entrada-dica::before {
    content: ""; flex: 0 0 auto; width: 7px; height: 7px; margin-top: 6px; border-radius: 50%;
    background: var(--ui-border-strong);
}
.invl-entrada-dica.is-ok { color: var(--ui-tint-green-text); font-weight: 650; }
.invl-entrada-dica.is-ok::before { background: var(--ui-tint-green-text); }
.invl-entrada-dica.is-alerta { color: var(--ui-tint-amber-text); }
.invl-entrada-dica.is-alerta::before { background: var(--ui-tint-amber-text); }

/* "Lido como" — a semente que veio do campo principal. */
.invl-semente { display: flex; flex-direction: column; gap: 10px; }
.invl-semente-lido {
    display: flex; align-items: center; gap: 10px; padding: 10px 12px;
    border: 1px solid var(--ui-tint-action-border); background: var(--ui-tint-action-bg); border-radius: 10px;
}
.invl-semente-lido[hidden] { display: none; }
.invl-semente-lido-icone { display: inline-flex; color: var(--ui-tint-action-text); }
.invl-semente-lido-icone svg { width: 20px; height: 20px; }
.invl-semente-lido-titulo { flex: 1 1 auto; min-width: 0; color: var(--ui-text); font-size: 15px; font-weight: 700; overflow-wrap: anywhere; }
.invl-semente-lido-preco { flex: 0 0 auto; color: var(--ui-text-soft); font-size: 13px; }

/* Resumo: o que volta e o cuidado. Termo curto à esquerda, frase à direita. */
.invl-resumo { display: grid; gap: 8px; margin: 0; }
.invl-resumo > div { display: grid; grid-template-columns: 68px 1fr; gap: 10px; align-items: baseline; }
.invl-resumo dt { color: var(--ui-text-muted); font-size: 13px; font-weight: 650; }
.invl-resumo dd { margin: 0; color: var(--ui-text-soft); font-size: 14px; line-height: 1.45; }
.invl-resumo > .is-atencao dt { color: var(--ui-tint-amber-text); }

/* Finalidade. */
.invl-finalidade { display: flex; flex-direction: column; gap: 6px; padding-top: 14px; border-top: 1px solid var(--ui-border-soft); }
.invl-finalidade[hidden] { display: none; }
.invl-finalidade-topo { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; }
.invl-finalidade-rotulo { color: var(--ui-text); font-size: 14px; font-weight: 700; }
.invl-finalidade-campo { min-height: 64px; padding: 10px 12px; resize: vertical; line-height: 1.45; }
.invl-finalidade-nota { margin: 0; color: var(--ui-text-muted); font-size: 12.5px; line-height: 1.45; }

/* Rodapé: preço à esquerda, ação à direita. */
.invl-modal-nome-acoes {
    flex-direction: row; align-items: center; justify-content: space-between; gap: 14px;
    padding: 14px 20px; background: var(--ui-surface-muted);
}
.invl-modal-nome-preco { display: flex; flex-direction: column; min-width: 0; line-height: 1.25; }
.invl-modal-nome-preco[hidden] { display: none; }
.invl-modal-nome-preco .inv-preco-plano { display: inline-flex; align-items: baseline; gap: 6px; font-size: 18px; color: var(--ui-text); }
.invl-modal-nome-preco .inv-preco-original { font-size: 13px; color: var(--ui-text-faint); text-decoration: line-through; }
.invl-modal-nome-preco .inv-preco-efetivo { font-weight: 800; }
.invl-modal-nome-preco .inv-preco-efetivo.is-incluso { color: var(--ui-tint-green-text); }
.invl-modal-nome-preco small { margin-top: 2px; color: var(--ui-text-muted); font-size: 12px; }
.invl-modal-nome-botoes { display: flex; gap: 8px; margin-left: auto; }
.invl-modal-nome-btn { border-radius: 9px; }
.invl-modal-nome-btn-confirmar { min-width: 0; padding-left: 20px; padding-right: 20px; }

/* Resultado: contexto (a placa em miniatura + o carro, ou o endereço da linha) e as pessoas. */
.invl-semente-contexto {
    flex-direction: row; align-items: center; gap: 12px; padding: 10px 12px;
    background: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft); border-radius: 10px;
}
.invl-semente-contexto span:first-child { font-weight: 400; }
.invl-contexto-texto { display: flex; flex-direction: column; gap: 1px; min-width: 0; font-size: 13px; color: var(--ui-text-soft); }
.invl-contexto-texto strong { color: var(--ui-text); font-size: 14px; }
.invl-placa-mini {
    flex: 0 0 auto; display: inline-flex; flex-direction: column; overflow: hidden;
    border: 1.5px solid #1f2937; border-radius: 4px; background: #fff; color: #111827;
    font-size: 12px; font-weight: 800; letter-spacing: .08em; text-align: center; line-height: 1;
}
.invl-placa-mini::before { content: ""; display: block; height: 4px; background: #1d4ed8; }
.invl-placa-mini > span { padding: 3px 6px 4px; }
.invl-candidatos-cabeca { margin: 2px 0 6px; color: var(--ui-text-soft); font-size: 13px; font-weight: 650; }
.invl-candidato {
    display: flex; align-items: center; gap: 12px; width: 100%; margin: 0 0 8px; padding: 11px 12px;
    text-align: left; cursor: pointer; background: var(--ui-surface);
    border: 1px solid var(--ui-border); border-radius: 10px;
}
.invl-candidato:hover { border-color: var(--ui-action); }
.invl-candidato:focus-visible { outline: 3px solid rgba(30,70,121,.28); outline-offset: 2px; }
.invl-candidato:disabled { opacity: .55; cursor: progress; }
.invl-candidato-selo {
    flex: 0 0 auto; display: inline-flex; align-items: center; justify-content: center;
    width: 34px; height: 34px; border-radius: 50%; font-size: 11px; font-weight: 800;
    color: var(--ui-tint-purple-text); background: var(--ui-tint-purple-bg);
}
.invl-candidato-selo.is-pj { color: var(--ui-tint-green-text); background: var(--ui-tint-green-bg); border-radius: 9px; }
.invl-candidato-texto { flex: 1 1 auto; min-width: 0; }
.invl-candidato-nome { display: block; color: var(--ui-text); font-size: 14px; font-weight: 700; overflow-wrap: anywhere; }
.invl-candidato-doc { display: block; margin-top: 1px; color: var(--ui-text-muted); font-size: 13px; font-variant-numeric: tabular-nums; }
.invl-candidato-etiquetas { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 5px; }
.invl-etiqueta {
    display: inline-flex; padding: 1px 7px; border-radius: 999px; font-size: 12px; font-weight: 650;
    color: var(--ui-text-soft); background: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft);
}
.invl-etiqueta.is-empresa { color: var(--ui-tint-amber-text); background: var(--ui-tint-amber-bg); border-color: var(--ui-tint-amber-border); }
.invl-candidato-seta { flex: 0 0 auto; color: var(--ui-text-faint); }
.invl-candidato-seta svg { width: 16px; height: 16px; }

@media (max-width: 560px) {
    .invl-modal-nome-topo { padding: 16px 16px 12px; }
    .invl-modal-nome-corpo { padding: 4px 16px 16px; }
    .invl-modal-nome-acoes { flex-direction: column; align-items: stretch; gap: 10px; padding: 12px 16px; }
    .invl-modal-nome-preco { flex-direction: row; align-items: baseline; gap: 8px; flex-wrap: wrap; }
    .invl-modal-nome-botoes { flex-direction: column-reverse; margin-left: 0; }
    .invl-modal-nome-btn { width: 100%; min-height: 46px; }
    .invl-resumo > div { grid-template-columns: 1fr; gap: 1px; }
}
.invl-modal-nome-btn { white-space: nowrap; }
.invl-modal-nome-alvo[hidden] { display: none; }

/* Escolhendo: a busca voltou e foi paga. Sai o que servia para PEDIR; fica o dado (editável) e
   a lista. O rodapé troca preço por instrução e perde o botão de buscar de novo. */
#modal-alvo-por-nome.is-escolhendo .invl-semente,
#modal-alvo-por-nome.is-escolhendo .invl-finalidade,
#modal-alvo-por-nome.is-escolhendo [data-alvo-nome-grade],
#modal-alvo-por-nome.is-escolhendo [data-alvo-nome-aviso-pj],
#modal-alvo-por-nome.is-escolhendo [data-alvo-nome-confirmar],
#modal-alvo-por-nome.is-escolhendo [data-alvo-preco] { display: none; }
#modal-alvo-por-nome.is-escolhendo .invl-modal-nome-acoes::before {
    content: "Escolha quem é o alvo para abrir a rede."; color: var(--ui-text-muted); font-size: 13px;
}
@media (prefers-reduced-motion: reduce) { .invl-entrada-campo { transition: none; } }

/* Busca principal: primeira decisão da página, com espaço próprio antes das investigações salvas. */
.invl-abrir { padding: 28px; border-color: var(--ui-tint-action-border); box-shadow: 0 8px 24px rgba(15,23,42,.06); }
.invl-busca-titulo { margin: 0 0 22px; color: var(--ui-text); font-size: 28px; line-height: 1.25; font-weight: 700; text-align: center; }
.invl-abrir > .invl-busca-linha, .invl-busca-apoio { max-width: 960px; margin-inline: auto; }
.invl-abrir > .invl-busca-linha { align-items: flex-start; gap: 12px; }
#inv-combo { min-width: 0; }
#inv-documento {
    min-height: 64px; padding: 16px 52px 16px 48px; font-size: 20px;
    border: 2px solid var(--ui-tint-action-text); border-radius: 10px;
    background: var(--ui-surface) !important; box-shadow: 0 4px 18px var(--ui-tint-action-bg);
}
#inv-documento::placeholder { color: var(--ui-text-muted); opacity: 1; }
#inv-documento:focus { box-shadow: 0 0 0 4px var(--ui-tint-action-bg); }
#inv-combo > .invl-combo-lupa { left: 16px; width: 22px; height: 22px; margin-top: -11px; color: var(--ui-tint-action-text); }
#inv-limpar { right: 6px; width: 44px; height: 44px; margin-top: -22px; font-size: 22px; background: transparent; }
#inv-limpar[hidden] { display: none; }
#inv-abrir { min-height: 64px; padding-inline: 24px; font-size: 16px; }
.invl-busca-apoio { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 4px 16px; margin-top: 8px; }
.invl-carteira-botao { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 6px 0; background: transparent; border: 0; color: var(--ui-tint-action-text); font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; }
.invl-carteira-botao svg { width: 18px; height: 18px; }
.invl-carteira-botao:hover { text-decoration: underline; text-underline-offset: 3px; }
.invl-carteira-botao.is-aberto svg { transform: rotate(180deg); }
.invl-abrir :focus-visible { outline: 2px solid var(--ui-tint-action-text); outline-offset: 3px; }
.invl-abrir > .invl-portas { justify-content: center; margin-top: 16px; padding-top: 16px; border-top: 1px solid var(--ui-border-soft); }
.invl-abrir .invl-portas-rotulo, .invl-abrir .invl-porta, .invl-abrir .invl-porta-preco, .invl-abrir .invl-porta-preco .line-through { font-size: 14px; }
.invl-abrir .invl-porta { min-height: 44px; padding: 8px 12px; }
.invl-abrir > .invl-ajuda { text-align: center; }
.invl-salvas-topo { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 8px; margin: 24px 0 12px; }
.invl-salvas-topo h2 { margin: 0; color: var(--ui-text); font-size: 18px; font-weight: 700; }
@media (max-width: 620px) {
    .invl-abrir { padding: 18px 14px; }
    .invl-busca-titulo { margin-bottom: 18px; font-size: 22px; text-align: left; }
    #inv-documento { min-height: 60px; padding-left: 42px; font-size: 16px; }
    #inv-combo > .invl-combo-lupa { left: 12px; width: 20px; height: 20px; margin-top: -10px; }
    #inv-abrir { min-height: 48px; width: 100%; }
    .invl-abrir > .invl-portas { justify-content: flex-start; }
    .invl-abrir > .invl-ajuda { text-align: left; }
}
/* ── Comece por (2026-10-25) ───────────────────────────────────────────
   Seletor de entrada no padrão de "Outras formas de consultar" (Consultas), com ícone e preço
   em cada opção. A opção marcada é `aria-checked` (radiogroup com setas), não `.is-ativa`. */
.invl-comece { max-width: 960px; margin: 0 auto 14px; }
.invl-comece-cabecalho { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: center; gap: 4px 12px; margin-bottom: 8px; }
.invl-comece-rotulo { color: var(--ui-text-muted); font-size: 14px; font-weight: 650; }
.invl-comece-deslize { display: none; color: var(--ui-text-faint); font-size: 14px; }
.invl-abrir .invl-comece .invl-portas { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin: 0; padding: 0; border: 0; }
.invl-abrir .invl-comece .invl-porta {
    display: inline-flex; align-items: center; gap: 10px; min-height: 52px; padding: 7px 14px 7px 8px;
    text-align: left; color: var(--ui-text); background: var(--ui-surface);
    border: 1px solid var(--ui-border); border-radius: 10px; cursor: pointer;
    transition: border-color .15s, background-color .15s, box-shadow .15s;
}
.invl-porta-icone {
    display: inline-flex; align-items: center; justify-content: center; flex: 0 0 34px; width: 34px; height: 34px;
    border-radius: 8px; color: var(--ui-text-muted); background: var(--ui-surface-muted);
    transition: background-color .15s, color .15s;
}
.invl-porta-icone svg { width: 18px; height: 18px; }
.invl-porta-texto { display: flex; flex-direction: column; min-width: 0; line-height: 1.25; }
.invl-abrir .invl-comece .invl-porta-rotulo { font-size: 14px; font-weight: 650; white-space: nowrap; }
.invl-abrir .invl-comece .invl-porta-preco { color: var(--ui-text-muted); font-size: 14px; white-space: nowrap; }
.invl-abrir .invl-comece .invl-porta-preco .line-through { font-size: 14px; }
.invl-preco-selo:has(.seloConsumo) { background: none; padding: 0; }
.invl-descoberta button:has(.seloConsumo) { flex-wrap: wrap; }
.invl-abrir .invl-comece .invl-porta-preco:has(.seloConsumo) { white-space: normal; margin-top: 3px; }
.invl-abrir .invl-comece .invl-porta:hover { border-color: var(--ui-tint-action-text); }
.invl-abrir .invl-comece .invl-porta[aria-checked="true"] {
    background: var(--ui-tint-action-bg); border-color: var(--ui-tint-action-text);
    box-shadow: inset 0 0 0 1px var(--ui-tint-action-text);
}
.invl-abrir .invl-comece .invl-porta[aria-checked="true"] .invl-porta-icone { color: var(--ui-surface); background: var(--ui-tint-action-text); }
.invl-abrir .invl-comece .invl-porta[data-bloqueada] { border-style: dashed; cursor: help; }
.invl-abrir .invl-comece .invl-porta[data-bloqueada]:hover { border-color: var(--ui-border-strong); }
.invl-abrir .invl-comece .invl-porta[data-bloqueada] .invl-porta-rotulo { color: var(--ui-text-muted); }

/* Selo "lido como" dentro do campo, à esquerda do ×. */
.invl-lido {
    position: absolute; top: 50%; right: 54px; transform: translateY(-50%);
    padding: 3px 10px; border-radius: 999px; pointer-events: none;
    color: var(--ui-tint-action-text); background: var(--ui-tint-action-bg); border: 1px solid var(--ui-tint-action-border);
    font-size: 14px; font-weight: 650; white-space: nowrap;
}
.invl-lido[hidden] { display: none; }
#inv-documento.tem-lido { padding-right: 190px; }

/* Status: o que acontece com o que foi digitado, e quanto custa. Altura mínima de duas linhas
   no estreito para a troca de texto não empurrar a página. */
.invl-status {
    display: flex; align-items: flex-start; gap: 10px; max-width: 960px; min-height: 26px; margin: 10px auto 0;
    color: var(--ui-text-muted); font-size: 15px; line-height: 1.5;
}
.invl-status::before {
    content: ""; flex: 0 0 8px; width: 8px; height: 8px; margin-top: .55em; border-radius: 999px;
    background: var(--ui-border-strong);
}
.invl-status[data-tom="ok"] { color: var(--ui-tint-green-text); }
.invl-status[data-tom="ok"]::before { background: var(--ui-tint-green-text); }
.invl-status[data-tom="info"] { color: var(--ui-text); }
.invl-status[data-tom="info"]::before { background: var(--ui-tint-action-text); }
.invl-status[data-tom="pago"] { color: var(--ui-tint-amber-text); }
.invl-status[data-tom="pago"]::before { background: var(--ui-tint-amber-text); }
.invl-status[data-tom="alerta"] { color: var(--ui-tint-red-text); }
.invl-status[data-tom="alerta"]::before { background: var(--ui-tint-red-text); }
.invl-status strong { font-weight: 700; }

/* ── Novidades nos seus casos ── */
.invl-novidades { margin: 0 0 8px; background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: 8px; }
.invl-novidades-topo {
    display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 4px 12px;
    padding: 12px 16px; border-bottom: 1px solid var(--ui-border-soft);
}
.invl-novidades-topo h2 { margin: 0; color: var(--ui-text); font-size: 16px; font-weight: 700; }
.invl-novidades-conta { color: var(--ui-text-muted); font-size: 14px; }
.invl-novidades-lista { margin: 0; padding: 0; list-style: none; }
.invl-novidade { display: flex; align-items: flex-start; gap: 12px; padding: 12px 16px; }
.invl-novidade + .invl-novidade { border-top: 1px solid var(--ui-border-soft); }
.invl-novidade-icone {
    display: inline-flex; align-items: center; justify-content: center; flex: 0 0 36px; width: 36px; height: 36px;
    border: 1px solid; border-radius: 8px;
}
.invl-novidade-icone svg { width: 18px; height: 18px; }
.invl-novidade-texto { flex: 1 1 auto; min-width: 0; }
.invl-novidade-titulo { margin: 0; color: var(--ui-text); font-size: 15px; font-weight: 650; line-height: 1.45; overflow-wrap: anywhere; }
.invl-novidade-selo { display: inline-block; margin-right: 6px; padding: 0 8px; border-radius: 999px; font-size: 14px; font-weight: 700; line-height: 1.6; }
.invl-novidade-detalhe { margin: 2px 0 0; color: var(--ui-text-muted); font-size: 14px; line-height: 1.5; overflow-wrap: anywhere; }
.invl-novidade-detalhe strong { color: var(--ui-text); font-weight: 600; }
.invl-novidade-abrir {
    display: inline-flex; align-items: center; flex: 0 0 auto; align-self: center; min-height: 44px; padding: 0 14px;
    color: var(--ui-action); border: 1px solid var(--ui-border); border-radius: 7px;
    font-size: 14px; font-weight: 650; text-decoration: none; white-space: nowrap;
}
.invl-novidade-abrir:hover { border-color: var(--ui-action); background: var(--ui-tint-action-bg); }

/* ── Continue de onde parou ── */
.invl-secao-titulo { margin: 24px 0 12px; color: var(--ui-text); font-size: 18px; font-weight: 700; }
.invl-casos { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
.invl-caso {
    display: flex; flex-direction: column; gap: 6px; min-width: 0; padding: 14px 16px;
    color: var(--ui-text); background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: 8px;
    text-decoration: none; transition: border-color .15s, box-shadow .15s;
}
.invl-caso:hover { border-color: var(--ui-tint-action-text); box-shadow: 0 4px 14px rgba(15,23,42,.06); }
.invl-caso-topo { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-height: 26px; }
.invl-caso-novidade { padding: 0 8px; border-radius: 999px; font-size: 14px; font-weight: 650; line-height: 1.6; white-space: nowrap; }
.invl-caso-rede { display: block; width: 100%; height: 68px; }
.invl-caso-aresta { stroke: var(--ui-border); stroke-width: 1.5; }
.invl-caso-empresa { fill: var(--ui-tint-action-bg); stroke: var(--ui-tint-action-text); stroke-width: 1.5; }
.invl-caso-bem { fill: var(--ui-tint-green-bg); stroke: var(--ui-tint-green-text); stroke-width: 1.5; }
.invl-caso-raiz { fill: var(--ui-tint-action-text); }
.invl-caso-vazio { fill: none; stroke: var(--ui-border-strong); stroke-dasharray: 3 4; }
.invl-caso-nome { overflow: hidden; font-size: 16px; font-weight: 700; white-space: nowrap; text-overflow: ellipsis; }
.invl-caso-doc { margin-top: -4px; color: var(--ui-text-muted); font-size: 14px; }
.invl-caso-numeros { display: flex; flex-wrap: wrap; gap: 4px 14px; color: var(--ui-text-muted); font-size: 14px; }
.invl-caso-numeros strong { color: var(--ui-text); font-weight: 700; }
.invl-caso-rodape {
    display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 4px 8px;
    margin-top: 4px; padding-top: 10px; border-top: 1px solid var(--ui-border-soft); color: var(--ui-text-muted); font-size: 14px;
}
.invl-caso-abrir { color: var(--ui-action); font-weight: 650; }
.invl-caso:focus-visible { outline: 2px solid var(--ui-tint-action-text); outline-offset: 2px; }

@media (max-width: 900px) {
    .invl-casos {
        grid-template-columns: none; grid-auto-flow: column; grid-auto-columns: minmax(260px, 78%);
        overflow-x: auto; overscroll-behavior-x: contain; scroll-snap-type: x mandatory; scrollbar-width: none; padding-bottom: 2px;
    }
    .invl-casos::-webkit-scrollbar { display: none; }
    .invl-caso { scroll-snap-align: start; }
    .invl-status { min-height: 46px; }
}
@media (max-width: 620px) {
    .invl-comece-cabecalho { justify-content: space-between; }
    .invl-comece-deslize { display: inline; }
    .invl-abrir .invl-comece .invl-portas {
        flex-wrap: nowrap; justify-content: flex-start; overflow-x: auto; overscroll-behavior-x: contain;
        scrollbar-width: none; margin-inline: -14px; padding: 2px 14px;
    }
    .invl-abrir .invl-comece .invl-porta { flex: 0 0 auto; }
    .invl-lido { display: none; }
    #inv-documento.tem-lido { padding-right: 52px; }
    .invl-status { font-size: 14px; }
    .invl-novidades-topo, .invl-novidade { padding-inline: 12px; }
    /* No estreito o selo já diz o tipo: sem o ícone, o texto não cai para a linha de baixo. */
    .invl-novidade { flex-wrap: wrap; gap: 10px; }
    .invl-novidade-icone { display: none; }
    .invl-novidade-texto { flex: 1 1 100%; }
    .invl-novidade-abrir { justify-content: center; width: 100%; }
}
@media (prefers-reduced-motion: reduce) {
    .invl-abrir .invl-comece .invl-porta, .invl-porta-icone, .invl-caso { transition: none; }
}
</style>

<div class="min-h-screen bg-gray-100">
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-6">

    {{-- ═══ Abrir ═══
         O campo aceita NOME, não só documento. A caixa surda anterior exigia saber o CPF de cor:
         quem tem 40 clientes saía da tela para copiar o número em `/app/clientes` — ou desistia. --}}
    <div class="invl-abrir">
        <h1 class="invl-busca-titulo"><label for="inv-documento">Quem você quer investigar?</label></h1>

        {{-- ═══ Comece por ═══
             Seletor de ENTRADA, no padrão de "Outras formas de consultar" em Consultas: escolher
             uma opção troca o campo ali mesmo (exemplo, teclado, máscara, ajuda e botão com o
             preço), sem modal no meio. Até 2026-10-25 as portas pagas abriam um modal com campo
             próprio e as grátis só trocavam o exemplo — dois comportamentos para a mesma fileira.

             A opção sugere, o FORMATO decide (§1.3): colar `ABC1D23` com "CPF ou CNPJ" marcado
             muda a seleção para Placa. Opção com a origem fora do ar continua visível, trancada,
             e diz por quê — sumir com ela escondia que a entrada existe. --}}
        @php
            $portas = [
                ['documento', 'CPF ou CNPJ', '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.6-1.3 1.7-2 3-2s2.4.7 3 2M14 10h4M14 13h3"/>'],
                ['nome', 'Nome', '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c1.2-3.4 3.8-5 7-5s5.8 1.6 7 5"/>'],
                ['mascara', 'CPF mascarado', '<path d="M12 4v16M5 8l14 8M19 8 5 16"/>'],
                ['telefone', 'Telefone', '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 1-1z"/>'],
                ['placa', 'Placa', '<rect x="2.5" y="7" width="19" height="10" rx="2"/><path d="M6 12h3M11 12h2M15 12h3"/>'],
                ['email', 'E-mail', '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>'],
            ];
        @endphp
        <div class="invl-comece">
            <div class="invl-comece-cabecalho">
                <span class="invl-comece-rotulo" id="inv-comece-rotulo">Comece por</span>
                <span class="invl-comece-deslize" aria-hidden="true">Deslize para ver mais →</span>
            </div>
            <div id="inv-combo-ajuda" class="invl-portas" role="radiogroup" aria-labelledby="inv-comece-rotulo">
                @foreach($portas as [$chave, $rotulo, $icone])
                    @php
                        $porta = $sementes[$chave] ?? null;
                        $trancada = $porta !== null && ! ($porta['disponivel'] ?? false);
                        $inicial = $chave === 'documento';
                    @endphp
                    @if(($porta['estado'] ?? null) === 'restrita')
                        <div class="invl-porta odLinhaRestrita">
                            <span class="invl-porta-rotulo">{{ $rotulo }}</span>
                            <x-acesso-restrito :nome="$porta['nome']" :oferta="$porta" />
                        </div>
                        @continue
                    @endif
                    <button type="button" class="invl-porta" role="radio" data-inv-porta="{{ $chave }}"
                            aria-checked="{{ $inicial ? 'true' : 'false' }}" tabindex="{{ $inicial ? '0' : '-1' }}"
                            @if($trancada) data-bloqueada="1" aria-disabled="true" @endif>
                        <span class="invl-porta-icone" aria-hidden="true">
                            @if($trancada)
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 1 1 8 0v3"/></svg>
                            @else
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $icone !!}</svg>
                            @endif
                        </span>
                        <span class="invl-porta-texto">
                            <span class="invl-porta-rotulo">{{ $rotulo }}</span>
                            {{-- Só o preço EFETIVO: com a tabela riscada em cada opção a fileira
                                 quebrava em duas e deixava o E-mail sozinho. A tabela aparece no
                                 status, por extenso, quando a opção é escolhida. --}}
                            @php
                                $precoPorta = $porta ?? ($chave === 'nome' ? ($buscaCpfPorNome ?? []) : null);
                            @endphp
                            <span class="invl-porta-preco">
                                @if($trancada)
                                    Indisponível agora
                                @elseif(($precoPorta['estado'] ?? null) === 'restrita')
                                    CPF Restrito
                                @elseif($precoPorta === null)
                                    <strong style="color: var(--ui-tint-green-text)">Grátis</strong>
                                @elseif(isset($precoPorta['cota']['rotulo']))
                                    {!! $precoPlanoLabel($precoPorta) !!}
                                @elseif((float) ($precoPorta['preco'] ?? 0) <= 0)
                                    <strong style="color: var(--ui-tint-green-text)">Incluso</strong>
                                @else
                                    <strong>{{ \App\Support\Dinheiro::brl((float) $precoPorta['preco']) }}</strong>
                                @endif
                            </span>
                        </span>
                    </button>
                    @if($chave === 'nome' && ($buscaCpfPorNome['estado'] ?? null) === 'restrita')
                        <x-acesso-restrito :nome="$buscaCpfPorNome['nome']" :oferta="$buscaCpfPorNome" />
                    @endif
                @endforeach
            </div>
        </div>

        <div class="invl-busca-linha">
            <div class="invl-combo" id="inv-combo">
                <svg class="invl-combo-lupa" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                    <circle cx="11" cy="11" r="7" stroke-width="2"/><path d="m20 20-3.5-3.5" stroke-width="2" stroke-linecap="round"/>
                </svg>
                <input id="inv-documento" type="text" inputmode="text" autocomplete="off"
                       role="combobox" aria-expanded="false" aria-autocomplete="list"
                       aria-controls="inv-sugestoes" aria-describedby="inv-status"
                       placeholder="CPF, CNPJ ou nome na sua carteira"
                       @if (! empty($preparo['documento'])) value="{{ $preparo['documento'] }}" @endif
                       class="invl-combo-campo">
                {{-- O que o campo entendeu, enquanto a pessoa digita: `ABC1D23` lido como placa,
                     não como nome. Texto pelo JS (`atualizarStatus`). --}}
                <span id="inv-lido" class="invl-lido" aria-hidden="true" hidden></span>
                <button type="button" id="inv-limpar" class="invl-combo-limpar" aria-label="Limpar busca" hidden>&times;</button>
                <div id="inv-sugestoes" class="invl-sugestoes" role="listbox" aria-label="Alvos encontrados na sua conta" hidden></div>
            </div>

            <div id="inv-nome-mascarado-wrap" class="invl-nome-mascarado" hidden>
                <label for="inv-nome-mascarado" class="sr-only">Nome civil completo</label>
                <input id="inv-nome-mascarado" type="text" autocomplete="off" maxlength="200"
                       placeholder="Nome civil completo como na Receita"
                       @if (! empty($preparo['nome'])) value="{{ $preparo['nome'] }}" @endif
                       class="invl-combo-campo invl-combo-campo-solto">
            </div>

            <button id="inv-abrir" type="button" class="invl-botao-primario">Abrir investigação</button>
        </div>

        {{-- ═══ Status ═══
             UMA linha que diz o que vai acontecer com o que foi digitado e quanto custa — antes do
             clique. Substitui três peças que apareciam e sumiam (a ajuda fixa, a regra da máscara
             e o convite "abrir só com o nome"); altura mínima fixa para nada pular embaixo. --}}
        <p id="inv-status" class="invl-status" data-tom="neutro" aria-live="polite">
            Abre direto e sem custo. Também procura pelo nome entre seus clientes e investigados.
        </p>

        <div class="invl-busca-apoio">
            <button type="button" id="inv-todos" class="invl-carteira-botao"
                    aria-label="Ver todos os seus clientes e investigados" aria-controls="inv-sugestoes" aria-expanded="false">
                <span>Ver minha carteira</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                    <path d="m6 9 6 6 6-6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </button>
            <span class="invl-abrir-dica">Abrir o quadro não cobra.</span>
        </div>

        <p id="inv-erro" class="invl-erro invl-erro-abertura" role="alert" aria-live="assertive" hidden></p>

        {{-- ═══ Identificação do alvo ═══
             O alvo passou a virar Cliente na abertura (docs §8.1), e cadastro precisa de nome.
             O bloco só aparece quando o documento está fechado E ninguém na conta sabe de quem
             ele é: alvo já cadastrado traz o nome do acervo, e CNPJ tem a razão social publicada
             de graça pela RFB — perguntar o que já se sabe é atrito puro. --}}
        <div id="inv-identificacao" class="invl-identificacao" hidden>
            <div class="invl-identificacao-topo">
                <span class="invl-kicker" data-ident-titulo>Quem é este alvo</span>
                <span class="invl-identificacao-dica" data-ident-dica></span>
            </div>

            <div class="invl-identificacao-campos">
                <div class="invl-campo-bloco invl-campo-bloco--largo">
                    <label class="invl-rotulo" for="inv-ident-nome">
                        <span data-ident-nome-rotulo>Nome completo</span>
                        <span class="invl-opcional">opcional</span>
                    </label>
                    <input id="inv-ident-nome" type="text" autocomplete="off" maxlength="200"
                           class="invl-combo-campo invl-combo-campo-solto">

                    {{-- Não sabe o nome? A descoberta parte do próprio CPF. É paga porque a origem é
                         paga, e exige finalidade porque busca dado de gente a partir de dado de gente.
                         Mora COLADA no campo que ela preenche: numa faixa própria embaixo dos dois
                         campos, com a moldura cheia de um botão, ela pesava igual à ação principal do
                         bloco e roubava o olho de quem só ia digitar o nome. --}}
                    <div class="invl-descoberta" data-ident-so-pf hidden>
                        <button type="button" id="inv-descobrir" class="invl-botao-secundario"
                                data-preco="{{ $descobertaCpf['preco'] ?? 0 }}"
                                @if(! ($descobertaCpf['disponivel'] ?? false)) disabled @endif>
                            Não sei o nome: descobrir pelo CPF
                            <span class="invl-preco-selo">{!! $precoPlanoLabel($descobertaCpf ?? []) !!}</span>
                        </button>
                        <span class="invl-descoberta-nota">
                            @if($descobertaCpf['disponivel'] ?? false)
                                Consulta uma vez. Traz nome, nascimento e filiação, e preenche os campos.
                            @else
                                Descoberta temporariamente indisponível.
                            @endif
                        </span>
                    </div>
                </div>

                {{-- Só PF. Opcional, mas é o campo que `cadastro_pf` e a CND Federal exigem
                     depois: informado aqui, o usuário não topa com "informe a data de nascimento"
                     na primeira fonte que tentar comprar. --}}
                <div class="invl-campo-bloco" data-ident-so-pf hidden>
                    <label class="invl-rotulo" for="inv-ident-nascimento">
                        Data de nascimento <span class="invl-opcional">recomendado</span>
                    </label>
                    {{-- `is-vazio` é aceso pelo JS: sem ele o `dd/mm/aaaa` que o browser desenha sai
                         na cor do texto digitado, e o campo vazio parecia preenchido ao lado de um
                         campo de nome que estava, esse sim, vazio. --}}
                    <input id="inv-ident-nascimento" type="date"
                           class="invl-combo-campo invl-combo-campo-solto invl-campo-data is-vazio">
                </div>
            </div>

            {{-- Só PF, e só quando há nome digitado: a finalidade guarda o CADASTRO, e sem nome
                 nenhum cadastro acontece na abertura. Por isso ela tem gate PRÓPRIO e não entra no
                 laço de `data-ident-so-pf` — perguntar base legal a quem só vai abrir o quadro é
                 cobrar declaração por uma operação que não trata dado pessoal nenhum.

                 Declarada uma vez aqui, é herdada por cada pessoa guardada a partir do quadro
                 (`origem_ref.lgpd`), e não é pedida de novo nó a nó. --}}
            <div class="invl-campo-bloco" data-ident-finalidade-bloco hidden>
                <label class="invl-rotulo" for="inv-ident-finalidade">Motivo da investigação</label>
                <textarea id="inv-ident-finalidade" class="invl-combo-campo invl-combo-campo-solto"
                          rows="2" maxlength="2000"
                          placeholder="Escreva ou use um atalho abaixo"></textarea>
                <p class="invl-dica">
                    Com o nome preenchido, o alvo entra em <strong>Clientes</strong> ao abrir, e a lei
                    exige finalidade declarada para tratar dado pessoal (LGPD art. 11), com pelo menos
                    {{ $finalidadeMin ?? 10 }} caracteres. Vale para a investigação inteira, só é pedida
                    uma vez.
                </p>
            </div>
        </div>

        @if(count($sugestoes) > 0)
            {{-- Atalhos do acervo mais gordo que ainda não virou quadro. Critério: quadro só vale
                 onde já existe matéria-prima desenhável. --}}
            <div class="invl-atalhos">
                <span class="invl-atalhos-rotulo">Prontos para abrir</span>
                {{-- A lista tem embrulho próprio para virar FAIXA ROLÁVEL no celular: empilhados,
                     seis atalhos comiam 283px — uma tela inteira antes da lista salva. --}}
                <div class="invl-atalhos-lista">
                    @foreach($sugestoes as $s)
                        <button type="button" class="invl-atalho"
                                data-inv-atalho="{{ $s['documento_digitos'] }}"
                                data-inv-atalho-nome="{{ $s['nome'] }}">
                            <span class="invl-atalho-nome">{{ $s['nome'] ?: $s['documento_formatado'] }}</span>
                            <span class="invl-atalho-conta">
                                @if($s['bens'] > 0){{ $s['bens'] }} {{ $s['bens'] === 1 ? 'bem' : 'bens' }}@endif
                                @if($s['bens'] > 0 && $s['empresas'] > 0) · @endif
                                @if($s['empresas'] > 0){{ $s['empresas'] }} {{ $s['empresas'] === 1 ? 'empresa' : 'empresas' }}@endif
                                @if($s['bens'] === 0 && $s['empresas'] === 0){{ $s['consultas'] }} {{ $s['consultas'] === 1 ? 'consulta' : 'consultas' }}@endif
                            </span>
                        </button>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    {{-- ═══ Prévia ═══
         A rede ANTES de trocar de tela. Sem ela, "Abrir canvas" era um salto no escuro: o usuário
         descobria o quadro vazio depois de navegar, e a lista não ajudava a escolher entre dois
         alvos. O painel é preenchido por `/app/investigacao/previa`, que não gasta rede nova. --}}
    <section id="inv-previa" class="invl-previa" hidden aria-live="polite">
        <div class="invl-previa-cabecalho">
            <div class="invl-previa-identidade">
                <span class="invl-previa-badge" data-previa-tipo>PJ</span>
                <div class="invl-previa-titulo">
                    <p data-previa-nome class="invl-previa-nome">-</p>
                    <p class="invl-previa-sub">
                        <span class="invl-mono" data-previa-documento></span>
                        <span data-previa-extra></span>
                    </p>
                </div>
            </div>
            <div class="invl-previa-acoes">
                <span class="invl-previa-estado" data-previa-estado hidden></span>
                <button type="button" class="invl-botao-primario" data-previa-abrir>Abrir canvas</button>
            </div>
        </div>

        <div class="invl-previa-corpo">
            <div class="invl-previa-numeros" data-previa-numeros></div>
            <figure class="invl-mini" data-previa-mini>
                <figcaption class="invl-mini-legenda">Miniatura da rede: o quadro real é arrastável</figcaption>
            </figure>
        </div>

        <div class="invl-previa-passos" data-previa-passos hidden>
            <span class="invl-kicker">Ampliar esta rede custa</span>
            <div class="invl-passos-lista" data-previa-passos-lista></div>
        </div>

        <p class="invl-previa-rodape" data-previa-rodape hidden></p>
    </section>

    {{-- ═══ Esqueleto ═══
         A tarja de uma linha que existia aqui era menor que o painel que vinha depois: a lista de
         investigações saltava para baixo no momento da troca, e em conta gorda a espera dava tempo
         de o olho perder o lugar. O fantasma tem a MESMA silhueta do painel — cabeçalho, coluna de
         números, figura — então a troca é uma revelação, não um empurrão.

         ⚠️ Ele só aparece depois de 140 ms (`mostrarEsqueleto()` no JS): a prévia lê o banco local
         e volta em dezenas de milissegundos quando a ficha está cacheada. --}}
    <div id="inv-previa-carregando" class="invl-esqueleto" hidden>
        <span class="sr-only" role="status">Lendo o que a conta já sabe deste documento…</span>

        <div class="invl-esq-cabecalho" aria-hidden="true">
            <span class="invl-esq-bloco invl-esq-badge"></span>
            <div class="invl-esq-titulo">
                <span class="invl-esq-bloco invl-esq-linha" style="width: 42%"></span>
                <span class="invl-esq-bloco invl-esq-linha invl-esq-fina" style="width: 24%"></span>
            </div>
            <span class="invl-esq-bloco invl-esq-botao"></span>
        </div>

        <div class="invl-esq-corpo" aria-hidden="true">
            <div class="invl-esq-numeros">
                <span class="invl-esq-bloco invl-esq-linha" style="width: 72%"></span>
                <span class="invl-esq-bloco invl-esq-linha" style="width: 58%"></span>
                <span class="invl-esq-bloco invl-esq-linha" style="width: 66%"></span>
                <span class="invl-esq-bloco invl-esq-linha" style="width: 48%"></span>
            </div>
            {{-- Larguras em %, não em px: em px os seis cards cabem numa linha só no painel largo
                 e o fantasma vira uma régua, nada parecido com a rede que vem depois. --}}
            <div class="invl-esq-mini">
                <span class="invl-esq-bloco invl-esq-card" style="width: 26%"></span>
                <span class="invl-esq-bloco invl-esq-card" style="width: 31%"></span>
                <span class="invl-esq-bloco invl-esq-card" style="width: 22%"></span>
                <span class="invl-esq-bloco invl-esq-card invl-esq-raiz" style="width: 36%"></span>
                <span class="invl-esq-bloco invl-esq-card" style="width: 28%"></span>
                <span class="invl-esq-bloco invl-esq-card" style="width: 24%"></span>
                <span class="invl-esq-bloco invl-esq-card" style="width: 30%"></span>
            </div>
        </div>

        {{-- A faixa de preços é a última linha do painel real; sem ela o fantasma termina 40 px
             mais cedo e a troca ainda dava um empurrãozinho. --}}
        <div class="invl-esq-passos" aria-hidden="true">
            <span class="invl-esq-bloco invl-esq-pilula" style="width: 132px"></span>
            <span class="invl-esq-bloco invl-esq-pilula" style="width: 108px"></span>
            <span class="invl-esq-bloco invl-esq-pilula" style="width: 96px"></span>
        </div>
    </div>

    {{-- ═══ Novidades nos seus casos ═══
         A faixa "Desde sua última visita" da proposta B: em qual caso mexer agora, antes de abrir
         quadro nenhum. Cruzamento, documento entregue, pedido parado na origem e achado que chegou
         depois da última alteração do quadro — tudo lido do banco, nada consultado
         (`NovidadesDosCasos`). Sem novidade, a faixa não existe: caixa vazia ensina a pular. --}}
    @php
        $novidades = $novidades ?? ['itens' => [], 'total' => 0, 'por_caso' => []];
        $tiposNovidade = [
            'cruzamento' => ['Cruzamento', 'purple', '<circle cx="6" cy="12" r="3"/><circle cx="18" cy="6" r="3"/><circle cx="18" cy="18" r="3"/><path d="m8.6 10.6 6.8-3.2M8.6 13.4l6.8 3.2"/>'],
            'entregue' => ['Entregue', 'green', '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 14l2 2 4-4"/>'],
            'origem' => ['Na origem', 'amber', '<circle cx="12" cy="12" r="8"/><path d="M12 8v4l3 2"/>'],
            'achados' => ['Novo', 'action', '<path d="M12 4v16M4 12h16"/>'],
        ];
    @endphp
    @if(($novidades['total'] ?? 0) > 0)
        <section class="invl-novidades" aria-labelledby="inv-novidades-titulo">
            <div class="invl-novidades-topo">
                <h2 id="inv-novidades-titulo">Novidades nos seus casos</h2>
                <span class="invl-novidades-conta">
                    {{ $novidades['total'] }} {{ $novidades['total'] === 1 ? 'novidade' : 'novidades' }}@if($novidades['total'] > count($novidades['itens'])) · mostrando as {{ count($novidades['itens']) }} mais importantes @endif
                </span>
            </div>
            <ul class="invl-novidades-lista">
                @foreach($novidades['itens'] as $n)
                    @php [$tipoRotulo, $tom, $tipoIcone] = $tiposNovidade[$n['tipo']] ?? $tiposNovidade['achados']; @endphp
                    <li class="invl-novidade">
                        <span class="invl-novidade-icone" aria-hidden="true"
                              style="background-color: var(--ui-tint-{{ $tom }}-bg); color: var(--ui-tint-{{ $tom }}-text); border-color: var(--ui-tint-{{ $tom }}-border);">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $tipoIcone !!}</svg>
                        </span>
                        <div class="invl-novidade-texto">
                            <p class="invl-novidade-titulo">
                                <span class="invl-novidade-selo" style="background-color: var(--ui-tint-{{ $tom }}-bg); color: var(--ui-tint-{{ $tom }}-text);">{{ $tipoRotulo }}</span>
                                {{ $n['titulo'] }}
                            </p>
                            <p class="invl-novidade-detalhe">
                                <strong>{{ $n['caso'] }}</strong> · {{ $n['detalhe'] }}
                                @if($n['quando_rotulo'])<span class="invl-novidade-quando"> · {{ $n['quando_rotulo'] }}</span>@endif
                            </p>
                        </div>
                        <a href="/app/investigacao/{{ $n['investigacao_id'] }}" data-link class="invl-novidade-abrir">Abrir quadro</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- ═══ Continue de onde parou ═══
         Os três quadros mexidos por último, em cartão: é a volta mais comum à tela, e na tabela
         ela custava achar a linha. A miniatura é ESQUEMA (um ponto por empresa e por bem, até
         cinco de cada), não o arranjo salvo — o jsonb guarda posição, o acervo é que é fato. --}}
    @if(count($investigacoes) >= 2)
        <section class="invl-continuar" aria-labelledby="inv-continuar-titulo">
            <h2 id="inv-continuar-titulo" class="invl-secao-titulo">Continue de onde parou</h2>
            <div class="invl-casos">
                @foreach(array_slice($investigacoes, 0, 3) as $inv)
                    @php
                        $nEmp = min(5, (int) $inv['empresas']);
                        $nBem = min(5, (int) $inv['bens']);
                        $pontos = [];
                        $totalPontos = $nEmp + $nBem;
                        for ($k = 0; $k < $totalPontos; $k++) {
                            $ang = -M_PI / 2 + (2 * M_PI * $k / max(1, $totalPontos));
                            $pontos[] = [
                                'x' => round(110 + 78 * cos($ang), 1),
                                'y' => round(34 + 22 * sin($ang), 1),
                                'empresa' => $k < $nEmp,
                            ];
                        }
                        $novasDoCaso = (int) ($novidades['por_caso'][$inv['id']] ?? 0);
                        $tipoCaso = $inv['mascarado'] ? 'hipotese' : strtolower($inv['tipo_pessoa']);
                    @endphp
                    <a href="/app/investigacao/{{ $inv['id'] }}" data-link class="invl-caso">
                        <span class="invl-caso-topo">
                            <span class="invl-tipo invl-tipo-{{ $tipoCaso }}">{{ $inv['mascarado'] ? 'Hipótese' : ($inv['tipo_pessoa'] === 'PF' ? 'Pessoa' : 'Empresa') }}</span>
                            @if($novasDoCaso > 0)
                                <span class="invl-caso-novidade" style="background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text);">{{ $novasDoCaso }} {{ $novasDoCaso === 1 ? 'novidade' : 'novidades' }}</span>
                            @endif
                        </span>
                        <svg class="invl-caso-rede" viewBox="0 0 220 68" aria-hidden="true">
                            @foreach($pontos as $pt)
                                <line x1="110" y1="34" x2="{{ $pt['x'] }}" y2="{{ $pt['y'] }}" class="invl-caso-aresta"/>
                            @endforeach
                            @foreach($pontos as $pt)
                                @if($pt['empresa'])
                                    <rect x="{{ $pt['x'] - 5 }}" y="{{ $pt['y'] - 5 }}" width="10" height="10" rx="2" class="invl-caso-empresa"/>
                                @else
                                    <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="5" class="invl-caso-bem"/>
                                @endif
                            @endforeach
                            @if($totalPontos === 0)
                                <circle cx="110" cy="34" r="20" class="invl-caso-vazio"/>
                            @endif
                            <circle cx="110" cy="34" r="9" class="invl-caso-raiz"/>
                        </svg>
                        <span class="invl-caso-nome" title="{{ $inv['nome'] }}">{{ $inv['nome'] }}</span>
                        <span class="invl-caso-doc invl-mono">{{ $inv['documento'] ?: 'sem documento ainda' }}</span>
                        <span class="invl-caso-numeros">
                            <span><strong>{{ $inv['empresas'] }}</strong> {{ $inv['empresas'] === 1 ? 'empresa' : 'empresas' }}</span>
                            <span><strong>{{ $inv['bens'] }}</strong> {{ $inv['bens'] === 1 ? 'bem' : 'bens' }}</span>
                            <span><strong>{{ $inv['consultas'] }}</strong> {{ $inv['consultas'] === 1 ? 'consulta' : 'consultas' }}</span>
                        </span>
                        <span class="invl-caso-rodape">
                            @php $mexido = \App\Services\Investigacao\NovidadesDosCasos::quandoRotulo($inv['atualizada_em']); @endphp
                            <span>Mexido {{ $mexido === null ? '-' : (ctype_digit($mexido[0]) ? 'em '.$mexido : $mexido) }}</span>
                            <span class="invl-caso-abrir">Abrir quadro <span aria-hidden="true">→</span></span>
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ═══ Salvas ═══ --}}
    <div class="invl-salvas-topo">
        <h2>{{ count($investigacoes) >= 2 ? 'Todas as investigações' : 'Suas investigações' }}</h2>
        @if(count($investigacoes) > 0)
            {{-- `id` para o JS reescrever a contagem quando uma investigação é excluída sem F5. --}}
            <span id="inv-total" class="text-sm text-gray-500">{{ count($investigacoes) }} {{ count($investigacoes) === 1 ? 'investigação salva' : 'investigações salvas' }}</span>
        @endif
    </div>
    @if(count($investigacoes) === 0)
        <div class="bg-white rounded border border-gray-300 px-4 py-8 text-center">
            <p class="text-sm text-gray-700 font-semibold">Nenhuma investigação salva ainda.</p>
            <p class="mt-1 text-sm text-gray-500 max-w-lg mx-auto">
                Comece por um CPF ou CNPJ que você já consultou: o quadro nasce com as empresas, os
                sócios e os bens que aquelas consultas trouxeram.
            </p>
        </div>
    @else
        <div class="invl-lista">
            <div class="invl-lista-barra">
                <div class="invl-filtro-campo">
                    <svg class="invl-combo-lupa" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <circle cx="11" cy="11" r="7" stroke-width="2"/><path d="m20 20-3.5-3.5" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                    <label for="inv-filtro" class="sr-only">Filtrar investigações salvas</label>
                    <input id="inv-filtro" type="text" autocomplete="off"
                           placeholder="Filtrar por nome ou documento"
                           class="invl-combo-campo">
                </div>

                {{-- O filtro por tipo é a pergunta que a lista responde pior sozinha: quadro de PF
                     e quadro de PJ se parecem na tabela e se comportam diferente no canvas. --}}
                <div class="invl-chips" role="group" aria-label="Filtrar por tipo de alvo">
                    <button type="button" class="invl-chip is-ativo" data-inv-tipo="todos">Todos</button>
                    <button type="button" class="invl-chip" data-inv-tipo="PJ">Empresas</button>
                    <button type="button" class="invl-chip" data-inv-tipo="PF">Pessoas</button>
                    <button type="button" class="invl-chip" data-inv-tipo="mascarado">Hipóteses</button>
                </div>

                <div class="invl-ordenar">
                    <label for="inv-ordem" class="sr-only">Ordenar investigações</label>
                    {{-- `py-1.5 text-sm` são o OPT-OUT declarado pelo contrato do `<select>` solto
                         em `resources/css/app.css` ("quem declarou, manda"): sem elas, `.auth-ui
                         select` força 40px/14px/500 e este campo saía 9px mais alto que os chips
                         e 4px mais alto que o filtro ao lado. Os valores reais ficam no
                         `.invl-select` abaixo, que é regra fora de @layer e vence a utilitária. --}}
                    <select id="inv-ordem" class="invl-select py-1.5 text-sm">
                        <option value="recentes">Mexidas há menos tempo</option>
                        <option value="antigas">Paradas há mais tempo</option>
                        <option value="nome">Nome (A–Z)</option>
                        <option value="rede">Maior acervo</option>
                    </select>
                </div>
            </div>

            <p class="invl-lista-contagem" id="inv-contagem" hidden></p>

            <div class="invl-linhas" id="inv-linhas">
                <div class="invl-cabecalho" aria-hidden="true">
                    <span>Investigação</span>
                    <span>Documento</span>
                    <span>O que já tem</span>
                    <span>Seu trabalho</span>
                    <span>Última mexida</span>
                    <span></span>
                </div>

                @foreach($investigacoes as $inv)
                    @php
                        $acervoTotal = $inv['empresas'] + $inv['bens'];
                        $trabalho = $inv['notas'] + $inv['manuais'] + $inv['identidades'];
                    @endphp
                    <div class="invl-linha"
                         data-inv-linha
                         data-nome="{{ mb_strtolower($inv['nome']) }}"
                         data-documento="{{ $inv['documento_digitos'] }}"
                         data-tipo="{{ $inv['mascarado'] ? 'mascarado' : $inv['tipo_pessoa'] }}"
                         data-atualizada="{{ $inv['atualizada_em']?->getTimestamp() ?? 0 }}"
                         data-acervo="{{ $acervoTotal }}">

                        <div class="invl-celula invl-celula-nome">
                            <a href="/app/investigacao/{{ $inv['id'] }}" data-link class="invl-linha-nome" title="{{ $inv['nome'] }}">{{ $inv['nome'] }}</a>
                            <span class="invl-tipo invl-tipo-{{ $inv['mascarado'] ? 'hipotese' : strtolower($inv['tipo_pessoa']) }}">
                                {{ $inv['mascarado'] ? 'Hipótese' : ($inv['tipo_pessoa'] === 'PF' ? 'Pessoa' : 'Empresa') }}
                            </span>
                        </div>

                        <div class="invl-celula invl-celula-doc">
                            <span class="invl-rotulo-movel">Documento</span>
                            {{-- Quadro aberto só pelo nome ainda não tem documento. --}}
                            <span class="invl-mono">{{ $inv['documento'] ?: '-' }}</span>
                        </div>

                        {{-- Acervo é FATO rederivado do banco, não o `nos` do jsonb: o jsonb guarda
                             layout, e um quadro nunca arrastado mostrava "0 nós" mesmo com 18
                             imóveis por trás. --}}
                        <div class="invl-celula invl-celula-acervo">
                            <span class="invl-rotulo-movel">O que já tem</span>
                            <span class="invl-pilulas">
                                @if($inv['empresas'] > 0)
                                    <span class="invl-pilula invl-pilula-empresa">{{ $inv['empresas'] }} {{ $inv['empresas'] === 1 ? 'empresa' : 'empresas' }}</span>
                                @endif
                                @if($inv['bens'] > 0)
                                    <span class="invl-pilula invl-pilula-bem">{{ $inv['bens'] }} {{ $inv['bens'] === 1 ? 'bem' : 'bens' }}</span>
                                @endif
                                @if($inv['consultas'] > 0)
                                    <span class="invl-pilula invl-pilula-consulta">{{ $inv['consultas'] }} {{ $inv['consultas'] === 1 ? 'consulta' : 'consultas' }}</span>
                                @endif
                                @if($acervoTotal === 0 && $inv['consultas'] === 0)
                                    <span class="invl-pilula invl-pilula-vazio">nada consultado ainda</span>
                                @endif
                            </span>
                        </div>

                        <div class="invl-celula invl-celula-trabalho">
                            <span class="invl-rotulo-movel">Seu trabalho</span>
                            @if($trabalho > 0 || $inv['nos'] > 0)
                                <span class="invl-pilulas">
                                    @if($inv['nos'] > 0)
                                        <span class="invl-pilula">{{ $inv['nos'] }} {{ $inv['nos'] === 1 ? 'nó arranjado' : 'nós arranjados' }}</span>
                                    @endif
                                    @if($inv['notas'] > 0)
                                        <span class="invl-pilula invl-pilula-nota">{{ $inv['notas'] }} {{ $inv['notas'] === 1 ? 'anotação' : 'anotações' }}</span>
                                    @endif
                                    @if($inv['identidades'] > 0)
                                        <span class="invl-pilula invl-pilula-nota">{{ $inv['identidades'] }} {{ $inv['identidades'] === 1 ? 'identidade' : 'identidades' }}</span>
                                    @endif
                                </span>
                            @else
                                <span class="invl-vazio">-</span>
                            @endif
                        </div>

                        <div class="invl-celula invl-celula-data">
                            <span class="invl-rotulo-movel">Última mexida</span>
                            <span data-inv-quando="{{ $inv['atualizada_em']?->getTimestamp() ?? 0 }}"
                                  title="{{ $inv['atualizada_em']?->format('d/m/Y H:i') ?? '-' }}">
                                {{ $inv['atualizada_em']?->format('d/m/Y H:i') ?? '-' }}
                            </span>
                        </div>

                        <div class="invl-celula invl-celula-acoes">
                            <a href="/app/investigacao/{{ $inv['id'] }}" data-link class="invl-abrir-linha">Abrir</a>
                            <button type="button" data-inv-excluir="{{ $inv['id'] }}"
                                    data-inv-nome="{{ $inv['nome'] }}"
                                    data-inv-documento="{{ $inv['documento'] }}"
                                    data-inv-nos="{{ $inv['nos'] }}"
                                    data-inv-notas="{{ $inv['notas'] }}"
                                    data-inv-manuais="{{ $inv['manuais'] }}"
                                    data-inv-identidades="{{ $inv['identidades'] }}"
                                    class="invl-excluir-linha">Excluir</button>
                        </div>
                    </div>
                @endforeach
            </div>

            <p class="invl-sem-resultado" id="inv-sem-resultado" hidden>
                Nenhuma investigação salva casa com esse filtro.
                <button type="button" id="inv-limpar-filtro" class="invl-link">Limpar filtro</button>
            </p>
        </div>
    @endif

</div>
</div>

{{-- Modal: abrir a diligência sem documento.

     Gatilho é CLIQUE, nunca automático: modal que abre sozinho enquanto a pessoa digita
     interrompe alguém que ainda não pediu nada.

     Markup próprio (e não o componente do design system) porque os handlers são ligados pelo
     `investigacao.js`, como no resto desta tela. Tokens visuais são os mesmos. --}}
{{-- O preço e o gate viajam no DATASET: o JS precisa dos dois para escrever o rótulo do botão
     ("Abrir e buscar CPF · R$ 1,00") e para saber se deve sequer tentar a busca. Sem o gate, o
     clique gastaria uma ida à rede para receber o 503 que a tela já podia prever. --}}
{{-- 🔴 As três SEMENTES viajam no mesmo dataset, e cada uma leva o SEU gate e o SEU preço: eles
     não são dedutíveis um do outro, e o preço vem do catálogo já com a escada do plano do
     comprador aplicada. Pode ser `0` — fonte inclusa no plano é R$ 0,00, não erro de cotação, e o
     botão precisa escrever "Incluso" em vez de um número que não vai sair do saldo. --}}
<div id="modal-alvo-por-nome" class="fixed inset-0 z-50 hidden items-center justify-center px-4"
     data-alvo-nome-cota='@json($buscaCpfPorNome['cota'] ?? null)'
     data-alvo-nome-busca-preco="{{ number_format($buscaCpfPorNome['preco'] ?? 1.0, 2, '.', '') }}"
     data-alvo-nome-busca-preco-cheio="{{ number_format($buscaCpfPorNome['preco_cheio'] ?? $buscaCpfPorNome['preco'] ?? 1.0, 2, '.', '') }}"
     data-alvo-nome-busca-incluso="{{ ($buscaCpfPorNome['incluso_no_plano'] ?? false) ? '1' : '' }}"
     data-alvo-nome-busca-ativa="{{ ($buscaCpfPorNome['disponivel'] ?? false) ? '1' : '' }}"
     data-alvo-sementes="{{ json_encode($sementes ?? [], JSON_UNESCAPED_UNICODE) }}"
     style="background-color: rgba(0,0,0,0.5)">
    <div class="invl-modal-nome-cartao"
         role="dialog" aria-modal="true" aria-labelledby="modal-alvo-por-nome-titulo"
         aria-describedby="modal-alvo-por-nome-subtitulo">

        <div class="invl-modal-nome-topo">
            {{-- O ícone troca com o que está em jogo (carro, telefone, @, pessoa, empresa):
                 `investigacao.js` reescreve o conteúdo. A lupa é o estado de "ainda não sei". --}}
            <span class="invl-modal-nome-icone" data-alvo-icone aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <circle cx="10.5" cy="10.5" r="6.5" stroke-width="1.8"/>
                    <path d="m15.5 15.5 4 4M8 10.5h5M10.5 8v5" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
            </span>
            <div class="invl-modal-nome-topo-texto">
                <h3 id="modal-alvo-por-nome-titulo" class="invl-modal-nome-titulo">Abrir sem documento</h3>
                <p id="modal-alvo-por-nome-subtitulo" class="invl-modal-nome-subtitulo">
                    Confirme o tipo do alvo antes de procurar o documento.
                </p>
            </div>
            <button type="button" data-alvo-nome-fechar aria-label="Fechar"
                    class="invl-modal-nome-x"><svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg></button>
        </div>

        <div class="invl-modal-nome-corpo" data-mp-corpo>
            {{-- Identidade primeiro: é o que o usuário confere antes de decidir. --}}
            <div class="invl-modal-nome-alvo">
                {{-- Entrada PRÓPRIA do modal, só quando ele foi aberto por uma porta do "Comece
                     por". Aberto pelo campo principal, o dado já foi digitado lá e aqui só ecoa.
                     O valor é espelhado no campo principal: é de lá que `abrirPorNome()` lê, e é
                     para lá que uma recusa do servidor devolve o usuário. --}}
                <div data-alvo-entrada-bloco hidden>
                    <label for="inv-modal-entrada" class="invl-modal-nome-alvo-rotulo" data-alvo-entrada-rotulo>Dado</label>
                    {{-- Na placa o campo VIRA uma placa Mercosul (faixa azul + caracteres grandes):
                         é o único ornamento do modal, e ele informa — quem digita vê o formato
                         que a origem espera. O `+55` do telefone diz o mesmo sobre o DDD. --}}
                    <div class="invl-entrada-campo" data-alvo-entrada-campo>
                        <x-placa-veiculo-faixa />
                        <span class="invl-entrada-prefixo" aria-hidden="true">+55</span>
                        <input id="inv-modal-entrada" data-alvo-entrada type="text" autocomplete="off" maxlength="200"
                               spellcheck="false" class="invl-entrada-modal">
                    </div>
                    <p class="invl-entrada-dica" data-alvo-entrada-dica role="status" aria-live="polite"></p>
                </div>
                <span class="invl-modal-nome-alvo-rotulo" data-alvo-nome-rotulo>Dado informado</span>
                <p class="invl-modal-nome-alvo-valor" data-alvo-nome-eco>…</p>
                <p class="invl-modal-nome-alvo-explica" data-alvo-nome-explica>
                    O documento é procurado aqui mesmo, na confirmação. Achando um só, o quadro já
                    abre com ele; havendo homônimos, você escolhe antes de entrar.
                </p>
            </div>

            {{-- ═══ Semente: e-mail, telefone ou placa ═══

                 Só um botão, e ele já vem escolhido: o formato do que foi digitado DIZ qual é a
                 semente — `@` é e-mail, sete caracteres no padrão do Denatran são placa. Não há
                 pergunta a fazer, e oferecer as três escolhas seria pedir ao usuário que repita o
                 que a tela acabou de ler.

                 🔴 O tipo continua sendo DECLARADO pela tela (é ele que vai no `alvo_tipo`), e é
                 por isso que o card diz em letras o que ele entendeu antes de qualquer cobrança —
                 quem digitou outra coisa vê o engano aqui, e não depois da consulta paga. --}}
            <div data-alvo-semente-bloco hidden class="invl-semente">
                {{-- "Lido como": só quando o dado veio do campo principal. Aberto por uma porta, o
                     cabeçalho e a linha de status já dizem o que foi lido. Não é botão: não há
                     o que escolher aqui. --}}
                <div class="invl-semente-lido" data-alvo-semente-botao>
                    <span class="invl-semente-lido-icone" data-alvo-semente-icone aria-hidden="true"></span>
                    <span class="invl-semente-lido-titulo" data-alvo-semente-titulo></span>
                    <span class="invl-semente-lido-preco" data-alvo-semente-explica></span>
                </div>
                {{-- O que a busca devolve e o cuidado que ela pede, em duas linhas. --}}
                <dl class="invl-resumo" data-alvo-semente-ressalva></dl>
            </div>

            {{-- Pessoa e empresa não compartilham o caminho de resolução: uma se resolve no bot
                 (pago) e a outra na base local da Receita (grátis). O preço fica no botão porque é
                 ele que muda a decisão. --}}
            <div data-alvo-nome-grade class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <button type="button" data-alvo-nome-tipo="nome"
                        class="invl-escolha-tipo invl-modal-nome-opcao">
                    <span class="invl-modal-nome-opcao-icone" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="12" cy="8" r="3.2" stroke-width="1.8"/><path d="M5.5 20c.4-4 2.6-6 6.5-6s6.1 2 6.5 6" stroke-width="1.8" stroke-linecap="round"/></svg>
                    </span>
                    <span class="invl-modal-nome-opcao-texto">
                        <span class="invl-modal-nome-opcao-titulo">É uma pessoa</span>
                        <span class="invl-modal-nome-opcao-explica">
                            {!! $precoPlanoLabel($buscaCpfPorNome ?? []) !!} para achar o CPF
                        </span>
                    </span>
                    <span class="invl-modal-nome-opcao-check" aria-hidden="true">✓</span>
                </button>
                <button type="button" data-alvo-nome-tipo="razao_social"
                        class="invl-escolha-tipo invl-modal-nome-opcao">
                    <span class="invl-modal-nome-opcao-icone is-empresa" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M5 21V7l7-4v18M12 9h7v12M3 21h18M8 9h1m-1 4h1m-1 4h1m7-4h1m-1 4h1" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </span>
                    <span class="invl-modal-nome-opcao-texto">
                        <span class="invl-modal-nome-opcao-titulo">É uma empresa</span>
                        <span class="invl-modal-nome-opcao-explica"><strong style="color:var(--ui-tint-green-text)">Incluso</strong> · busca do CNPJ na base da Receita</span>
                    </span>
                    <span class="invl-modal-nome-opcao-check" aria-hidden="true">✓</span>
                </button>
            </div>

            {{-- Pessoa e sementes. Aqui a finalidade guarda a BUSCA, não o cadastro: o único passo
                 seguinte é pesquisar dado pessoal a partir de dado pessoal — e isso vale igual
                 para a placa, cujo retorno é o CPF e o nome de quem é dono do carro. --}}
            <div data-alvo-nome-finalidade hidden class="invl-finalidade">
                <div class="invl-finalidade-topo">
                    <label class="invl-finalidade-rotulo" for="inv-alvo-nome-finalidade">Motivo da investigação</label>
                </div>
                {{-- Contador e atalhos: a peça global de todo campo de motivo (`finalidade-contador.js`, 15/12/2026).
                     O contador próprio daqui ("3/10", "Pronto") era o único diferente do resto do sistema. --}}
                <textarea id="inv-alvo-nome-finalidade" rows="2" maxlength="2000" data-finalidade-min="{{ $finalidadeMin ?? 10 }}"
                          class="invl-combo-campo invl-combo-campo-solto invl-finalidade-campo"
                          placeholder="Escreva ou use um atalho abaixo"></textarea>
                <p class="invl-finalidade-nota">
                    A LGPD exige a finalidade para tratar dado pessoal. Pedida uma vez, vale para a investigação inteira.
                </p>
            </div>

            {{-- ⚠️ Só empresa. Calar isso faria "nada consta" ser lido como "não existe". --}}
            <div data-alvo-nome-aviso-pj hidden
                 class="rounded px-3 py-2 text-sm leading-relaxed"
                 style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
                A base usada aqui lista apenas empresas que <strong>participam do quadro societário
                de outras</strong>. Empresa que não é sócia de ninguém não aparece, e isso não
                quer dizer que ela não exista. Nesse caso, informe o CNPJ direto no campo de busca.
            </div>

            {{-- Homônimos: a escolha acontece AQUI, sem entrar no quadro. A busca já foi paga e o
                 resultado vive 10 minutos no cache do servidor sob a mesma chave de idempotência —
                 mandar o usuário decidir lá dentro só adicionaria uma tela entre ele e a resposta
                 que ele acabou de comprar. --}}
            <div data-alvo-nome-candidatos hidden></div>

            <div class="invl-modal-nome-erro" role="alert" aria-live="assertive"
                 data-alvo-nome-erro hidden>
                <span class="invl-modal-nome-erro-icone" aria-hidden="true">!</span>
                <span>
                    <strong>Revise os dados para continuar</strong>
                    <span data-alvo-nome-erro-texto></span>
                </span>
            </div>
        </div>

        <div class="invl-modal-nome-acoes">
            {{-- Preço à esquerda, ação à direita: o que sai do saldo fica ao lado do clique que
                 o tira, e o botão pode dizer só o verbo. --}}
            <div class="invl-modal-nome-preco" data-alvo-preco hidden></div>
            <div class="invl-modal-nome-botoes">
                <button type="button" data-alvo-nome-fechar
                        class="invl-modal-nome-btn invl-modal-nome-btn-cancelar">
                    Cancelar
                </button>
                {{-- Nasce desabilitado: sem escolher pessoa ou empresa não há o que abrir. --}}
                <button type="button" data-alvo-nome-confirmar disabled
                        class="invl-modal-nome-btn invl-modal-nome-btn-confirmar">
                    Abrir quadro
                </button>
            </div>
        </div>
    </div>
</div>

{{-- Modal: excluir uma investigação.

     Substitui o `confirm()` nativo, que tinha os mesmos três defeitos do modal de parar
     monitoramento:

     1. não dizia QUAL investigação — a lista é de linhas parecidas, e "esta investigação" é
        indistinguível entre a linha certa e a de cima;
     2. não dizia o TAMANHO do que se perde — anotação, nó desenhado à mão e identidade de sócio
        mascarado confirmada são trabalho manual que não volta por derivação nenhuma;
     3. assustava com o que NÃO está em risco — consulta paga, bem localizado e participante
        guardado continuam na conta; quem exclui costuma temer justamente isso.

     Markup próprio (e não o componente do design system) porque os handlers são ligados pelo
     `investigacao.js`, como no resto desta tela. Tokens visuais são os mesmos. --}}
<div id="modal-excluir-investigacao" class="invl-modal fixed inset-0 z-50 hidden items-center justify-center px-4"
     style="background-color: rgba(15,23,42,0.55)">
    <div class="invl-modal-cartao" data-mp-corpo role="dialog" aria-modal="true"
         aria-labelledby="modal-excluir-investigacao-titulo"
         aria-describedby="modal-excluir-investigacao-perde">

        {{-- Cabeçalho destrutivo: o ícone e o vermelho dizem em 200ms o que o título uppercase
             cinza de 11px levava uma leitura inteira para dizer. --}}
        <div class="invl-modal-topo">
            <span class="invl-modal-icone" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14"/><path d="M10 11v5M14 11v5"/>
                </svg>
            </span>
            <div class="invl-modal-topo-texto">
                <h3 id="modal-excluir-investigacao-titulo" class="invl-modal-titulo">Excluir investigação</h3>
                <p class="invl-modal-subtitulo">Esta ação não pode ser desfeita</p>
            </div>
            <button type="button" data-inv-excluir-x aria-label="Fechar" class="invl-modal-x"><svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg></button>
        </div>

        <div class="invl-modal-corpo">
            {{-- Identidade primeiro: é a única coisa que o usuário confere antes de apagar. --}}
            <div class="invl-modal-alvo">
                <span class="invl-modal-alvo-rotulo">Investigação</span>
                <p class="invl-modal-alvo-nome" data-inv-excluir-nome>…</p>
                <p class="invl-modal-alvo-doc invl-mono" data-inv-excluir-documento></p>
            </div>

            {{-- Perde × fica LADO A LADO: o par é uma comparação, e empilhado em três blocos de
                 texto corrido ele obrigava a rolar o modal em tela baixa para chegar ao botão.
                 Cor sempre em hex explícito (Tailwind v4 compila oklch()). --}}
            <div class="invl-modal-balanco">
                <div class="invl-modal-perde">
                    <p class="invl-modal-bloco-rotulo">Some para sempre</p>
                    <p id="modal-excluir-investigacao-perde" data-inv-excluir-perde></p>
                </div>
                <div class="invl-modal-fica">
                    <p class="invl-modal-bloco-rotulo">Continua na sua conta</p>
                    <p>
                        <strong>Consultas já pagas</strong> com os comprovantes, bens localizados,
                        certidões e as pessoas guardadas como <strong>investigadas</strong>.
                        Excluir não estorna nem cobra nada.
                    </p>
                </div>
            </div>

            <p class="invl-modal-rodape-nota">
                Reabrir o mesmo documento monta a rede de novo, do zero: sócios, empresas e bens são
                re-derivados das consultas. O que não volta é o trabalho manual acima.
            </p>

            <p class="invl-modal-erro hidden" role="alert" data-inv-excluir-erro></p>
        </div>

        {{-- O botão seguro é o SÓLIDO: o clique que preserva o trabalho recebe o peso visual, e é
             ele que nasce com o foco. Excluir sai em contorno vermelho (token destrutivo do design
             system) e só se preenche no hover — a cor cheia é a confirmação, não o convite.
             No celular os dois viram blocos de largura inteira, com o seguro EM CIMA: no rodapé
             lado a lado eles mediam 12px de folga entre alvos de dedo. --}}
        <div class="invl-modal-acoes">
            <button type="button" data-inv-excluir-confirmar class="invl-modal-btn invl-modal-btn-excluir">
                <span data-inv-excluir-confirmar-rotulo>Excluir investigação</span>
            </button>
            <button type="button" data-inv-excluir-manter class="invl-modal-btn invl-modal-btn-manter">
                Manter
            </button>
        </div>
    </div>
</div>

@php $investigacaoIndexJsVersion = @filemtime(public_path('js/investigacao.js')) ?: time(); @endphp
{{-- O arquivo se auto-inicializa e expõe `window.initInvestigacao`, que é o nome que o SPA deriva
     do slug `/app/investigacao` — é o que religa a tela na 2ª visita sem tocar em `spa.js`. --}}
<script src="/js/estudio-navegacao.js?v={{ filemtime(public_path('js/estudio-navegacao.js')) }}"></script>
<script src="/js/investigacao.js?v={{ $investigacaoIndexJsVersion }}"></script>
