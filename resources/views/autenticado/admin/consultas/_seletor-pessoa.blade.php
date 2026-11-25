@php
    // O seletor da trilha é uma LISTA DE ESCRITÓRIO, não uma lista de logins: o operador chega
    // sabendo a conta ("quem da Brasil Salomão consultou?") e precisa ver, lado a lado, a conta
    // inteira e cada pessoa dela. Um <select> plano de 36 e-mails não responde isso — trunca o
    // e-mail, esconde a contagem até abrir e mistura contas.
    //
    // Escolher a linha da CONTA é o escopo `conta`; escolher uma pessoa é o escopo `pessoa`. São
    // as duas perguntas reais, e por isso não existe um segundo campo "Mostrar": o próprio alvo
    // do clique diz o recorte.
    // Ordem por USO, não alfabética: são 25 contas e a maioria tem uma pessoa só. Em ordem de
    // e-mail, os escritórios — que é onde a pergunta "quem da equipe consultou?" existe — caíam
    // no meio de vinte contas individuais.
    $contas = $usuarios
        ->groupBy(fn ($u) => $u->dono_email ?: $u->email)
        ->sortByDesc(fn ($pessoas) => [
            (int) ($pessoas->firstWhere('eh_dono', true)->lotes ?? $pessoas->max('lotes')),
            $pessoas->count(),
        ]);
    $userAtual = (string) ($filtros['user'] ?? '');
    $escopoAtual = ($filtros['escopo'] ?? 'conta') === 'pessoa' ? 'pessoa' : 'conta';

    $selecionado = $usuarios->firstWhere('id', (int) $userAtual);
    $rotulo = 'Toda a base';
    if ($selecionado) {
        $rotulo = $escopoAtual === 'conta'
            ? \Illuminate\Support\Str::before($selecionado->dono_email ?: $selecionado->email, '@').' · conta inteira'
            : $selecionado->name;
    }

    // Uma pessoa pode responder por lotes de contas diferentes (assento que atende dois
    // escritórios). A contagem do DONO é a da conta; a do assento é o que ele mesmo pediu.
    $totalBase = $usuarios->where('eh_dono', true)->sum('lotes');
@endphp

<div class="relative" data-pop style="flex:1 1 22rem">
    <span class="text-sm font-semibold text-gray-600">Pessoa</span>
    {{-- `data-filtro`: o contador do acordeão do celular ignora hidden por padrão (token, página,
         tab_id não são filtro). Sem isto, a tela dizia só "Filtros" com a lista já recortada. --}}
    <input type="hidden" name="user" value="{{ $userAtual }}" data-pessoa-user data-filtro>
    <input type="hidden" name="escopo" value="{{ $escopoAtual }}" data-pessoa-escopo>

    <button data-admin-control="selection" type="button" data-pop-toggle aria-haspopup="listbox" aria-expanded="false"
            style="border:1px solid var(--ui-border)"
            class="mt-1 w-full min-h-11 flex items-center justify-between gap-2 rounded bg-white px-3 py-2.5 text-sm hover:border-gray-400">
        <span class="truncate {{ $selecionado ? 'font-semibold text-gray-900' : 'text-gray-500' }}">{{ $rotulo }}</span>
        <svg data-pop-chevron class="w-4 h-4 shrink-0 text-gray-400 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
    </button>

    <div data-pop-panel role="listbox"
         style="border:1px solid var(--ui-border); max-width:calc(100vw - 2.5rem)"
         class="trilha-pessoa-painel hidden absolute left-0 z-30 mt-1 w-80 rounded bg-white shadow-lg">
        <div class="border-b border-gray-200 bg-gray-50 p-2 rounded-t">
            <input type="text" data-pessoa-busca placeholder="Buscar pessoa ou conta" aria-label="Buscar pessoa ou conta"
                   style="border:1px solid var(--ui-border)"
                   class="w-full min-h-10 rounded px-2.5 py-1.5 text-sm">
        </div>

        <div class="max-h-[26rem] overflow-y-auto" data-pessoa-lista>
            <button data-admin-control="selection" type="button" data-pessoa-opcao data-user="" data-escopo="conta" data-busca="toda a base"
                    class="flex w-full items-center justify-between gap-3 px-3 py-2.5 text-left hover:bg-gray-50 {{ $userAtual === '' ? 'trilha-pessoa--ativa' : '' }}">
                <span class="text-sm font-semibold text-gray-900">Toda a base</span>
                <span class="text-sm text-gray-500 tabular-nums">{{ $totalBase }}</span>
            </button>

            @foreach($contas as $donoEmail => $pessoas)
                @php
                    $dono = $pessoas->firstWhere('eh_dono', true) ?? $pessoas->first();
                    $assentos = $pessoas->where('id', '!=', $dono->id)->sortBy(fn ($p) => [-$p->lotes, $p->name]);
                @endphp
                <div class="border-t border-gray-200 pt-1">
                    {{-- A linha da CONTA. O rótulo "na conta" só aparece quando há assentos: numa
                         conta de uma pessoa ele é redundante, e nas com equipe ele é o que impede
                         a leitura errada de que o titular consultou tudo aquilo — a Mariana tem 8
                         no nome e 0 de uso próprio. --}}
                    <button data-admin-control="selection" type="button" data-pessoa-opcao data-user="{{ $dono->id }}" data-escopo="conta"
                            data-busca="{{ mb_strtolower($dono->name.' '.$donoEmail) }}"
                            class="flex w-full items-start justify-between gap-3 px-3 py-2 text-left hover:bg-gray-50 {{ $userAtual === (string) $dono->id && $escopoAtual === 'conta' ? 'trilha-pessoa--ativa' : '' }}">
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-semibold text-gray-900">{{ $dono->name }}</span>
                            <span class="block truncate text-sm text-gray-500">{{ $donoEmail }}</span>
                        </span>
                        <span class="shrink-0 text-right">
                            <span class="block text-sm font-semibold text-gray-900 tabular-nums">{{ $dono->lotes ?: '-' }}</span>
                            @if($assentos->isNotEmpty())
                                <span class="block text-sm text-gray-500">na conta</span>
                            @endif
                        </span>
                    </button>

                    @foreach($assentos as $p)
                        <button data-admin-control="selection" type="button" data-pessoa-opcao data-user="{{ $p->id }}" data-escopo="pessoa"
                                data-busca="{{ mb_strtolower($p->name.' '.$p->email.' '.$donoEmail) }}"
                                class="flex w-full items-center justify-between gap-3 py-1.5 pl-8 pr-3 text-left hover:bg-gray-50 {{ $userAtual === (string) $p->id && $escopoAtual === 'pessoa' ? 'trilha-pessoa--ativa' : '' }}">
                            <span class="min-w-0">
                                <span class="block truncate text-sm text-gray-900">{{ $p->name }}</span>
                                <span class="block truncate text-sm text-gray-500">{{ \Illuminate\Support\Str::before($p->email, '@') }}</span>
                            </span>
                            {{-- Zero vira travessão: "não consultou" é uma resposta, e ela fica
                                 quieta para os números de verdade saltarem na coluna. --}}
                            <span class="shrink-0 text-sm tabular-nums {{ $p->lotes > 0 ? 'font-semibold text-gray-900' : 'text-gray-500' }}"
                                  @if(! $p->lotes) title="nenhuma consulta" @endif>{{ $p->lotes > 0 ? $p->lotes : '-' }}</span>
                        </button>
                    @endforeach
                </div>
            @endforeach

            <p class="hidden border-t border-gray-200 px-3 py-4 text-sm text-gray-500" data-pessoa-vazio>
                Ninguém com esse nome, e-mail ou conta.
            </p>
        </div>

        @if($selecionado)
            <div class="flex items-center justify-between gap-3 border-t border-gray-200 bg-gray-50 px-3 py-2 rounded-b">
                <span class="truncate text-sm text-gray-500">
                    {{ $escopoAtual === 'conta' ? 'Mostrando a conta inteira' : 'Mostrando só '.$selecionado->name }}
                </span>
                <button data-admin-button="secondary" type="button" data-pessoa-opcao data-user="" data-escopo="conta"
                        class="shrink-0 text-sm" >Limpar</button>
            </div>
        @endif
    </div>
</div>
