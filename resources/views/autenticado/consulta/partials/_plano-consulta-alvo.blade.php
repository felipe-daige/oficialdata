<section class="cfa-plano-conta" aria-label="Condições do seu plano">
    <div class="cfa-plano-linha">
        @php $nomePlano = \App\Support\Planos\NomePlano::de(auth()->user()->accountOwner()); @endphp
        <strong>{{ str_starts_with($nomePlano, 'Plano ') ? $nomePlano : 'Plano '.$nomePlano }}</strong>
        <x-franquia-consumo variante="header" contexto="consultas" :usuario="auth()->user()->accountOwner()" />
    </div>
    <x-planos.regras-consultas :compacto="true" />
</section>
