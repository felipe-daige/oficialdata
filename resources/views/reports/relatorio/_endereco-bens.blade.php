@php
    $enderecoBem = \App\Services\Relatorios\LocalizacaoBensPdf::rotulo($bem);
    $imagensBem = data_get($bem, 'localizacao_pdf.imagens', []);
@endphp
<div class="endereco-bens">
<table class="endereco-composicao"><tr><td class="endereco-texto" style="width:{{ $imagensBem !== [] ? '52' : '100' }}%;">
    <p class="endereco-origem">{{ $bem['origem'] ?? 'Endereço identificado' }}</p>
    <h3>{{ $enderecoBem }}</h3>
    @if(!empty($titularBens))<p class="nota">{{ $titularBens['razao_social'] ?? 'Empresa vinculada' }} · CNPJ <x-documento-pdf :valor="$titularBens['cnpj'] ?? $titularBens['documento'] ?? null" /></p>@endif
    @if(!empty($bem['matricula']))<p class="nota">Matrícula {{ $bem['matricula'] }}@if(!empty($bem['cartorio'])) · {{ $bem['cartorio'] }}@endif</p>@endif
    @if(!empty($bem['identificador']))<p class="nota">{{ ($bem['tipo'] ?? '') === 'imovel_uniao' ? 'RIP' : 'Referência' }} · {{ $bem['identificador'] }}</p>@endif
    @if(!empty($bem['vinculo']))<p class="nota">{{ \App\Support\Bem::rotuloVinculo($bem['vinculo']) }}</p>@endif
    @if(data_get($bem, 'detalhes.area_ha'))<p class="nota">Área · {{ data_get($bem, 'detalhes.area_ha') }} ha</p>@endif
    @if(data_get($bem, 'detalhes.registro_situacao'))<p class="nota">Situação registral · {{ data_get($bem, 'detalhes.registro_situacao') }}</p>@endif
    <p class="endereco-fonte">{{ $formatarData($bem['consultado_em'] ?? null) }}</p>
    </td>
    @if($imagensBem !== [])
    <td style="width:48%;">
    <table class="imagens-bens">
        @foreach($imagensBem as $imagem)
        <tr><td>
            <img src="{{ $imagem['dados'] }}" alt="{{ $imagem['titulo'] }}">
            <p>Google · {{ $imagem['titulo'] }}@if(!empty($imagem['capturada_em'])) · {{ $imagem['capturada_em'] }}@endif</p>
        </td></tr>
        @endforeach
    </table>
    </td>
    @endif
    </tr></table>
</div>
