@props([
    'path',
    'filename',
    'overlay' => 'download-overlay',
    'extraOnDone' => '',
    'query' => '',
    'clienteSelect' => 'filtro-cliente',
    'extras' => [],
    // `senha` liga a proteção opcional do PDF nesta tela: renderiza o checkbox + a senha resolvida
    // e manda `senha=1` na URL. Só faz sentido em export de PDF — CSV e XLSX não têm cifragem.
    'senha' => false,
])

@php
    // Botão de download do design system. Cache-robusto (onclick inline, sem JS-file).
    // Download NATIVO via <iframe> (cookies de sessão vão automático — fetch+blob dava
    // "Falha" no browser do usuário apesar do 200). Spinner mostrado até o servidor
    // devolver o arquivo: o controller seta cookie `bi_download=<token>` na resposta e
    // este JS faz poll do cookie pra esconder o overlay (fallback: timeout ~260s).
    // Lê o select de cliente (id vem da prop clienteSelect, default 'filtro-cliente') e #filtro-periodo (cliente_id + meses, datas server-side).
    // Sem aspas duplas no JS (o atributo onclick já usa aspas duplas).
    // Detecção por PRESENÇA do cookie `bi_download` (não pelo valor): o Laravel
    // criptografa o valor (EncryptCookies), então o JS não consegue ler o token —
    // mas o NOME do cookie não é criptografado. Limpa antes de iniciar e faz poll
    // até o cookie reaparecer (= a resposta do download chegou).
    // `query` opcional injeta params estáticos (ex.: formato=csv) p/ páginas sem os
    // filtros do BI. cliente_id/meses só entram na URL se os selects existirem na
    // página — assim o mesmo componente serve BI (com filtros) e lote (com formato).
    $extrasPairs = [];
    foreach ($extras as $elId => $paramName) {
        $extrasPairs[] = "['".addslashes((string) $elId)."','".addslashes((string) $paramName)."']";
    }
    $extrasJs = $extrasPairs === []
        ? ''
        // Checkbox tem `value` fixo ('on') marcado ou não — ler `.value` mandaria o parâmetro
        // ligado sempre. Por isso o tipo decide o que vai na query.
        : "var ex=[".implode(',', $extrasPairs)."];ex.forEach(function(a){var el=document.getElementById(a[0]);if(!el)return;var v=el.type==='checkbox'?(el.checked?'1':'0'):(el.value||'');qs.push(a[1]+'='+encodeURIComponent(v));});";

    $tokExpr = "'d'+Date.now()+Math.floor(Math.random()*1e6)";
    $js = "(function(){"
        . "var ov=document.getElementById('{$overlay}');"
        . "var c=document.getElementById('{$clienteSelect}');"
        . "var p=document.getElementById('filtro-periodo');"
        . "var tok={$tokExpr};"
        . "var qs=[];"
        . ($query !== '' ? "qs.push('{$query}');" : "")
        . ($senha ? "var sc=document.getElementById('dl-senha-{$overlay}');if(sc&&sc.checked)qs.push('senha=1');" : "")
        . "if(c)qs.push('cliente_id='+(c.value||''));"
        . "if(p)qs.push('meses='+(p.value||0));"
        . $extrasJs
        . "qs.push('download_token='+tok);"
        . "var u='{$path}?'+qs.join('&');"
        . "document.cookie='bi_download=; path=/; max-age=0';"
        . "if(ov)ov.classList.remove('hidden');"
        . "var f=document.createElement('iframe');f.style.display='none';f.src=u;document.body.appendChild(f);"
        . "var n=0;var t=setInterval(function(){n++;"
        .   "if(document.cookie.indexOf('bi_download=')>-1){"
        .     "clearInterval(t);document.cookie='bi_download=; path=/; max-age=0';"
        .     "if(ov)ov.classList.add('hidden');{$extraOnDone}setTimeout(function(){f.remove();},60000);"
        .   "}else if(n>1040){"
        .     "clearInterval(t);if(ov)ov.classList.add('hidden');setTimeout(function(){f.remove();},60000);"
        .   "}"
        . "},250);"
        . "})()";

    // ── Proteção por senha ────────────────────────────────────────────────────────────────────
    // O id é derivado do overlay porque uma tela pode ter mais de um botão de download (BI tem
    // PDF, XLSX e CSV) e dois checkboxes com o mesmo id fariam o segundo nunca ser lido.
    $senhaId = $senha ? 'dl-senha-'.$overlay : null;
    // Senha da carteira, resolvida no servidor: é o que vale quando a tela não tem seletor de
    // cliente. Onde tem, o JS troca pelo `data-doc` da opção escolhida.
    $senhaDocumento = $senha ? \App\Support\Reports\SenhaPdf::documento() : null;
    $senhaJs = ! $senha ? '' : "(function(){"
        . "var c=document.getElementById('{$senhaId}'),d=document.getElementById('{$senhaId}-dica'),"
        . "s=document.getElementById('{$clienteSelect}');"
        . "if(!c||!d)return;"
        . "var o=s&&s.options[s.selectedIndex],doc=(o&&o.getAttribute('data-doc'))||"
        . "d.getAttribute('data-doc-padrao')||'';"
        . "if(!c.checked){d.className='hidden';return;}"
        . "d.className='mt-1 mb-3 px-3 py-2 rounded text-[12px] leading-snug';"
        . "if(doc){d.style.backgroundColor = 'var(--ui-tint-green-bg)';d.style.color = 'var(--ui-tint-green-text)';"
        . "d.innerHTML='Senha para abrir o PDF:<br><strong style=\"font-family:ui-monospace,monospace;font-size:13px\">'+doc+'</strong>';}"
        . "else{d.style.backgroundColor = 'var(--ui-tint-amber-bg)';d.style.color = 'var(--ui-tint-amber-text)';"
        . "d.textContent='Sem CNPJ/CPF cadastrado — o PDF vai sair sem senha.';}})()";
@endphp

@if($senha)
    {{-- Checkbox + senha anunciada ANTES do download. Sem isto o usuário baixa um arquivo cifrado
         e só descobre qual documento o abre na hora de tentar. O `onchange` é inline porque o SPA
         troca só o `#app` e script de view nem sempre reexecuta. --}}
    <label class="flex items-start gap-2 mb-1 cursor-pointer">
        <input type="checkbox" id="{{ $senhaId }}" class="mt-0.5 cursor-pointer" onchange="{{ $senhaJs }}">
        <span class="text-[12px] text-gray-600 leading-snug">
            Proteger com senha
            <span class="block text-[11px] text-gray-400">Abre com o CNPJ/CPF (só números) de quem o relatório cobre.</span>
        </span>
    </label>
    <p id="{{ $senhaId }}-dica" class="hidden" data-doc-padrao="{{ $senhaDocumento }}"></p>
@endif

<button type="button" onclick="{{ $js }}" {{ $attributes }}>{{ $slot }}</button>
