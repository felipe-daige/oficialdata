@props([
    'format' => 'pdf',
    'descricao' => null,
    'path' => null,
    'query' => '',
    'clienteSelect' => 'filtro-cliente',
    'extras' => [],
    'postPath' => null,
    'idsFn' => null,
    'vazioMsg' => 'Selecione ao menos um item para exportar.',
    // O plano não inclui o formato: o cartão aparece tracejado e leva a Planos (item que some ensina que o
    // recurso não existe; item que explica vira caminho de upgrade).
    'bloqueado' => false,
    // A opção aceita a senha do modal ("Proteger com senha" no x-export-menu senha).
    'senha' => false,
    // Rótulos que o modal mostra; o padrão sai do formato.
    'chip' => null,
    'acao' => null,
    'acaoPronta' => null,
    // URL JSON {status, feitos, total, senha} de um arquivo montado na fila (o ZIP do lote).
    'situacao' => null,
])

@php
    $formatos = [
        'pdf' => ['PDF', 'PDF', 'Baixar PDF', 'documento', '#b91c1c'],
        'xlsx' => ['Excel', 'Planilha Excel', 'Baixar Excel', 'planilha', '#047857'],
        'csv' => ['CSV', 'Planilha CSV', 'Baixar CSV', 'planilha', '#1d4ed8'],
        'json' => ['JSON', 'Arquivo JSON', 'Baixar JSON', 'planilha', '#6d28d9'],
    ];
    [$label, $chipPadrao, $acaoPadrao, $arte, $tinta] = $formatos[$format] ?? [strtoupper((string) $format), strtoupper((string) $format), 'Baixar', 'documento', '#374151'];

    $icones = [
        'pdf' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M14 3v4a1 1 0 001 1h4M9 13h6M9 17h4"/>'
            .'<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 8.5V19a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2h6.5L19 8.5z"/>',
        'xlsx' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 5a2 2 0 012-2h12a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V5z"/>'
            .'<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 9h16M4 15h16M10 3v18"/>',
        'csv' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 5a2 2 0 012-2h12a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V5z"/>'
            .'<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 8h8M8 12h8M8 16h5"/>',
        'json' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 4c-2 0-2 1.5-2 3s0 3-2 5c2 2 2 3.5 2 5s0 3 2 3M16 4c2 0 2 1.5 2 3s0 3 2 5c-2 2-2 3.5-2 5s0 3-2 3"/>',
    ];
    $iconePath = $icones[$format] ?? $icones['pdf'];

    // A senha entra só se o cartão aceita e o interruptor do modal está ligado.
    $senhaJs = "var sw=document.getElementById(id+'-senha'),cs=op.dataset.senha==='1'&&sw&&sw.getAttribute('aria-checked')==='true';";
    $abre = "(function(btn){var op=btn.closest('[data-xm-opcao]'),id=btn.closest('[data-xm]').dataset.xmId;";

    if ($bloqueado) {
        $js = '';
    } elseif ($postPath) {
        // POST com ids[]: o form mira um iframe oculto (window.Downloads.form), e a página não navega.
        $js = $abre
            ."var ids=(typeof window['".addslashes((string) $idsFn)."']==='function')?window['".addslashes((string) $idsFn)."']():[];"
            ."if(!ids||!ids.length){if(window.showToast)window.showToast('".addslashes($vazioMsg)."','info');return;}"
            .$senhaJs
            ."var fm=document.createElement('form');fm.method='POST';fm.action='".addslashes($postPath)."';fm.style.display='none';"
            ."var mt=document.querySelector('meta[name=csrf-token]');"
            ."var add=function(k,v){var i=document.createElement('input');i.type='hidden';i.name=k;i.value=v;fm.appendChild(i);};"
            ."add('_token',mt?mt.content:'');if(cs)add('senha','1');"
            ."ids.forEach(function(v){add('ids[]',v);});"
            ."document.body.appendChild(fm);window.ExportMenu.disparar(id,{form:fm});fm.remove();"
            ."})(this)";
    } else {
        // GET: cliente_id e meses quando os filtros existem na tela; extras por id de elemento.
        $extrasPairs = [];
        foreach ($extras as $elId => $paramName) {
            $extrasPairs[] = "['".addslashes((string) $elId)."','".addslashes((string) $paramName)."']";
        }
        $extrasJs = $extrasPairs === []
            ? ''
            : 'var ex=['.implode(',', $extrasPairs)."];ex.forEach(function(a){var el=document.getElementById(a[0]);if(el)qs.push(a[1]+'='+encodeURIComponent(el.value||''));});";

        $js = $abre
            ."var c=document.getElementById('".addslashes($clienteSelect)."');"
            ."var p=document.getElementById('filtro-periodo');"
            .'var qs=[];'
            .($query !== '' ? "qs.push('".addslashes($query)."');" : '')
            ."if(c)qs.push('cliente_id='+(c.value||''));"
            ."if(p)qs.push('meses='+(p.value||0));"
            .$extrasJs
            .$senhaJs."if(cs)qs.push('senha=1');"
            ."window.ExportMenu.disparar(id,{url:'".addslashes((string) $path)."?'+qs.join('&')});"
            .'})(this)';
    }
@endphp

{{-- Um cartão de escolha do modal "Gerar relatório" (x-export-menu). Quem baixa é o botão do rodapé, que
     aperta o [data-export-run] do cartão marcado. Com um cartão só, o modal esconde a lista. O botão fica fora
     do <label>: controle dentro de label é HTML inválido. --}}
@if ($bloqueado)
<a href="{{ route('app.planos') }}" data-link data-xm-bloqueada class="xm-opcao xm-opcao--bloqueada"
   onclick="window.modalPainel(this.closest('[data-xm]').dataset.xmId, false)">
    <svg class="w-6 h-6 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2" stroke-width="1.5"/><path d="M8 11V8a4 4 0 0 1 8 0v3" stroke-width="1.5" stroke-linecap="round"/></svg>
    <span class="min-w-0">
        <span class="xm-opcao__rotulo">{{ $label }}</span>
        <span class="xm-opcao__desc">Depende do plano. Ver planos</span>
    </span>
</a>
@else
<div data-xm-opcao data-export-option="{{ $format }}" data-chip="{{ $chip ?? $chipPadrao }}" data-arte="{{ $arte }}"
    data-acao="{{ $acao ?? $acaoPadrao }}" data-acao-pronta="{{ $acaoPronta ?? $acao ?? $acaoPadrao }}"
    data-senha="{{ $senha && $format === 'pdf' ? '1' : '0' }}" @if($situacao) data-situacao="{{ $situacao }}" @endif {{ $attributes }}>
    <label class="xm-opcao">
        <input type="radio" value="{{ $format }}" onchange="window.ExportMenu.escolher(this.closest('[data-xm]').dataset.xmId)">
        <svg class="w-6 h-6 shrink-0" fill="none" stroke="{{ $tinta }}" viewBox="0 0 24 24" aria-hidden="true">{!! $iconePath !!}</svg>
        <span class="min-w-0">
            <span class="xm-opcao__rotulo">{{ $label }}</span>
            @if ($descricao)
                <span class="xm-opcao__desc">{{ $descricao }}</span>
            @endif
        </span>
    </label>
    <button type="button" data-export-run hidden tabindex="-1" onclick="{{ $js }}"></button>
</div>
@endif
