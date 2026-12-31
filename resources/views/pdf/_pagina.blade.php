<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <style>
        @foreach (['Archivo' => [400 => 'Regular', 600 => 'SemiBold', 700 => 'Bold'], 'IBMPlexMono' => [500 => 'Medium', 600 => 'SemiBold']] as $familia => $pesos)
            @foreach ($pesos as $peso => $arquivo)
                @font-face {
                    font-family: "{{ $familia }}";
                    font-weight: {{ $peso }};
                    src: url("file://{{ public_path("binary_files/fonts/{$familia}-{$arquivo}.ttf") }}") format("truetype");
                }
            @endforeach
        @endforeach

        /* A4 a 96 dpi. O corpo termina em 1058, deixando a linha e 32 px para o rodapé. */
        @page { size: A4 portrait; margin: 40px 56px 65px; }
        body { margin: 0; font: 400 14px/20px Archivo; color: #0e1a2b; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 0; vertical-align: top; }
        thead { display: table-header-group; }
        tr, .inteiro { page-break-inside: avoid; }
        a { color: #1a4fd0; text-decoration: none; }
        .folha { position: relative; width: 682px; }
        .seguinte { page-break-before: always; }
        .mono { font-family: IBMPlexMono; font-weight: 500; }
        .credito-pdf { color: #0e1a2b; background: #fff; font-size: 11pt; }
        .credito-pdf-identificacao { font-size: 11pt; margin-bottom: 12px; padding-bottom: 8px; border-bottom: 2px solid #1a4fd0; }
        .credito-pdf-total { font-size: 20pt; line-height: 1.3; margin-right: 12px; }
        .credito-pdf-linha { margin: 2px 0 4px; }
        .credito-pdf-barra { position: relative; width: 110px; height: 5px; margin: 5px 0 0 auto; background: #e6ebf2; border-radius: 3px; }
        .credito-pdf-barra i { position: absolute; top: 0; height: 5px; border-radius: 3px; background: #e8912d; }
        .credito-pdf-barra b { position: absolute; top: -3px; width: 5px; height: 11px; margin-left: -2px; border-radius: 2px; background: #0e1a2b; }
        .credito-pdf h3 { margin: 16px 0 6px; font-size: 11pt; page-break-after: avoid; }
        .credito-pdf .apoio { font-size: 9pt; }
        .credito-pdf-tabela { margin: 8px 0 12px; font-size: 10pt; }
        .credito-pdf-tabela tr { page-break-inside: avoid; }
        .credito-pdf-tabela th, .credito-pdf-tabela td { padding: 7px 4px; border-bottom: 1px solid #dce2ea; text-align: left; }
        .credito-pdf-tabela th:last-child, .credito-pdf-tabela td:last-child { text-align: right; }
        .apoio { color: #45536a; font-size: 12px; line-height: 16px; }
        .topo { border-bottom: 1px solid #dce2ea; padding-bottom: 16px; }
        .titulo { font-size: 22px; line-height: 26px; font-weight: 700; }
        .numero { white-space: nowrap; color: #45536a; font-size: 13px; line-height: 14px; margin-top: 4px; }
        .marca { width: 192px; text-align: right; font-weight: 700; }
        .continuacao { padding-bottom: 12px; }
        .continuacao .titulo { font-size: 16px; line-height: 20px; }
        .continuacao .numero { font-size: 12px; margin-left: 12px; }
        .lembrete { margin-top: 12px; }
        .rodape { position: absolute; left: 0; top: 1018px; width: 682px; border-top: 1px solid #dce2ea; }
        .rodape td { vertical-align: middle; }
        .secao { margin: 32px 0 12px; page-break-after: avoid; }
        .secao td { vertical-align: middle; font-size: 16px; font-weight: 700; }
        .icone-secao { background-color: #edf1f6; width: 24px; height: 24px; text-align: center; border-radius: 4px; }
        .selo, .pilula { display: inline-block; height: 18px; line-height: 18px; padding: 0 8px; font-size: 12px; font-weight: 600; white-space: nowrap; border: 1px solid #dce2ea; border-radius: 10px; }
        .pilula { color: #0e1a2b; }
        .ressalva { margin-top: 8px; padding: 8px 12px; font-size: 13px; line-height: 16px; color: #8a5a00; border: 1px solid #efd08f; border-radius: 8px; background-color: #fff3d6; }
        .valor { margin-top: 4px; font-weight: 600; }
        .procedencia { margin-top: 32px; border: 1px solid #dce2ea; border-radius: 12px; padding: 20px; }
        .procedencia .linha { margin-top: 12px; }
        .endereco { overflow-wrap: anywhere; }
        .endereco .valor { line-height: 16px; }
        .sha { font-size: 12px; line-height: 14px; margin-top: 4px; }
        .conferencia { width: 216px; padding-left: 24px; text-align: center; vertical-align: middle; font-size: 12px; line-height: 16px; border-left: 1px solid #dce2ea; }
        .conferencia a { white-space: nowrap; }
        @if ($paginas[0]['estilos'] ?? $estilos ?? null)
            @include($paginas[0]['estilos'] ?? $estilos, $paginas[0])
        @endif
    </style>
</head>
<body>
@foreach ($paginas as $pagina)
    @php($paginaAtual = $primeira + $loop->index)
    @if ($fluxo)
        @include($pagina['vista'] ?? $conteudo, $pagina)
    @else
    <div class="folha{{ $loop->first ? '' : ' seguinte' }}">
        @include($pagina['vista'] ?? $conteudo, $pagina)
        @include('pdf._rodape')
    </div>
    @endif
@endforeach
</body>
</html>
