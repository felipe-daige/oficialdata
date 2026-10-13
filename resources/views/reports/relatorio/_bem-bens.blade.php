@php
    $matriculaBem = trim((string) ($bem['matricula'] ?? ''));
    $cartorioBem = trim((string) ($bem['cartorio'] ?? ''));
    $identificadorBem = trim((string) ($bem['identificador'] ?? ''));
    $tituloBem = $bem['tipo'] === 'imovel_matriculado' && $matriculaBem !== ''
        ? 'Matrícula nº '.$matriculaBem
        : \App\Support\Bem::rotuloTipo($bem['tipo']).($identificadorBem !== '' ? ' · '.$identificadorBem : '');
    $localidadeBem = implode(' / ', array_filter([$bem['municipio'] ?? '', $bem['uf'] ?? '']));
    $descricaoBem = trim((string) ($bem['descricao'] ?? ''));
    $normalizarDescricao = fn ($texto) => mb_strtolower(preg_replace('/\s+/u', ' ', trim($texto)));
    $descricaoRepetida = $descricaoBem !== '' && $matriculaBem !== ''
        && $normalizarDescricao($descricaoBem) === $normalizarDescricao('Matrícula '.$matriculaBem.($cartorioBem !== '' ? ' · '.$cartorioBem : ''));
    $vinculoBem = \App\Support\Bem::rotuloVinculo($bem['vinculo'] ?? null);
@endphp
<div class="bem-card">
    <h3>{{ $tituloBem }}</h3>
    @if($cartorioBem !== '')<p class="bem-cartorio">{{ $cartorioBem }}</p>@endif
    @if($descricaoBem !== '' && !$descricaoRepetida)<p>{{ $descricaoBem }}</p>@endif
    <table class="bem-dados"><tbody>
        @if($localidadeBem !== '')<tr><td class="campo">{{ empty($bem['municipio']) ? 'UF' : 'Localidade' }}</td><td>{{ $localidadeBem }}</td></tr>@endif
        @if($bem['tipo'] !== 'imovel_matriculado' && $matriculaBem !== '')<tr><td class="campo">Matrícula</td><td>{{ $matriculaBem }}</td></tr>@endif
        <tr><td class="campo">Vínculo com o consultado</td><td>{{ $vinculoBem === 'Vínculo não informado' ? 'Não informado pela fonte' : $vinculoBem }}</td></tr>
        @if($bem['tipo'] === 'imovel_rural')
        <tr><td class="campo">Área (ha)</td><td>{{ data_get($bem, 'detalhes.area_ha', 'Não informada') }}</td></tr>
        <tr><td class="campo">Situação registral</td><td>{{ data_get($bem, 'detalhes.registro_situacao', 'Não informada') }}</td></tr>
        <tr><td class="campo">Código da parcela</td><td>{{ data_get($bem, 'detalhes.codigo_parcela', $identificadorBem ?: 'Não informado') }}</td></tr>
        @endif
    </tbody></table>
    <div class="bem-procedencia">
        <p>{{ $bem['origem'] }} · {{ \App\Support\NomeFonte::de($bem['fonte'] ?? '') }}</p>
        <p>Consultado em {{ $formatarData($bem['consultado_em'] ?? null) }}</p>
        @if($bem['tipo'] === 'imovel_matriculado' && $identificadorBem !== '' && $identificadorBem !== $matriculaBem)<p>Referência da pesquisa: {{ $identificadorBem }}</p>@endif
        @if(isset($bem['tambem_visto_em']))<p>Também visto em {{ $formatarData($bem['tambem_visto_em']) }} na base própria.</p>@endif
    </div>
    @php
        $vinculoAberto = in_array($bem['vinculo'] ?? null, [null, '', \App\Support\Bem::VINCULO_INDETERMINADO], true);
    @endphp
    @if($bem['tipo'] === 'imovel_matriculado' && $matriculaBem !== '' && $vinculoAberto)
        @php
            $prefillMatricula = array_filter([
                'documento' => preg_replace('/\D/', '', (string) ($bem['documento'] ?? $pedido->documento ?? '')),
                'imovel_matricula' => $matriculaBem,
                'imovel_uf' => $bem['uf'] ?? null,
                'imovel_municipio' => $bem['municipio'] ?? null,
                'imovel_cartorio' => preg_match('/^\s*0*(\d+)\s*º/u', $cartorioBem, $numCartorio) === 1 ? $numCartorio[1] : null,
            ], fn ($v) => $v !== null && $v !== '');
            $urlVisualizacao = url('/app/consultas').'?'.http_build_query(['fonte' => 'registradores_matricula'] + $prefillMatricula);
            $urlInteiroTeor = url('/app/consultas').'?'.http_build_query(['fonte' => 'registradores_certidao'] + $prefillMatricula);
        @endphp
        <div class="bem-acao">
            <p><strong>Descobrir o vínculo:</strong> emitir a <a href="{{ $urlVisualizacao }}">visualização da matrícula</a> ou a <a href="{{ $urlInteiroTeor }}">certidão de inteiro teor</a></p>
            <p>Acesse: <a href="{{ url('/app/consultas') }}">{{ url('/app/consultas') }}</a></p>
        </div>
    @endif
    @if($bem['origem'] === 'Base própria OficialData' || isset($bem['tambem_visto_em']))<p class="aviso-patrimonial">{{ $avisoBasePropria }}</p>@endif
</div>
