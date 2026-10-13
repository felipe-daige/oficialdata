<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6">
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Admin — Bases locais</h1>
            <p class="text-sm text-gray-500 mt-0.5">
                Bases públicas carregadas no nosso banco e consultadas sem custo de provedor. Cada uma é
                recarregada sozinha na data agendada; o botão pede uma carga agora, que o scheduler executa em
                até 1 minuto (a da PGFN leva ~17 min).
            </p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'bases-locais'])

        @foreach(['sucesso' => '#047857', 'aviso' => '#b45309', 'erro' => '#b91c1c'] as $chave => $cor)
            @if(session($chave))
                <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700"
                     style="border-left-color:{{ $cor }}">{{ session($chave) }}</div>
            @endif
        @endforeach

        <div class="grid gap-4 lg:grid-cols-3">
            @foreach($bases as $b)
                @php
                    $ultima = $b['ultima'];
                    $falhou = $ultima && $ultima->erro;
                    // Vermelho = a última carga falhou (a base publicada ficou para trás); âmbar = a origem
                    // tem versão mais nova que ainda não entrou; verde = em dia.
                    $cor = $falhou ? '#b91c1c' : ($b['desatualizada'] ? '#b45309' : ($b['versao'] ? '#047857' : '#6b7280'));
                @endphp
                <div class="bg-white border border-gray-300 border-t-4 rounded p-4 flex flex-col gap-3" style="border-top-color:{{ $cor }}">
                    <div>
                        <h2 class="text-sm font-bold text-gray-900">{{ $b['rotulo'] }}</h2>
                        <p class="text-sm text-gray-500 mt-0.5">{{ $b['descricao'] }}</p>
                    </div>

                    <dl class="grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                        <dt class="text-gray-500">Carregada</dt>
                        <dd class="font-semibold text-gray-900">
                            @if($b['versao'])
                                {{ $b['versao_rotulo'] }}
                                @if($b['publicada']?->terminada_em)
                                    <span class="block font-normal text-gray-500">em {{ $b['publicada']->terminada_em->format('d/m/Y H:i') }}</span>
                                @endif
                            @else
                                Nunca carregada
                            @endif
                        </dd>

                        <dt class="text-gray-500">Mais nova na origem</dt>
                        <dd class="text-gray-900">
                            @if($b['origem'])
                                {{ $b['origem_rotulo'] }}
                                @if($b['desatualizada'])<span class="block text-sm font-semibold" style="color:#b45309">ainda não carregada</span>@endif
                            @else
                                <span class="text-gray-500">não verificado</span>
                            @endif
                        </dd>

                        <dt class="text-gray-500">Linhas</dt>
                        <dd class="text-gray-900">{{ $b['publicada'] ? number_format((int) $b['publicada']->linhas, 0, ',', '.') : '—' }}</dd>

                        <dt class="text-gray-500">Tamanho</dt>
                        <dd class="text-gray-900">{{ $b['tamanho'] !== null ? number_format($b['tamanho'] / 1073741824, 1, ',', '.').' GB' : '—' }}</dd>

                        <dt class="text-gray-500">Próxima execução</dt>
                        <dd class="text-gray-900">{{ $b['proxima']->format('d/m/Y H:i') }}</dd>
                    </dl>

                    @if($falhou)
                        <div class="rounded border-l-4 p-2 text-sm" style="border-left-color:#b91c1c;background-color:#fef2f2">
                            <strong style="color:#b91c1c">A última carga falhou</strong> em {{ $ultima->iniciada_em?->format('d/m/Y H:i') }}.
                            {{ $b['versao'] ? 'A base publicada continua em '.$b['versao_rotulo'].'.' : 'Nenhuma versão publicada.' }}
                            <span class="block text-gray-700 mt-1">{{ $ultima->erro }}</span>
                        </div>
                    @endif

                    @if($b['em_andamento'])
                        <p class="text-sm font-semibold" style="color:#1d4ed8">Carga em andamento agora.</p>
                    @elseif($b['pedido'])
                        <p class="text-sm font-semibold" style="color:#1d4ed8">
                            {{ $b['pedido']['forcar'] ? 'Recarga forçada' : 'Atualização' }} pedida — aguardando o scheduler.
                        </p>
                    @endif

                    <div class="flex flex-wrap gap-2 mt-auto">
                        @php($bloqueado = $b['em_andamento'] || $b['pedido'])
                        <form method="POST" action="{{ route('app.admin.bases-locais.atualizar', $b['chave']) }}">
                            @csrf
                            <button type="submit" @disabled($bloqueado)
                                    class="min-h-9 px-3 py-1.5 rounded text-sm font-semibold text-white disabled:opacity-50"
                                    style="background-color:#1d4ed8">Atualizar agora</button>
                        </form>
                        <form method="POST" action="{{ route('app.admin.bases-locais.atualizar', $b['chave']) }}"
                              onsubmit="return confirm('Refazer a carga mesmo que a versão já esteja publicada?')">
                            @csrf
                            <input type="hidden" name="forcar" value="1">
                            <button type="submit" @disabled($bloqueado)
                                    class="min-h-9 px-3 py-1.5 rounded text-sm font-semibold text-gray-700 border border-gray-300 bg-white disabled:opacity-50">Refazer (forçar)</button>
                        </form>
                    </div>

                    @if($b['historico']->isNotEmpty())
                        <details class="text-sm">
                            <summary class="cursor-pointer text-gray-600">Últimas cargas</summary>
                            <ul class="mt-2 space-y-1">
                                @foreach($b['historico'] as $c)
                                    <li class="text-gray-700">
                                        {{ $b['chave'] === 'pgfn' ? \App\Services\Pgfn\DevedoresPgfn::posicao($c->trimestre) : $c->competencia }}
                                        · {{ $c->iniciada_em?->format('d/m/Y H:i') }}
                                        @if($c->erro)
                                            · <span style="color:#b91c1c">falhou</span>
                                        @elseif($c->terminada_em)
                                            · {{ number_format((int) $c->linhas, 0, ',', '.') }} linhas · {{ $c->minutos }} min
                                        @else
                                            · <span style="color:#1d4ed8">sem término</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @endif

                    @if($b['ultima_saida'])
                        <details class="text-sm">
                            <summary class="cursor-pointer text-gray-600">
                                Saída do último pedido ({{ \Carbon\CarbonImmutable::parse($b['ultima_saida']['fim'])->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i') }},
                                {{ $b['ultima_saida']['codigo'] === 0 ? 'ok' : 'falhou' }})
                            </summary>
                            <pre class="mt-2 p-2 rounded bg-gray-50 border border-gray-200 text-sm whitespace-pre-wrap overflow-x-auto">{{ $b['ultima_saida']['saida'] }}</pre>
                        </details>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
