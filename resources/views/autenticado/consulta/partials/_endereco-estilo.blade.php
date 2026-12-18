{{-- Estilo do bloco "Endereço mais provável" e do convite entre fontes, no desenho da Ficha: ícone
     num quadrado de fundo suave, dados com rótulo, selo pequeno e botão de pedir. Só variáveis do
     tema (claro e escuro). CSS aqui, e não Tailwind, porque classe nova do Tailwind exige build. --}}
@once
<style>
.ep-bloco{container-type:inline-size;display:grid;gap:14px;padding:16px;border:1px solid var(--ui-tint-green-border);border-radius:12px;background:var(--ui-surface)}
.ep-cab{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px}
.ep-icone{flex:none;display:grid;place-items:center;width:40px;height:40px;border-radius:10px;background:var(--ui-tint-green-bg);color:var(--ui-tint-green-text)}
.ep-icone--acao{background:var(--ui-tint-action-bg);color:var(--ui-action)}
.ep-rotulo{flex:1 1 auto;margin:0;font-size:16px;font-weight:700;color:var(--ui-tint-green-text)}
.ep-selo{padding:4px 10px;border-radius:6px;background:var(--ui-tint-green-bg);color:var(--ui-tint-green-text);font-size:14px;font-weight:700;white-space:nowrap}
.ep-campos{display:grid;grid-template-columns:minmax(0,2.2fr) minmax(0,1.6fr) minmax(0,.7fr) minmax(0,1.1fr);grid-template-areas:"log log num comp" "bai cid uf cep";gap:14px 20px;margin:0;padding:14px 16px;border-radius:10px;background:var(--ui-surface-muted)}
.ep-campos--texto{grid-template-columns:minmax(0,1fr);grid-template-areas:none}
.ep-campos dt{font-size:14px;font-weight:500;color:var(--ui-text-muted)}
.ep-campos dd{margin:2px 0 0;font-size:16px;font-weight:600;line-height:1.35;color:var(--ui-text);overflow-wrap:anywhere;user-select:text}
.ep-c-log{grid-area:log}.ep-c-num{grid-area:num}.ep-c-comp{grid-area:comp}.ep-c-bai{grid-area:bai}.ep-c-cid{grid-area:cid}.ep-c-uf{grid-area:uf}.ep-c-cep{grid-area:cep}
.ep-bases{display:flex;flex-wrap:wrap;align-items:center;gap:6px 8px;margin:0;padding:0;list-style:none;font-size:14px;color:var(--ui-text-soft)}
.ep-bases__rotulo{color:var(--ui-text-muted)}
.ep-bases li:not(.ep-bases__rotulo){display:inline-flex;align-items:center;gap:6px;padding:3px 10px 3px 8px;border:1px solid var(--ui-border-soft);border-radius:99px}
.ep-bases li svg{color:var(--ui-tint-green-text)}
.ep-outros{padding-top:12px;border-top:1px solid var(--ui-border-soft)}
.ep-sub{display:flex;align-items:center;gap:8px;margin:0 0 6px;font-size:15px;font-weight:700;color:var(--ui-text)}
.ep-sub svg{color:var(--ui-text-muted)}
.ep-tabela{width:100%;border-collapse:collapse;font-size:15px}
.ep-tabela th{padding:6px 12px 6px 0;border-bottom:1px solid var(--ui-border-soft);text-align:left;font-size:14px;font-weight:500;color:var(--ui-text-muted);background:transparent}
.ep-tabela td{padding:9px 12px 9px 0;vertical-align:top;color:var(--ui-text);overflow-wrap:break-word;letter-spacing:normal;font-variant-numeric:normal;user-select:text;background:transparent}
.ep-tabela td[data-rotulo="CEP"]{white-space:nowrap}
.ep-tabela tr + tr td{border-top:1px solid var(--ui-border-soft)}
.ep-tabela td:first-child{font-weight:600}
.ep-tabela td:last-child,.ep-tabela th:last-child{padding-right:0;white-space:nowrap;text-align:right}
.ep-nota{display:flex;gap:8px;align-items:flex-start;margin:0;padding-top:12px;border-top:1px solid var(--ui-border-soft);font-size:14px;line-height:1.45;color:var(--ui-text-muted)}
.ep-nota svg{flex:none;margin-top:1px}
.ep-convite{container-type:inline-size;display:flex;flex-wrap:wrap;align-items:center;gap:10px 14px;padding:12px 14px;border:1px solid var(--ui-tint-action-border);border-radius:12px;background:var(--ui-tint-action-bg)}
.ep-convite .ep-icone{width:36px;height:36px;background:var(--ui-surface);color:var(--ui-action)}
.ep-convite__texto{flex:1 1 0;display:grid;gap:2px;min-width:0}
.ep-convite__titulo{margin:0;font-size:15px;font-weight:700;line-height:1.35;color:var(--ui-text)}
.ep-convite__apoio{margin:0;font-size:14px;line-height:1.4;color:var(--ui-text-soft)}
.ep-convite a.ep-acao{flex:none;display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:40px;padding:0 16px;border:0;border-radius:10px;background:var(--ui-action-solido);color:#fff;font-size:14px;font-weight:700;text-decoration:none;white-space:nowrap}
.ep-convite a.ep-acao:hover{filter:brightness(1.15)}
.ep-convite a.ep-acao:focus-visible{outline:3px solid var(--ui-focus);outline-offset:2px}
/* Pela largura do PRÓPRIO convite, não da tela: entre 900 e 1100 px a coluna do card fica
   estreita e o botão, sem quebrar linha, passava por cima do texto (Felipe, 18/12/2026). */
@container (max-width:540px){.ep-convite a.ep-acao{flex:1 1 100%;min-height:44px}}
/* Pela largura do bloco, não da tela (mesmo defeito do convite: a 900 px as letras empilhavam). */
@container (max-width:560px){
    .ep-rotulo{flex-basis:calc(100% - 52px)}
    .ep-cab .ep-selo{margin-left:52px}
    .ep-campos{grid-template-columns:minmax(0,1fr) minmax(0,1fr);grid-template-areas:"log log" "num comp" "bai bai" "cid uf" "cep cep";padding:12px 14px}
    .ep-campos--texto{grid-template-columns:minmax(0,1fr);grid-template-areas:none}
    .ep-tabela thead{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}
    .ep-tabela tr{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:8px 14px;padding:10px 0}
    .ep-tabela tr + tr{border-top:1px solid var(--ui-border-soft)}
    .ep-tabela tr + tr td{border-top:0}
    .ep-tabela td,.ep-tabela td:last-child{display:block;padding:0;text-align:left;white-space:normal}
    .ep-tabela td:first-child{grid-column:1 / -1}
    .ep-tabela td::before{content:attr(data-rotulo);display:block;font-size:14px;font-weight:500;color:var(--ui-text-muted)}
}
</style>
@endonce
