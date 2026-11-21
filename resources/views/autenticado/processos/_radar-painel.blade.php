{{-- Painel da direita: radar escolhido, formulário (novo/editar) ou estado vazio. É a região que a
     navegação local troca; tudo que o JS liga aqui é delegado na raiz, nada de script inline. --}}
@php
    use App\Services\Monitoramento\RadarDistribuicaoService as Radar;

    $modo = $painel['modo'] ?? 'vazio';
    $tz = 'America/Sao_Paulo';
@endphp

@if($modo !== 'vazio')
    <a href="{{ route('app.processos.radar.index') }}" class="rd-voltar-lista" data-link data-no-active data-rd-chave="voltar">
        <svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
        Meus radares
    </a>
@endif

@if(session('ok'))
    <div class="rd-aviso rd-aviso-ok" role="status">{{ session('ok') }}</div>
@endif

@if($modo === 'vazio')
    <div class="rd-vazio-painel">
        <h2 class="rd-titulo-painel" tabindex="-1" data-rd-foco>Nenhum radar ainda</h2>
        <p>Um radar avisa por e-mail quando é distribuído um processo novo de um tema (classe e assunto) numa região (localidade e órgão).</p>
        <p class="rd-apoio"><strong>{{ Radar::ROTULO_COBERTURA }}.</strong> {{ Radar::EXPLICACAO_COBERTURA }}</p>
        <a href="{{ route('app.processos.radar.create') }}" class="rd-botao rd-botao-primario" data-link data-no-active>Criar o primeiro radar</a>
    </div>
@elseif($modo === 'formulario')
    @include('autenticado.processos._radar-form', ['radar' => $painel['radar'], 'opcoes' => $painel['opcoes']])
@else
    @php
        /** @var \App\Models\RadarDistribuicao $radar */
        $radar = $painel['radar'];
        $aba = $painel['aba'];
        $busca = $painel['busca'];
        $pagina = $painel['pagina'];
        $linhas = $painel['linhas'];
        $url = $painel['url'];
        $uf = Radar::ufDoTribunal($radar->tribunal);
        $classes = (array) $radar->classes;
        $assuntos = (array) ($radar->assuntos ?? []);
        $localidades = (array) ($radar->localidades ?? []);
        $graus = collect($radar->graus ?? [1])->sort()->map(fn ($g) => $g.'º')->implode(' e ').' grau';
        $vigencia = $radar->desde->copy()->timezone($tz);
        $criado = ($radar->created_at ?? $radar->desde)->copy()->timezone($tz);
        $resumoFiltros = implode(' · ', array_filter([
            $classes[0].(count($classes) > 1 ? ' (+'.(count($classes) - 1).')' : ''),
            $assuntos !== [] ? $assuntos[0].(count($assuntos) > 1 ? ' (+'.(count($assuntos) - 1).')' : '') : null,
            $localidades === [] ? Radar::SEM_LOCALIDADE : (count($localidades) === 1 ? $localidades[0] : count($localidades).' localidades'),
            $graus,
        ]));
        $inicioPrevia = \Illuminate\Support\Carbon::parse($painel['inicioPrevia'])->format('d/m/Y');
    @endphp

    <header class="rd-painel-topo">
        <div class="rd-painel-nome">
            <h2 class="rd-titulo-painel" tabindex="-1" data-rd-foco>{{ $radar->nome }}</h2>
            <span class="rd-estado {{ $radar->ativo ? 'rd-ativo' : 'rd-pausado' }}"><span class="rd-ponto" aria-hidden="true"></span>{{ $radar->ativo ? 'Ativo' : 'Pausado' }}</span>
        </div>
        <div class="rd-painel-acoes">
            <form method="POST" action="{{ route('app.processos.radar.alternar', $radar->id) }}">
                @csrf
                <button type="submit" class="rd-botao rd-botao-suave">
                    @if($radar->ativo)
                        <svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5v14M15 5v14"/></svg>
                        Pausar
                    @else
                        <svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 5l12 7-12 7z"/></svg>
                        Reativar
                    @endif
                </button>
            </form>
            <div class="rd-menu" data-rd-menu>
                <button type="button" class="rd-botao-icone" data-rd-menu-botao aria-haspopup="menu" aria-expanded="false"
                        aria-controls="rd-menu-acoes" aria-label="Mais ações do radar {{ $radar->nome }}">
                    <svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="1.4"/><circle cx="12" cy="12" r="1.4"/><circle cx="12" cy="19" r="1.4"/></svg>
                </button>
                <ul class="rd-menu-lista" id="rd-menu-acoes" role="menu" aria-label="Ações do radar" hidden>
                    <li role="none"><a role="menuitem" href="{{ route('app.processos.radar.edit', $radar->id) }}" data-link data-no-active tabindex="-1">Editar nome e filtros</a></li>
                    <li role="none"><a role="menuitem" href="{{ route('app.processos.radar.csv', $radar->id) }}" tabindex="-1" download>Exportar todos os novos processos (CSV)</a></li>
                    <li role="none"><button type="button" role="menuitem" class="rd-menu-perigo" data-rd-dialogo="rd-excluir" tabindex="-1">Excluir radar…</button></li>
                </ul>
            </div>
        </div>
    </header>

    <div class="rd-ferramentas">
        <button type="button" class="rd-botao rd-botao-acao-contorno" data-rd-cobertura-abrir
                data-acao="{{ route('app.processos.radar.cobertura', $radar->id) }}" data-uf="{{ $uf }}">
            <svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6l6-2 6 2 6-2v14l-6 2-6-2-6 2z"/><path d="M9 4v14M15 6v14"/></svg>
            Selecionar cobertura
        </button>
        <span class="rd-chip-cobertura" title="{{ Radar::ROTULO_COBERTURA }}">
            <svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-6-5.3-6-11a6 6 0 1 1 12 0c0 5.7-6 11-6 11z"/><circle cx="12" cy="10" r="2.2"/></svg>
            <span><span class="rd-sr">Cobertura: </span>{{ $uf ?? '—' }} · {{ \App\Support\Uf::nome($uf) }}</span>
        </span>
        <a href="{{ route('app.processos.radar.edit', $radar->id) }}" class="rd-botao" data-link data-no-active data-rd-chave="editar">
            <svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6 7v6l-4 2v-8z"/></svg>
            Editar filtros
        </a>
    </div>

    <details class="rd-resumo">
        <summary>
            <svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6 7v6l-4 2v-8z"/></svg>
            <span class="rd-resumo-texto"><span class="rd-sr">Filtros: </span>{{ $resumoFiltros }}</span>
            <svg width="16" height="16" class="rd-icone rd-resumo-seta" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
        </summary>
        <dl class="rd-resumo-lista">
            <div><dt>{{ count($classes) === 1 ? 'Classe' : 'Classes' }}</dt><dd>{{ implode('; ', $classes) }}</dd></div>
            <div><dt>Assuntos</dt><dd>{{ $assuntos === [] ? 'Qualquer assunto das classes escolhidas' : implode('; ', $assuntos) }}</dd></div>
            <div><dt>Localidades</dt><dd>{{ $localidades === [] ? Radar::SEM_LOCALIDADE : implode('; ', $localidades) }}</dd></div>
            <div><dt>Órgão contém</dt><dd>{{ $radar->orgao_contem ?: 'Sem restrição de órgão' }}</dd></div>
            <div><dt>Grau</dt><dd>{{ $graus }}</dd></div>
            <div><dt>Cobertura</dt><dd><strong>{{ Radar::ROTULO_COBERTURA }}.</strong> {{ Radar::EXPLICACAO_COBERTURA }}</dd></div>
            <div><dt>Filtros valem desde</dt><dd>{{ $vigencia->format('d/m/Y H:i') }}@if($vigencia->ne($criado)) · radar criado em {{ $criado->format('d/m/Y H:i') }}@endif</dd></div>
            <div><dt>Última leitura</dt><dd>{{ $radar->ultima_varredura_em ? $radar->ultima_varredura_em->copy()->timezone($tz)->format('d/m/Y H:i') : 'Ainda não houve leitura desde a criação' }} · a lista é lida às 06:30 e, em dia útil, às 11h, 15h e 19h</dd></div>
        </dl>
    </details>

    {{-- Abas, busca, tabela e páginas: região que anima sozinha quando muda só o resultado. --}}
    <div class="rd-resultados" data-rd-resultados>
        <div class="rd-resultados-topo">
            <nav class="rd-abas" aria-label="Resultados do radar">
                <a href="{{ $url() }}" class="rd-aba" data-link data-no-active data-rd-chave="aba-novos" @if($aba === 'novos') aria-current="page" @endif>
                    Novos processos <span class="rd-contagem">{{ number_format($painel['totalNovos'], 0, ',', '.') }}</span>
                </a>
                <a href="{{ $url(['aba' => 'previa']) }}" class="rd-aba" data-link data-no-active data-rd-chave="aba-previa" @if($aba === 'previa') aria-current="page" @endif>
                    Prévia de 30 dias
                </a>
            </nav>
            <form class="rd-busca rd-busca-resultados" method="GET" action="{{ $url() }}" role="search" data-rd-busca-form>
                @if($aba === 'previa')<input type="hidden" name="aba" value="previa">@endif
                <label for="rd-q" class="rd-sr">{{ $aba === 'previa' ? 'Buscar em toda a prévia de 30 dias' : 'Buscar em todos os novos processos deste radar' }}</label>
                <input type="search" id="rd-q" name="q" value="{{ $busca }}" maxlength="120" class="rd-campo-texto" data-rd-chave="busca"
                       placeholder="Nº, parte, classe…" aria-describedby="rd-alcance">
                <button type="submit" class="rd-busca-enviar">
                    <svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <span class="rd-sr">Buscar</span>
                </button>
            </form>
            <a href="{{ route('app.processos.radar.csv', array_filter(['id' => $radar->id, 'aba' => $aba === 'previa' ? 'previa' : null, 'q' => $busca])) }}"
               class="rd-botao" download>
                <svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11M7 10l5 5 5-5M5 20h14"/></svg>
                Exportar CSV<span class="rd-sr">: {{ $aba === 'previa' ? 'prévia de 30 dias' : 'novos processos' }}{{ $busca !== '' ? ', só o que bate com a busca' : '' }}</span>
            </a>
        </div>

        <p class="rd-alcance" id="rd-alcance">
            @if($aba === 'novos')
                Distribuídos a partir de {{ $vigencia->format('d/m/Y H:i') }}, quando os filtros atuais passaram a valer. Cada leitura com novidade manda um e-mail.
                A busca percorre todos os novos processos deste radar, não só esta página.
            @else
                O que estes filtros teriam achado desde {{ $inicioPrevia }}, inclusive antes do radar. <strong>A prévia não dispara avisos.</strong>
                “No radar” marca o que também está em Novos processos. A busca percorre os 30 dias inteiros, não só esta página.
            @endif
        </p>

        @if($busca !== '')
            <p class="rd-busca-status" role="status">
                {{ number_format($pagina->total(), 0, ',', '.') }} {{ $pagina->total() === 1 ? 'resultado' : 'resultados' }} para “{{ $busca }}” {{ $aba === 'previa' ? 'em toda a prévia de 30 dias' : 'em todos os novos processos' }}.
                <a href="{{ $aba === 'previa' ? $url(['aba' => 'previa']) : $url() }}" class="rd-link" data-link data-no-active data-rd-chave="limpar">Limpar busca</a>
            </p>
        @endif

        @if($linhas === [])
            <div class="rd-vazio">
                @if($busca !== '')
                    <p>Nada encontrado para “{{ $busca }}” {{ $aba === 'previa' ? 'na prévia de 30 dias' : 'nos novos processos deste radar' }}.</p>
                    <p class="rd-apoio">Confira a grafia ou busque por outro trecho do número, da parte ou do local.</p>
                @elseif($aba === 'novos')
                    <p>Nada novo desde {{ $vigencia->format('d/m/Y H:i') }}.</p>
                    <p class="rd-apoio">
                        {{ $radar->ativo ? 'A próxima leitura da lista é às 06:30, 11h, 15h ou 19h (dia útil).' : 'Radar pausado: reative para voltar a receber processos novos.' }}
                        Para calibrar os filtros, veja a <a href="{{ $url(['aba' => 'previa']) }}" class="rd-link" data-link data-no-active>prévia de 30 dias</a>.
                    </p>
                @else
                    <p>Nenhum processo com estes filtros nos últimos 30 dias.</p>
                    <p class="rd-apoio">Vale revisar a classe, o assunto ou a localidade em <a href="{{ route('app.processos.radar.edit', $radar->id) }}" class="rd-link" data-link data-no-active>Editar filtros</a>.</p>
                @endif
            </div>
        @else
            @include('autenticado.processos._radar-tabela', ['linhas' => $linhas, 'aba' => $aba])
        @endif

        <div class="rd-rodape-tabela">
            <div class="rd-toggletip">
                <button type="button" class="rd-toggletip-botao" data-rd-toggletip aria-expanded="false" aria-controls="rd-info-cobertura">
                    TJSP · eproc
                    <svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
                    <span class="rd-sr">: sobre a cobertura</span>
                </button>
                <div class="rd-toggletip-texto" id="rd-info-cobertura" hidden>
                    <strong>{{ Radar::ROTULO_COBERTURA }}.</strong> {{ Radar::EXPLICACAO_COBERTURA }}
                </div>
            </div>
            @if($pagina->total() > 0)
                <nav class="rd-paginacao" aria-label="Páginas dos resultados">
                    <span class="rd-paginacao-faixa">{{ number_format($pagina->firstItem(), 0, ',', '.') }}–{{ number_format($pagina->lastItem(), 0, ',', '.') }} de {{ number_format($pagina->total(), 0, ',', '.') }}</span>
                    @if($pagina->onFirstPage())
                        <span class="rd-pagina-botao" aria-disabled="true"><span class="rd-sr">Página anterior</span><svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></span>
                    @else
                        <a href="{{ $pagina->previousPageUrl() }}" class="rd-pagina-botao" data-link data-no-active data-rd-chave="pag-anterior"><span class="rd-sr">Página anterior</span><svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></a>
                    @endif
                    @if($pagina->hasMorePages())
                        <a href="{{ $pagina->nextPageUrl() }}" class="rd-pagina-botao" data-link data-no-active data-rd-chave="pag-proxima"><span class="rd-sr">Próxima página</span><svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg></a>
                    @else
                        <span class="rd-pagina-botao" aria-disabled="true"><span class="rd-sr">Próxima página</span><svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg></span>
                    @endif
                </nav>
            @endif
        </div>
    </div>

    <dialog class="rd-modal rd-modal-confirmar" id="rd-excluir" aria-labelledby="rd-excluir-titulo" aria-describedby="rd-excluir-texto" data-rd-sem-fundo>
        <div class="rd-modal-caixa">
            <header class="rd-modal-topo">
                <h2 id="rd-excluir-titulo" class="rd-modal-titulo">Excluir “{{ $radar->nome }}”?</h2>
            </header>
            <div class="rd-modal-corpo-simples">
                <p id="rd-excluir-texto">O radar para de avisar e o histórico de {{ number_format($painel['totalNovos'], 0, ',', '.') }} {{ $painel['totalNovos'] === 1 ? 'processo achado' : 'processos achados' }} é apagado. A ação não tem volta. Se quiser só parar os avisos, use Pausar.</p>
            </div>
            <footer class="rd-modal-rodape rd-modal-rodape-simples">
                <form method="POST" action="{{ route('app.processos.radar.destroy', $radar->id) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="rd-botao rd-botao-perigo">Excluir radar</button>
                </form>
                <button type="button" class="rd-botao rd-botao-primario" data-rd-modal-fechar autofocus>Manter radar</button>
            </footer>
        </div>
    </dialog>
@endif
