{{-- Abrir / Baixar / Excluir de um material comercial (PDF ou vídeo). Sem `data-link`: a resposta é o arquivo. --}}
@php($q = urlencode($arquivo['caminho']))
<div class="mat-acoes">
    <a class="mat-btn" href="/app/marketing/materiais/abrir?arquivo={{ $q }}" target="_blank" rel="noopener">Abrir</a>
    <a class="mat-btn mat-btn--primario" href="/app/marketing/materiais/baixar?arquivo={{ $q }}">Baixar</a>
    @if($podeExcluir && ($excluivel ?? true))
        <details class="mat-excluir">
            <summary class="mat-btn mat-btn--perigo">Excluir</summary>
            <form method="POST" action="/app/marketing/materiais?arquivo={{ $q }}" class="mat-confirma">
                @csrf
                @method('DELETE')
                <span>Excluir este arquivo do servidor? Não tem volta.</span>
                <button type="submit" class="mat-btn mat-btn--perigo">Confirmar exclusão</button>
            </form>
        </details>
    @endif
</div>
