@php
    $P = \App\Services\Rpa\PainelSessoes::class;
    $cores = ['ok' => '#047857', 'problema' => '#b91c1c', 'sem_sinal' => '#6b7280', 'nao_vigiado' => '#6b7280', 'experimental' => '#b45309'];
    $rotulos = ['ok' => 'ok', 'problema' => 'precisa de ação', 'sem_sinal' => 'sem sinal', 'nao_vigiado' => 'não vigiado', 'experimental' => 'experimental'];
    $modos = ['cookie_http' => 'cookie por HTTP', 'aba_fixa' => 'aba fixa no Chrome', 'encadeado_govbr' => 'encadeado pelo gov.br', 'atendente' => 'atendente', 'sem_navegador' => 'sem navegador'];
@endphp
<style>
    .sessoes-passo code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .875em; overflow-wrap: anywhere; }
</style>
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>
            <h1 class="sr-only" data-admin-title>Admin — Sessões e logins</h1>
<x-admin.ajuda>
Sessões logadas, keep-alives e atendentes do RPA num lugar só. "Caiu" é o último sinal bom; "detectado"
                é quando o vigia percebeu. Só leitura: o religador do host sobe sozinho os atendentes que podem voltar sem humano.
</x-admin.ajuda>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'sessoes'])

        <section class="mb-6">
            <h2 class="text-base font-bold text-gray-900 mb-2">Precisa de você agora</h2>
            @forelse($acoes as $a)
                <div class="bg-white border border-gray-300 border-l-4 rounded p-4 mb-3" style="border-left-color:#b91c1c">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h3 class="text-sm font-bold text-gray-900">{{ $a['nome'] }}</h3>
                        <span class="text-sm text-gray-500">caiu {{ $P::hora($a['caiu_em']) }} · detectado {{ $P::hora($a['detectado_em']) }}</span>
                    </div>
                    <p class="text-sm text-gray-700 mt-1">{{ implode(', ', $a['alvos']) }}</p>
                    @if($a['fontes_fora'] !== [])
                        <p class="text-sm font-semibold mt-1" style="color:#b91c1c">Fora da venda: {{ implode(', ', array_column($a['fontes_fora'], 'chave')) }}</p>
                    @endif
                    <p class="text-sm text-gray-900 mt-2 sessoes-passo"><strong>O que fazer:</strong> {!! $P::passoHtml($a['passo']) !!}</p>
                </div>
            @empty
                <div class="bg-white border border-gray-300 border-l-4 rounded p-3 text-sm text-gray-700" style="border-left-color:#047857">Nada pendente.</div>
            @endforelse
        </section>

        <section class="mb-6">
            <h2 class="text-base font-bold text-gray-900 mb-2">Sessões</h2>
            <div class="grid gap-4 lg:grid-cols-2">
                @foreach($sessoes as $s)
                    @php $cor = $cores[$s['estado']]; @endphp
                    <div class="bg-white border border-gray-300 border-t-4 rounded p-4 flex flex-col gap-3" style="border-top-color:{{ $cor }}">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <h3 class="text-sm font-bold text-gray-900">{{ $s['nome'] }}</h3>
                                <p class="text-sm text-gray-500 mt-0.5">{{ $s['conta'] }} · {{ $modos[$s['modo']] ?? $s['modo'] }}</p>
                            </div>
                            <span class="text-xs font-semibold rounded px-2 py-0.5 whitespace-nowrap" style="background-color:{{ $cor }};color:#ffffff">{{ $rotulos[$s['estado']] }}</span>
                        </div>

                        <dl class="grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                            <dt class="text-gray-500">Mantém</dt>
                            <dd class="text-gray-900 sessoes-passo">{!! $P::passoHtml($s['mantem']) !!}</dd>
                            @if($s['teto'])
                                <dt class="text-gray-500">Teto</dt>
                                <dd class="text-gray-900">{{ $s['teto'] }}</dd>
                            @endif
                            @if($s['chrome'])
                                <dt class="text-gray-500">Chrome</dt>
                                <dd class="text-gray-900">
                                    {{ $s['chrome']['rotulo'] }}
                                    <span class="block text-gray-500">{{ $s['chrome']['vivo'] ? 'vivo no display '.($s['chrome']['vivo']['display'] ?? '?') : 'não encontrado no inventário' }}</span>
                                </dd>
                            @endif
                            @if($s['fontes'] !== [])
                                <dt class="text-gray-500">Fontes à venda</dt>
                                <dd class="text-gray-900">
                                    @foreach($s['fontes'] as $f)
                                        <span class="block">{{ $f['chave'] }} <span style="color:{{ $f['status'] === 'fora' ? '#b91c1c' : '#047857' }}">{{ $f['status'] }}</span></span>
                                    @endforeach
                                </dd>
                            @endif
                            @if($s['ultima_queda'])
                                <dt class="text-gray-500">Última queda</dt>
                                <dd class="text-gray-900">{{ $P::hora($s['ultima_queda']['desde'] ?? null) }} → {{ $P::hora($s['ultima_queda']['ate'] ?? null) }}
                                    <span class="block text-gray-500">{{ $s['ultima_queda']['minutos'] !== null ? $s['ultima_queda']['minutos'].' min · ' : '' }}{{ $s['ultima_queda']['motivo'] }}</span></dd>
                            @endif
                        </dl>

                        @if($s['sinais'] !== [])
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead>
                                        <tr class="text-left text-gray-500">
                                            <th class="py-1 pr-3 font-normal">Sinal</th>
                                            <th class="py-1 pr-3 font-normal">Estado</th>
                                            <th class="py-1 font-normal whitespace-nowrap">Último sinal bom</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($s['sinais'] as $sinal)
                                            <tr class="border-t border-gray-300">
                                                <td class="py-1 pr-3 text-gray-900">{{ $sinal['nome'] }}</td>
                                                <td class="py-1 pr-3" style="color:{{ $sinal['motivo'] ? '#b91c1c' : ($sinal['estado'] ? '#047857' : '#6b7280') }}">
                                                    {{ $sinal['motivo'] ?? ($sinal['estado'] ? strtolower($sinal['estado']) : 'sem sinal') }}
                                                </td>
                                                <td class="py-1 text-gray-700 whitespace-nowrap">{{ $P::hora($sinal['vivo_em']) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        <section class="mb-6">
            <h2 class="text-base font-bold text-gray-900 mb-2">Chromes no rpa-1</h2>
            @if($inventario['atrasado'])
                <div class="bg-white border border-gray-300 border-l-4 rounded p-3 mb-3 text-sm text-gray-700 sessoes-passo" style="border-left-color:#b45309">
                    Inventário atrasado (último: {{ $P::hora($inventario['gerado_em']) }}). Isso não prova Chrome morto: confira o timer no host com <code>systemctl status rpa-religador.timer</code>.
                </div>
            @else
                <p class="text-sm text-gray-500 mb-2">Inventário de {{ $P::hora($inventario['gerado_em']) }}.</p>
            @endif
            @if($chromes !== [])
                <div class="bg-white border border-gray-300 rounded p-4 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-500">
                                <th class="py-1 pr-3 font-normal">Chrome</th>
                                <th class="py-1 pr-3 font-normal">Display</th>
                                <th class="py-1 pr-3 font-normal whitespace-nowrap">No ar desde</th>
                                <th class="py-1 pr-3 font-normal">Memória</th>
                                <th class="py-1 pr-3 font-normal">CPU</th>
                                <th class="py-1 pr-3 font-normal">CDP</th>
                                <th class="py-1 font-normal">Abas</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($chromes as $c)
                                <tr class="border-t border-gray-300">
                                    <td class="py-1 pr-3 text-gray-900">{{ $c['catalogo']['rotulo'] ?? basename(dirname($c['perfil'])) }}
                                        @if($c['catalogo'])<span class="block text-gray-500">{{ $c['catalogo']['conta'] }}</span>@endif</td>
                                    <td class="py-1 pr-3 text-gray-900">{{ $c['display'] ?? '—' }}</td>
                                    <td class="py-1 pr-3 text-gray-700 whitespace-nowrap">{{ $P::hora($c['desde'] ?? null) }}</td>
                                    <td class="py-1 pr-3 text-gray-700 whitespace-nowrap">{{ $c['memoria_mb'] ?? '—' }} MB</td>
                                    <td class="py-1 pr-3 text-gray-700">{{ $c['cpu_pct'] ?? '—' }}%</td>
                                    <td class="py-1 pr-3 text-gray-700">{{ $c['cdp'] === 'porta_dinamica' ? 'porta '.($c['porta'] ?? '?') : 'consentido (Permitir)' }}
                                        @unless($c['porta_escutando'])<span class="block" style="color:#b91c1c">porta fechada</span>@endunless</td>
                                    <td class="py-1 text-gray-700">{{ $c['abas'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="text-sm text-gray-500 mt-2">
                        @forelse($vnc as $v)
                            VNC aberto no display {{ $v['display'] }}, porta {{ $v['porta'] }} ({{ $v['escuta'] }}) desde {{ $P::hora($v['desde'] ?? null) }}.
                        @empty
                            Nenhum VNC aberto.
                        @endforelse
                    </p>
                </div>
            @endif
        </section>

        <section class="mb-6">
            <h2 class="text-base font-bold text-gray-900 mb-2">Religador do host</h2>
            <div class="bg-white border border-gray-300 rounded p-4 text-sm">
                @if($religador)
                    <p class="text-gray-500 mb-2">Último ciclo {{ $P::hora($religador['ts']) }} · a cada 2 min · log em <code>/var/log/rpa-religador.log</code></p>
                    <dl class="grid grid-cols-2 gap-x-3 gap-y-2">
                        @foreach($religador['atendentes'] as $nome => $r)
                            <dt class="text-gray-500">{{ $nome }}</dt>
                            <dd class="text-gray-900">{{ $r['decisao'] ?? '?' }}
                                <span class="block text-gray-500">última tentativa {{ $P::hora($r['ultima_tentativa'] ?? null) }}</span></dd>
                        @endforeach
                    </dl>
                @else
                    <p class="text-gray-700">Religador sem batimento. Confira o timer <code>rpa-religador.timer</code> no host.</p>
                @endif
            </div>
        </section>

        <p class="text-sm text-gray-500">Runbook de restart e recuperação: <code>docs/plataforma/rpa/sessoes-logadas.md</code>, seção Runbook.</p>
    </div>
</div>
