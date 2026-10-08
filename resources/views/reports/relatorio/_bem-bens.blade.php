<div class="box" style="page-break-inside:avoid">
    <strong>{{ \App\Support\Bem::rotuloTipo($bem['tipo']) }} · {{ $bem['identificador'] ?? 'Identificador não informado' }}</strong>
    <p><span style="background-color:#e8eef5;color:#17375e;padding:3px">{{ $bem['origem'] }}</span> · {{ \App\Support\NomeFonte::de($bem['fonte'] ?? '') }} · visto em {{ $formatarData($bem['consultado_em'] ?? null) }}</p>
    <p>{{ $bem['municipio'] ?? '' }}/{{ $bem['uf'] ?? '' }} · Cartório: {{ $bem['cartorio'] ?? 'não informado' }} · Matrícula: {{ $bem['matricula'] ?? 'não informada' }}</p>
    @if(isset($bem['descricao']))<p>{{ $bem['descricao'] }}</p>@endif
    @if(($bem['tipo'] ?? '') === 'imovel_rural')<p>Área (ha): {{ data_get($bem, 'detalhes.area_ha', 'não informada') }} · Situação registral: {{ data_get($bem, 'detalhes.registro_situacao', 'não informada') }} · Código da parcela: {{ data_get($bem, 'detalhes.codigo_parcela', $bem['identificador'] ?? 'não informado') }}</p>@endif
    @if(isset($bem['vinculo']))<p>Vínculo: {{ \App\Support\Bem::rotuloVinculo($bem['vinculo']) }}.</p>@endif
    @if(isset($bem['tambem_visto_em']))<p>Também visto em {{ $formatarData($bem['tambem_visto_em']) }} na base própria.</p>@endif
    @if($bem['origem'] === 'Base própria OficialData' || isset($bem['tambem_visto_em']))<p>{{ $avisoBasePropria }}</p>@endif
</div>
