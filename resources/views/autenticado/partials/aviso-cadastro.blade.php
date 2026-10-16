@php($pendenciasCadastro = \App\Support\PendenciasCadastro::doAtor())
<div class="aviso-cadastro" data-aviso-cadastro @if($pendenciasCadastro === []) hidden @endif role="status">
    <div class="aviso-cadastro__texto">
        <strong>Complete seu cadastro</strong>
        <span>Preencha ou corrija: <span data-cadastro-campos>{{ implode(', ', $pendenciasCadastro) }}</span>.</span>
    </div>
    <a href="{{ route('app.perfil', ['completar' => 1]) }}" @if($espacoApi ?? false) target="_blank" rel="noopener" @endif data-link data-no-active class="aviso-cadastro__botao">Completar dados <span aria-hidden="true">→</span></a>
</div>
