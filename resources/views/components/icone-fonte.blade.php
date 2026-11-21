@props([
    'chave' => '',
    'nome' => '',
    'px' => 36,
    'marcaInstitucional' => null,
])

{{-- Ícone da fonte, o MESMO do card do catálogo (`consulta/partials/_catalogo-fontes`): marca
     institucional local (`config/orgaos.php`) sobre a placa com sigla na cor da categoria. A placa
     fica atrás da imagem, então asset que não carrega ainda deixa a fonte identificável. --}}
@php
    $grupoPorFonte = once(function () {
        $mapa = [];
        foreach ((array) config('advocacia.grupos', []) as $g => $grupo) {
            foreach ((array) ($grupo['fontes'] ?? []) as $c) {
                $mapa[$c] ??= $g;
            }
        }

        return $mapa;
    });
    // Mesma resolução de `CatalogoFontesAvulsas::marcaOrgao()` — só config, sem montar o serviço por card.
    $cfgMarca = (array) config('orgaos.marcas.'.config("orgaos.por_fonte.{$chave}"), []);
    $marca = [
        'nome' => is_string($cfgMarca['nome'] ?? null) ? $cfgMarca['nome'] : null,
        'logo' => is_string($cfgMarca['logo'] ?? null) ? $cfgMarca['logo'] : null,
        'logo_fundo' => is_string($cfgMarca['logo_fundo'] ?? null) ? $cfgMarca['logo_fundo'] : null,
    ];
    if (\App\Support\RegistroImoveisApresentacao::fonte($chave)) {
        $marca = \App\Support\RegistroImoveisApresentacao::marca();
    }
    if (is_array($marcaInstitucional)) {
        $marca = array_replace($marca, $marcaInstitucional);
    }
    $cor = \App\Support\CorCategoria::de($grupoPorFonte[$chave] ?? null);
    $fundo = $marca['logo_fundo'] ?? '#ffffff';
@endphp
<span {{ $attributes->merge(['class' => 'relative inline-flex flex-shrink-0 items-center justify-center overflow-hidden border']) }}
      @if($marca['nome']) title="{{ $marca['nome'] }}" @endif aria-hidden="true"
      style="width: {{ $px }}px; height: {{ $px }}px; border-radius: {{ round($px * 0.22) }}px; --fonte-logo-fundo: {{ $marca['logo'] ? $fundo : $cor }}; background-color: var(--fonte-logo-fundo); border-color: {{ $marca['logo'] ? 'var(--ui-border-soft)' : 'rgba(0,0,0,0.22)' }}">
    <x-marca-fonte :chave="$chave" :nome="$nome" :cor="$cor" :px="$px" :raio="0"
                   style="position:absolute;inset:0;width:100%;height:100%" />
    @if($marca['logo'])
        <img src="{{ asset(\App\Support\LogoMiniatura::caminho($marca['logo'])) }}" alt="" loading="lazy" decoding="async" onerror="this.hidden=true"
             class="relative h-full w-full object-contain" style="z-index: 1; padding: {{ $px < 30 ? 1 : ($px < 40 ? 2 : 3) }}px; background-color: var(--fonte-logo-fundo)">
    @endif
</span>
