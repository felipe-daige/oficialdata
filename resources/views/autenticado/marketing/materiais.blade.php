{{-- Materiais comerciais (2026-10-27): propostas da API, portfólio e catálogo em PDF e, desde
     18/11/2026, o vídeo de anúncio, para admin e marketing abrirem e baixarem sem terminal. Abrir/Baixar NÃO levam `data-link`: a
     resposta é o arquivo, e o SPA trocaria o miolo da página por ele. Cores só por token `--ui-*`. --}}
@php
    $fmtTamanho = fn (int $bytes) => $bytes >= 1048576
        ? number_format($bytes / 1048576, 1, ',', '.').' MB'
        : number_format(max(1, $bytes / 1024), 0, ',', '.').' KB';
    $quando = fn (array $a) => $a['modificado_em']->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i');
    $totalAnteriores = collect($anteriores)->sum(fn ($g) => count($g['arquivos']));
@endphp
<x-comunicacao.pagina tab="materiais" titulo="Materiais comerciais">
    <style>
        .mat-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(280px,360px);gap:24px;align-items:start}
        .mat-card{border:1px solid var(--ui-border);border-radius:12px;background:var(--ui-surface);overflow:hidden;min-width:0}
        .mat-card+.mat-card{margin-top:24px}
        .mat-card-head{display:flex;align-items:baseline;justify-content:space-between;gap:12px;padding:16px 20px;background:var(--ui-surface-muted);border-bottom:1px solid var(--ui-border)}
        .mat-card-head h2{font-size:16px;font-weight:600;color:var(--ui-text);margin:0}
        .mat-card-head span{font-size:14px;color:var(--ui-text-soft)}
        .mat-lista{list-style:none;margin:0;padding:0}
        .mat-item{display:flex;align-items:center;gap:16px;padding:14px 20px;flex-wrap:wrap}
        .mat-item+.mat-item{border-top:1px solid var(--ui-border)}
        .mat-info{flex:1 1 280px;min-width:0}
        .mat-nome{font-size:15px;font-weight:600;color:var(--ui-text);overflow-wrap:anywhere}
        .mat-meta{font-size:14px;color:var(--ui-text-soft);margin-top:2px}
        .mat-acoes{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
        .mat-btn{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:8px 14px;border:1px solid var(--ui-border-strong);border-radius:8px;background:var(--ui-surface);color:var(--ui-text);font-size:14px;font-weight:600;text-decoration:none;cursor:pointer}
        .mat-btn:hover{background:var(--ui-surface-muted)}
        .mat-btn--primario{background:var(--ui-action-solido);border-color:var(--ui-action-solido);color:#fff}
        .mat-btn--primario:hover{background:var(--ui-action-hover);border-color:var(--ui-action-hover)}
        .mat-btn--perigo{color:var(--ui-tint-red-text);border-color:var(--ui-tint-red-border);background:var(--ui-surface)}
        .mat-excluir summary{list-style:none}
        .mat-excluir summary::-webkit-details-marker{display:none}
        .mat-excluir[open]{flex-basis:100%}
        .mat-confirma{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:8px;font-size:14px;color:var(--ui-text-soft)}
        .mat-vazio{padding:20px;font-size:14px;color:var(--ui-text-soft)}
        .mat-form{padding:20px;display:grid;gap:14px}
        .mat-form label{display:grid;gap:6px;font-size:14px;font-weight:600;color:var(--ui-text)}
        .mat-form input{width:100%;padding:10px 12px;border:1px solid var(--ui-border-strong)}
        .mat-ajuda{font-size:14px;font-weight:400;color:var(--ui-text-soft)}
        .mat-aviso{margin-bottom:24px;border:1px solid var(--ui-tint-green-border);background:var(--ui-tint-green-bg);color:var(--ui-tint-green-text);border-radius:10px;padding:12px 16px;font-size:14px;display:flex;gap:12px;align-items:center;flex-wrap:wrap}
        .mat-aviso a{color:inherit;font-weight:600}
        .mat-erro{margin-bottom:24px;border:1px solid var(--ui-tint-red-border);background:var(--ui-tint-red-bg);color:var(--ui-tint-red-text);border-radius:10px;padding:12px 16px;font-size:14px}
        .mat-anteriores>summary{cursor:pointer;list-style:none}
        .mat-anteriores>summary::-webkit-details-marker{display:none}
        .mat-anteriores>summary h2::before{content:"▸ ";color:var(--ui-text-soft)}
        .mat-anteriores[open]>summary h2::before{content:"▾ "}
        .mat-video{display:block;width:150px;aspect-ratio:9/16;border-radius:10px;border:1px solid var(--ui-border);background:#0b1a24;object-fit:cover}
        .mat-subtitulo{margin:0;padding:12px 20px 4px;font-size:14px;font-weight:600;color:var(--ui-text-soft)}
        @media(max-width:1023px){.mat-grid{grid-template-columns:minmax(0,1fr)}}
        @media(max-width:639px){.mat-video{width:120px}.mat-item{padding:14px 16px}.mat-card-head{padding:14px 16px}.mat-acoes{width:100%}.mat-acoes>.mat-btn{flex:1 1 auto}}
    </style>

    @if(session('material_gerado'))
        <div class="mat-aviso" role="status">
            <span>Proposta gerada: <strong>{{ basename(session('material_gerado')) }}</strong></span>
            <a href="/app/marketing/materiais/abrir?arquivo={{ urlencode(session('material_gerado')) }}" target="_blank" rel="noopener">Abrir</a>
            <a href="/app/marketing/materiais/baixar?arquivo={{ urlencode(session('material_gerado')) }}">Baixar</a>
        </div>
    @endif
    @if(session('material_excluido'))
        <div class="mat-aviso" role="status">Excluído: <strong>{{ session('material_excluido') }}</strong></div>
    @endif
    @if($errors->any())
        <div class="mat-erro" role="alert">
            @foreach($errors->all() as $erro)<p>{{ $erro }}</p>@endforeach
        </div>
    @endif

    <div class="mat-grid">
        <div class="min-w-0">
            <section class="mat-card" aria-labelledby="mat-atuais">
                <div class="mat-card-head">
                    <h2 id="mat-atuais">Materiais atuais</h2>
                    <span>a versão mais nova de cada um</span>
                </div>
                <ul class="mat-lista">
                    @foreach($atuais as $material)
                        <li class="mat-item">
                            @if(($material['arquivo']['tipo'] ?? null) === 'video')
                                {{-- Prévia com som e controles; preload=metadata baixa só o cabeçalho até o play. --}}
                                <video class="mat-video" controls playsinline preload="metadata"
                                       src="/app/marketing/materiais/abrir?arquivo={{ urlencode($material['arquivo']['caminho']) }}"
                                       aria-label="Prévia: {{ $material['rotulo'] }}"></video>
                            @endif
                            <div class="mat-info">
                                <p class="mat-nome">{{ $material['rotulo'] }}</p>
                                <p class="mat-meta">{{ $material['descricao'] }}</p>
                                @if($material['arquivo'])
                                    <p class="mat-meta">Gerado em {{ $quando($material['arquivo']) }} · {{ $fmtTamanho($material['arquivo']['tamanho']) }}</p>
                                @endif
                            </div>
                            @if($material['arquivo'])
                                @include('autenticado.marketing.partials.material-acoes', ['arquivo' => $material['arquivo'], 'excluivel' => false])
                            @else
                                <p class="mat-meta">Ainda não gerado</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="mat-card" aria-labelledby="mat-propostas">
                <div class="mat-card-head">
                    <h2 id="mat-propostas">Propostas da API</h2>
                    <span>{{ count($propostas) }} {{ count($propostas) === 1 ? 'proposta' : 'propostas' }}</span>
                </div>
                @if($propostas === [])
                    <p class="mat-vazio">Nenhuma proposta gerada ainda. Use o formulário ao lado.</p>
                @else
                    <ul class="mat-lista">
                        @foreach($propostas as $proposta)
                            <li class="mat-item">
                                <div class="mat-info">
                                    <p class="mat-nome">{{ $proposta['rotulo'] }}</p>
                                    <p class="mat-meta">Gerada em {{ $quando($proposta) }} · {{ $fmtTamanho($proposta['tamanho']) }}</p>
                                </div>
                                @include('autenticado.marketing.partials.material-acoes', ['arquivo' => $proposta])
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if($totalAnteriores > 0)
                <details class="mat-card mat-anteriores">
                    <summary class="mat-card-head">
                        <h2>Versões anteriores</h2>
                        <span>{{ $totalAnteriores }} {{ $totalAnteriores === 1 ? 'arquivo' : 'arquivos' }}</span>
                    </summary>
                    @foreach($anteriores as $grupo)
                        <p class="mat-subtitulo">{{ $grupo['rotulo'] }}</p>
                        <ul class="mat-lista">
                            @foreach($grupo['arquivos'] as $arquivo)
                                <li class="mat-item">
                                    <div class="mat-info">
                                        <p class="mat-nome">{{ $arquivo['nome'] }}</p>
                                        <p class="mat-meta">
                                            {{ $quando($arquivo) }} · {{ $fmtTamanho($arquivo['tamanho']) }}
                                            @if($arquivo['subpasta']) · pasta {{ $arquivo['subpasta'] }} @endif
                                        </p>
                                    </div>
                                    @include('autenticado.marketing.partials.material-acoes', ['arquivo' => $arquivo])
                                </li>
                            @endforeach
                        </ul>
                    @endforeach
                </details>
            @endif
        </div>

        <aside class="mat-lateral min-w-0">
            <section class="mat-card" aria-labelledby="mat-gerar">
                <div class="mat-card-head"><h2 id="mat-gerar">Gerar proposta da API</h2></div>
                <form method="POST" action="/app/marketing/materiais/proposta-api" class="mat-form">
                    @csrf
                    <label>Para quem
                        <input type="text" name="para" value="{{ old('para') }}" maxlength="120" required placeholder="Nome do cliente ou da empresa">
                    </label>
                    <label>Fim do teste <span class="mat-ajuda">(opcional, só aparece no PDF)</span>
                        <input type="date" name="teste_ate" value="{{ old('teste_ate') }}">
                    </label>
                    <p class="mat-ajuda">Preços e planos de hoje. Não libera a API nem envia nada ao cliente.</p>
                    <button type="submit" class="mat-btn mat-btn--primario">Gerar PDF</button>
                </form>
            </section>
            <p class="mat-ajuda" style="margin-top:12px">Catálogo, portfólio e vídeo são gerados pela equipe técnica. A versão nova entra no lugar da atual sozinha, e a de antes vai para "Versões anteriores".</p>
        </aside>
    </div>
</x-comunicacao.pagina>
