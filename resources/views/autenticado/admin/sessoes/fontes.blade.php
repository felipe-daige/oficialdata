@php
    $P = \App\Services\Rpa\PainelSessoes::class;
    $cores = ['funciona' => '#047857', 'fora' => '#b91c1c', 'em_confirmacao' => '#b45309', 'sem_prova' => '#4b5563'];
    $rotulos = ['funciona' => 'funciona', 'fora' => 'fora da venda', 'em_confirmacao' => 'em confirmação', 'sem_prova' => 'sem prova'];
    $como = ['consulta' => 'consulta real', 'canario' => 'canário', 'sessao' => 'sessão'];
    $visiveis = $todas ? $linhas : array_values(array_filter($linhas, fn ($l) => $l['estado'] !== 'funciona'));
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>
            <h1 class="sr-only" data-admin-title>Admin — Todas as fontes</h1>
<x-admin.ajuda>
Toda fonte própria, com ou sem login, e a melhor prova grátis de que ela funciona: consulta real, canário ou sessão
                mantida. "Funciona" é prova nas últimas {{ \App\Services\Consultas\Saude\PainelFontesProprias::JANELA_HORAS }} horas;
                processo vivo sozinho não conta. Só leitura: nada aqui testa a origem nem muda a venda.
</x-admin.ajuda>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'todas-fontes'])

        @foreach(['sucesso' => '#047857', 'erro' => '#b91c1c'] as $chave => $cor)
            @if(session($chave))
                <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700"
                     style="border-left-color:{{ $cor }}">{{ session($chave) }}</div>
            @endif
        @endforeach

        <section class="mb-6 grid gap-3 grid-cols-2 lg:grid-cols-4">
            @foreach(['funciona' => 'Funcionando', 'fora' => 'Fora da venda', 'em_confirmacao' => 'Em confirmação', 'sem_prova' => 'Sem prova'] as $estado => $titulo)
                <div class="bg-white border border-gray-300 border-l-4 rounded p-4" style="border-left-color:{{ $cores[$estado] }}">
                    <p class="text-sm text-gray-500">{{ $titulo }}</p>
                    <p class="text-2xl font-bold text-gray-900">{{ $contadores[$estado] }}</p>
                </div>
            @endforeach
        </section>

        <section class="mb-6">
            <div class="flex flex-wrap items-baseline justify-between gap-2 mb-2">
                <h2 class="text-base font-bold text-gray-900">
                    {{ $todas ? 'Todas as '.$contadores['total'].' fontes próprias' : 'Precisam de atenção' }}
                </h2>
                @if($todas)
                    <a href="/app/admin/sessoes/fontes" data-link class="text-sm font-semibold underline text-gray-900">Só o que precisa de atenção</a>
                @else
                    <a href="/app/admin/sessoes/fontes?todas=1" data-link class="text-sm font-semibold underline text-gray-900">Mostrar todas ({{ $contadores['total'] }})</a>
                @endif
            </div>

            @if($visiveis === [])
                <div class="bg-white border border-gray-300 border-l-4 rounded p-3 text-sm text-gray-700" style="border-left-color:#047857">Nada precisa de atenção.</div>
            @else
                <div class="bg-white border border-gray-300 rounded p-4 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-500">
                                <th class="py-1 pr-3 font-normal">Fonte e portal</th>
                                <th class="py-1 pr-3 font-normal">Estado</th>
                                <th class="py-1 pr-3 font-normal whitespace-nowrap">Desde quando</th>
                                <th class="py-1 pr-3 font-normal whitespace-nowrap">Última vez que deu certo</th>
                                <th class="py-1 pr-3 font-normal whitespace-nowrap">Como sabemos</th>
                                <th class="py-1 font-normal">Verificar</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($visiveis as $l)
                                <tr class="border-t border-gray-300" data-fonte="{{ $l['chave'] }}">
                                    <td class="py-2 pr-3 text-gray-900">
                                        {{ $l['nome'] }}
                                        <span class="block text-gray-500">{{ $l['chave'] }} · {{ $l['portal'] }}</span>
                                    </td>
                                    <td class="py-2 pr-3 whitespace-nowrap">
                                        <span class="text-xs font-semibold rounded px-2 py-0.5" style="background-color:{{ $cores[$l['estado']] }};color:#ffffff">{{ $rotulos[$l['estado']] }}</span>
                                        @if($l['publicado'] === \App\Models\IntegracaoStatus::STATUS_DEGRADADO)
                                            <span class="block text-gray-500 mt-1">instável</span>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-3 text-gray-700 whitespace-nowrap">
                                        {{ $l['estado'] === 'funciona' ? '—' : ($l['desde'] ? $P::hora($l['desde']) : 'nunca') }}
                                    </td>
                                    <td class="py-2 pr-3 text-gray-700 whitespace-nowrap">{{ $l['ultima_prova'] ? $P::hora($l['ultima_prova']) : 'nunca' }}</td>
                                    <td class="py-2 pr-3 text-gray-700 whitespace-nowrap">{{ $como[$l['como']] ?? 'nenhuma' }}</td>
                                    <td class="py-2 text-sm">
                                        @php($opcao = $verificacao->opcao($l['chave']))
                                        @php($pedida = $verificacao->emAndamento($l['chave']))
                                        @if($opcao['comando'] === null)
                                            <span class="text-gray-500">{{ $opcao['motivo'] }}</span>
                                        @elseif($pedida)
                                            <span class="text-gray-700 whitespace-nowrap">pedida às {{ $P::hora($pedida) }}</span>
                                        @else
                                            @php($custo = $opcao['custo'] > 0 ? 'até R$ '.number_format($opcao['custo'], 2, ',', '.') : 'grátis')
                                            <form method="POST" action="{{ route('app.admin.sessoes.fontes.verificar', $l['chave']) }}"
                                                  @if($opcao['custo'] > 0) onsubmit="return confirm('Este teste gasta {{ $custo }} de captcha. Rodar agora?')" @endif>
                                                @csrf
                                                <button data-admin-button="secondary" type="submit" class="min-h-9 text-sm whitespace-nowrap">Verificar agora</button>
                                                <span class="block text-gray-500 mt-1 whitespace-nowrap">{{ $custo }}</span>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</div>
