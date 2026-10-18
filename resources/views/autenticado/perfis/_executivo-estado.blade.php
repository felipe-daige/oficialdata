@php
    $alertasExecutivo = collect($perfilCnpj['alertas'] ?? []);
    $dataExecutivo = $perfilCnpj['ultima_consulta']?->consultado_em ?? null;
    $consultadoExecutivo = $executivo['contagens']['todas'] > 0 || $dataExecutivo !== null;
    $estadoExecutivo = !$consultadoExecutivo ? 'nunca_consultado' : ($alertasExecutivo->isNotEmpty() ? 'com_pendencia' : ($executivo['tem_avaliacao'] ? 'sem_pendencia' : 'sem_avaliacao'));
    $scoreExecutivo = ($perfilCnpj['score_classificacao'] ?? '') === 'inconclusivo' ? null : ($perfilCnpj['score_total'] ?? null);
@endphp
<section class="pe-carte pe-resume" data-perfil-manchete data-perfil-manchete-estado="{{ $estadoExecutivo }}" aria-label="Resumo do perfil">
    <div class="pe-resume-titre">
        <x-perfil.icone :nome="$estadoExecutivo === 'sem_pendencia' ? 'check' : 'alerta'" />
        <div>
            <h2>{{ !$consultadoExecutivo ? 'Nunca consultado' : ($alertasExecutivo->count() ? $alertasExecutivo->count().' '.($alertasExecutivo->count() === 1 ? 'ponto de atenção' : 'pontos de atenção') : ($executivo['tem_avaliacao'] ? 'Nenhuma pendência' : 'Consultas disponíveis')) }}</h2>
            <p>{{ $consultadoExecutivo ? 'Nas fontes consultadas' : 'Nenhuma fonte consultada para este cadastro' }}@if($dataExecutivo)<span> · Atualizado em {{ \App\Support\HoraBr::de($dataExecutivo, 'd/m/Y') }}</span>@endif</p>
        </div>
    </div>
    <div class="pe-alertes">
        @forelse($alertasExecutivo->take(2) as $alerta)
            <div class="pe-alerte"><x-perfil.icone nome="alerta" /><div><strong>{{ $alerta['titulo'] ?? 'Ponto de atenção' }}</strong>@if(!empty($alerta['descricao'] ?? $alerta['mensagem'] ?? null))<p>{{ \Illuminate\Support\Str::limit($alerta['descricao'] ?? $alerta['mensagem'], 110) }}</p>@endif</div></div>
        @empty
            <p>{{ !$consultadoExecutivo ? 'Faça uma consulta para conhecer a situação deste cadastro.' : ($executivo['tem_avaliacao'] ? 'A situação se refere às fontes e datas consultadas.' : 'Veja os retornos por fonte. Ainda não há avaliação conclusiva de regularidade.') }}</p>
        @endforelse
        @if($alertasExecutivo->count() > 2)<a class="pe-lien" href="{{ $executivo['base'] }}?secao=cadastro#perfil-alertas" data-link>Ver os {{ $alertasExecutivo->count() }} pontos de atenção <x-perfil.icone nome="seta" /></a>@endif
        @unless($consultadoExecutivo)<a href="/app/consultas" class="pe-lien" data-link>Consultar agora <x-perfil.icone nome="seta" /></a>@endunless
    </div>
    <div class="pe-score">
        <span>{{ ($perfilCnpj['is_cpf'] ?? false) ? 'Risco de crédito' : 'Score de risco' }}</span>
        <a href="{{ $executivo['base'] }}?secao=cadastro#perfil-score" data-link aria-label="Ver composição do score"><strong>{{ $scoreExecutivo ?? '—' }}</strong>@if($scoreExecutivo !== null)<small> / 100</small>@endif</a>
        <p>{{ $scoreExecutivo !== null ? 'Menor pontuação, menor risco.' : 'Ainda não avaliado.' }}</p>
    </div>
</section>
