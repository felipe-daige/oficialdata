@props(['rotulo' => '', 'url' => '', 'chave' => 'token', 'codigo' => null, 'nome' => null, 'dica' => null, 'aceita' => 'pdf', 'obrigatorio' => true])
{{--
    Campo de arquivo, o mesmo na Ficha e na OficialData (15/12/2026): a área inteira é o botão (clicar, teclado ou soltar
    o arquivo). Estados em `data-estado` (vazio, enviando, pronto, erro), trocados pelo js/campo-arquivo.js, que sobe o
    arquivo para `url` e guarda o código `chave` da resposta em `codigo` (campo do formulário). A tela precisa do
    css/arquivo-andamento.css. Telas que montam o formulário no JavaScript usam o <template data-campo-arquivo-modelo>
    do layout com `CampoArquivo.montar`.
--}}
@php
    $limiteMb = \App\Support\Onr\AnexosOnr::LIMITE_ARQUIVO_MB;
    $jpg = str_contains($aceita, 'jpg');
@endphp
<div class="campo-arquivo" data-campo-pdf data-estado="vazio" data-url="{{ $url }}" data-chave="{{ $chave }}" data-aceita="{{ $aceita }}" data-limite-mb="{{ $limiteMb }}">
    <p class="campo-arquivo__rotulo" data-pdf-rotulo aria-hidden="true">{{ $rotulo }}</p>
    <label class="campo-arquivo__area">
        <input type="file" accept="{{ $jpg ? 'application/pdf,.pdf,image/jpeg,.jpg,.jpeg' : 'application/pdf,.pdf' }}" aria-label="{{ $rotulo }}" @if ($obrigatorio) required @endif>
        <span class="campo-arquivo__icone" aria-hidden="true">
            <span data-quando="vazio"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="m17 8-5-5-5 5"/><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/></svg></span>
            <span data-quando="enviando"><x-arquivo-andamento :tamanho="34" /></span>
            <span data-quando="pronto"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>
        </span>
        <span class="campo-arquivo__texto"><strong data-pdf-titulo>{{ $jpg ? 'Escolher o arquivo' : 'Escolher o PDF' }}</strong><span data-pdf-detalhe><span class="campo-arquivo__soltar">ou solte o arquivo aqui, </span>{{ $jpg ? 'PDF ou JPG, ' : '' }}até {{ $limiteMb }} MB</span></span>
        <span class="campo-arquivo__trocar" aria-hidden="true">Trocar</span>
    </label>
    <p class="campo-arquivo__aviso" data-pdf-aviso role="status"></p>
    @if ($dica)<p class="a-dica">{{ $dica }}</p>@endif
    @if ($codigo)<input type="hidden" name="{{ $codigo }}" data-pdf-codigo value="">@endif
    @if ($nome)<input type="hidden" name="{{ $nome }}" data-pdf-nome value="">@endif
</div>
