@if($escopoTjsp)
    <details class="tjsp-escopo">
        <summary>{{ $escopoTjsp['titulo'] }} · consultar alcance</summary>
        <div class="tjsp-escopo__conteudo">
            <p>{{ $escopoTjsp['aviso'] }}</p>
            <dl>
                <div><dt>Última tentativa</dt><dd>{{ $escopoTjsp['tentativa'] }}</dd></div>
                <div><dt>Última relação válida</dt><dd>{{ $escopoTjsp['valida'] }}</dd></div>
                <div><dt>Todos os acervos concluídos</dt><dd>{{ $escopoTjsp['completa'] }}</dd></div>
            </dl>
            <ul>
                @foreach($escopoTjsp['acervos'] as $acervo)
                    <li><strong>{{ $acervo['rotulo'] }}</strong><span>{{ $acervo['texto'] }}</span>
                        @if($acervo['pagina'])<span>Retomada na página {{ $acervo['pagina'] }}@if($acervo['passagem']), leitura {{ $acervo['passagem'] }}@endif.</span>@endif
                    </li>
                @endforeach
            </ul>
        </div>
    </details>
@endif
