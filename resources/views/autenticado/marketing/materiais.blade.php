{{-- PDFs comerciais (2026-10-27): propostas da API, portfólio e catálogo gerados no servidor, para
     admin e marketing abrirem e baixarem sem terminal. Abrir/Baixar NÃO levam `data-link`: a
     resposta é o arquivo, e o SPA trocaria o miolo da página por ele. Cores só por token `--ui-*`. --}}
@php
    $fmtTamanho = fn (int $bytes) => $bytes >= 1048576
        ? number_format($bytes / 1048576, 1, ',', '.').' MB'
        : number_format(max(1, $bytes / 1024), 0, ',', '.').' KB';
    $total = collect($grupos)->sum(fn ($g) => count($g['arquivos']));
@endphp
<x-comunicacao.pagina tab="materiais" titulo="PDFs comerciais">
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
        @media(max-width:1023px){.mat-grid{grid-template-columns:minmax(0,1fr)}.mat-lateral{order:-1}}
        @media(max-width:639px){.mat-item{padding:14px 16px}.mat-card-head{padding:14px 16px}.mat-acoes{width:100%}.mat-acoes>.mat-btn{flex:1 1 auto}}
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
            @foreach($grupos as $grupo)
                <section class="mat-card" aria-labelledby="mat-{{ $grupo['chave'] }}">
                    <div class="mat-card-head">
                        <h2 id="mat-{{ $grupo['chave'] }}">{{ $grupo['rotulo'] }}</h2>
                        <span>{{ count($grupo['arquivos']) }} {{ count($grupo['arquivos']) === 1 ? 'arquivo' : 'arquivos' }}</span>
                    </div>
                    @if($grupo['arquivos'] === [])
                        <p class="mat-vazio">Nenhum PDF nesta pasta ainda.</p>
                    @else
                        <ul class="mat-lista">
                            @foreach($grupo['arquivos'] as $arquivo)
                                @php($q = urlencode($arquivo['caminho']))
                                <li class="mat-item">
                                    <div class="mat-info">
                                        <p class="mat-nome">{{ $arquivo['nome'] }}</p>
                                        <p class="mat-meta">
                                            {{ $arquivo['modificado_em']->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i') }}
                                            · {{ $fmtTamanho($arquivo['tamanho']) }}
                                            @if($arquivo['subpasta']) · pasta {{ $arquivo['subpasta'] }} @endif
                                        </p>
                                    </div>
                                    <div class="mat-acoes">
                                        <a class="mat-btn" href="/app/marketing/materiais/abrir?arquivo={{ $q }}" target="_blank" rel="noopener">Abrir</a>
                                        <a class="mat-btn mat-btn--primario" href="/app/marketing/materiais/baixar?arquivo={{ $q }}">Baixar</a>
                                        @if($podeExcluir)
                                            <details class="mat-excluir">
                                                <summary class="mat-btn mat-btn--perigo">Excluir</summary>
                                                <form method="POST" action="/app/marketing/materiais?arquivo={{ $q }}" class="mat-confirma">
                                                    @csrf
                                                    @method('DELETE')
                                                    <span>Excluir este PDF do servidor? Não tem volta.</span>
                                                    <button type="submit" class="mat-btn mat-btn--perigo">Confirmar exclusão</button>
                                                </form>
                                            </details>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endforeach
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
            <p class="mat-ajuda" style="margin-top:12px">{{ $total }} {{ $total === 1 ? 'PDF' : 'PDFs' }} no servidor. Portfólio e catálogo seguem gerados pela equipe técnica.</p>
        </aside>
    </div>
</x-comunicacao.pagina>
