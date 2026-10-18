{{--
    Navegação do console admin — DOIS níveis.

    Antes eram 13 abas planas numa faixa rolável: o operador não conseguia formar um modelo mental
    ("com que chapéu eu entro aqui?") e telas do MESMO assunto ficavam distantes (Comercial e Planos
    separadas por 1 aba, Fontes e Integrações por 6). Agora o 1º nível é a ENTIDADE (6 grupos) e o
    2º nível só aparece dentro do grupo ativo.

    Contrato: a view passa `tab` = a chave da FOLHA (ex.: 'kits'); o grupo é derivado daqui.
    Chaves legadas ('integracoes', 'comercial') continuam resolvendo, para não quebrar view antiga.
--}}
@php
    $_tab = $tab ?? '';

    // Badge e tela leem a MESMA fila (FilaOperacionalService) — contagens vindas de lugares
    // diferentes é como um "18" vermelho sobrevive a uma fila vazia. Quarentena conta só o
    // ACIONÁVEL (e-mail com PDF anexo): sem anexo não há o que casar nem arquivar.
    $_ator = $actorUser ?? auth()->user();
    $_filas = collect($_ator?->is_admin ? app(\App\Services\Admin\FilaOperacionalService::class)->filas() : [])->keyBy('chave');
    $_contagens = $_filas->map(fn ($f) => $f['quantidade'])->all();

    // Tom do badge: vermelho = alguém está esperando (dinheiro retido, documento pago sem dono,
    // prazo vencido); âmbar = fila que custa conversão, não dinheiro. Rótulo desconhecido é
    // fail-open — já notifica —, então pintá-lo de vermelho era urgência falsa.
    $_tom = $_filas->reject(fn ($f) => $f['bloqueante'])->map(fn () => '#b45309')->all();

    // Fonte única dos grupos: App\Support\AdminNav. A lista morava aqui até 2026-09-03, quando a
    // sidebar passou a montar o mesmo console no chapéu `admin` — duas cópias divergiriam na
    // primeira tela acrescentada.
    $_grupos = \App\Support\AdminNav::gruposPara($actorUser ?? auth()->user());

    // Chaves antigas → folha atual. Mantém view legada funcionando durante a transição.
    $_folha = \App\Support\AdminNav::ALIAS[$_tab] ?? $_tab;
    $_grupoAtivo = \App\Support\AdminNav::grupoAtivo($_tab);

    // A soma por grupo e o tom bloqueante saíram junto com o 1º nível: quem mostra o badge do
    // GRUPO agora é a sidebar (App\Support\AdminNav + a mesma FilaOperacionalService). Aqui ficou
    // só o badge por TELA, que é o que a faixa de baixo usa.
@endphp

{{-- O 1º nível (os 6 grupos) saiu daqui em 2026-09-03: dentro de /app/admin a SIDEBAR é o
     console, montada da mesma App\Support\AdminNav. Duas faixas com os mesmos seis destinos, na
     mesma tela, são dois controles para o mesmo estado — o padrão que já custou a troca de visão
     dentro do menu do usuário.

     O 2º nível fica: ele é das TELAS do grupo ativo, e a sidebar não desce até lá. --}}

<button type="button" class="ac-search" onclick="window.dispatchEvent(new CustomEvent('admin:buscar'))">Buscar conta, pessoa, pedido ou tela… <kbd>Ctrl K</kbd></button>
@if(($_grupos[$_grupoAtivo]['filhos'] ?? []) !== [])
    {{-- 2º nível: só as telas do grupo ativo. Fora do grupo elas nem existem na tela, e é isso que
         tira as 13 abas da cara do operador sem esconder rota nenhuma. --}}
    <div class="mb-5 -mx-4 px-4 sm:mx-0 sm:px-0 pt-2 flex gap-1.5 text-sm overflow-x-auto overscroll-x-contain" aria-label="Telas de {{ $_grupos[$_grupoAtivo]['rotulo'] }}">
        @foreach($_grupos[$_grupoAtivo]['filhos'] as $_fk => [$_flabel, $_fhref])
            @php($_fn = $_contagens[$_fk] ?? 0)
            <a href="{{ $_fhref }}" data-link
               @if($_folha === $_fk) aria-current="page" @endif
               class="admin-subnav-link shrink-0 whitespace-nowrap min-h-9 px-3 py-1.5 rounded inline-flex items-center gap-1.5 {{ $_folha === $_fk ? 'bg-gray-900 text-white font-semibold' : 'text-gray-600 hover:bg-gray-200' }}">{{ $_flabel }}@if($_fn > 0)<span class="inline-flex items-center justify-center text-white text-sm font-bold rounded-full px-1.5" style="background-color:{{ $_tom[$_fk] ?? '#dc2626' }}">{{ $_fn }}</span>@endif</a>
        @endforeach
    </div>
@else
    <div class="mb-5"></div>
@endif
