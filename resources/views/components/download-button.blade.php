@props([
    'path',
    'filename',
    'overlay' => 'download-overlay',
    'extraOnDone' => '',
    'query' => '',
    'clienteSelect' => 'filtro-cliente',
    'extras' => [],
    'senha' => false,
])

@php
    // Modal compartilhado e bloqueio de repetição gerenciados por window.Downloads.
    $extrasPairs = [];
    foreach ($extras as $elId => $paramName) {
        $extrasPairs[] = "['".addslashes((string) $elId)."','".addslashes((string) $paramName)."']";
    }
    $extrasJs = $extrasPairs === []
        ? ''
        // Checkbox tem `value` fixo ('on') marcado ou não — ler `.value` mandaria o parâmetro
        // ligado sempre. Por isso o tipo decide o que vai na query.
        : "var ex=[".implode(',', $extrasPairs)."];ex.forEach(function(a){var el=document.getElementById(a[0]);if(!el)return;var v=el.type==='checkbox'?(el.checked?'1':'0'):(el.value||'');qs.push(a[1]+'='+encodeURIComponent(v));});";

    $js = "(function(btn){"
        . "var c=document.getElementById('{$clienteSelect}');"
        . "var p=document.getElementById('filtro-periodo');"
        . "var qs=[];"
        . ($query !== '' ? "qs.push('{$query}');" : "")
        . ($senha ? "var sc=document.getElementById('dl-senha-{$overlay}');if(sc&&sc.checked)qs.push('senha=1');" : "")
        . "if(c)qs.push('cliente_id='+(c.value||''));"
        . "if(p)qs.push('meses='+(p.value||0));"
        . $extrasJs
        . "var u='{$path}?'+qs.join('&');"
        . "window.Downloads.download(u,{button:btn,onDone:function(){{$extraOnDone}}});"
        . "})(this)";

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
        . "d.className='mt-1 mb-3 px-3 py-2 rounded text-sm leading-snug';"
        . "if(doc){d.style.backgroundColor = 'var(--ui-tint-green-bg)';d.style.color = 'var(--ui-tint-green-text)';"
        . "d.innerHTML='Senha para abrir o PDF:<br><strong style=\"font-family:ui-monospace,monospace;font-size:14px\">'+doc+'</strong>';}"
        . "else{d.style.backgroundColor = 'var(--ui-tint-amber-bg)';d.style.color = 'var(--ui-tint-amber-text)';"
        . "d.textContent='Sem CNPJ/CPF cadastrado — o PDF vai sair sem senha.';}})()";
@endphp

@if($senha)
    {{-- Checkbox + senha anunciada ANTES do download. Sem isto o usuário baixa um arquivo cifrado
         e só descobre qual documento o abre na hora de tentar. O `onchange` é inline porque o SPA
         troca só o `#app` e script de view nem sempre reexecuta. --}}
    <label class="flex items-start gap-2 mb-1 cursor-pointer">
        <input type="checkbox" id="{{ $senhaId }}" class="mt-0.5 cursor-pointer" onchange="{{ $senhaJs }}">
        <span class="text-sm text-gray-600 leading-snug">
            Proteger com senha
            <span class="block text-sm text-gray-500">Abre com o CNPJ/CPF (só números) de quem o relatório cobre.</span>
        </span>
    </label>
    <p id="{{ $senhaId }}-dica" class="hidden" data-doc-padrao="{{ $senhaDocumento }}"></p>
@endif

<button type="button" @if(request()->is('app/admin*')) data-admin-button="secondary" @endif onclick="{{ $js }}" {{ $attributes }}>{{ $slot }}</button>
