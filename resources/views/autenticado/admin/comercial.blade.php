@php
    $fmtVal = function ($tipo, $valor) {
        if ($valor === null) {
            return '—';
        }

        return $tipo === 'float'
            ? 'R$ '.number_format((float) $valor, 2, ',', '.')
            : number_format((int) $valor, 0, ',', '.');
    };

    $inputVal = function ($tipo, $valor) {
        if ($valor === null) {
            return '';
        }

        return $tipo === 'float'
            ? number_format((float) $valor, 2, '.', '')
            : (string) (int) $valor;
    };

    $parametrosCartorio = $parametrosCartorio ?? [];
    $previaCartorio = $previaCartorio ?? [];

    $totalParametros = count($parametros) + count($parametrosCartorio);
    $totalCustomizados = collect($parametros)->merge($parametrosCartorio)
        ->filter(fn ($parametro) => $parametro['override'] !== null)->count();

    $reais = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
@endphp

<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full max-w-none px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6">
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Admin — Parâmetros comerciais</h1>
            <p class="text-xs text-gray-500 mt-0.5">Valores em reais. Sem customização, vale o padrão do sistema. Alterações passam a valer imediatamente nas cobranças e telas de preço.</p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'parametros'])

        @if(session('status'))
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-4 text-sm text-gray-700" style="border-left-color: var(--ui-tint-green-text)">
                {{ session('status') }}
            </div>
        @endif

        @if($errors->any())
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-4 text-sm text-gray-700" style="border-left-color: var(--ui-tint-red-text)">
                {{ $errors->first() }}
            </div>
        @endif

        <section class="bg-white rounded border border-gray-300 overflow-hidden" aria-labelledby="parametros-comerciais-heading">
            <div class="bg-gray-50 px-4 sm:px-6 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 id="parametros-comerciais-heading" class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Parâmetros globais</h2>
                    <p class="text-[11px] text-gray-500 mt-1">Compare o padrão do sistema com o valor efetivamente aplicado.</p>
                </div>
                <div class="flex items-center gap-2 text-[10px] font-semibold uppercase tracking-wide text-gray-500">
                    <span class="px-2 py-1 rounded" style="background-color: var(--ui-surface-strong)">{{ $totalParametros }} parâmetros</span>
                    @if($totalCustomizados > 0)
                        <span class="px-2 py-1 rounded text-white" style="background-color: #b45309">{{ $totalCustomizados }} customizado{{ $totalCustomizados === 1 ? '' : 's' }}</span>
                    @endif
                </div>
            </div>

            <div class="divide-y divide-gray-200">
                @foreach($parametros as $chave => $p)
                    @php($customizado = $p['override'] !== null)
                    <article class="px-4 sm:px-6 py-4 sm:py-5" @if($customizado) style="border-left: 3px solid var(--ui-tint-amber-border)" @endif>
                        <div class="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(10rem,13rem)_minmax(20rem,28rem)] xl:items-end">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-sm font-bold text-gray-900">{{ $p['rotulo'] }}</h3>
                                    @if($customizado)
                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #b45309">Customizado</span>
                                    @else
                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-gray-600" style="background-color: var(--ui-surface-strong)">Padrão</span>
                                    @endif
                                </div>
                                @if(!empty($p['dica']))
                                    <p class="text-xs text-gray-500 mt-1 max-w-3xl">{{ $p['dica'] }}</p>
                                @endif
                                <p class="text-[10px] text-gray-400 font-mono mt-2">{{ $chave }}</p>
                            </div>

                            <div>
                                <span class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Padrão do sistema</span>
                                <div class="auth-control w-full px-3 border border-gray-200 rounded bg-gray-50 flex items-center justify-end text-sm font-semibold text-gray-600 font-mono">
                                    {{ $fmtVal($p['tipo'], $p['default']) }}
                                </div>
                            </div>

                            <div class="flex flex-col sm:flex-row sm:items-end gap-2">
                                <form method="POST" action="{{ route('app.admin.comercial.update', $chave) }}" class="flex-1 flex flex-col sm:flex-row sm:items-end gap-2">
                                    @csrf
                                    <div class="flex-1 min-w-0">
                                        <label for="comercial-{{ $chave }}" class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Valor em uso{{ $p['tipo'] === 'float' ? ' (R$)' : '' }}</label>
                                        <input id="comercial-{{ $chave }}" type="number" step="{{ $p['tipo'] === 'float' ? '0.01' : '1' }}" min="0" name="valor"
                                               value="{{ $inputVal($p['tipo'], $p['efetivo']) }}"
                                               class="auth-control w-full text-sm px-3 border border-gray-300 rounded text-right font-mono focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                    </div>
                                    <button type="submit" class="auth-control w-full sm:w-auto px-5 rounded text-[12px] font-bold uppercase tracking-wide text-white hover:opacity-90" style="background-color: #1f2937">Salvar</button>
                                </form>

                                @if($customizado)
                                    <form method="POST" action="{{ route('app.admin.comercial.reset', $chave) }}" class="sm:shrink-0"
                                          onsubmit="return confirm('Voltar este parâmetro ao padrão do sistema?');">
                                        @csrf
                                        <button type="submit" class="auth-control w-full sm:w-auto px-4 rounded text-[12px] font-bold uppercase tracking-wide text-gray-600 border border-gray-300 bg-white hover:bg-gray-50" title="Voltar ao padrão do sistema">Resetar</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        @if($parametrosCartorio !== [])
            {{-- Bloco próprio: os três compõem a MESMA fórmula de preço. Na lista genérica, cada um
                 virava um número solto e mexer na margem sem ver o arredondamento era editar preço
                 no escuro. A prévia ao lado mostra o efeito antes de salvar. --}}
            <section class="bg-white rounded border border-gray-300 overflow-hidden mt-4" aria-labelledby="cartorio-heading">
                <div class="bg-gray-50 px-4 sm:px-6 py-3 border-b border-gray-200">
                    <h2 id="cartorio-heading" class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Documentos de cartório</h2>
                    <p class="text-[11px] text-gray-500 mt-1">
                        Matrícula e certidão de imóvel (e a Pesquisa Prévia do ONR, mesma fórmula). O preço é <strong>cotado no
                        cartório do imóvel</strong> e varia por município — o emolumento é fixado por lei estadual. Estes campos
                        definem o que somamos por cima; a <strong>margem</strong> não é mais global — é por plano, em
                        <a href="{{ route('app.admin.planos.index') }}" class="underline">/app/admin/planos</a> (campo "Margem ONR").
                    </p>
                </div>

                <div class="px-4 sm:px-6 py-4 border-b border-gray-200">
                    <p class="text-[11px] font-mono text-gray-600">(emolumento do cartório&nbsp; + &nbsp;custo de API)&nbsp; × &nbsp;(1 + margem% do plano)&nbsp; → &nbsp;arredondado para cima</p>
                </div>

                <div class="divide-y divide-gray-200">
                    @foreach($parametrosCartorio as $chave => $p)
                        @php($customizado = $p['override'] !== null)
                        <article class="px-4 sm:px-6 py-4" @if($customizado) style="border-left: 3px solid var(--ui-tint-amber-border)" @endif>
                            <div class="grid grid-cols-1 gap-3 xl:grid-cols-[minmax(0,1fr)_minmax(20rem,26rem)] xl:items-center">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="text-sm font-bold text-gray-900">{{ $p['rotulo'] }}</h3>
                                        @if($customizado)
                                            <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #b45309">Customizado</span>
                                        @endif
                                    </div>
                                    @if(!empty($p['dica']))
                                        <p class="text-xs text-gray-500 mt-1 max-w-2xl">{{ $p['dica'] }}</p>
                                    @endif
                                </div>

                                <div class="flex flex-col sm:flex-row sm:items-end gap-2">
                                    <form method="POST" action="{{ route('app.admin.comercial.update', $chave) }}" class="flex-1 flex flex-col sm:flex-row sm:items-end gap-2">
                                        @csrf
                                        <div class="flex-1 min-w-0">
                                            @if(!empty($p['opcoes']))
                                                {{-- Select: fora destas opções o número só produz preço que ninguém sabe justificar. --}}
                                                <label for="comercial-{{ $chave }}" class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Em uso</label>
                                                <select id="comercial-{{ $chave }}" name="valor"
                                                        class="auth-control w-full text-sm px-3 border border-gray-300 rounded focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                                    @foreach($p['opcoes'] as $valorOpcao => $rotuloOpcao)
                                                        <option value="{{ $valorOpcao }}" @selected((float) $valorOpcao === (float) $p['efetivo'])>{{ $rotuloOpcao }}</option>
                                                    @endforeach
                                                </select>
                                            @else
                                                <label for="comercial-{{ $chave }}" class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Em uso (R$)</label>
                                                <input id="comercial-{{ $chave }}" type="number" step="0.01" min="0" name="valor"
                                                       value="{{ $inputVal($p['tipo'], $p['efetivo']) }}"
                                                       class="auth-control w-full text-sm px-3 border border-gray-300 rounded text-right font-mono focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                            @endif
                                        </div>
                                        <button type="submit" class="auth-control w-full sm:w-auto px-5 rounded text-[12px] font-bold uppercase tracking-wide text-white hover:opacity-90" style="background-color: #1f2937">Salvar</button>
                                    </form>

                                    @if($customizado)
                                        <form method="POST" action="{{ route('app.admin.comercial.reset', $chave) }}" class="sm:shrink-0"
                                              onsubmit="return confirm('Voltar este parâmetro ao padrão do sistema?');">
                                            @csrf
                                            <button type="submit" class="auth-control w-full sm:w-auto px-4 rounded text-[12px] font-bold uppercase tracking-wide text-gray-600 border border-gray-300 bg-white hover:bg-gray-50" title="Padrão: {{ $fmtVal($p['tipo'], $p['default']) }}">Resetar</button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>

                @if($previaCartorio !== [])
                    <div class="bg-gray-50 px-4 sm:px-6 py-4 border-t border-gray-200">
                        <h3 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Prévia com os valores em uso</h3>
                        <p class="text-[11px] text-gray-500 mt-1 mb-3">
                            Emolumentos reais cotados em 11/08/2026. O Rio custa 5,3× Belo Horizonte — por isso não existe preço fixo que sirva.
                        </p>
                        <div class="overflow-x-auto">
                            <table class="w-full text-[12px]">
                                <thead>
                                    <tr class="text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide">
                                        <th class="pb-2 pr-4">Praça</th>
                                        <th class="pb-2 pr-4">Plano</th>
                                        <th class="pb-2 pr-4 text-right">Margem</th>
                                        <th class="pb-2 pr-4 text-right">Emolumento</th>
                                        <th class="pb-2 pr-4 text-right">Cliente paga</th>
                                        <th class="pb-2 text-right">Sobra p/ nós</th>
                                    </tr>
                                </thead>
                                <tbody class="font-mono text-gray-700">
                                    @foreach($previaCartorio as $linha)
                                        <tr class="border-t border-gray-200">
                                            <td class="py-1.5 pr-4 font-sans">{{ $linha['praca'] }}</td>
                                            <td class="py-1.5 pr-4 font-sans text-gray-500">{{ $linha['plano'] }}</td>
                                            <td class="py-1.5 pr-4 text-right text-gray-500">{{ rtrim(rtrim(number_format($linha['margem_pct'], 2, ',', '.'), '0'), ',') }}%</td>
                                            <td class="py-1.5 pr-4 text-right text-gray-500">{{ $reais($linha['emolumento']) }}</td>
                                            <td class="py-1.5 pr-4 text-right font-bold text-gray-900">{{ $reais($linha['total']) }}</td>
                                            <td class="py-1.5 text-right" style="color: var(--ui-tint-green-text)">{{ $reais($linha['margem_real']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="text-[11px] text-gray-500 mt-3">
                            "Sobra p/ nós" já desconta o emolumento repassado ao cartório e o custo de API — é margem líquida.
                            Nunca fica abaixo do configurado porque o total é arredondado para cima.
                        </p>
                    </div>
                @endif
            </section>
        @endif

        @if($orfaos !== [])
            {{-- Override cuja chave saiu do código (migração escada→à la carte, re-base para reais).
                 Não afeta nada e não aparecia em lugar nenhum — o que o torna pior que um valor
                 errado: ninguém sabe que está lá até bater o banco na mão. --}}
            <section class="bg-white rounded border border-gray-300 overflow-hidden mt-4" aria-labelledby="orfaos-heading">
                <div class="bg-gray-50 px-4 sm:px-6 py-3 border-b border-gray-200">
                    <h2 id="orfaos-heading" class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Overrides órfãos</h2>
                    <p class="text-[11px] text-gray-500 mt-1">Chaves gravadas no banco que não existem mais no sistema. Não têm efeito — só ruído.</p>
                </div>
                <div class="divide-y divide-gray-200">
                    @foreach($orfaos as $chave => $valor)
                        <div class="px-4 sm:px-6 py-3 flex flex-wrap items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-[13px] font-mono text-gray-800">{{ $chave }}</p>
                                <p class="text-[11px] text-gray-500">valor gravado: <span class="font-mono">{{ $valor }}</span></p>
                            </div>
                            <form method="POST" action="{{ route('app.admin.comercial.orfaos.limpar', $chave) }}"
                                  onsubmit="return confirm('Remover o override órfão &quot;{{ $chave }}&quot;?');">
                                @csrf
                                <button type="submit" class="px-4 py-2 rounded text-[12px] font-bold uppercase tracking-wide text-gray-600 border border-gray-300 bg-white hover:bg-gray-50 cursor-pointer">Remover</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</div>
