{{-- Criar ou editar um radar, dentro do painel. Os mesmos campos e a mesma validação nos dois
     casos (RadarDistribuicaoController::validar). A cobertura é escolhida no modal e chega aqui
     como UF no campo escondido; o servidor recusa UF sem índice. --}}
@php
    use App\Services\Monitoramento\RadarDistribuicaoService as Radar;

    $editando = $radar !== null;
    $ufAtual = old('uf', $editando ? Radar::ufDoTribunal($radar->tribunal) : 'SP');
    $ufValida = isset(Radar::COBERTURAS[$ufAtual]);
    $graus = array_map('intval', (array) old('graus', $editando ? ($radar->graus ?? [1]) : [1]));
    $cancelar = $editando ? route('app.processos.radar.show', $radar->id) : route('app.processos.radar.index');
@endphp

<header class="rd-form-topo">
    <h2 class="rd-titulo-painel" tabindex="-1" data-rd-foco>{{ $editando ? 'Editar “'.$radar->nome.'”' : 'Novo radar' }}</h2>
    <p class="rd-apoio">
        @if($editando)
            Alterar a cobertura ou os filtros vale para as próximas leituras: entram os processos distribuídos a partir do momento em que você salvar.
            Os achados anteriores continuam no histórico e nenhum aviso já enviado se repete. Trocar só o nome não muda nada disso.
        @else
            O radar avisa só o que for distribuído depois de criado. Ao salvar, a aba Prévia mostra o que ele teria achado nos últimos 30 dias.
        @endif
    </p>
</header>

@if($errors->any())
    <div class="rd-aviso rd-aviso-erro" role="alert" tabindex="-1" data-rd-erros>
        <strong>Não foi possível salvar.</strong>
        <ul>@foreach($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach</ul>
    </div>
@endif

<form method="POST" action="{{ $editando ? route('app.processos.radar.update', $radar->id) : route('app.processos.radar.store') }}" class="rd-form" id="rd-form"
      data-rd-contagens="{{ route('app.processos.radar.contagens') }}">
    @csrf
    @if($editando) @method('PUT') @endif

    <div class="rd-form-grade">
        <div class="rd-form-principal">
            <div class="rd-campo">
                <label class="rd-rotulo" for="rd-nome">Nome do radar</label>
                <input type="text" id="rd-nome" name="nome" class="rd-campo-texto" maxlength="120" required
                       value="{{ old('nome', $editando ? $radar->nome : '') }}" placeholder="Ex.: Recuperações judiciais em SP"
                       @error('nome') aria-invalid="true" aria-describedby="rd-nome-erro" @enderror>
                @error('nome')<p class="rd-erro-campo" id="rd-nome-erro">{{ $message }}</p>@enderror
            </div>

            <fieldset class="rd-campo">
                <legend class="rd-rotulo">Cobertura</legend>
                <input type="hidden" name="uf" id="rd-form-uf" value="{{ $ufValida ? $ufAtual : '' }}">
                <div class="rd-cobertura-linha">
                    <span class="rd-chip-cobertura" data-rd-cobertura-chip aria-live="polite">
                        <svg class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-6-5.3-6-11a6 6 0 1 1 12 0c0 5.7-6 11-6 11z"/><circle cx="12" cy="10" r="2.2"/></svg>
                        <span data-rd-cobertura-texto>{{ $ufValida ? $ufAtual.' · '.\App\Support\Uf::nome($ufAtual) : 'Nenhuma cobertura selecionada' }}</span>
                    </span>
                    <button type="button" class="rd-botao rd-botao-acao-contorno" data-rd-cobertura-abrir data-alvo="rd-form-uf"
                            @error('uf') aria-describedby="rd-uf-erro" @enderror>
                        <svg class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6l6-2 6 2 6-2v14l-6 2-6-2-6 2z"/><path d="M9 4v14M15 6v14"/></svg>
                        Selecionar cobertura
                    </button>
                    <span class="rd-uf-total" data-rd-uf-total></span>
                </div>
                <p class="rd-ajuda"><strong>{{ Radar::ROTULO_COBERTURA }}.</strong> {{ Radar::EXPLICACAO_COBERTURA }}</p>
                @error('uf')<p class="rd-erro-campo" id="rd-uf-erro">{{ $message }}</p>@enderror
            </fieldset>
        </div>

        {{-- Quantidades no recorte da prévia: preenchidas por JS (RadarDistribuicaoController::contagens)
             a cada filtro marcado; até lá, esqueleto de carregamento. --}}
        <div class="rd-quantidades" data-rd-resumo aria-live="polite" aria-atomic="true">
            <p class="rd-quantidades-total">
                <span class="rd-girando" aria-hidden="true"></span>
                <strong data-rd-total></strong>
                <span data-rd-total-rotulo>Calculando quantos processos batem com estes filtros…</span>
            </p>
            <p class="rd-apoio" data-rd-janela>Contagem sobre os últimos 30 dias da lista de distribuição, o mesmo recorte da prévia.</p>
            <p class="rd-erro-campo" data-rd-contagem-erro hidden>
                Não foi possível calcular as quantidades agora.
                <button type="button" class="rd-link rd-link-botao" data-rd-contagem-repetir>Tentar de novo</button>
            </p>
        </div>
    </div>

    {{-- Os três filtros lado a lado: lista alta e larga o bastante para comparar as quantidades.
         `div[role=group]` em vez de fieldset porque o cabeçalho de cada coluna se alinha por subgrid,
         e a legend de fieldset fica fora da grade. --}}
    <div class="rd-facetas">
        <div class="rd-faceta" role="group" aria-labelledby="rd-f-classes">
            <div class="rd-faceta-topo">
                <p class="rd-rotulo" id="rd-f-classes">Tema: classe processual</p>
                <p class="rd-ajuda">Obrigatório; pode marcar várias.</p>
            </div>
            <div class="rd-faceta-corpo">
                @include('autenticado.processos._radar-checklist', ['nome' => 'classes', 'opcoes' => $opcoes['classes'], 'selecionados' => old('classes', $editando ? $radar->classes : []), 'placeholder' => 'Buscar classe'])
                @error('classes')<p class="rd-erro-campo">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="rd-faceta" role="group" aria-labelledby="rd-f-assuntos">
            <div class="rd-faceta-topo">
                <p class="rd-rotulo" id="rd-f-assuntos">Assunto</p>
                <p class="rd-ajuda">Opcional; estreita o tema.</p>
            </div>
            <div class="rd-faceta-corpo">
                @include('autenticado.processos._radar-checklist', ['nome' => 'assuntos', 'opcoes' => $opcoes['assuntos'], 'selecionados' => old('assuntos', $editando ? ($radar->assuntos ?? []) : []), 'placeholder' => 'Buscar assunto'])
            </div>
        </div>
        <div class="rd-faceta" role="group" aria-labelledby="rd-f-localidades">
            <div class="rd-faceta-topo">
                <p class="rd-rotulo" id="rd-f-localidades">Localidade: comarca ou foro</p>
                <p class="rd-ajuda">Vazio = todas as localidades do índice eproc/TJSP.</p>
            </div>
            <div class="rd-faceta-corpo">
                @include('autenticado.processos._radar-checklist', ['nome' => 'localidades', 'opcoes' => $opcoes['localidades'], 'selecionados' => old('localidades', $editando ? ($radar->localidades ?? []) : []), 'placeholder' => 'Buscar comarca ou foro'])
            </div>
        </div>
    </div>

    <div class="rd-form-grade rd-form-grade--linha">
        <div class="rd-campo">
            <label class="rd-rotulo" for="rd-orgao">Vara ou órgão contém <span class="rd-rotulo-apoio">(opcional)</span></label>
            <input type="text" id="rd-orgao" name="orgao_contem" class="rd-campo-texto" maxlength="120"
                   value="{{ old('orgao_contem', $editando ? $radar->orgao_contem : '') }}" placeholder="Ex.: Falências">
        </div>

        <fieldset class="rd-campo">
            <legend class="rd-rotulo">Grau <span class="rd-rotulo-apoio">(sem marcar = 1º grau)</span></legend>
            <div class="rd-graus">
                <label><input type="checkbox" name="graus[]" value="1" @checked(in_array(1, $graus, true))> <span><span data-rd-nome>1º grau</span> <span class="rd-opcao-n" data-rd-n aria-hidden="true"></span></span></label>
                <label><input type="checkbox" name="graus[]" value="2" @checked(in_array(2, $graus, true))> <span><span data-rd-nome>2º grau</span> <span class="rd-opcao-n" data-rd-n aria-hidden="true"></span></span></label>
            </div>
        </fieldset>
    </div>

    <div class="rd-form-acoes">
        <p class="rd-form-total" aria-hidden="true"><strong data-rd-total-rodape>…</strong> em 30 dias</p>
        <a href="{{ $cancelar }}" class="rd-botao" data-link data-no-active>Cancelar</a>
        <button type="submit" class="rd-botao rd-botao-primario">{{ $editando ? 'Salvar alterações' : 'Criar radar' }}</button>
    </div>
</form>
