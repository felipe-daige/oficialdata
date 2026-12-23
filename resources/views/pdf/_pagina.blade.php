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
