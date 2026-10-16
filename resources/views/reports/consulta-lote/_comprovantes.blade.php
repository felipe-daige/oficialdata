@php
    // Também preserva links de fontes que ainda não têm arquivo incorporado ao acervo.
    $anexosFinais = collect($comprovantesAnexos ?? []);
    $urlsIncluidas = $anexosFinais->pluck('url')->filter()->all();
    foreach (($detalhes ?? []) as $detalhe) {
        foreach (($detalhe['blocos'] ?? []) as $bloco) {
            $investigativa = ($bloco['chave'] ?? '') === 'investigativa_cpf' && empty($bloco['comprovante_excluido_em']);
            if (!\App\Support\Reports\AnexosPdf::daOrigem($bloco) && ! $investigativa) {
                continue;
            }
            $url = $bloco['comprovante_url'] ?? null;
            if (!$url || in_array($url, $urlsIncluidas, true)) {
                continue;
            }
            $urlsIncluidas[] = $url;
            $anexosFinais->push([
                'titulo' => $bloco['titulo'],
                'sintetico' => $investigativa || ! empty($bloco['comprovante_sintetico']),
                'alvo' => ($detalhe['razao_social'] ?? '').' — '.(\App\Support\Documento::formatar($detalhe['documento'] ?? null) ?? ''),
                'url' => $url,
                'paginas' => [],
                'aviso' => null,
            ]);
        }
    }
@endphp
@if($anexosFinais->isNotEmpty())
    <div style="page-break-before: always;">
        <h1>Certidões e comprovantes</h1>
        <p>Reprodução dos documentos arquivados. Os links permitem acessar os arquivos originais.</p>
        @foreach($anexosFinais as $anexo)
            <p><strong>{{ $loop->iteration }}. {{ $anexo['titulo'] }}</strong><br>
                {{ $anexo['alvo'] }}
                @if($anexo['url'])<br><a href="{{ $anexo['url'] }}">{{ !empty($anexo['sintetico']) ? 'Acessar comprovante da consulta' : 'Acessar documento original' }}</a>@endif
                @if($anexo['aviso'])<br>{{ $anexo['aviso'] }}@endif
            </p>
        @endforeach
    </div>
    @foreach($anexosFinais as $anexo)
        @foreach($anexo['paginas'] as $pagina)
            <div style="page-break-before: always; text-align: center;">
                <div style="font-size:11pt; margin-bottom: 8px;">
                    <strong>{{ $anexo['titulo'] }}</strong> — {{ $anexo['alvo'] }}<br>
                    Página {{ $loop->iteration }} de {{ count($anexo['paginas']) }}
                    @if($anexo['url']) · <a href="{{ $anexo['url'] }}">{{ !empty($anexo['sintetico']) ? 'Comprovante da consulta' : 'Documento original' }}</a>@endif
                </div>
                <img src="{{ $pagina }}" style="max-width: 100%; max-height: 800px;">
            </div>
        @endforeach
    @endforeach
@endif
