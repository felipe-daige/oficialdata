{{--
    Campo de PDF: a área inteira é o botão (clicar, teclado ou soltar o arquivo). Estados em `data-estado` (vazio,
    enviando, pronto, erro), trocados pelo js/ficha-campo-pdf.js, que sobe o arquivo e guarda o código que volta.
    `$rotulo`, `$url` e `$chave` (o nome do código na resposta), `$codigo` e `$nome` (campos do formulário), `$dica`.
--}}
@php($limiteMb = \App\Support\Onr\AnexosOnr::LIMITE_ARQUIVO_MB)
<div class="a-pdf" data-campo-pdf data-estado="vazio" data-url="{{ $url }}" data-chave="{{ $chave }}" data-limite-mb="{{ $limiteMb }}">
    <p class="a-pdf__rotulo" aria-hidden="true">{{ $rotulo }}</p>
    <label class="a-pdf__area">
        <input type="file" accept="application/pdf,.pdf" aria-label="{{ $rotulo }}" required>
        <span class="a-pdf__icone" aria-hidden="true">
            <span data-quando="vazio">@include('ficha.partials.icone', ['nome' => 'subir'])</span>
            <span data-quando="enviando"><x-arquivo-andamento :tamanho="34" /></span>
            <span data-quando="pronto">@include('ficha.partials.icone', ['nome' => 'certo'])</span>
        </span>
        <span class="a-pdf__texto"><strong data-pdf-titulo>Escolher o PDF</strong><span data-pdf-detalhe><span class="a-pdf__soltar">ou solte o arquivo aqui, </span>até {{ $limiteMb }} MB</span></span>
        <span class="a-pdf__trocar" aria-hidden="true">Trocar</span>
    </label>
    <p class="a-pdf__aviso" data-pdf-aviso role="status"></p>
    @if ($dica ?? null)<p class="a-dica">{{ $dica }}</p>@endif
    <input type="hidden" name="{{ $codigo }}" data-pdf-codigo value="">
    @if ($nome ?? null)<input type="hidden" name="{{ $nome }}" data-pdf-nome value="">@endif
</div>
