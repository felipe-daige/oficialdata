@php
    $donoPlano = auth()->user()->accountOwner();
    $nomePlano = $planoNome ?? \App\Support\Planos\NomePlano::de($donoPlano);
    // Rótulo de acordo que já começa com "Plano" não ganha o prefixo duas vezes.
    $nomePlano = str_starts_with($nomePlano, 'Plano ') ? $nomePlano : 'Plano '.$nomePlano;
@endphp
<div class="topbar__plano-resumo" data-topbar-plano-resumo data-cadastro-pendencias="{{ json_encode(\App\Support\PendenciasCadastro::doAtor()) }}" data-url="{{ route('app.conta.resumo-plano') }}" aria-label="Seu plano">
    <span class="topbar__plano-nome">{{ $nomePlano }}</span>
    <x-franquia-consumo variante="header" :usuario="$donoPlano" />
</div>
