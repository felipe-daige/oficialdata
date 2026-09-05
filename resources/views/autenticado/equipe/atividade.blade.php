@php
    $janelaLabel = [1 => 'hoje', 7 => 'nos últimos 7 dias', 30 => 'nos últimos 30 dias', 90 => 'nos últimos 90 dias'][$filtros['janela']] ?? '';
    $pessoaFiltrada = $filtros['membro']
        ? $membros->firstWhere('user_id', $filtros['membro'])
        : null;
@endphp

<div class="min-h-screen bg-gray-100 pb-24">
    <div class="w-full px-4 sm:px-6 lg:px-8 py-5 sm:py-8">
        {{-- Volta explícita para Equipe e acessos, a MESMA peça da ficha da pessoa
             (`membro.blade.php`). A aba "Equipe e acessos" existe logo abaixo, mas quem chega
             aqui vem DE lá — pelo card de atividade recente ou pela pessoa — e procura o caminho
             de volta no canto de sempre, não numa faixa de irmãs onde as cinco pesam igual. --}}
        <a href="{{ route('app.equipe.index') }}" data-link class="inline-flex items-center gap-1 text-xs font-semibold mb-3 hover:underline" style="color:var(--ui-action)">← Equipe e acessos</a>

        <x-abas-pagina class="mb-5" familia="conta" atual="atividade"
            :descricao="'Tudo o que a equipe de '.$account->nome.' abriu, baixou, alterou e consumiu.'" />

        {{-- Aviso de transparência, não rodapé jurídico: quem administra precisa saber que a
             trilha existe para poder contar à equipe. LGPD é sobre o titular saber, e a pessoa
             que lê esta tela é quem vai responder por isso. --}}
        <div class="mb-5 bg-white border border-gray-300 border-l-4 rounded p-3 text-[11px] text-gray-600 leading-relaxed" style="border-left-color:var(--ui-action)">
            A trilha registra o uso da conta pelas pessoas que você convidou — páginas abertas, arquivos baixados,
            alterações, consumo de saldo e tentativas barradas. Ela existe para auditoria da conta e fica visível
            apenas para quem gere a equipe. Avise seu time de que o registro existe.
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-4 gap-5 items-start">
            <div class="lg:col-span-1 space-y-5">
                @include('autenticado.equipe._filtros-trilha', [
                    'acao' => route('app.equipe.atividade'),
                    'filtros' => $filtros,
                    'resumoGrupos' => $resumoGrupos,
                    'membros' => $membros,
                ])

                <section class="bg-white border border-gray-300 rounded overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Resumo do período</h2>
                    </div>
                    <div class="divide-y divide-gray-200">
                        <div class="px-4 py-3">
                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Registros</p>
                            <p class="text-lg font-bold text-gray-900 tabular-nums">{{ array_sum($resumoGrupos) }}</p>
                        </div>
                        <div class="px-4 py-3">
                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Consumo de saldo</p>
                            <p class="text-lg font-bold text-gray-900 tabular-nums">R$ {{ number_format($gastoJanela, 2, ',', '.') }}</p>
                            <p class="text-[11px] text-gray-500 mt-0.5">{{ $pessoaFiltrada ? 'De '.$pessoaFiltrada->user->name : 'De toda a equipe' }} {{ $janelaLabel }}</p>
                        </div>
                        <div class="px-4 py-3">
                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Tentativas barradas</p>
                            <p class="text-lg font-bold tabular-nums" style="color:{{ $negados > 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-text)' }}">{{ $negados }}</p>
                            <p class="text-[11px] text-gray-500 mt-0.5">403 é papel sem módulo — resolve-se em Equipe e acessos.</p>
                        </div>
                    </div>
                </section>

                <section class="bg-white border border-gray-300 rounded overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Equipe</h2>
                    </div>
                    <div class="divide-y divide-gray-200">
                        @foreach($membros as $m)
                            <a href="{{ route('app.equipe.membro', $m->id) }}" data-link
                               class="flex items-center gap-2.5 px-4 py-2.5 hover:bg-gray-50">
                                <x-avatar-usuario :user="$m->user" tamanho="sm" class="shrink-0" />
                                <span class="min-w-0 flex-1">
                                    <span class="block text-xs font-medium text-gray-800 truncate">{{ $m->user->name }} {{ $m->user->sobrenome }}</span>
                                    <span class="block text-[10px] text-gray-400 truncate">{{ $m->user->email }}</span>
                                </span>
                            </a>
                        @endforeach
                    </div>
                </section>
            </div>

            <div class="lg:col-span-3">
                <section class="bg-white border border-gray-300 rounded overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                        <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">
                            Linha do tempo {{ $pessoaFiltrada ? '· '.$pessoaFiltrada->user->name : '' }}
                        </h2>
                        <div class="flex items-center gap-2">
                            @include('autenticado.equipe._exportar-trilha', [
                                'filtros' => $filtros,
                                'context' => $context,
                                'overlay' => 'download-overlay-trilha',
                            ])
                            <span class="text-[10px] font-semibold text-gray-400 bg-gray-200 px-2 py-0.5 rounded tabular-nums">{{ $eventos->total() }}</span>
                        </div>
                    </div>

                    @include('autenticado.equipe._trilha', [
                        'eventos' => $eventos,
                        'mostrarPessoa' => true,
                        'vazio' => 'Nada registrado '.$janelaLabel.' com estes filtros.',
                    ])

                    @if($eventos->hasPages())
                        <div class="border-t border-gray-300 px-4 py-3">{{ $eventos->onEachSide(1)->links() }}</div>
                    @endif
                </section>
            </div>
        </div>
    </div>
</div>

<x-download-overlay id="download-overlay-trilha" texto="Gerando arquivo…" />

<script src="{{ asset('js/equipe.js') }}?v={{ is_file(public_path('js/equipe.js')) ? filemtime(public_path('js/equipe.js')) : 1 }}"></script>
