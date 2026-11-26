@php
    $pricing = app(\App\Services\PricingCatalogService::class);
    $fmtR = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $fmtN = fn ($v) => number_format((float) $v, 0, ',', '.');
    $fmtData = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d/m/Y') : '-';
    $fmtDataHora = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d/m/Y H:i') : '-';
    $fmtInputDataHora = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('Y-m-d\TH:i') : '';
    $quandoSessao = fn ($ts) => $ts ? \Carbon\Carbon::createFromTimestamp((int) $ts)->format('d/m/Y H:i') : '-';
    $fmtDoc = function ($v) {
        $d = preg_replace('/\D/', '', (string) $v);
        return strlen($d) === 14
            ? substr($d, 0, 2).'.'.substr($d, 2, 3).'.'.substr($d, 5, 3).'/'.substr($d, 8, 4).'-'.substr($d, 12, 2)
            : ($v ?: '-');
    };
    $statusLabel = [
        'approved' => 'Aprovado',
        'cancelled' => 'Cancelado',
        'concluido' => 'Concluído',
        'erro' => 'Erro',
        'finalizado' => 'Finalizado',
        'pending' => 'Pendente',
        'pendente' => 'Pendente',
        'processando' => 'Processando',
        'rejected' => 'Rejeitado',
        'refunded' => 'Estornado',
    ];
    $statusCor = fn ($s) => match ($s) {
        'approved', 'ativa', 'ativo', 'concluido', 'finalizado' => '#047857',
        'cancelled', 'erro', 'rejected' => '#b91c1c',
        'pending', 'pendente', 'processando' => '#b45309',
        'refunded' => '#7c3aed',
        default => '#374151',
    };
    $tipoLabel = [
        'consulta' => 'Consulta',
        'importacao_efd' => 'Importação EFD',
        'importacao_xml' => 'Importação XML',
        'credito' => 'Saldo adicionado',
        'pagamento' => 'Pagamento',
        'monitoramento' => 'Monitoramento',
    ];
    $tipoCor = [
        'consulta' => '#1d4ed8',
        'importacao_efd' => '#4338ca',
        'importacao_xml' => '#0f766e',
        'credito' => '#047857',
        'pagamento' => '#b45309',
        'monitoramento' => '#7c3aed',
    ];
    $detalheAdmin = $detalheAdmin ?? ['conta' => [], 'financeiro' => [], 'uso' => []];
    $conta = $detalheAdmin['conta'] ?? [];
    $financeiro = $detalheAdmin['financeiro'] ?? [];
    $uso = $detalheAdmin['uso'] ?? [];
    $nomeCompleto = trim(($usuario->name ?? '').' '.($usuario->sobrenome ?? '')) ?: 'Usuário #'.$usuario->id;
    $planoAtual = $assinatura->plano_nome ?? (($usuario->trial_used && $usuario->trial_expires_at && \Carbon\Carbon::parse($usuario->trial_expires_at)->isFuture()) ? 'Trial' : 'Gratuito');
    $assinaturaAtual = $assinaturaAtual ?? null;
    $ehEu = auth()->id() === $usuario->id;
    $podeImpersonar = ! $usuario->is_admin && ! $ehEu && ! $usuario->bloqueado_em;
    $motivoImpersonacaoBloqueada = $ehEu ? 'Não é possível impersonar a própria conta.' : ($usuario->is_admin ? 'Impersonação de admin é bloqueada.' : ($usuario->bloqueado_em ? 'Usuário bloqueado não pode ser impersonado.' : null));
    // Profissão = persona do cadastro, com o rótulo que a pessoa viu (painel do cadastro vence o config).
    $__opcoesCad = app(\App\Services\Cadastro\CadastroOpcoesService::class);
    $profissao = $usuario->persona
        ? (collect($__opcoesCad->personas())->pluck('label', 'slug')->get($usuario->persona)
            ?? config('cadastro.personas.'.$usuario->persona.'.label') ?? $usuario->persona)
        : null;
    // Último aceite de cada documento pela TRILHA (consent_logs), que é a prova; a coluna do users é o atalho.
    $ultimosAceites = \App\Models\ConsentLog::where('user_id', $usuario->id)->where('acao', \App\Models\ConsentLog::ACAO_ACEITE)
        ->whereIn('tipo', [\App\Models\ConsentLog::TIPO_TERMOS, \App\Models\ConsentLog::TIPO_PRIVACIDADE])
        ->orderByDesc('id')->get()->unique('tipo')->keyBy('tipo');
    $documentosLegais = [
        'termos' => ['Termos de Uso', $usuario->terms_version, (string) config('legal.terms_version')],
        'privacidade' => ['Política de Privacidade', $usuario->privacy_version, (string) config('legal.privacy_version')],
    ];
@endphp

<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8" data-admin-action-scope>
        <div class="mb-4 sm:mb-6">
            <a href="{{ route('app.admin.usuarios.index') }}" data-link class="text-sm text-gray-600 hover:text-gray-900 hover:underline">← Voltar para usuários</a>
            <div class="mt-2 flex flex-col lg:flex-row lg:items-start lg:justify-between gap-3">
                <div>
                    <h1 class="text-xl sm:text-2xl font-bold text-gray-900 break-words">{{ $nomeCompleto }}</h1>
                    <p class="text-sm text-gray-500 mt-0.5">
                        {{ $usuario->email }}{{ $usuario->telefone ? ' · '.$usuario->telefone : '' }} · {{ $usuario->empresa ?: 'sem empresa' }} · CNPJ {{ $fmtDoc($usuario->cnpj) }}
                    </p>
                    <p class="text-sm text-gray-700 mt-0.5" data-ficha-resumo>
                        <span data-ficha-profissao>{{ $profissao ?? 'Profissão não informada' }}</span>
                        · cadastro em {{ $fmtDataHora($usuario->created_at) }}
                        @foreach($documentosLegais as [$rotuloDoc, $aceita, $vigente])
                            · {{ $rotuloDoc === 'Termos de Uso' ? 'Termos' : 'Privacidade' }} {{ $aceita ? 'v'.$aceita : 'não aceita' }}@if($aceita && $aceita !== $vigente) <span class="font-semibold">(vigente v{{ $vigente }})</span>@endif
                        @endforeach
                    </p>
                </div>
                <div class="flex flex-col items-start lg:items-end gap-2">
                    <div class="flex flex-wrap gap-1.5 lg:justify-end">
                        @if($usuario->is_admin)
                            <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:#334155">Admin</span>
                        @endif
                        @if($usuario->bloqueado_em)
                            <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:#b91c1c">Bloqueado</span>
                        @else
                            <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:#047857">Acesso ativo</span>
                        @endif
                        @if($conta['lgpd_solicitada'] ?? false)
                            <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:#dc2626">LGPD</span>
                        @endif
                        @if($conta['tem_compra_confirmada'] ?? false)
                            <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:#047857">Compra confirmada</span>
                        @endif
                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:#374151">{{ $conta['trial_status'] ?? 'Sem trial' }}</span>
                        {{-- WhatsApp e suspeita (docs/plataforma/verificacao-celular.md). --}}
                        @if($usuario->telefone_verificado_em)
                            <span data-selo-whatsapp class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:#047857">WhatsApp confirmado</span>
                        @else
                            <span data-selo-whatsapp class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:#b45309">WhatsApp não confirmado</span>
                        @endif
                        @if($usuario->suspeita_em)
                            <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:#b91c1c" title="{{ $usuario->suspeita_motivo }}">Suspeita</span>
                        @endif
                    </div>
                    <a data-admin-button="primary" href="{{ route('app.admin.usuarios.edit', $usuario->id) }}" data-link class="admin-action w-full sm:w-auto inline-flex items-center justify-center text-sm" >Editar cadastro</a>
                </div>
            </div>
        </div>

        @if($errors->any())
            <div class="mb-4 rounded border p-3 text-sm" style="border-color:var(--ui-tint-red-border); background-color:var(--ui-tint-red-bg); color:var(--ui-tint-red-text)" role="alert">
                <p class="font-bold">A alteração não foi aplicada.</p>
                <ul class="mt-1 list-disc pl-5 space-y-0.5">
                    @foreach($errors->all() as $erro)
                        <li>{{ $erro }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @include('autenticado.admin.partials.nav', ['tab' => 'usuarios'])

        @if(session('status'))
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-green-text)">
                {{ session('status') }}
            </div>
        @endif

        @if(isset($errors) && $errors->any())
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-red-text)">
                {{ $errors->first() }}
            </div>
        @endif

        @if($assento->ehAssento())
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-green-text)">
                <span class="font-semibold">Assento{{ $assento->papel() ? ' ('.$assento->papel().')' : '' }} da conta de {{ $assento->rotuloDono() }}.</span>
                Não tem saldo próprio: consome o caixa do titular, hoje em {{ $fmtR($assento->caixaDono()) }}, {{ $assento->rotuloCota() }}.
                <a href="{{ route('app.admin.usuarios.show', $assento->donoId()) }}" data-link class="font-semibold underline" style="color:var(--ui-tint-action-text)">Abrir titular #{{ $assento->donoId() }}</a>
            </div>
        @endif

        @if($usuario->deletion_requested_at)
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-red-text)">
                Exclusão de conta solicitada em {{ $fmtData($usuario->deletion_requested_at) }} (LGPD).
            </div>
        @endif

        <div class="grid grid-cols-1 min-[380px]:grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
            @foreach([
                $assento->ehAssento()
                    ? ['Saldo da conta', $fmtR($assento->caixaDono()), 'caixa de '.$assento->rotuloDono(), '#0f766e']
                    : ['Saldo', $fmtR(($usuario->credits)), $fmtN($usuario->credits).' em saldo bruto', '#1d4ed8'],
                ['Total pago', $fmtR($financeiro['total_pago'] ?? $kpis['total_pago']), $fmtN($financeiro['compras_aprovadas'] ?? 0).' compra(s) aprovada(s)', '#047857'],
                $assento->ehAssento()
                    ? ['Consumo desta pessoa', $fmtR($assento->consumoComoAtor()), 'débitos que ela originou no caixa da conta', '#b45309']
                    : ['Consumo total', $fmtR((($financeiro['creditos_consumidos'] ?? $kpis['creditos_consumidos']))), 'débitos de saldo', '#b45309'],
                ['Plano', $planoAtual, $assinatura ? 'assinatura ativa' : 'sem assinatura ativa', '#334155'],
                ['Consultas', $fmtN($kpis['qtd_consultas']), $fmtN($uso['consultas_30d'] ?? 0).' nos últimos 30 dias', '#1d4ed8'],
                ['Importações', $fmtN($kpis['qtd_importacoes']), $fmtN($uso['importacoes_30d'] ?? 0).' nos últimos 30 dias', '#4338ca'],
                ['Participantes', $fmtN($uso['participantes_total'] ?? 0), $fmtN($uso['monitoramentos_ativos'] ?? 0).' monitorado(s)', '#0f766e'],
                ['Última sessão', $sessao ? $quandoSessao($sessao->last_activity) : '-', $sessao->ip_address ?? 'sem sessão registrada', '#334155'],
            ] as [$label, $valor, $sub, $cor])
                <div class="bg-white rounded border border-gray-300 border-l-4 p-3 min-w-0" style="border-left-color: {{ $cor }}">
                    <p class="text-sm font-semibold text-gray-600">{{ $label }}</p>
                    <p class="text-base font-bold text-gray-900 truncate">{{ $valor }}</p>
                    <p class="text-sm text-gray-500 mt-0.5 truncate">{{ $sub }}</p>
                </div>
            @endforeach
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
            <div class="xl:col-span-2 space-y-4">
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <h2 class="text-lg font-semibold text-gray-900">Conta e acesso</h2>
                    </div>
                    <dl class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-3 p-4 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">ID interno</dt><dd class="font-semibold text-gray-900 text-right">#{{ $usuario->id }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Criado em</dt><dd class="text-gray-900 text-right">{{ $fmtDataHora($usuario->created_at) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">WhatsApp</dt><dd class="text-gray-900 text-right tabular-nums">{{ \App\Support\TelefoneBr::formatar($usuario->telefone) ?: 'sem celular' }} · {{ $usuario->telefone_verificado_em ? 'confirmado em '.$fmtDataHora($usuario->telefone_verificado_em) : 'não confirmado' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Status de acesso</dt><dd class="text-gray-900 text-right">{{ $usuario->bloqueado_em ? 'Bloqueado desde '.$fmtDataHora($usuario->bloqueado_em) : 'Ativo' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Permissão</dt><dd class="text-gray-900 text-right">{{ $usuario->is_admin ? 'Administrador' : ($usuario->ehMarketing() ? 'Marketing' : 'Usuário comum') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Trial</dt><dd class="text-gray-900 text-right">{{ $conta['trial_status'] ?? '-' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Pedido de trial</dt><dd class="text-gray-900 text-right"><a href="/app/admin/qualificacoes?status=todos" data-link class="underline">{{ $conta['bonus_status'] ?? '-' }}</a></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Expiração do trial</dt><dd class="text-gray-900 text-right">{{ $fmtData($conta['trial_expira_em'] ?? null) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Última sessão</dt><dd class="text-gray-900 text-right">{{ $sessao ? $quandoSessao($sessao->last_activity) : '-' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">IP / navegador</dt><dd class="text-gray-900 text-right">{{ $sessao ? (($sessao->ip_address ?: '-').' · '.\Illuminate\Support\Str::limit($sessao->user_agent ?: 'sem user-agent', 42)) : '-' }}</dd></div>
                    </dl>
                </div>

                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                        <h2 class="text-lg font-semibold text-gray-900">Uso do produto</h2>
                        <span class="text-sm font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded">30 dias + total</span>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-gray-200">
                        <div class="p-4">
                            <p class="text-sm font-semibold text-gray-600">Consultas CNPJ</p>
                            <p class="text-lg font-bold text-gray-900">{{ $fmtN($kpis['qtd_consultas']) }}</p>
                            <p class="text-sm text-gray-500">{{ $fmtN($uso['consultas_30d'] ?? 0) }} nos últimos 30 dias</p>
                            <div class="mt-2 flex flex-wrap gap-1">
                                @forelse($uso['consultas_por_status'] ?? [] as $status => $total)
                                    <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:{{ $statusCor($status) }}">{{ $statusLabel[$status] ?? $status }} · {{ $fmtN($total) }}</span>
                                @empty
                                    <span class="text-sm text-gray-500">Sem consultas.</span>
                                @endforelse
                            </div>
                        </div>
                        <div class="p-4">
                            <p class="text-sm font-semibold text-gray-600">Documentos</p>
                            <p class="text-lg font-bold text-gray-900">{{ $fmtN(($uso['efd_notas'] ?? 0) + ($uso['xml_notas'] ?? 0)) }}</p>
                            <p class="text-sm text-gray-500">{{ $fmtN($uso['efd_notas'] ?? 0) }} EFD · {{ $fmtN($uso['xml_notas'] ?? 0) }} XML</p>
                            <div class="mt-2 flex flex-wrap gap-1">
                                @forelse($uso['importacoes_por_status'] ?? [] as $status => $total)
                                    <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:{{ $statusCor($status) }}">{{ $statusLabel[$status] ?? $status }} · {{ $fmtN($total) }}</span>
                                @empty
                                    <span class="text-sm text-gray-500">Sem importações.</span>
                                @endforelse
                            </div>
                        </div>
                        <div class="p-4">
                            <p class="text-sm font-semibold text-gray-600">Clearance DF-e</p>
                            <p class="text-lg font-bold text-gray-900">{{ $fmtN(array_sum($uso['clearance_por_status'] ?? [])) }}</p>
                            <p class="text-sm text-gray-500">{{ $fmtN($uso['clearance_30d'] ?? 0) }} nos últimos 30 dias</p>
                            <div class="mt-2 flex flex-wrap gap-1">
                                @forelse($uso['clearance_por_status'] ?? [] as $status => $total)
                                    <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:{{ $statusCor($status) }}">{{ $statusLabel[$status] ?? $status }} · {{ $fmtN($total) }}</span>
                                @empty
                                    <span class="text-sm text-gray-500">Sem verificações.</span>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <h2 class="text-lg font-semibold text-gray-900">Financeiro</h2>
                    </div>
                    <div class="grid grid-cols-1 lg:grid-cols-3 divide-y lg:divide-y-0 lg:divide-x divide-gray-200">
                        <div class="p-4">
                            <p class="text-sm font-semibold text-gray-600">Saldo atual</p>
                            @if($assento->ehAssento())
                                <p class="text-lg font-bold text-gray-900">{{ $fmtR($assento->caixaDono()) }}</p>
                                <p class="text-sm text-gray-500">Caixa do titular {{ $assento->rotuloDono() }}</p>
                            @else
                                <p class="text-lg font-bold text-gray-900">{{ $fmtR(($usuario->credits)) }}</p>
                                <p class="text-sm text-gray-500">Saldo disponível para uso</p>
                            @endif
                        </div>
                        <div class="p-4">
                            <p class="text-sm font-semibold text-gray-600">Pago aprovado</p>
                            <p class="text-lg font-bold text-gray-900">{{ $fmtR($financeiro['total_pago'] ?? 0) }}</p>
                            <p class="text-sm text-gray-500">Última compra: {{ ($financeiro['ultima_compra_em'] ?? null) ? $fmtData($financeiro['ultima_compra_em']) : '-' }}</p>
                        </div>
                        <div class="p-4">
                            <p class="text-sm font-semibold text-gray-600">Consumo</p>
                            @if($assento->ehAssento())
                                <p class="text-lg font-bold text-gray-900">{{ $fmtR($assento->consumoComoAtor()) }}</p>
                                <p class="text-sm text-gray-500">Débitos originados por esta pessoa</p>
                            @else
                                <p class="text-lg font-bold text-gray-900">{{ $fmtR((($financeiro['creditos_consumidos'] ?? 0))) }}</p>
                                <p class="text-sm text-gray-500">Débitos acumulados na conta</p>
                            @endif
                        </div>
                    </div>
                    <table class="w-full text-sm tabela-cards border-t border-gray-200">
                        <thead class="bg-gray-50 text-sm text-gray-500">
                            <tr>
                                <th class="text-left px-3 py-2.5">Data</th>
                                <th class="text-left px-3 py-2.5">Tipo</th>
                                <th class="text-right px-3 py-2.5">Movimento</th>
                                <th class="text-right px-3 py-2.5">Saldo após</th>
                                <th class="text-left px-3 py-2.5">Descrição</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                        @forelse($financeiro['movimentos_recentes'] ?? [] as $mov)
                            <tr>
                                <td class="px-3 py-2 text-sm text-gray-500" data-label="Data">{{ $fmtDataHora($mov->created_at) }}</td>
                                <td class="px-3 py-2" data-label="Tipo"><span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:#374151">{{ $mov->type }}</span></td>
                                <td class="px-3 py-2 text-right font-mono font-semibold" data-label="Movimento" style="color:{{ ((float) $mov->amount) >= 0 ? 'var(--ui-tint-green-text)' : 'var(--ui-tint-red-text)' }}">{{ ((float) $mov->amount) >= 0 ? '+' : '' }}{{ $fmtN($mov->amount) }}</td>
                                <td class="px-3 py-2 text-right font-mono text-gray-900" data-label="Saldo após">{{ $fmtN($mov->balance_after) }}</td>
                                <td class="px-3 py-2 text-sm text-gray-500" data-label="Descrição">{{ $mov->description ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-6 text-center text-gray-500 text-sm">Sem movimentos de saldo.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                        <h2 class="text-lg font-semibold text-gray-900">Atividade recente</h2>
                        {{-- A timeline resume o LOTE ("consulta de 3 CNPJs"); quando o cliente
                             pergunta qual fonte falhou e com que código, a resposta está na trilha. --}}
                        <a href="/app/admin/consultas?user={{ $usuario->id }}"
                           class="text-sm font-semibold text-gray-600 hover:text-gray-900 hover:underline">
                            Ver trilha de consultas →
                        </a>
                    </div>
                    <table class="w-full text-sm tabela-cards">
                        <tbody class="divide-y divide-gray-100">
                        @forelse($timeline as $ev)
                            <tr>
                                <td class="px-3 py-2 w-40 text-sm text-gray-500" data-label="Data">{{ $fmtDataHora($ev['data'] ?? null) }}</td>
                                <td class="px-3 py-2 w-36" data-label="Tipo"><span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:{{ $tipoCor[$ev['tipo']] ?? '#374151' }}">{{ $tipoLabel[$ev['tipo']] ?? $ev['tipo'] }}</span></td>
                                <td class="px-3 py-2 text-gray-800" data-label="Título">{{ $ev['titulo'] }}</td>
                                <td class="px-3 py-2 text-sm text-gray-500" data-label="Detalhe">{{ $ev['detalhe'] ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-6 text-center text-gray-500 text-sm">Sem atividade registrada.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="space-y-4">
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <h2 class="text-lg font-semibold text-gray-900">Ações administrativas</h2>
                    </div>
                    <div class="p-4 space-y-4">
                        <div class="border border-gray-200 rounded p-3">
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <div>
                                    <h2 class="text-lg font-semibold text-gray-600">Assinatura e plano</h2>
                                    <p class="text-sm text-gray-500">{{ $assinaturaAtual ? (($assinaturaAtual->plano_nome ?? 'Plano').' · '.$assinaturaAtual->status) : 'Sem assinatura local: cai no Gratuito.' }}</p>
                                </div>
                            </div>
                            <form
                                method="POST"
                                action="{{ route('app.admin.usuarios.assinatura', $usuario->id) }}"
                                class="space-y-2"
                                data-admin-action-form="plan"
                                data-admin-action-user-id="{{ $usuario->id }}"
                                data-admin-action-user-name="{{ $nomeCompleto }}"
                                data-admin-action-user-email="{{ $usuario->email }}"
                                data-admin-action-current-plan="{{ $planoAtual }}"
                            >
                                @csrf
                                <select name="subscription_plan_id" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                                    <option value="">Sem assinatura local (fallback Gratuito)</option>
                                    @foreach($planos as $pl)
                                        <option value="{{ $pl->id }}" @selected((string) old('subscription_plan_id', $assinaturaAtual->subscription_plan_id ?? '') === (string) $pl->id)>
                                            {{ $pl->nome }} ({{ $pl->codigo }})
                                        </option>
                                    @endforeach
                                </select>
                                <div class="grid grid-cols-1 min-[420px]:grid-cols-2 gap-2">
                                    <div>
                                        <label class="block text-sm text-gray-500 mb-1">Status</label>
                                        <select name="status" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                                            @foreach(\App\Services\Admin\AdminAcaoService::STATUS_ASSINATURA as $st)
                                                <option value="{{ $st }}" @selected(old('status', $assinaturaAtual->status ?? 'ativa') === $st)>{{ $st }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm text-gray-500 mb-1">Ciclo</label>
                                        <select name="ciclo" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                                            @foreach(['mensal', 'anual'] as $ciclo)
                                                <option value="{{ $ciclo }}" @selected(old('ciclo', $assinaturaAtual->ciclo ?? 'mensal') === $ciclo)>{{ $ciclo }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 min-[420px]:grid-cols-2 gap-2">
                                    <div>
                                        <label class="block text-sm text-gray-500 mb-1">Início</label>
                                        <input type="datetime-local" name="iniciada_em" value="{{ old('iniciada_em', $fmtInputDataHora($assinaturaAtual->iniciada_em ?? null)) }}" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                                    </div>
                                    <div>
                                        <label class="block text-sm text-gray-500 mb-1">Renova em</label>
                                        <input type="datetime-local" name="renova_em" value="{{ old('renova_em', $fmtInputDataHora($assinaturaAtual->renova_em ?? null)) }}" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 min-[420px]:grid-cols-2 gap-2">
                                    <div>
                                        <label class="block text-sm text-gray-500 mb-1">Próximo grant</label>
                                        <input type="datetime-local" name="proximo_grant_em" value="{{ old('proximo_grant_em', $fmtInputDataHora($assinaturaAtual->proximo_grant_em ?? null)) }}" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                                    </div>
                                    <div>
                                        <label class="block text-sm text-gray-500 mb-1">Último grant</label>
                                        <input type="datetime-local" name="ultimo_grant_em" value="{{ old('ultimo_grant_em', $fmtInputDataHora($assinaturaAtual->ultimo_grant_em ?? null)) }}" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                    <div>
                                        <label class="block text-sm text-gray-500 mb-1">Bucket</label>
                                        <input type="number" min="0" name="creditos_inclusos_saldo" value="{{ old('creditos_inclusos_saldo', $assinaturaAtual->creditos_inclusos_saldo ?? 0) }}" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                                    </div>
                                    <div>
                                        <label class="block text-sm text-gray-500 mb-1">Cap auto</label>
                                        <input type="number" min="0" name="limite_consumo_automatico" value="{{ old('limite_consumo_automatico', $assinaturaAtual->limite_consumo_automatico ?? '') }}" placeholder="default" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                                    </div>
                                    <div>
                                        <label class="block text-sm text-gray-500 mb-1">Assentos extra</label>
                                        <input type="number" min="0" name="assentos_extras" value="{{ old('assentos_extras', $assinaturaAtual->assentos_extras ?? 0) }}" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                                    </div>
                                </div>
                                @include('autenticado.admin.usuarios._acordo-personalizado', ['acordoPersonalizado' => $assinaturaAtual->acordo_personalizado ?? null])
                                <input type="text" name="motivo" placeholder="Motivo obrigatório" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" required>
                                <button data-admin-button="primary" type="submit" class="w-full text-sm" >Salvar assinatura/plano</button>
                                <p class="text-sm text-gray-500">Status diferente de <strong>ativa</strong> não libera entitlements pagos. Esta ação não sincroniza cobrança no Asaas.</p>
                            </form>
                        </div>

                        <div class="border border-gray-200 rounded p-3">
                            <h2 class="text-lg font-semibold text-gray-600">Trial manual</h2>
                            <p class="text-sm text-gray-500">Aprovação inicial: Pedidos de trial, sete dias do plano {{ \App\Support\TrialOferta::plano() }} após formulário, sem saldo. Aqui você gerencia um trial já aprovado; não é permitido conceder bônus.</p>
                            <form method="POST" action="{{ route('app.admin.usuarios.trial', $usuario->id) }}" class="space-y-2 mt-2" onsubmit="return confirm('Alterar os campos de trial deste usuário?');">
                                @csrf
                                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                                    <input type="hidden" name="trial_used" value="0">
                                    <input type="checkbox" name="trial_used" value="1" @checked(old('trial_used', $usuario->trial_used)) class="h-4 w-4 rounded border-gray-300">
                                    Trial usado/ativo
                                </label>
                                <div class="grid grid-cols-1 min-[420px]:grid-cols-2 gap-2">
                                    <div>
                                        <label class="block text-sm text-gray-500 mb-1">Início</label>
                                        <input type="datetime-local" name="trial_started_at" value="{{ old('trial_started_at', $fmtInputDataHora($usuario->trial_started_at)) }}" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                                    </div>
                                    <div>
                                        <label class="block text-sm text-gray-500 mb-1">Expira em</label>
                                        <input type="datetime-local" name="trial_expires_at" value="{{ old('trial_expires_at', $fmtInputDataHora($usuario->trial_expires_at)) }}" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                    <input type="number" min="0" step="0.01" name="trial_credits_granted" value="{{ old('trial_credits_granted', $usuario->trial_credits_granted) }}" title="Concedidos" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" placeholder="Concedidos">
                                    <input type="number" min="0" step="0.01" name="trial_credits_remaining" value="{{ old('trial_credits_remaining', $usuario->trial_credits_remaining) }}" title="Restantes" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" placeholder="Restantes">
                                    <input type="number" min="0" step="0.01" name="trial_credits_expired" value="{{ old('trial_credits_expired', $usuario->trial_credits_expired) }}" title="Expirados" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" placeholder="Expirados">
                                </div>
                                <input type="text" name="trial_source" value="{{ old('trial_source', $usuario->trial_source) }}" placeholder="Origem do trial" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                                <input type="text" name="motivo" placeholder="Motivo obrigatório" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" required>
                                <button data-admin-button="primary" class="w-full text-sm" >Salvar trial</button>
                            </form>
                        </div>

                        @if($assento->ehAssento())
                            <div class="rounded border border-gray-200 p-3 space-y-2" style="border-left-width:2px; border-left-color:var(--ui-tint-green-text)">
                                <p class="text-sm font-semibold text-gray-600">Ajuste de saldo</p>
                                <p class="text-sm text-gray-700">Este usuário é assento e não tem carteira própria, creditar aqui não daria saldo a ninguém.</p>
                                <p class="text-sm text-gray-500">O caixa é do titular {{ $assento->rotuloDono() }} ({{ $assento->donoEmail() }}), hoje em {{ $fmtR($assento->caixaDono()) }}.</p>
                                <a data-admin-button="primary" href="{{ route('app.admin.usuarios.show', $assento->donoId()) }}" data-link class="admin-action w-full inline-flex items-center justify-center text-sm hover:opacity-90" >Ajustar saldo do titular</a>
                            </div>
                        @else
                            <form
                                method="POST"
                                action="{{ route('app.admin.usuarios.creditar', $usuario->id) }}"
                                class="space-y-2"
                                data-credit-form
                                data-saldo="{{ $usuario->credits }}"
                                data-admin-action-form="credit"
                                data-admin-action-user-id="{{ $usuario->id }}"
                                data-admin-action-user-name="{{ $nomeCompleto }}"
                                data-admin-action-user-email="{{ $usuario->email }}"
                            >
                                @csrf
                                <div>
                                    <label class="block text-sm font-semibold text-gray-600 mb-1">Ajuste de saldo (R$)</label>
                                    <input type="number" step="0.01" name="valor" data-credit-input placeholder="ex.: 50,00 ou -20,00" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" required>
                                    <p class="text-sm mt-1.5 hidden" data-credit-preview></p>
                                    <p class="text-sm text-gray-500 mt-1">Valor negativo debita. A operação fica registrada na trilha administrativa.</p>
                                </div>
                                <input type="text" name="motivo" placeholder="Motivo obrigatório" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" required>
                                <button data-admin-button="primary" type="submit" class="w-full text-sm" >Aplicar ajuste</button>
                            </form>
                        @endif

                        {{-- Verificação de celular (docs/plataforma/verificacao-celular.md). Número repetido
                             em outra conta só AVISA: sócios e escritórios dividem número. --}}
                        @php
                            $telCanonico = \App\Support\TelefoneBr::canonico($usuario->telefone);
                            $mesmoNumero = strlen($telCanonico) >= 8
                                ? \App\Models\User::query()
                                    ->where('id', '!=', $usuario->id)
                                    ->whereNotNull('telefone_verificado_em')
                                    ->whereRaw("regexp_replace(telefone, '\\D', '', 'g') LIKE ?", ['%'.substr($telCanonico, -8)])
                                    ->get(['id', 'name', 'sobrenome', 'email', 'telefone'])
                                    ->filter(fn ($u) => \App\Support\TelefoneBr::canonico($u->telefone) === $telCanonico)
                                : collect();
                        @endphp
                        <div class="border-t border-gray-200 pt-4 space-y-3" data-verificacao-celular>
                            <div>
                                <p class="block text-sm font-semibold text-gray-600">Celular</p>
                                <p class="text-sm text-gray-700 mt-1 flex flex-wrap items-center gap-1.5">
                                    <span class="tabular-nums">{{ \App\Support\TelefoneBr::formatar($usuario->telefone) ?: 'sem número' }}</span>
                                    @if($usuario->telefone_verificado_em)
                                        <span class="px-1.5 py-0.5 rounded text-sm font-semibold text-white" style="background-color: #047857">Confirmado em {{ $usuario->telefone_verificado_em->timezone('America/Sao_Paulo')->format('d/m/Y') }}</span>
                                    @else
                                        <span class="px-1.5 py-0.5 rounded text-sm font-semibold text-white" style="background-color: #6b7280">Não confirmado</span>
                                    @endif
                                    @if($usuario->exige_celular_em)
                                        <span class="px-1.5 py-0.5 rounded text-sm font-semibold text-white" style="background-color: #1d4ed8">Exigido</span>
                                    @endif
                                </p>
                                @if($usuario->suspeita_em)
                                    <p class="text-sm mt-1.5 rounded border border-gray-300 border-l-4 p-2 text-gray-700" style="border-left-color: #b91c1c">
                                        <strong>Suspeita</strong> desde {{ $usuario->suspeita_em->timezone('America/Sao_Paulo')->format('d/m/Y') }}: {{ $usuario->suspeita_motivo }}
                                    </p>
                                @endif
                                @if($mesmoNumero->isNotEmpty())
                                    <p class="text-sm text-gray-700 mt-1.5">Também confirmado em:
                                        @foreach($mesmoNumero as $outro)
                                            <a href="{{ route('app.admin.usuarios.show', $outro->id) }}" data-link class="hover:underline" style="color: var(--ui-tint-action-text)">{{ trim($outro->name.' '.$outro->sobrenome) }} ({{ $outro->email }})</a>@if(! $loop->last), @endif
                                        @endforeach
                                    </p>
                                @endif
                            </div>

                            <form method="POST" action="{{ route('app.admin.usuarios.exigir-celular', $usuario->id) }}" class="space-y-2">
                                @csrf
                                <input type="text" name="motivo" placeholder="Motivo obrigatório" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" required>
                                <button data-admin-button="primary" class="w-full text-sm">{{ $usuario->exige_celular_em ? 'Dispensar confirmação de celular' : 'Exigir confirmação de celular' }}</button>
                            </form>

                            @unless($usuario->telefone_verificado_em)
                                <form method="POST" action="{{ route('app.admin.usuarios.confirmar-celular', $usuario->id) }}" class="space-y-2" onsubmit="return confirm('Confirmar o celular sem o código do WhatsApp?');">
                                    @csrf
                                    <input type="text" name="motivo" placeholder="Como foi confirmado (obrigatório)" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" required>
                                    <button data-admin-button="primary" class="w-full text-sm">Marcar celular como confirmado</button>
                                </form>
                            @endunless

                            <form method="POST" action="{{ route('app.admin.usuarios.suspeita', $usuario->id) }}" class="space-y-2" onsubmit="return confirm('Confirmar alteração da marca de suspeita?');">
                                @csrf
                                <input type="text" name="motivo" placeholder="Motivo obrigatório" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" required @disabled($ehEu)>
                                <button data-admin-button="danger" @disabled($ehEu) class="w-full text-sm disabled:opacity-40">{{ $usuario->suspeita_em ? 'Remover suspeita' : 'Marcar como suspeita' }}</button>
                                <p class="text-sm text-gray-500">Suspeita exige celular e e-mail confirmados antes de usar o sistema.</p>
                            </form>
                        </div>

                        <div class="border-t border-gray-200 pt-4 space-y-3">
                            <form method="POST" action="{{ route('app.admin.usuarios.bloquear', $usuario->id) }}" class="space-y-2" onsubmit="return confirm('Confirmar alteração do bloqueio de acesso?');">
                                @csrf
                                <label class="block text-sm font-semibold text-gray-600">Acesso</label>
                                <input type="text" name="motivo" placeholder="Motivo obrigatório" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" required @disabled($ehEu)>
                                <button data-admin-button="danger" @disabled($ehEu) class="w-full text-sm disabled:opacity-40" >{{ $usuario->bloqueado_em ? 'Desbloquear usuário' : 'Bloquear usuário' }}</button>
                                @if($ehEu)<p class="text-sm text-gray-500">Operador não pode bloquear a própria conta.</p>@endif
                            </form>

                            <form method="POST" action="{{ route('app.admin.usuarios.admin', $usuario->id) }}" class="space-y-2" onsubmit="return confirm('Confirmar alteração de permissão administrativa?');">
                                @csrf
                                <label class="block text-sm font-semibold text-gray-600">Permissão admin</label>
                                <input type="text" name="motivo" placeholder="Motivo obrigatório" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" required @disabled($ehEu)>
                                <button data-admin-button="primary" @disabled($ehEu) class="w-full text-sm disabled:opacity-40" >{{ $usuario->is_admin ? 'Remover admin' : 'Tornar admin' }}</button>
                                @if($ehEu)<p class="text-sm text-gray-500">Operador não pode rebaixar a própria conta.</p>@endif
                            </form>

                            @php
                                $ehMarketing = $usuario->ehMarketing();
                                $marketingBloqueado = $usuario->is_admin && ! $ehMarketing;
                            @endphp
                            <form method="POST" action="{{ route('app.admin.usuarios.marketing', $usuario->id) }}" class="space-y-2" onsubmit="return confirm('Confirmar alteração do perfil de marketing?');">
                                @csrf
                                <label class="block text-sm font-semibold text-gray-600">Perfil marketing</label>
                                <input type="text" name="motivo" placeholder="Motivo obrigatório" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" required @disabled($marketingBloqueado)>
                                <button data-admin-button="primary" @disabled($marketingBloqueado) class="w-full text-sm disabled:opacity-40" >{{ $ehMarketing ? 'Remover perfil marketing' : 'Definir como marketing' }}</button>
                                @if($marketingBloqueado)<p class="text-sm text-gray-500">Remova a permissão de admin antes: o admin já enxerga o painel de marketing.</p>@endif
                            </form>

                            @php
                                $apiLiberada = ($contaApi ?? null) && $contaApi->api_liberada_em;
                                $apiConfirma = $apiLiberada
                                    ? 'Retirar o acesso à API desta conta? Os tokens dela param de autenticar.'
                                    : 'Liberar o acesso à API pública para esta conta?';
                            @endphp
                            <form method="POST" action="{{ route('app.admin.usuarios.acesso-api', $usuario->id) }}" class="space-y-2" onsubmit="return confirm(@js($apiConfirma));">
                                @csrf
                                <label class="block text-sm font-semibold text-gray-600">Acesso à API</label>
                                <p class="text-sm text-gray-500">
                                    @if(! ($contaApi ?? null))
                                        Este usuário não é dono de uma conta, a liberação é da conta, não da pessoa.
                                    @elseif($apiLiberada)
                                        Liberado em {{ \App\Support\HoraBr::de($contaApi->api_liberada_em) }}. Retirar deixa os tokens dormentes, sem apagá-los.
                                    @elseif($contaApi->api_pedida_em)
                                        <strong>Pedido pelo cliente em {{ \App\Support\HoraBr::de($contaApi->api_pedida_em) }}</strong> (chat ou tela /app/apis). Liberar aqui atende o pedido; nada foi aberto automaticamente.
                                    @else
                                        Fechado. Desde 16/10/2026 a liberação é a única porta da API, com ela, a conta usa a API com ou sem plano; sem ela, o cliente recebe 403 sem cobrança.
                                    @endif
                                </p>
                                <input type="text" name="motivo" placeholder="Motivo obrigatório" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" required @disabled(! ($contaApi ?? null))>
                                <button data-admin-button="primary" @disabled(! ($contaApi ?? null)) class="w-full text-sm disabled:opacity-40" >{{ $apiLiberada ? 'Retirar acesso à API' : 'Liberar acesso à API' }}</button>
                            </form>

                            @php
                                $claraLiberada = ($contaApi ?? null) && $contaApi->assistente_liberado_em;
                                $claraConfirma = $claraLiberada
                                    ? 'Retirar a Clara desta conta? As conversas ficam guardadas, mas ninguém da conta conversa mais.'
                                    : 'Liberar a Clara para esta conta? Dono e membros passam a conversar com a IA, até 40 mensagens por dia cada.';
                            @endphp
                            <form method="POST" action="{{ route('app.admin.usuarios.acesso-assistente', $usuario->id) }}" class="space-y-2" onsubmit="return confirm(@js($claraConfirma));" data-acesso-assistente>
                                @csrf
                                <label class="block text-sm font-semibold text-gray-600">Clara (assistente IA)</label>
                                <p class="text-sm text-gray-500">
                                    @if(! ($contaApi ?? null))
                                        Este usuário não é dono de uma conta, a liberação é da conta, não da pessoa.
                                    @elseif($claraLiberada)
                                        Liberada em {{ \App\Support\HoraBr::de($contaApi->assistente_liberado_em) }}. Dono e membros conversam; o uso aparece em <a href="{{ route('app.admin.assistente.conversas', ['busca' => $usuario->email]) }}" data-link data-no-active class="underline">Conversas do assistente</a>.
                                    @else
                                        Fechada. Piloto antes da abertura geral: liberar aqui deixa dono e membros conversarem com a Clara.
                                    @endif
                                </p>
                                <input type="text" name="motivo" placeholder="Motivo obrigatório" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" required @disabled(! ($contaApi ?? null))>
                                <button data-admin-button="primary" @disabled(! ($contaApi ?? null)) class="w-full text-sm disabled:opacity-40" >{{ $claraLiberada ? 'Retirar a Clara' : 'Liberar a Clara' }}</button>
                            </form>

                            @php
                                // As caixas saem do EIXO (`fontes_liberacao_por_conta`), não de
                                // `fontes_sensiveis`: só faz sentido oferecer o que tem gate por
                                // conta. Fonte sensível de provedor com contrato já roda para
                                // todos — mostrar uma caixa que não destrava nada seria mentira.
                                $sensiveisDisponiveis = \App\Support\FonteSensivel::chavesDoEixo();
                                $sensiveisLiberadas = (array) (($contaApi ?? null)?->fontes_sensiveis_liberadas ?? []);
                            @endphp
                            <form method="POST" action="{{ route('app.admin.usuarios.fontes-sensiveis', $usuario->id) }}" class="space-y-2" onsubmit="return confirm('Confirmar as fontes sensíveis liberadas para esta conta? O que ficar desmarcado é revogado.');">
                                @csrf
                                <label class="block text-sm font-semibold text-gray-600">Fontes sensíveis</label>
                                <p class="text-sm text-gray-500">
                                    @if(! ($contaApi ?? null))
                                        Este usuário não é dono de uma conta, a liberação é da conta, não da pessoa.
                                    @else
                                        Dado pessoal de terceiro. O que ficar desmarcado é revogado no mesmo ato; membros da conta herdam.
                                    @endif
                                </p>
                                <div class="space-y-1 max-h-56 overflow-y-auto border border-gray-200 rounded p-2">
                                    @forelse($sensiveisDisponiveis as $chaveSensivel)
                                        @php $liberacao = $sensiveisLiberadas[$chaveSensivel] ?? null; @endphp
                                        <label class="flex items-start gap-2 text-sm text-gray-700">
                                            <input type="checkbox" name="fontes[]" value="{{ $chaveSensivel }}" class="mt-0.5" @checked($liberacao) @disabled(! ($contaApi ?? null))>
                                            <span>
                                                <span class="font-mono text-[12px]">{{ $chaveSensivel }}</span>
                                                @if($liberacao)
                                                    <span class="block text-[11px] text-gray-500">Liberada em {{ \App\Support\HoraBr::de($liberacao['em'] ?? null) }}</span>
                                                @endif
                                            </span>
                                        </label>
                                    @empty
                                        <p class="text-sm text-gray-500">Nenhuma fonte sensível ligada no ambiente.</p>
                                    @endforelse
                                </div>
                                <input type="text" name="motivo" placeholder="Motivo obrigatório (termo assinado, contrato, caso)" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" required @disabled(! ($contaApi ?? null))>
                                <button data-admin-button="primary" @disabled(! ($contaApi ?? null)) class="w-full text-sm disabled:opacity-40" >Salvar fontes sensíveis</button>
                            </form>

                            @if($podeImpersonar)
                                <form method="POST" action="{{ route('app.admin.usuarios.impersonar', $usuario->id) }}" class="space-y-2" onsubmit="return confirm('Entrar como este usuário em modo de leitura?');">
                                    @csrf
                                    <label class="block text-sm font-semibold text-gray-600">Impersonação</label>
                                    <input type="text" name="motivo" placeholder="Motivo obrigatório" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded" required>
                                    <button data-admin-button="primary" class="w-full text-sm" >Impersonar em leitura</button>
                                </form>
                            @else
                                <div class="border border-gray-200 rounded p-3">
                                    <p class="text-sm font-semibold text-gray-600">Impersonação</p>
                                    <p class="text-sm text-gray-500 mt-1">{{ $motivoImpersonacaoBloqueada ?: 'Indisponível para este usuário.' }}</p>
                                </div>
                            @endif
                        </div>

                        @include('autenticado.admin.usuarios._delete_zone', [
                            'deleteUsuario' => $usuario,
                            'deletePodeExcluir' => ! $ehEu && ! $usuario->is_admin && ! $usuario->anonimizado_em,
                        ])
                    </div>
                </div>

                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <h2 class="text-lg font-semibold text-gray-900">Perfil de cadastro</h2>
                    </div>
                    <dl class="p-4 space-y-3 text-sm" data-ficha-cadastro>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Profissão</dt><dd class="text-gray-900 text-right">{{ $profissao ?? '-' }}@if($usuario->persona_outro) <span class="text-gray-500">({{ $usuario->persona_outro }})</span>@endif</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Nome completo</dt><dd class="text-gray-900 text-right break-words">{{ $nomeCompleto }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">CPF</dt><dd class="text-gray-900 text-right">{{ $usuario->cpf ? \App\Support\Documento::formatar($usuario->cpf) : '-' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Telefone</dt><dd class="text-gray-900 text-right">{{ $usuario->telefone ?: '-' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500 shrink-0">E-mail</dt><dd class="text-gray-900 text-right min-w-0"><span class="break-all">{{ $usuario->email }}</span> <span class="block text-gray-500">{{ $usuario->email_verified_at ? 'confirmado em '.$fmtDataHora($usuario->email_verified_at) : 'não confirmado' }}</span></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Cadastro em</dt><dd class="text-gray-900 text-right">{{ $fmtDataHora($usuario->created_at) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Marketing</dt><dd class="text-gray-900 text-right">{{ $usuario->marketing_opt_in ? 'aceita'.($usuario->marketing_opt_in_at ? ' desde '.$fmtDataHora($usuario->marketing_opt_in_at) : '') : 'não aceita' }}</dd></div>
                        @foreach($documentosLegais as $tipoDoc => [$rotuloDoc, $aceita, $vigente])
                            @php $logAceite = $ultimosAceites->get($tipoDoc); @endphp
                            <div class="flex justify-between gap-3" data-ficha-doc="{{ $tipoDoc }}"><dt class="text-gray-500">{{ $rotuloDoc }}</dt>
                                <dd class="text-gray-900 text-right">
                                    {{ $aceita ? 'v'.$aceita : 'nunca aceitou' }}@if($logAceite) em {{ $fmtDataHora($logAceite->created_at) }}@endif
                                    <span class="block text-gray-500">{{ ! $aceita ? 'vigente v'.$vigente : ($aceita === $vigente ? 'em dia com a vigente' : 'vigente é v'.$vigente.': aceita de novo no próximo acesso') }}@if($logAceite?->ip) · IP {{ $logAceite->ip }}@endif</span>
                                </dd>
                            </div>
                        @endforeach
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Empresa</dt><dd class="text-gray-900 text-right">{{ $usuario->empresa ?: '-' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">CNPJ</dt><dd class="text-gray-900 text-right">{{ $fmtDoc($usuario->cnpj) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Cargo</dt><dd class="text-gray-900 text-right">{{ $usuario->cargo ?: '-' }}</dd></div>
                        @php
                            // Rótulos pelo serviço: com o vocabulário sobreposto no painel do cadastro,
                            // ler o config mostrava o slug cru de quem respondeu uma opção do admin.
                            $opcoesCadastro = app(\App\Services\Cadastro\CadastroOpcoesService::class);
                            $objetivosDaPersona = $opcoesCadastro->objetivos((string) $usuario->persona);
                        @endphp
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Faturamento anual</dt><dd class="text-gray-900 text-right">{{ $opcoesCadastro->faturamentos()[$usuario->faturamento_anual] ?? ($usuario->faturamento_anual ?: '-') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Consultas por mês</dt><dd class="text-gray-900 text-right">{{ $opcoesCadastro->volumes()[$usuario->volume_consultas_mes] ?? ($usuario->volume_consultas_mes ?: '-') }}</dd></div>
                        {{-- Objetivo do cadastro: o slug é o mesmo em mais de uma persona, então o rótulo
                             sai da lista da persona do titular e cai no slug cru se ele mudou de perfil. --}}
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Objetivo inicial</dt><dd class="text-gray-900 text-right">{{ $objetivosDaPersona[$usuario->objetivo_inicial]['label'] ?? ($usuario->objetivo_inicial ?: '-') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Como conheceu</dt><dd class="text-gray-900 text-right">{{ config('cadastro.origens.'.$usuario->origem_cadastro) ?? ($usuario->origem_cadastro ?: '-') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Campanha</dt><dd class="text-gray-900 text-right">{{ collect([($usuario->origem_utm ?? [])['utm_source'] ?? null, ($usuario->origem_utm ?? [])['utm_campaign'] ?? null])->filter()->implode(' · ') ?: '-' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">OAB</dt><dd class="text-gray-900 text-right">{{ $usuario->oab_numero ? $usuario->oab_numero.'/'.$usuario->oab_uf : '-' }}</dd></div>
                        {{-- LEGADO: só aparece para quem se cadastrou antes de 2026-08-16. --}}
                        @if($usuario->desafio_principal)
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Desafio principal</dt><dd class="text-gray-900 text-right">{{ config('cadastro.desafios.'.$usuario->desafio_principal, $usuario->desafio_principal) }}</dd></div>
                        @endif
                        @if($usuario->desafio_secundario)
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Desafio secundário</dt><dd class="text-gray-900 text-right">{{ config('cadastro.desafios.'.$usuario->desafio_secundario, $usuario->desafio_secundario) }}</dd></div>
                        @endif
                    </dl>
                </div>

                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <h2 class="text-lg font-semibold text-gray-900">Trilha administrativa</h2>
                    </div>
                    <table class="w-full text-sm tabela-cards">
                        <tbody class="divide-y divide-gray-100">
                        @forelse($trilhaAdmin as $log)
                            <tr>
                                <td class="px-3 py-2 text-sm text-gray-500" data-label="Data">{{ $fmtDataHora($log->created_at) }}</td>
                                <td class="px-3 py-2" data-label="Ação"><span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:#374151">{{ $log->acao }}</span></td>
                                <td class="px-3 py-2 text-sm text-gray-700" data-label="Motivo">{{ $log->motivo }} <span class="text-gray-500">· {{ $log->admin->name ?? '-' }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-6 text-center text-gray-500 text-sm">Sem ações administrativas.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @include('autenticado.admin.usuarios._action_confirm_modal', [
                'adminActionConfirmMode' => 'fixed',
                'adminActionConfirmId' => 'admin-user-action-confirm-'.$usuario->id,
            ])
        </div>
    </div>
</div>
<script src="/js/admin-usuarios-acoes.js?v={{ @filemtime(public_path('js/admin-usuarios-acoes.js')) ?: time() }}"></script>
