<section class="cfa-plano-conta" aria-label="Condições do seu plano">
    <div class="cfa-plano-linha">
        <strong>Seu plano · {{ \App\Support\Planos\NomePlano::de(auth()->user()->accountOwner()) }}</strong>
        <x-franquia-consumo variante="header" contexto="consultas" :usuario="auth()->user()->accountOwner()" />
    </div>
    <x-planos.regras-consultas :compacto="true" />
</section>
