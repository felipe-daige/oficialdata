{{-- Capa do pacote de comprovantes que acompanha o aviso de certidões do monitoramento (`AnexosCertidoes`).
     Os documentos vêm logo depois, intactos, na ordem da lista; o rodapé conta as páginas deles. --}}
<style>
    /* A página 1 abre com o topo grande; as seguintes reservam o topo curto, e o cabeçalho da lista se repete. */
    @page { margin-top: 92px; }
    @page :first { margin-top: 0; }
    .primeiro-topo { padding-top: 40px; }
    .repetido { position: fixed; top: -52px; left: 0; width: 682px; }
    .pacote { font-size: 13px; line-height: 16px; }
    .pacote th { background-color: #edf1f6; color: #45536a; font-size: 12px; font-weight: 600; text-align: left; padding: 8px; }
    .pacote td { border-bottom: 1px solid #dce2ea; padding: 8px; }
    .pacote .ordem { font: 500 12px/16px IBMPlexMono; color: #45536a; white-space: nowrap; }
</style>
<div class="repetido">@include('pdf._topo', ['paginaAtual' => 2])</div>
<div class="primeiro-topo">@include('pdf._topo', ['paginaAtual' => 1])</div>

@include('pdf._secao', ['titulo' => 'Documentos Anexados', 'icone' => 'documento', 'notaSecao' => count($documentos).' Comprovantes, na Ordem Abaixo'])
<table class="pacote">
    <thead>
        <tr><th style="width: 32px">Nº</th><th>Empresa ou Pessoa</th><th style="width: 220px">Certidão</th><th style="width: 140px">Resultado</th></tr>
    </thead>
    <tbody>
    @foreach ($documentos as $documentoPacote)
        <tr>
            <td class="ordem">{{ $loop->iteration }}</td>
            <td>{{ $documentoPacote['alvo'] }}</td>
            <td>{{ $documentoPacote['fonte'] }}</td>
            <td>{{ $documentoPacote['status'] }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
<div class="apoio inteiro" style="margin-top: 16px">
    Este pacote reúne cópias dos comprovantes arquivados. Os originais continuam em Meus Arquivos, para conferir autenticidade
    e assinatura. O resultado vale para a data da consulta e o alcance de cada fonte.
</div>
