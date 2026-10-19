@props([
    'format' => 'pdf',
    'descricao' => null,
    'diferenca' => null,
    'modalId' => null,
    'overlay' => 'download-overlay',
    'path' => null,
    'query' => '',
    'clienteSelect' => 'filtro-cliente',
    'extras' => [],
    'postPath' => null,
    'idsFn' => null,
    'vazioMsg' => 'Selecione ao menos um item para exportar.',
    'opensModal' => null,
    'senha' => false,
])

@php
    // Modal compartilhado e bloqueio de repetição gerenciados por window.Downloads.
    $labels = [
        'pdf' => 'PDF',
        'xlsx' => 'Planilha Excel (.xlsx)',
        'csv' => 'Planilha CSV (.csv)',
    ];
    $label = $labels[$format] ?? strtoupper((string) $format);

    // Diferença entre os formatos — default do componente (a view pode sobrescrever).
    $diferencas = [
        'pdf' => 'Documento pronto para ler, imprimir e enviar ao cliente. Não é editável.',
        'xlsx' => 'Abre no Excel/Google Sheets já formatado, com abas e valores numéricos — dá para somar, filtrar e pivotar.',
        'csv' => 'Texto puro, uma tabela só, sem formatação nem abas. Universal: abre em qualquer sistema.',
    ];
    $diferenca = $diferenca ?? ($diferencas[$format] ?? null);

    // Ícone e tinta por formato (hex inline — Tailwind v4 compila cor para oklch e falha
    // em alguns browsers; regra dura do design system DANFE).
    $tintas = ['pdf' => '#b91c1c', 'xlsx' => '#047857', 'csv' => '#1d4ed8'];
    $tinta = $tintas[$format] ?? '#374151';

    $icones = [
        // Folha com canto dobrado + linhas de texto (documento).
        'pdf' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M14 3v4a1 1 0 001 1h4M9 13h6M9 17h4"/>'
            .'<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 8.5V19a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2h6.5L19 8.5z"/>',
        // Grade preenchida (planilha com células/abas).
        'xlsx' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 5a2 2 0 012-2h12a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V5z"/>'
            .'<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 9h16M4 15h16M10 3v18"/>',
        // Linhas de texto separadas (tabela plana, texto puro).
        'csv' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 5a2 2 0 012-2h12a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V5z"/>'
            .'<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 8h8M8 12h8M8 16h5"/>',
    ];
    $iconePath = $icones[$format] ?? $icones['pdf'];

    $fecharModal = $modalId ? "document.getElementById('".addslashes($modalId)."').classList.add('hidden');" : '';

    // Id único por linha: uma tela pode ter mais de um export de PDF (ex.: dashboard + listagem),
    // e dois checkboxes com o mesmo id fariam o segundo nunca ser lido.
    $senhaAtiva = $senha && $format === 'pdf';
    $senhaId = $senhaAtiva ? 'exp-senha-'.substr(md5($overlay.'|'.($path ?? $postPath ?? $format)), 0, 8) : null;
    $senhaDocumento = $senhaAtiva ? \App\Support\Reports\SenhaPdf::documento() : null;
    // Entra na querystring (modo A) ou como campo do form (modo B) só quando marcado.
    $senhaQsJs = $senhaAtiva
        ? "var sc=document.getElementById('{$senhaId}');if(sc&&sc.checked)qs.push('senha=1');"
        : '';

    if ($opensModal) {
        // Modo C: fecha o modal de formato e abre o de opções. Sem overlay aqui —
        // quem baixa é o botão de dentro do segundo modal.
        $js = $fecharModal."document.getElementById('".addslashes($opensModal)."').classList.remove('hidden');";
    } elseif ($postPath) {
        // Modo B: POST com ids[]. form.target = iframe oculto → a página não navega e
        // o browser trata a resposta como download (mesmo cookie/overlay do GET).
        $js = "(function(btn){"
            . "var ids=(typeof window['".addslashes((string) $idsFn)."']==='function')?window['".addslashes((string) $idsFn)."']():[];"
            . "if(!ids||!ids.length){if(window.showToast)window.showToast('".addslashes($vazioMsg)."','info');return;}"
            . $fecharModal
            . "var fm=document.createElement('form');fm.method='POST';fm.action='".addslashes($postPath)."';fm.style.display='none';"
            . "var mt=document.querySelector('meta[name=csrf-token]');"
            . "var add=function(k,v){var i=document.createElement('input');i.type='hidden';i.name=k;i.value=v;fm.appendChild(i);};"
            . "add('_token',mt?mt.content:'');"
            . ($senhaAtiva ? "var sc=document.getElementById('{$senhaId}');if(sc&&sc.checked)add('senha','1');" : '')
            . "ids.forEach(function(id){add('ids[]',id);});"
            . "document.body.appendChild(fm);window.Downloads.form(fm,{button:btn});fm.remove();"
            . "})(this)";
    } else {
        // Modo A: download GET. Reaproveita a montagem de querystring do componente download-button
        // (cliente_id + meses quando os selects existem; extras por id de elemento).
        $extrasPairs = [];
        foreach ($extras as $elId => $paramName) {
            $extrasPairs[] = "['".addslashes((string) $elId)."','".addslashes((string) $paramName)."']";
        }
        $extrasJs = $extrasPairs === []
            ? ''
            : "var ex=[".implode(',', $extrasPairs)."];ex.forEach(function(a){var el=document.getElementById(a[0]);if(el)qs.push(a[1]+'='+encodeURIComponent(el.value||''));});";

        $js = "(function(btn){"
            . $fecharModal
            . "var c=document.getElementById('".addslashes($clienteSelect)."');"
            . "var p=document.getElementById('filtro-periodo');"
            . "var qs=[];"
            . ($query !== '' ? "qs.push('".addslashes($query)."');" : '')
            . "if(c)qs.push('cliente_id='+(c.value||''));"
            . "if(p)qs.push('meses='+(p.value||0));"
            . $extrasJs
            . $senhaQsJs
                . "var u='".addslashes($path)."?'+qs.join('&');"
            . "window.Downloads.download(u,{button:btn});"
            . "})(this)";
    }

    $icon = '<svg class="w-5 h-5 shrink-0" fill="none" stroke="'.$tinta.'" viewBox="0 0 24 24" aria-hidden="true">'.$iconePath.'</svg>';
@endphp

<button type="button" @if(request()->is('app/admin*')) data-admin-control="selection" @endif data-export-option="{{ $format }}" onclick="{{ $js }}"
    {{ $attributes->merge(['class' => 'flex w-full items-start gap-3 rounded border border-gray-300 px-4 py-3 text-left transition-colors hover:bg-gray-50']) }}>
    <span class="mt-0.5 shrink-0">{!! $icon !!}</span>
    <span class="min-w-0">
        <span class="block text-sm font-semibold text-gray-900">{{ $label }}</span>
        @if ($descricao)
            <span class="block text-sm text-gray-600">{{ $descricao }}</span>
        @endif
        @if ($diferenca)
            <span class="mt-0.5 block text-sm leading-snug text-gray-500">{{ $diferenca }}</span>
        @endif
    </span>
</button>
@if ($senhaAtiva)
    {{-- Irmão da linha, nunca dentro: `<label>`/`<input>` dentro de `<button>` é HTML inválido e
         o clique no checkbox dispararia o download antes de o usuário decidir. --}}
    <label class="-mt-1 mb-1 flex cursor-pointer items-start gap-2 rounded px-4 py-2">
        <input type="checkbox" id="{{ $senhaId }}" class="mt-0.5 cursor-pointer"
               onchange="(function(){var c=document.getElementById('{{ $senhaId }}'),d=document.getElementById('{{ $senhaId }}-dica');if(!c||!d)return;d.className=c.checked?'px-4 pb-2 text-sm leading-snug':'hidden';})()">
        <span class="text-sm leading-snug text-gray-600">
            Proteger com senha
            <span class="block text-sm text-gray-500">Abre com o CNPJ/CPF (só números) de quem o relatório cobre.</span>
        </span>
    </label>
    <p id="{{ $senhaId }}-dica" class="hidden">
        @if ($senhaDocumento)
            <span style="color:var(--ui-tint-green-text);">Senha para abrir o PDF:
                <strong style="font-family:ui-monospace,monospace;">{{ $senhaDocumento }}</strong>
            </span>
        @else
            <span style="color:var(--ui-tint-amber-text);">Sem CNPJ/CPF cadastrado — o PDF vai sair sem senha.</span>
        @endif
    </p>
@endif
