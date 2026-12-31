{{--
    Gaveta larga com pautas, perguntas do banco e derivadas do catálogo (`?gaveta=perguntas`).
    Só é montada quando pedida, porque as derivadas são centenas. Editores em `?pauta=` e
    `?pergunta=`; "Corrigir" abre a pergunta nova já preenchida com a derivada (`&corrigir=`).
    Recebe o retorno de AdminPerguntasController::dadosLista().
--}}
@php
    $coberturaChip = ['nacional' => ['ok', 'Nacional'], 'por_uf' => ['az', 'Por UF'], 'sem_entrega' => ['at', 'Sem Entrega'], 'fora_do_catalogo' => ['ci', 'Fora do Catálogo']];
@endphp
@component('admin.partials.gaveta', ['id' => 'perguntas', 'titulo' => 'Perguntas e Pautas', 'icone' => 'balao', 'larga' => true])
    <p class="adm-nota">Pergunta de negócio aponta para as fontes que a respondem; pauta é uma lista ordenada de perguntas. As {{ $totalUniverso }} perguntas do universo incluem as derivadas do catálogo. Para corrigir uma derivada, grave uma pergunta com a mesma chave: a do banco vence, sem deploy.</p>

    <section class="bloco">
        <div class="bt">
            <h2>Pautas</h2>
            <a class="odBotao" href="{{ route('app.admin.ofertas', ['pauta' => 'nova']) }}">@include('admin.partials.icone', ['nome' => 'mais', 'tamanho' => 18]) Nova Pauta</a>
        </div>
        @forelse ($pautas as $p)
            <div class="ln">
                <div class="tx">
                    <span class="dd">{{ $p->rotulo }}</span>
                    <span class="rt">{{ $p->chave }}, {{ $p->perguntas_count === 1 ? '1 pergunta' : $p->perguntas_count.' perguntas' }}, {{ $p->tipo_pessoa ?? 'PF e PJ' }}</span>
                </div>
                <span class="adm-selo"><span class="chip {{ $p->ativo ? 'ok' : 'ci' }}">{{ $p->ativo ? 'Ativa' : 'Inativa' }}</span></span>
                <a class="odBotao" href="{{ route('app.admin.ofertas', ['pauta' => $p->id]) }}" aria-label="Editar a pauta {{ $p->rotulo }}">Editar</a>
            </div>
        @empty
            <p class="vazio">Nenhuma pauta cadastrada.</p>
        @endforelse
    </section>

    <section class="bloco">
        <div class="bt">
            <h2>Perguntas Gravadas no Banco</h2>
            <a class="odBotao" href="{{ route('app.admin.ofertas', ['pergunta' => 'novo']) }}">@include('admin.partials.icone', ['nome' => 'mais', 'tamanho' => 18]) Nova Pergunta</a>
        </div>
        @forelse ($perguntas as $q)
            @php
                [$cor, $rotuloCobertura] = $coberturaChip[$q->cobertura] ?? ['ci', $q->cobertura];
            @endphp
            <div class="ln">
                <div class="tx">
                    <span class="dd">{{ $q->rotulo }}</span>
                    <span class="rt">{{ $q->chave }}, eixo {{ $q->eixo }}, {{ count((array) $q->fontes) }} {{ count((array) $q->fontes) === 1 ? 'fonte' : 'fontes' }}, {{ count((array) $q->padrao) }} no padrão</span>
                </div>
                <span class="adm-selo">
                    <span class="chip {{ $cor }}">{{ $rotuloCobertura }}</span>
                    @unless ($q->ativo)
                        <span class="chip ci">Inativa</span>
                    @endunless
                </span>
                <a class="odBotao" href="{{ route('app.admin.ofertas', ['pergunta' => $q->id]) }}" aria-label="Editar a pergunta {{ $q->rotulo }}">Editar</a>
            </div>
        @empty
            <p class="vazio">Nenhuma pergunta no banco.</p>
        @endforelse
    </section>

    <section class="bloco" id="perguntas-derivadas">
        <div class="bt">
            <h2>Derivadas do Catálogo</h2>
        </div>
        <div class="ln">
            <div class="tx">
                <span class="rt">Somente leitura. {{ count($derivadas) }} perguntas montadas a partir dos tribunais e das compostas, sem linha no banco.</span>
            </div>
        </div>
        <div class="ln">
            <label class="tx">Buscar Derivada
                <input type="search" placeholder="Rótulo, chave ou texto" autocomplete="off"
                       oninput="var q=this.value.toLowerCase();document.querySelectorAll('#perguntas-derivadas [data-busca]').forEach(function(r){r.style.display=(q!==''&&r.dataset.busca.indexOf(q)<0)?'none':''})">
            </label>
        </div>
        @foreach ($derivadas as $d)
            <div class="ln" data-busca="{{ mb_strtolower($d->rotulo.' '.$d->chave.' '.$d->texto) }}">
                <div class="tx">
                    <span class="dd">{{ $d->rotulo }}</span>
                    <span class="rt">{{ $d->chave }}, {{ count($d->fontes) }} {{ count($d->fontes) === 1 ? 'fonte' : 'fontes' }}</span>
                </div>
                <a class="odBotao" href="{{ route('app.admin.ofertas', ['pergunta' => 'novo', 'corrigir' => $d->chave]) }}" aria-label="Corrigir a derivada {{ $d->rotulo }}">Corrigir</a>
            </div>
        @endforeach
    </section>
    @slot('rodape')
        <button type="button" class="odBotao" data-fechar>Fechar</button>
    @endslot
@endcomponent
