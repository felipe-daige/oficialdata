{{--
    Pedido de documento avulso (matrícula, inteiro teor, pesquisa prévia). Mesma casca e mesmo recibo da nova
    ficha (ficha-compra.js): estimativa pela taxa e pelo cartório do estado, valor exato pela cotação.
--}}
@extends('ficha.layout', $conta ? ['area' => 'documentos'] : ['estiloArea' => true])
@php
    use App\Support\Ficha\DocumentosFicha;
    use App\Support\Ficha\MarcaFicha;
    $painel = $conta && request()->boolean('painel');
    $pessoa = $doc['campos'] === 'pessoa';
    $certidao = $doc['campos'] === 'certidao';
    $qualificada = $doc['campos'] === 'qualificada';
    // Pesquisa prévia no Brasil inteiro: a pessoa e os estados marcados (o recibo soma o cartório de cada um).
    $nacional = $doc['campos'] === 'nacional';
    // Monitor da matrícula: o imóvel; o cartório cota o valor do período, como a certidão por tipo.
    $monitor = $doc['campos'] === 'monitor';
    // e-Protocolo: o cartório, o título em PDF e as partes; o robô cota a prenotação.
    $eprotocolo = $doc['campos'] === 'eprotocolo';
    // Certidão de IPTU: da prefeitura, preço fechado, sem linha de cartório no recibo.
    $iptu = $doc['campos'] === 'iptu';
    // "Já tenho a matrícula": só o PDF; preço fechado, sem cartório.
    $leituraPdf = $doc['campos'] === 'leitura';
    // Consulta avulsa de pessoa: sem cartório; o preço depende do estado e do tipo de pessoa (a cotação diz).
    $consultaPessoa = $doc['campos'] === 'consulta-pessoa';
    $semEstado = $consultaPessoa && \App\Services\Api\DocumentosPessoaApi::semEstado($doc['slug']);
    // Localizar pessoa (dado pessoal): motivo no lugar do nascimento, e a cobrança sem cadastro dita antes.
    $comMotivo = DocumentosFicha::exigeLogin($doc['produto']);
    // CPF pelo nome: só o nome entra. As da base de localização atendem só CPF.
    $porNome = $doc['slug'] === \App\Services\Api\DocumentosPessoaApi::NOME;
    $soCpf = \App\Services\Api\DocumentosPessoaApi::exigeLiberacao($doc['slug']);
    $notaPessoa = match (true) {
        $doc['slug'] === 'empresas-socio' => 'Preço fechado. A consulta é cobrada mesmo quando nenhuma empresa é encontrada. Se a base não responder, o valor é devolvido.',
        $porNome => 'Preço fechado. Se a base não achar ninguém, a consulta é cobrada mesmo assim.',
        $comMotivo => 'Preço fechado. Se a base não tiver cadastro, a consulta é cobrada mesmo assim.',
        $doc['slug'] === \App\Services\Api\DocumentosPessoaApi::NACIONAL => 'Preço fechado. A busca é em todo o Brasil.',
        $semEstado => 'Consulta nacional. Confira o valor antes de pagar.',
        default => 'O preço muda com o estado e com o tipo de pessoa. Você vê o valor exato antes de pagar.',
    };
    // Certidão por tipo e pesquisa qualificada: sem estimativa do cartório (o robô cota os cartórios escolhidos).
    $recibo = ['base' => $estimativa['base'], 'ufs' => $estimativa['ufs'], 'execucao' => $estimativa['execucao'], 'desconto' => $desconto, 'bens' => false,
        'conta' => (bool) $conta, 'credito' => $credito, 'saldo' => $saldo, 'rotulo' => 'Documento', 'pedir' => 'Pedir o documento', 'multiUf' => $nacional,
        'campoUf' => $pessoa || $qualificada || $consultaPessoa ? 'uf' : ($certidao ? 'certidao[uf]' : ($monitor ? 'monitor[uf]' : ($eprotocolo ? 'eprotocolo[uf]' : 'imovel[uf]'))), 'semEstimativa' => $certidao || $qualificada || $monitor || $eprotocolo || $orcamento,
        'orcamento' => $orcamento, 'textoCartorio' => $orcamento ? 'O cartório informa o valor' : ($qualificada ? 'Cotado nos cartórios escolhidos' : null),
        'rotuloCartorio' => $qualificada ? 'Emolumentos' : null, 'semCartorio' => $iptu || $consultaPessoa || $leituraPdf,
        // Sem cartório, o texto padrão do recibo fala da prefeitura (IPTU); a consulta da pessoa diz o dela.
        'notaFechada' => $leituraPdf ? 'Preço fechado. Sem cartório: lemos o PDF que você enviar.' : ($consultaPessoa ? $notaPessoa : null),
        'destinoPedido' => $consultaPessoa ? 'a consulta começa' : null];
    if ($consultaPessoa && $painel) {
        $recibo['rotulo'] = 'Consulta';
        $recibo['pedir'] = 'Confirmar consulta';
        $recibo['consultaPessoa'] = true;
        $recibo['precos'] = DocumentosFicha::precosPessoa($doc['slug']);
        $recibo['tipo'] = $daPessoa['tipo'] ?? null;
        $recibo['notaFechada'] = ($comMotivo || $doc['slug'] === 'empresas-socio') ? $notaPessoa : 'Confira o valor final antes de confirmar.';
    }
    $pagar = $orcamento ? '/documentos/'.$doc['slug'].'/orcamento' : '/documentos/'.$doc['slug'].'/pagar';
    // A navegação mostra a mesma família: os documentos da matrícula ou as certidões por tipo.
    $familia = fn (array $d) => match ($d['campos']) { 'certidao' => 'certidao', 'consulta-pessoa' => 'pessoa', default => 'imovel' };
    $aVenda = array_filter(DocumentosFicha::todos(), fn ($d) => DocumentosFicha::vende($d) && $familia($d) === $familia($doc));
@endphp

@section('conteudo')
    @if ($painel)
        <div class="a pedido-incorporado{{ $consultaPessoa ? ' gaveta-consulta' : '' }}">
    @elseif ($conta)
        <header class="a-cab"><h1>Documento avulso</h1></header>
    @else
        <div class="a a--site"><div class="a-tela">
    @endif
    @include('ficha.partials.formulario-documento')
    @if ($painel)</div>@endif
    @unless ($conta)</div></div>@endunless
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-compra.js') }}?v={{ filemtime(public_path('js/ficha-compra.js')) }}" defer></script>
    @if ($certidao)
        <script src="{{ MarcaFicha::url('js/ficha-certidao.js') }}?v={{ filemtime(public_path('js/ficha-certidao.js')) }}" defer></script>
    @endif
    @if ($leituraPdf || $eprotocolo)
        <script src="{{ MarcaFicha::url('js/campo-arquivo.js') }}?v={{ filemtime(public_path('js/campo-arquivo.js')) }}" defer></script>
    @endif
    @if ($eprotocolo)
        <script src="{{ MarcaFicha::url('js/ficha-eprotocolo.js') }}?v={{ filemtime(public_path('js/ficha-eprotocolo.js')) }}" defer></script>
    @endif
    @if ($monitor || $eprotocolo)
        <script src="{{ MarcaFicha::url('js/ficha-monitor.js') }}?v={{ filemtime(public_path('js/ficha-monitor.js')) }}" defer></script>
    @endif
    @if ($qualificada)
        <script src="{{ MarcaFicha::url('js/ficha-qualificada.js') }}?v={{ filemtime(public_path('js/ficha-qualificada.js')) }}" defer></script>
    @endif
@endpush
