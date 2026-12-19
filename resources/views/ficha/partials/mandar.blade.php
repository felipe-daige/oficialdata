<div class="mat-movel">
    <button type="button" class="mat-enviar" data-mandar>Mandar para o cliente</button>
    @if ($c['pdf'] ?? null)<button type="button" class="mat-enviar" data-mat-pdf>PDF</button>@endif
</div>
<dialog id="mat-link" aria-labelledby="mat-titulo">
    <form action="{{ $link['acao'] }}" method="post">
        @csrf
        <button type="button" data-fechar aria-label="Fechar">×</button>
        <h2 id="mat-titulo">Mandar para o cliente</h2>
        <p>O cliente vai ver seu nome e poderá falar com você pelo WhatsApp.</p>
        <label>Nome<input name="nome" required maxlength="80" value="{{ $link['nome'] }}"></label>
        <label>WhatsApp com DDD<input name="whatsapp" type="tel" required value="{{ $link['whatsapp'] }}"></label>
        <button class="mat-enviar" type="submit">Criar link</button>
        <section hidden>
            <label>Link do cliente<input readonly value="{{ $link['url'] }}" data-endereco></label>
            <button type="button" data-copiar>Copiar link</button>
            <a target="_blank" rel="noopener noreferrer">Mandar no WhatsApp</a>
            <button type="button" data-desligar>Desligar link</button>
        </section>
        <p role="status"></p>
    </form>
</dialog>
