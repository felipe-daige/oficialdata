@php
    // Agrupar somente a mesma procedência; o cabeçalho se repete nas páginas seguintes.
    $gruposBens = collect($listaBens)->groupBy(fn ($item, $indice) => $item['tipo'] === 'imovel_matriculado' && !\App\Services\Relatorios\LocalizacaoBensPdf::endereco($item)
        ? json_encode(array_map(fn ($campo) => $item[$campo] ?? '', ['tipo', 'cartorio', 'municipio', 'uf', 'origem', 'fonte', 'consultado_em']))
        : 'bem-'.$indice);
@endphp
@foreach($gruposBens as $grupoBens)
@php $primeiroBem = $grupoBens->first(); @endphp
@if(\App\Services\Relatorios\LocalizacaoBensPdf::endereco($primeiroBem))
    @foreach($grupoBens as $bem)
        @include('reports.relatorio._endereco-bens', ['bem' => $bem])
    @endforeach
@elseif($primeiroBem['tipo'] !== 'imovel_matriculado')
    @foreach($grupoBens as $bem)
        @include('reports.relatorio._bem-bens', ['bem' => $bem, 'titularBens' => $titularBens ?? null])
    @endforeach
@else
<table class="table matriculas">
    <thead>
        <tr><th colspan="3" class="grupo-registro">
            @if(!empty($titularBens))<p>{{ $titularBens['razao_social'] ?? 'Empresa vinculada' }} · CNPJ <x-documento-pdf :valor="$titularBens['cnpj'] ?? $titularBens['documento'] ?? null" /></p>@endif
            {{ trim((string) ($primeiroBem['cartorio'] ?? '')) ?: 'Cartório não informado' }}
            <p>{{ implode(' / ', array_filter([$primeiroBem['municipio'] ?? '', $primeiroBem['uf'] ?? ''])) }}</p>
            <p>{{ $primeiroBem['origem'] === 'Base própria OficialData' ? 'Acervo histórico' : (($primeiroBem['fonte'] ?? '') === 'pesquisa_previa_bens' ? 'Pesquisa em cartórios' : \App\Support\NomeFonte::de($primeiroBem['fonte'] ?? '')) }} · {{ $formatarData($primeiroBem['consultado_em'] ?? null) }}</p>
        </th></tr>
        <tr><th style="width:23%;">Matrícula</th><th style="width:42%;">Referência / vínculo</th><th style="width:35%;">Documentos · à parte</th></tr>
    </thead>
    <tbody>
    @foreach($grupoBens as $bem)
        @php
            $matriculaBem = trim((string) ($bem['matricula'] ?? ''));
            $cartorioBem = trim((string) ($bem['cartorio'] ?? ''));
            $referenciaBem = trim((string) ($bem['identificador'] ?? ''));
            $vinculoBem = \App\Support\Bem::rotuloVinculo($bem['vinculo'] ?? null);
            $vinculoAberto = in_array($bem['vinculo'] ?? null, [null, '', \App\Support\Bem::VINCULO_INDETERMINADO], true);
            $descricaoBem = trim((string) ($bem['descricao'] ?? ''));
            $normalizarDescricao = fn ($texto) => mb_strtolower(preg_replace('/\s+/u', ' ', trim($texto)));
            $descricaoRepetida = $normalizarDescricao($descricaoBem) === $normalizarDescricao('Matrícula '.$matriculaBem.($cartorioBem !== '' ? ' · '.$cartorioBem : ''));
        @endphp
        <tr>
            <td><strong>{{ $matriculaBem !== '' ? $matriculaBem : 'Não informada' }}</strong>
                @if($descricaoBem !== '' && !$descricaoRepetida)<div class="nota">{{ $descricaoBem }}</div>@endif
                @if(isset($bem['tambem_visto_em']))<div class="nota">Também visto em {{ $formatarData($bem['tambem_visto_em']) }} na base própria.</div>@endif
            </td>
            <td><span class="nota">{{ $referenciaBem !== $matriculaBem ? $referenciaBem : '—' }}</span>@if(!$vinculoAberto)<div class="nota">{{ $vinculoBem }}</div>@endif</td>
            <td>@if($matriculaBem !== '' && $vinculoAberto)
                @include('reports.relatorio._links-matricula')
            @else
                <span class="nota">{{ $matriculaBem === '' ? 'Matrícula não informada' : '—' }}</span>
            @endif</td>
        </tr>
    @endforeach
    </tbody>
</table>
@endif
@endforeach
