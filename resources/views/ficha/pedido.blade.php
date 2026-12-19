{{--
    Um pedido, num endereço só (16/12/2026): na área, `/app/pedido/{codigo}`; pelo link do e-mail, sem conta,
    `/pedidos/{token}`. A tela muda sozinha: Pix, processando, resultado. `$tela` (App\Support\Ficha\PedidoTela) diz qual
    molde abrir e com que dados; sem ela, ou sem JavaScript, vale a ficha simples (`ficha.area.ficha`), que está sempre aqui.

    Resultado com PDF (16/12/2026): o visor mostra as páginas em imagem (App\Support\Ficha\PaginasPdf, js/ficha-visor.js).
    Na certidão ele fica ao lado do resultado, no relatório completo; nos outros, no botão "PDF" do topo. "Gerar com a
    minha marca" abre a janela da marca (App\Services\Ficha\PdfComMarca).
--}}
@extends('ficha.layout', ['telaCheia' => true, 'estiloArea' => true])
@php
    use App\Http\Controllers\Ficha\CompraFichaController;
    use App\Support\Ficha\MarcaFicha;
    $repetir = $daConta && $c['modo'] === 'documento' && $c['estado'] === 'pronto';
    $escura = $tela['escura'] ?? false;
    $resultado = $tela !== null && ! $escura;
    $arquivo = fn (string $caminho) => MarcaFicha::url($caminho).'?v='.filemtime(public_path($caminho));
    $statusTela = CompraFichaController::statusDaTela($c);
    // Só pergunta o andamento enquanto há o que esperar.
    $espera = $c['estado'] === 'producao' || str_ends_with($statusTela, ':lendo');
    $paginas = $paginas ?? [];
    $marcaPdf = $marcaPdf ?? null;
    $temVisor = $resultado && ($c['pdf'] ?? null) && $paginas !== [];
    // A certidão mostra o documento ao lado do resultado; o resto, no botão "PDF" do topo.
    $aoLado = $temVisor && ($tela['nome'] ?? null) === 'resultado-certidao';
    $tipos = array_values(array_unique(array_column($paginas, 'tipo')));
    $fontes = $aoLado ? ($tela['dados']['fontes'] ?? []) : [];
    $comprovantes = count($fontes) > 1;
    $originais = in_array('original', $tipos, true);
    $duasAbas = $comprovantes || count($tipos) > 1;
    $registros = array_replace([], ...array_column($paginas, 'registros'));
    // O relatório completo inclui os originais no fim. A segunda aba filtra os comprovantes.
    $abaInicial = 'ficha';
    // Na tela o nome leva a logo (partials/rotulo-relatorio); onde só cabe texto, FichaDoImovel (Felipe, 16/12/2026).
    $rotuloAba = ['original' => $comprovantes ? 'Comprovantes das consultas' : 'Documento original', 'ficha' => 'Relatório FichaDoImovel'];
    $versao = substr(sha1((string) ($c['pdf'] ?? '').count($paginas)), 0, 8);
@endphp

@section('conteudo')
    <div @class(['a', 'a--avulso', 't-pagina', 't-pagina--escura' => $escura])>
        <header class="t-topo">
            <a class="a-marca" href="{{ MarcaFicha::url($logado ? '/app' : '/') }}" aria-label="{{ MarcaFicha::NOME }}, {{ $logado ? 'pedidos' : 'início' }}">@include('ficha.partials.logo')</a>
            <nav class="t-trilha" aria-label="Trilha">
                @if ($daConta)<a href="{{ MarcaFicha::url('/app/pedidos') }}">Pedidos</a><span aria-hidden="true">›</span>@endif
                <span>{{ $tela['dados']['matricula']['trilha'] ?? $c['ficha'] }}</span>
            </nav>
            @isset($tela["compartilhar"])
                <button type="button" class="mat-enviar mat-desktop" data-mandar>Mandar para o cliente</button>
            @endisset
            @if ($resultado && ($c['pdf'] ?? null))
                @unless ($aoLado)
                    <div class="t-ver" role="group" aria-label="Como ver">
                        <button type="button" aria-pressed="true" data-ver="explicado">Explicado</button>
                        <button type="button" aria-pressed="false" data-ver="pdf">PDF</button>
                    </div>
                @endunless
                <a class="t-baixar" href="{{ $c['pdf'] }}">@include('ficha.partials.icone', ['nome' => 'baixar'])<span>Baixar</span></a>
                {{-- Ao lado de todo "Baixar": o mesmo PDF com a marca da empresa (16/12/2026). --}}
                @if ($marcaPdf)
                    @if ($marcaPdf['pronto'])
                        <a class="t-baixar t-baixar--marca" href="{{ $marcaPdf['pronto'] }}" target="_blank" rel="noopener"><svg class="fi-icone" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"></rect><circle cx="9" cy="9" r="2"></circle><path d="m21 15-4-4-9 9"></path></svg><span>Com a minha marca</span></a>
                    @else
                        <button type="button" class="t-baixar t-baixar--marca" data-marca-abrir><svg class="fi-icone" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"></rect><circle cx="9" cy="9" r="2"></circle><path d="m21 15-4-4-9 9"></path></svg><span>Com a minha marca</span></button>
                    @endif
                @endif
            @endif
            <span class="t-codigo" title="Código do pedido">{{ $c['codigo'] }}</span>
            @include('ficha.partials.tema')
            @if (! $daConta && config('app.ficha_compra'))<a class="a-topo-av__entrar" href="{{ MarcaFicha::url($logado ? '/app' : '/entrar') }}">{{ $logado ? 'Minha conta' : 'Entrar' }}</a>@endif
        </header>
        @isset($tela["compartilhar"])
            @include("ficha.partials.mandar", ["link" => $tela["compartilhar"]])
        @endisset

        <div @class(['t-duo' => $aoLado])>
            <div id="ficha-tela" class="t-tela" data-tela="{{ $tela !== null ? 'abrindo' : 'simples' }}" data-nome="{{ $tela['nome'] ?? '' }}" data-status="{{ $statusTela }}"
                 @if ($espera) data-andamento="{{ $c['url'] }}/andamento" @endif>
                <div class="t-palco" data-palco></div>
                <div class="t-simples a-avulso__miolo">
                    @if ($daConta && ! empty($identificacoes))
                        @include('ficha.partials.identificacao-pessoa')
                    @endif
                    @include('ficha.area.ficha', ['c' => $c, 'marcaPdf' => $marcaPdf])
                </div>
            </div>

            @if ($temVisor)
                {{-- O PDF em páginas. Sem JavaScript as imagens aparecem uma embaixo da outra, e o link abre o PDF. --}}
                <section @class(['t-visor', 't-visor--lado' => $aoLado, 't-visor--comprovantes' => $comprovantes]) data-visor data-aba="{{ $abaInicial }}" data-pdf="{{ $c['pdf'] }}" aria-label="O documento" @unless ($aoLado) hidden @endunless>
                    <div class="t-visor__barra">
                        @if ($duasAbas)
                            <div class="t-visor__abas" role="group" aria-label="Qual documento">
                                @foreach (['ficha', 'original'] as $tipo)
                                    <button type="button" data-visor-aba="{{ $tipo }}" aria-pressed="{{ $tipo === $abaInicial ? 'true' : 'false' }}">@if ($tipo === 'ficha')@include('ficha.partials.rotulo-relatorio') @else{{ $rotuloAba[$tipo] }}@endif</button>
                                @endforeach
                            </div>
                        @else
                            <strong class="t-visor__titulo">@if ($abaInicial === 'ficha')@include('ficha.partials.rotulo-relatorio') @else{{ $rotuloAba[$abaInicial] }}@endif</strong>
                        @endif
                        <span class="t-visor__conta" data-visor-conta aria-live="polite"></span>
                        <div class="t-visor__ferramentas">
                            <button type="button" class="t-visor__botao" data-visor-zoom="-1" aria-label="Diminuir">−</button>
                            <button type="button" class="t-visor__botao" data-visor-zoom="1" aria-label="Aumentar">+</button>
                            <button type="button" class="t-visor__botao" data-visor-cheia aria-label="Ver em tela cheia">@include('ficha.partials.icone', ['nome' => 'olho'])</button>
                        </div>
                    </div>
                    @if ($aoLado && ! $comprovantes)<p class="t-visor__mini">O documento <span>Toque para abrir</span></p>@endif
                    <div class="t-visor__palco" data-visor-palco tabindex="0" aria-label="Páginas do documento">
                        @if ($comprovantes)
                            <section class="t-registros" data-registros hidden>
                                <h2>{{ count($fontes) }} fontes consultadas</h2>
                                <p>Registros da Ficha do Imóvel. Horários de Brasília.</p>
                                @foreach ($fontes as $fonte)
                                    @php $registro = $registros[$fonte['chave']] ?? []; @endphp
                                    <div class="t-registro">
                                        @include('ficha.partials.orgaos', ['logos' => [$fonte['logo']], 'tam' => 'p'])
                                        <div>
                                            <strong>{{ $fonte['nome'] }}</strong>
                                            <span>{{ $registro['hora'] ?? 'Horário não registrado' }}</span>
                                        </div>
                                        <b>{{ ['nada' => 'Nada consta', 'consta' => 'A conferir', 'naosaiu' => 'Sem resposta'][$fonte['situacao']] }}</b>
                                        @if ($originais && !empty($registro['anexo']))
                                            @php $acao = count(array_filter(array_column($registros, 'anexo'))) === 1 ? 'Ver documento original' : 'Ver documentos originais'; @endphp
                                            <button type="button" data-ver-anexo title="{{ $acao }}" aria-label="{{ $acao }} — {{ $fonte['nome'] }}">
                                                @include('ficha.partials.icone', ['nome' => 'documento'])
                                                <span>Ver</span>
                                            </button>
                                        @endif
                                    </div>
                                @endforeach
                                <p>{{ $originais ? 'Documentos originais dos órgãos abaixo.' : 'Este relatório não inclui documentos originais dos órgãos.' }}</p>
                            </section>
                        @endif
                        @foreach ($paginas as $i => $pg)
                            <figure class="t-visor__folha" data-tipo="{{ $pg['tipo'] }}" data-n="{{ $pg['n'] }}">
                                <button type="button" class="t-visor__abrir" data-visor-abrir aria-label="Abrir a página {{ $pg['n'] }} em tela cheia">
                                    <img src="{{ $c['url'] }}/pagina/{{ $pg['n'] }}?v={{ $versao }}" alt="Página {{ $pg['n'] }} de {{ count($paginas) }}: {{ lcfirst($rotuloAba[$pg['tipo']]) }}" width="1400" height="1980" @if ($i > 1) loading="lazy" @endif decoding="async">
                                </button>
                                @if ($i === array_search($pg['tipo'], array_column($paginas, 'tipo'), true))<figcaption>@if ($pg['tipo'] === 'ficha')@include('ficha.partials.rotulo-relatorio') @else{{ $rotuloAba[$pg['tipo']] }}@endif</figcaption>@endif
                            </figure>
                        @endforeach
                    </div>
                    <p class="t-visor__nota">{{ (count($paginas) === 1 ? '1 página' : count($paginas).' páginas').(count($tipos) > 1 ? ': o relatório FichaDoImovel com o documento original no fim, sem alteração' : '') }}.@if ($c['ate']) Guardado até {{ $c['ate'] }}.@endif <a href="{{ $c['pdf'] }}?ver=1" target="_blank" rel="noopener">Abrir o PDF em outra aba</a></p>
                </section>
                <dialog class="t-cheia" data-visor-dialogo aria-label="Documento em tela cheia">
                    <header class="t-cheia__topo">
                        @if ($originais && $duasAbas)
                            <div class="t-cheia__abas" role="group" aria-label="Páginas exibidas">
                                <button type="button" data-cheia-aba="ficha" title="Relatório completo da Ficha do Imóvel">@include('ficha.partials.icone', ['nome' => 'livro'])Relatório</button>
                                <button type="button" data-cheia-aba="original" title="Somente documentos originais">@include('ficha.partials.icone', ['nome' => 'documento'])Originais</button>
                            </div>
                        @else
                            <strong>@include('ficha.partials.rotulo-relatorio')</strong>
                        @endif
                        <div class="t-cheia__acoes" role="group" aria-label="Ações do relatório completo">
                            @if ($marcaPdf)
                                @if ($marcaPdf['pronto'])
                                    <a href="{{ $marcaPdf['pronto'] }}" target="_blank" rel="noopener" title="Abrir relatório com a minha marca">@include('ficha.partials.icone', ['nome' => 'certificado'])Minha marca</a>
                                @else
                                    <button type="button" data-marca-abrir title="Gerar relatório com a minha marca">@include('ficha.partials.icone', ['nome' => 'certificado'])Minha marca</button>
                                @endif
                            @endif
                            <button type="button" data-visor-enviar title="Enviar relatório completo">@include('ficha.partials.icone', ['nome' => 'enviar'])<span>Enviar</span></button>
                            <a class="t-cheia__baixar" href="{{ $c['pdf'] }}" title="Baixar relatório completo">@include('ficha.partials.icone', ['nome' => 'baixar'])Baixar PDF</a>
                        </div>
                        <button type="button" class="t-cheia__fechar" data-visor-fechar aria-label="Fechar visor" autofocus>@include('ficha.partials.icone', ['nome' => 'x'])</button>
                    </header>
                    <div class="t-cheia__palco" data-cheia-palco tabindex="0" aria-label="Páginas do documento"></div>
                    <footer class="t-cheia__pe">
                        <div role="group" aria-label="Navegar pelas páginas">
                            <button type="button" data-passo="-1" aria-label="Página anterior">@include('ficha.partials.icone', ['nome' => 'voltar'])</button>
                            <span data-cheia-conta aria-live="polite"></span>
                            <button type="button" data-passo="1" aria-label="Próxima página">@include('ficha.partials.icone', ['nome' => 'voltar'])</button>
                        </div>
                        <div role="group" aria-label="Zoom">
                            <button type="button" data-escala="-1" aria-label="Diminuir zoom">−</button>
                            <button type="button" data-escala="0" aria-label="Restaurar zoom">100%</button>
                            <button type="button" data-escala="1" aria-label="Aumentar zoom">+</button>
                        </div>
                    </footer>
                </dialog>
            @elseif ($resultado && ($c['pdf'] ?? null))
                {{-- Sem as páginas (o PDF não deu para ler): o PDF do navegador, como antes. --}}
                <section class="t-pdf" data-pdf hidden aria-label="O PDF">
                    <p class="t-pdf__apoio">{{ $c['paginas'] }}.@if ($c['ate']) Disponível até {{ $c['ate'] }}.@endif <a href="{{ $c['pdf'] }}?ver=1" target="_blank" rel="noopener">Abrir em outra aba</a></p>
                    <iframe data-src="{{ $c['pdf'] }}?ver=1#view=FitH" title="PDF do pedido"></iframe>
                </section>
            @endif

            @include('ficha.partials.pagamento-pedido')
        </div>

        @if ($marcaPdf)
            @include('ficha.partials.marca-pedido', ['m' => $marcaPdf])
        @endif
        @if (config('app.ficha_compra') && ! $logado)
            <aside class="a-convite t-convite">
                <div>
                    <h2>Guarde seus pedidos num lugar só</h2>
                    <p>Crie uma senha com o e-mail deste pedido. O link que você abriu continua valendo.</p>
                </div>
                <a class="a-btn a-btn--linha" href="{{ MarcaFicha::url('/senha') }}">Criar a senha</a>
            </aside>
        @endif
        @if ($repetir)
            @include('ficha.partials.gaveta', ['fechar' => 'Fechar e voltar ao resultado'])
        @endif
    </div>
    <link rel="stylesheet" href="{{ $arquivo('css/ficha-tela.css') }}">
    @if ($tela !== null)
        @include('ficha.telas.'.$tela['nome'])
        <script type="application/json" id="ficha-dados">@json($tela['dados'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)</script>
    @endif
@endsection

@push('scripts')
    @if ($tela !== null)
        <script src="{{ $arquivo('js/ficha-tela.js') }}" defer></script>
        <script src="{{ $arquivo('js/ficha-telas/'.$tela['script'].'.js') }}" defer></script>
    @endif
    @if ($temVisor || $marcaPdf)
        <script src="{{ $arquivo('js/ficha-visor.js') }}" defer></script>
    @endif
    <script src="{{ $arquivo('js/ficha-compra.js') }}" defer></script>
    <script src="{{ $arquivo('js/ficha-area.js') }}" defer></script>
    @if ($repetir)
        <script src="{{ $arquivo('js/ficha-painel.js') }}" defer></script>
    @endif
@endpush
