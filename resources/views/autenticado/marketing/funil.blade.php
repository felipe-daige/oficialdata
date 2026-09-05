{{-- Marketing — Funil.

     A lista responde "com quem falo agora"; esta tela responde "o que a conversa virou". Todas as
     contagens são de PESSOA e saem da mesma projeção fechada da lista: nada de saldo, consumo ou
     documento. Ver docs/plataforma/perfil-marketing.md --}}
@php
    use App\Support\HoraBr;

    $fmtN = fn ($v) => number_format((float) $v, 0, ',', '.');
    $cadastros = $funil['cadastros'];
    // Proporção sempre contra o total de cadastros: comparar com a etapa anterior esconde queda
    // em cascata — 90% de 90% de 90% parece saudável e é 27% de perda no fim.
    $pct = fn (int $n) => $cadastros > 0 ? round($n / $cadastros * 100) : 0;

    $etapas = [
        ['Cadastraram', $funil['cadastros'], '#0b1f3a'],
        ['Foram contatados', $funil['contatados'], '#1d4ed8'],
        ['Responderam', $funil['responderam'], '#0f766e'],
        ['Agendaram reunião', $funil['agendaram'], '#7c3aed'],
        ['Viraram clientes', $funil['converteram'], '#15803d'],
    ];

    $picoSerie = max(1, max(array_merge([1], array_map(fn ($d) => max($d['cadastros'], $d['contatos']), $serie))));
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4">
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Marketing — Funil</h1>
            <p class="text-xs text-gray-500 mt-0.5">
                O que a chegada de gente virou depois que a equipe falou com ela. Contagem de pessoas,
                por data de <strong>cadastro</strong> — quem se cadastrou fora da janela não entra, mesmo
                que a conversa tenha sido ontem.
            </p>
        </div>

        @include('autenticado.marketing.partials.nav', ['tab' => 'funil'])

        {{-- Fila de hoje repetida aqui de propósito: quem abre o funil para ler o mês não pode
             precisar voltar na lista para descobrir que há retorno vencido agora. --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
            @foreach([
                ['Retorno atrasado', $kpis['atrasado'], '#b91c1c', '/app/marketing?dias=0&situacao=atrasado'],
                ['Retorno hoje', $kpis['retorno_hoje'], '#7c3aed', '/app/marketing?dias=0&situacao=retorno_hoje'],
                ['Aguardando resposta', $kpis['aguardando'], '#b45309', '/app/marketing?dias=0&situacao=aguardando'],
                ['Sem contato (30d)', $kpis['sem_contato'], '#475569', '/app/marketing?dias=30&situacao=sem_contato'],
            ] as [$rotulo, $valor, $cor, $href])
                <a href="{{ $href }}" data-link class="bg-white rounded border border-gray-300 p-3 block hover:border-gray-400">
                    <p class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide">{{ $rotulo }}</p>
                    <p class="text-2xl font-bold mt-1 tabular-nums" style="color:{{ $valor > 0 ? $cor : '#9ca3af' }}">{{ $fmtN($valor) }}</p>
                </a>
            @endforeach
        </div>

        {{-- ───────────────────────────── Funil ───────────────────────────── --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">
                    Cadastros dos últimos {{ $dias }} dias
                </span>
                <div class="flex items-center gap-1.5">
                    @foreach($janelas as $val => $lbl)
                        <a href="/app/marketing/funil?dias={{ $val }}" data-link
                           class="rounded px-2 py-1 text-[11px] font-semibold {{ $dias === $val ? 'bg-gray-900 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">{{ $lbl }}</a>
                    @endforeach
                </div>
            </div>

            <div class="p-4">
                @if($cadastros === 0)
                    <p class="text-sm text-gray-500">Ninguém se cadastrou nesta janela.</p>
                @else
                    <div class="space-y-2.5">
                        @foreach($etapas as [$rotulo, $valor, $cor])
                            <div class="flex items-center gap-3">
                                <span class="w-36 shrink-0 text-[12px] text-gray-600">{{ $rotulo }}</span>
                                <div class="grow h-5 rounded bg-gray-100 overflow-hidden">
                                    <div class="h-full rounded" style="width: {{ max($pct($valor), 1) }}%; background-color: {{ $cor }}"></div>
                                </div>
                                <span class="w-24 shrink-0 text-right text-[12px] tabular-nums text-gray-700">
                                    {{ $fmtN($valor) }} <span class="text-gray-400">({{ $pct($valor) }}%)</span>
                                </span>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-4 grid grid-cols-2 lg:grid-cols-4 gap-3">
                        @php
                            $taxaResposta = $funil['contatados'] > 0 ? round($funil['responderam'] / $funil['contatados'] * 100) : null;
                            $horas = $horasAteContato;
                        @endphp
                        @foreach([
                            ['Cobertura', $pct($funil['contatados']).'%', 'dos cadastros receberam ao menos um contato'],
                            ['Taxa de resposta', $taxaResposta === null ? '—' : $taxaResposta.'%', 'de quem foi contatado respondeu'],
                            ['Conversão', $pct($funil['converteram']).'%', 'dos cadastros viraram cliente ativo'],
                            ['1º contato em', $horas === null ? '—' : ($horas < 48 ? $fmtN($horas).' h' : $fmtN(round($horas / 24, 1)).' dias'), 'média entre o cadastro e a primeira conversa'],
                        ] as [$rotulo, $valor, $ajuda])
                            <div class="rounded border border-gray-200 p-3">
                                <p class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide">{{ $rotulo }}</p>
                                <p class="text-xl font-bold text-gray-900 mt-0.5 tabular-nums">{{ $valor }}</p>
                                <p class="text-[10px] text-gray-400 mt-0.5">{{ $ajuda }}</p>
                            </div>
                        @endforeach
                    </div>

                    @if($funil['descartaram'] > 0)
                        <p class="mt-3 text-[11px] text-gray-500">
                            {{ $fmtN($funil['descartaram']) }} pessoa(s) marcada(s) como sem interesse — fora da fila,
                            dentro do total.
                        </p>
                    @endif
                @endif
            </div>
        </div>

        {{-- ─────────────────────── Chegada x conversa, por dia ─────────────────────── --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Cadastros e conversas por dia</span>
                <span class="text-[10px] text-gray-400">
                    <span class="inline-block align-middle" style="width:10px; height:10px; background:#0b1f3a"></span> cadastros
                    <span class="inline-block align-middle ml-2" style="width:10px; height:10px; background:#15803d"></span> contatos registrados
                </span>
            </div>
            <div class="p-4 overflow-x-auto" data-serie-rolagem>
                {{-- Barras em CSS puro: o dado é de contagem diária e cabe numa faixa. Carregar
                     biblioteca de gráfico para vinte barras custa mais do que entrega. --}}
                <div class="flex items-end gap-1" style="min-width:{{ max(320, count($serie) * 18) }}px; height:140px">
                    @foreach($serie as $dia)
                        @php($rotuloDia = \Carbon\Carbon::parse($dia['dia'])->format('d/m'))
                        <div class="flex-1 flex flex-col items-center justify-end gap-0.5" style="min-width:12px"
                             title="{{ $rotuloDia }} — {{ $fmtN($dia['cadastros']) }} cadastro(s), {{ $fmtN($dia['contatos']) }} contato(s)">
                            <div class="w-full flex items-end justify-center gap-0.5" style="height:110px">
                                <div style="width:45%; height:{{ round($dia['cadastros'] / $picoSerie * 100) }}%; min-height:{{ $dia['cadastros'] > 0 ? '3px' : '0' }}; background:#0b1f3a"></div>
                                <div style="width:45%; height:{{ round($dia['contatos'] / $picoSerie * 100) }}%; min-height:{{ $dia['contatos'] > 0 ? '3px' : '0' }}; background:#15803d"></div>
                            </div>
                            <span class="text-[8px] text-gray-400" style="writing-mode:vertical-rl">{{ $rotuloDia }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- ─────────────────────────── Quebras ─────────────────────────── --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
            @foreach([['Por perfil declarado', $porPersona, 'Perfil'], ['Por origem do cadastro', $porOrigem, 'Origem']] as [$titulo, $linhas, $coluna])
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">{{ $titulo }}</span>
                    </div>
                    <table class="w-full text-[12px] tabela-cards">
                        <thead class="bg-white text-[10px] uppercase tracking-wide text-gray-400">
                            <tr>
                                <th class="text-left px-3 py-2">{{ $coluna }}</th>
                                <th class="text-right px-3 py-2">Cadastros</th>
                                <th class="text-right px-3 py-2">Contatados</th>
                                <th class="text-right px-3 py-2">Clientes</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                        @forelse($linhas as $linha)
                            <tr>
                                <td class="px-3 py-2 text-gray-700" data-label="{{ $coluna }}">{{ $linha['rotulo'] }}</td>
                                <td class="px-3 py-2 text-right tabular-nums text-gray-700" data-label="Cadastros">{{ $fmtN($linha['cadastros']) }}</td>
                                <td class="px-3 py-2 text-right tabular-nums text-gray-500" data-label="Contatados">{{ $fmtN($linha['contatados']) }}</td>
                                <td class="px-3 py-2 text-right tabular-nums text-gray-700" data-label="Clientes">{{ $fmtN($linha['converteram']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-6 text-center text-gray-400">Nada nesta janela.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            @endforeach
        </div>

        {{-- ─────────────────────────── Equipe ─────────────────────────── --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Quem registrou contato nesta janela</span>
            </div>
            <table class="w-full text-[12px] tabela-cards">
                <thead class="bg-white text-[10px] uppercase tracking-wide text-gray-400">
                    <tr>
                        <th class="text-left px-3 py-2">Pessoa</th>
                        <th class="text-right px-3 py-2">Registros</th>
                        <th class="text-right px-3 py-2">Pessoas alcançadas</th>
                        <th class="text-right px-3 py-2">Reuniões</th>
                        <th class="text-right px-3 py-2">Clientes</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                @forelse($equipe as $linha)
                    <tr>
                        <td class="px-3 py-2 text-gray-700" data-label="Pessoa">{{ $linha['autor'] }}</td>
                        <td class="px-3 py-2 text-right tabular-nums text-gray-700" data-label="Registros">{{ $fmtN($linha['registros']) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums text-gray-500" data-label="Pessoas alcançadas">{{ $fmtN($linha['pessoas']) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums text-gray-500" data-label="Reuniões">{{ $fmtN($linha['agendados']) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums text-gray-700" data-label="Clientes">{{ $fmtN($linha['convertidos']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-3 py-6 text-center text-gray-400">Nenhum contato registrado nesta janela.</td></tr>
                @endforelse
                </tbody>
            </table>
            <p class="px-4 py-2 text-[10px] text-gray-400 border-t border-gray-100">
                Contagem de trabalho, não de mérito: um lead falado três vezes conta três registros e uma
                pessoa alcançada. Atualizado em {{ HoraBr::agora('d/m/Y H:i') }}.
            </p>
        </div>
    </div>
</div>

<script>
    // No celular a faixa de dias não cabe e nasce mostrando o começo da janela — que é o passado.
    // Quem abre o gráfico quer ver ONTEM, então a rolagem começa no fim.
    (function () {
        document.querySelectorAll('[data-serie-rolagem]').forEach(function (caixa) {
            caixa.scrollLeft = caixa.scrollWidth;
        });
    })();
</script>
