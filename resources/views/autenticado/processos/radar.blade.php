<x-abas-produto familia="processos" atual="radar" />
<link rel="stylesheet" href="{{ asset('css/radar-distribuicao.css') }}?v={{ filemtime(public_path('css/radar-distribuicao.css')) }}">
{{-- Radar de distribuição: processo NOVO por tema e região, sem parte conhecida. Lê o índice da
     Lista de Distribuição do eproc do TJSP (RadarDistribuicaoService). Só admin no teste.
     Doc: docs/produtos/monitoramento-processos/radar-distribuicao.md --}}
@php
    $radares = $radares ?? collect();
    $opcoes = $opcoes ?? ['classes' => [], 'assuntos' => [], 'localidades' => []];
    $grausVelhos = array_map('intval', (array) old('graus', [1]));
@endphp

<div class="rd-pagina">
    <header class="rd-cabecalho">
        <h1>Radar de distribuição</h1>
        <p>Receba os processos novos de um tema numa região, no mesmo dia em que são distribuídos.</p>
    </header>

    <div class="rd-aviso">
        <strong>Fase de teste, visível só para admin.</strong>
        Cobertura: eproc do TJSP, 1º e 2º grau. Processos distribuídos pelo e-SAJ ficam de fora.
        A lista é lida às 06:30 e, em dia útil, às 11h, 15h e 19h. As partes vêm só pelo nome, sem
        CPF/CNPJ, e o radar não traz a petição inicial nem os anexos.
    </div>

    @if(session('ok'))
        <div class="rd-flash" role="status">{{ session('ok') }}</div>
    @endif
    @if($errors->any())
        <div class="rd-flash rd-erro" role="alert">
            @foreach($errors->all() as $erro)<div>{{ $erro }}</div>@endforeach
        </div>
    @endif

    <div class="rd-grade">
        <section class="rd-cartao" aria-labelledby="rd-novo">
            <h2 id="rd-novo">Novo radar</h2>
            <p class="rd-ajuda">Avisa só o que for distribuído depois de criado. Ao salvar, você vê o que ele teria achado nos últimos 30 dias.</p>

            <form method="POST" action="{{ route('app.processos.radar.store') }}">
                @csrf
                <label class="rd-campo">
                    <span class="rd-rotulo">Nome do radar</span>
                    <input type="text" name="nome" class="rd-input" maxlength="120" required value="{{ old('nome') }}" placeholder="Ex.: Recuperações judiciais em SP">
                </label>

                <div class="rd-campo">
                    <span class="rd-rotulo">Tema: classe processual <small>(obrigatório, pode marcar várias)</small></span>
                    @include('autenticado.processos._radar-checklist', ['nome' => 'classes', 'opcoes' => $opcoes['classes'], 'selecionados' => old('classes', []), 'placeholder' => 'Buscar classe'])
                </div>

                <div class="rd-campo">
                    <span class="rd-rotulo">Assunto <small>(opcional, estreita o tema)</small></span>
                    @include('autenticado.processos._radar-checklist', ['nome' => 'assuntos', 'opcoes' => $opcoes['assuntos'], 'selecionados' => old('assuntos', []), 'placeholder' => 'Buscar assunto'])
                </div>

                <div class="rd-campo">
                    <span class="rd-rotulo">Região: comarca ou foro <small>(vazio = estado todo)</small></span>
                    @include('autenticado.processos._radar-checklist', ['nome' => 'localidades', 'opcoes' => $opcoes['localidades'], 'selecionados' => old('localidades', []), 'placeholder' => 'Buscar comarca ou foro'])
                </div>

                <label class="rd-campo">
                    <span class="rd-rotulo">Vara ou órgão contém <small>(opcional)</small></span>
                    <input type="text" name="orgao_contem" class="rd-input" maxlength="120" value="{{ old('orgao_contem') }}" placeholder="Ex.: Falências">
                </label>

                <div class="rd-campo">
                    <span class="rd-rotulo">Grau</span>
                    <div class="rd-graus">
                        <label><input type="checkbox" name="graus[]" value="1" @checked(in_array(1, $grausVelhos, true))> 1º grau</label>
                        <label><input type="checkbox" name="graus[]" value="2" @checked(in_array(2, $grausVelhos, true))> 2º grau</label>
                    </div>
                </div>

                <button type="submit" class="rd-botao rd-botao-primario">Criar radar</button>
            </form>
        </section>

        <section class="rd-cartao" aria-labelledby="rd-lista">
            <h2 id="rd-lista">Seus radares</h2>
            @forelse($radares as $r)
                <div class="rd-radar">
                    <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
                        <a class="rd-nome" href="{{ route('app.processos.radar.show', $r->id) }}" data-link>{{ $r->nome }}</a>
                        <span class="rd-estado {{ $r->ativo ? 'rd-ativo' : 'rd-pausado' }}">{{ $r->ativo ? 'Ativo' : 'Pausado' }}</span>
                    </div>
                    <div class="rd-chips">
                        @foreach($r->classes as $c)<span class="rd-chip">{{ $c }}</span>@endforeach
                        <span class="rd-chip">{{ $r->localidades ? count($r->localidades).' região(ões)' : 'Estado todo' }}</span>
                    </div>
                    <div class="rd-meta">
                        {{ $r->achados_count }} {{ $r->achados_count === 1 ? 'processo achado' : 'processos achados' }}
                        @if($r->achados_max_achado_em) · último em {{ \Illuminate\Support\Carbon::parse($r->achados_max_achado_em)->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }} @endif
                        · criado em {{ $r->desde->copy()->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}
                    </div>
                </div>
            @empty
                <p class="rd-vazio">Nenhum radar ainda. Crie o primeiro ao lado.</p>
            @endforelse
        </section>
    </div>
</div>
