@if(!empty($comprovantesAnexos))
    <div style="page-break-before: always;">
        <h1>Comprovantes da consulta</h1>
        <p>Reprodução dos documentos arquivados. Os links permitem acessar os arquivos originais.</p>
        @foreach($comprovantesAnexos as $anexo)
            <p><strong>{{ $loop->iteration }}. {{ $anexo['titulo'] }}</strong><br>
                {{ $anexo['alvo'] }}
                @if($anexo['url'])<br><a href="{{ $anexo['url'] }}">Acessar documento original</a>@endif
                @if($anexo['aviso'])<br>{{ $anexo['aviso'] }}@endif
            </p>
        @endforeach
    </div>
    @foreach($comprovantesAnexos as $anexo)
        @foreach($anexo['paginas'] as $pagina)
            <div style="page-break-before: always; text-align: center;">
                <div style="font-size: 9px; margin-bottom: 8px;">
                    <strong>{{ $anexo['titulo'] }}</strong> — {{ $anexo['alvo'] }}<br>
                    Página {{ $loop->iteration }} de {{ count($anexo['paginas']) }}
                    @if($anexo['url']) · <a href="{{ $anexo['url'] }}">Documento original</a>@endif
                </div>
                <img src="{{ $pagina }}" style="max-width: 100%; max-height: 800px;">
            </div>
        @endforeach
    @endforeach
@endif
