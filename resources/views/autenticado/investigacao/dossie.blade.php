@extends('autenticado.investigacao._painel-estudio', ['titulo' => 'Dossiê do Caso', 'descricao' => 'O caso em cinco páginas, com os comprovantes anexados e um ZIP com os originais e o SHA-256 de cada arquivo.'])

@php
    // Outro nome: `$voltar` é o contrato do painel (array com href e rotulo).
    $voltarCaso = auth()->user()->podeAcessarEstudio()
        ? route('app.investigacao.estudio.index').'#caso/'.$caso->id
        : route('app.investigacao.show', ['id' => $caso->id]);
    $ia = $aberto?->status === \App\Models\DossiePedido::STATUS_REVISAO ? ($aberto->opcoes['ia'] ?? []) : null;
@endphp

@section('acao')
    <a class="odBotao" href="{{ $voltarCaso }}">Voltar ao Caso</a>
@endsection

@section('resumo')
    <b>{{ $caso->nome }}</b>
    @if (filled($caso->finalidade_lgpd))<span>{{ \Illuminate\Support\Str::limit($caso->finalidade_lgpd, 80) }}</span>@endif
@endsection

@section('painel')
    @if ($ia !== null)
        <form method="post" action="{{ route('app.investigacao.dossie.revisar', ['id' => $caso->id, 'pedido' => $aberto->id]) }}" class="dossieForm">
            @csrf
            <h2>Revise a Leitura com IA</h2>
            <p>A IA leu só o que o dossiê imprime. Corrija ou apague o que não estiver certo: cada número é conferido de novo contra o dossiê, e frase apagada sai do PDF. Sem revisão, o PDF mostra "Não Revisada".</p>
            @foreach ($ia['sintese'] ?? [] as $i => $frase)
                <label>Síntese, Frase {{ $i + 1 }}
                    <textarea name="sintese[{{ $i }}][texto]" rows="2">{{ old("sintese.$i.texto", $frase['texto']) }}</textarea>
                </label>
            @endforeach
            @foreach ($ia['hipoteses'] ?? [] as $i => $h)
                <fieldset>
                    <legend>Hipótese {{ $i + 1 }}</legend>
                    @foreach (['hipotese' => 'Hipótese', 'base' => 'Base', 'nao_afirma' => 'Não Afirma'] as $campo => $rotulo)
                        <label>{{ $rotulo }}
                            <textarea name="hipoteses[{{ $i }}][{{ $campo }}]" rows="2">{{ old("hipoteses.$i.$campo", $h[$campo]) }}</textarea>
                        </label>
                    @endforeach
                </fieldset>
            @endforeach
            @foreach ($ia['passos'] ?? [] as $i => $passo)
                <fieldset>
                    <legend>Próximo Passo {{ $i + 1 }}</legend>
                    <label>Passo<input type="text" name="passos[{{ $i }}][passo]" value="{{ old("passos.$i.passo", $passo['passo']) }}"></label>
                    <label>Motivo<input type="text" name="passos[{{ $i }}][motivo]" value="{{ old("passos.$i.motivo", $passo['motivo']) }}"></label>
                </fieldset>
            @endforeach
            @if (($ia['recusadas'] ?? 0) > 0)
                <p class="nota">{{ $ia['recusadas'] === 1 ? 'Uma frase da IA citava número' : $ia['recusadas'].' frases da IA citavam números' }} fora do dossiê e já foram apagadas.</p>
            @endif
            <div class="botoes">
                <button type="submit" name="acao" value="revisei" class="odBotao principal">Revisei, Gerar o Dossiê</button>
                <button type="submit" name="acao" value="sem_revisar" class="odBotao">Gerar sem Revisar</button>
            </div>
        </form>
    @elseif ($aberto)
        <div class="dossieForm" role="status">
            <h2>{{ $aberto->rotuloStatus() }}</h2>
            <p>Pedido de {{ \App\Support\HoraBr::de($aberto->created_at, 'd/m/Y \à\s H:i') }}{{ ($aberto->opcoes['leitura'] ?? false) ? ', com Leitura com IA' : '' }}. Esta tela se atualiza sozinha.</p>
        </div>
        <script>setTimeout(() => location.reload(), 8000);</script>
    @else
        <form method="post" action="{{ route('app.investigacao.dossie', ['id' => $caso->id]) }}" class="dossieForm">
            @csrf
            <h2>Gerar o Dossiê</h2>
            <p>Respostas do caso, quem está nele e a rede, patrimônio, linha do tempo, o que o dossiê não cobre e os comprovantes das consultas. Nenhuma consulta nova é feita.</p>
            <label class="opcao">
                <input type="checkbox" class="odMarca" name="leitura" value="1" @checked(old('leitura'))>
                <span><b>Incluir Leitura com IA</b><br><small>Síntese, hipóteses de trabalho e próximos passos, escritos só a partir do dossiê. Você revisa o texto antes de o PDF sair.</small></span>
            </label>
            <div class="botoes">
                <button type="submit" class="odBotao principal">Gerar Dossiê ({{ $preco > 0 ? \App\Support\Dinheiro::brl($preco) : 'Incluso no Plano' }})</button>
            </div>
        </form>
    @endif

    @if ($falhou)
        <p role="alert">O último pedido falhou: {{ $falhou->erro ?: 'motivo não informado' }}</p>
    @endif

    @if ($prontos->isNotEmpty())
        <h2>Dossiês Prontos</h2>
        <div class="reportList">
            @foreach ($prontos as $p)
                <article>
                    <div>
                        <h2 data-titulo-estudio>{{ \App\Support\HoraBr::de($p->concluido_em, 'd/m/Y \à\s H:i') }}</h2>
                        <small>{{ number_format((int) $p->paginas, 0, ',', '.') }} páginas{{ array_key_exists('ia', $p->opcoes ?? []) && ($p->opcoes['ia'] ?? null) ? ', com Leitura com IA' : '' }}</small>
                    </div>
                    <div class="reportActions">
                        <a class="odBotao" href="{{ route('app.investigacao.dossie.baixar', ['id' => $caso->id, 'pedido' => $p->id, 'formato' => 'pdf']) }}">Baixar PDF</a>
                        <a class="odBotao" href="{{ route('app.investigacao.dossie.baixar', ['id' => $caso->id, 'pedido' => $p->id]) }}">Baixar ZIP</a>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
@endsection
