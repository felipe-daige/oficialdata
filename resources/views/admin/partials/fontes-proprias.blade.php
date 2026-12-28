@use('App\Services\Rpa\PainelSessoes')

@if (session('erro') || session('sucesso'))
    <p class="adm-aviso {{ session('erro') ? 'rs' : 'ok' }}" role="status">{{ session('erro') ?? session('sucesso') }}</p>
@endif
<nav class="adm-acoes adm-resumo" aria-label="Filtro da prova de vida">
    <a class="odBotao" href="{{ route('app.admin.fontes', ['ver' => 'atencao']) }}">Precisam de atenção</a>
    <a class="odBotao" href="{{ route('app.admin.fontes', ['ver' => 'proprias']) }}">Todas</a>
</nav>
@php
    $linhas = collect($fontesProprias['linhas']);
    if (request('ver') === 'atencao') {
        $linhas = $linhas->reject(fn ($linha) => in_array($linha['estado'], ['funciona', 'desligada'], true));
    }
    $rotulos = ['funciona' => 'Funcionando', 'acessivel' => 'Acessível, consulta não comprovada', 'sem_prova' => 'Sem prova', 'em_confirmacao' => 'Em confirmação', 'com_falha' => 'Com falha', 'fora' => 'Fora da venda', 'desligada' => 'Desligada'];
    $tons = ['funciona' => 'ok', 'acessivel' => 'az', 'sem_prova' => 'ci', 'em_confirmacao' => 'at', 'com_falha' => 'rs', 'fora' => 'rs', 'desligada' => 'ci'];
    $vendas = ['a_venda' => 'À venda', 'suspensa' => 'Suspensa à mão', 'pausada' => 'Pausada no env', 'fora' => 'Fora pelo breaker', 'desligada' => 'Não habilitada'];
    $comoPorta = ['automatico' => 'teste automático', 'tela' => 'tela conferida', 'manual' => 'teste manual'];
    $comoConsulta = ['consulta' => 'consulta real', 'canario' => 'canário de consulta'];
@endphp
<div class="adm-dados" aria-label="Estado de todas as fontes próprias">
    @foreach ($rotulos as $chave => $rotulo)
        <div>
            <span class="rt">{{ $rotulo }}</span>
            <strong>{{ $fontesProprias['contadores'][$chave] }}</strong>
        </div>
    @endforeach
</div>
@forelse ($linhas as $linha)
    @php
        $opcao = $verificacao->opcao($linha['chave']);
    @endphp
    <article class="bloco adm-item" data-fonte="{{ $linha['chave'] }}">
        <h3>{{ $linha['nome'] }}</h3>
        <p class="rt">{{ implode(', ', array_filter([$linha['chave'], $linha['portal']])) }}</p>
        <span class="chip {{ $tons[$linha['estado']] ?? 'ci' }}">{{ $rotulos[$linha['estado']] ?? $linha['estado'] }}@if ($linha['desde'] && $linha['estado'] !== 'funciona') desde {{ PainelSessoes::hora($linha['desde']) }}@endif</span>
        <div class="adm-dados">
            <div><span class="rt">Venda</span><strong>{{ $vendas[$linha['venda']] ?? $linha['venda'] }}</strong></div>
            <div><span class="rt">Porta de entrada</span><strong>{{ match ($linha['porta']['estado']) { 'falha' => 'Falha', 'ok' => 'Responde', default => $linha['porta']['em'] ? 'Teste vencido' : 'Sem teste' } }}</strong>
                @if ($linha['porta']['em'])<span class="rt">{{ implode(', ', array_filter([PainelSessoes::hora($linha['porta']['em']), $comoPorta[$linha['porta']['como']] ?? null])) }}</span>@endif</div>
            <div><span class="rt">Saúde técnica</span><strong>{{ match ($linha['saude']['estado']) { 'falha' => $linha['saude']['como'] === 'sessao' ? 'Sessão caída' : 'Falha publicada', 'instavel' => 'Instável', default => $linha['saude']['como'] === 'sessao' ? 'Sessão viva' : 'Sem falha registrada' } }}</strong></div>
            <div><span class="rt">Consulta funcional</span><strong>{{ $linha['consulta']['em'] ? PainelSessoes::hora($linha['consulta']['em']) : 'Nunca' }}</strong>
                @if ($linha['consulta']['em'])<span class="rt">{{ ($comoConsulta[$linha['consulta']['como']] ?? '').($linha['consulta']['recente'] ? '' : ', antiga') }}</span>@endif</div>
        </div>
        @if ($linha['mensagem']) <p class="rt">{{ $linha['mensagem'] }}</p> @endif
        @if ($opcao['comando'] === null)
            <p class="rt">{{ $opcao['motivo'] }}</p>
        @elseif ($pedida = $verificacao->emAndamento($linha['chave']))
            <p class="rt">Verificação pedida em {{ PainelSessoes::hora($pedida) }}</p>
        @else
            @php
                $custo = $opcao['custo_rotulo'] ?? ($opcao['custo'] > 0 ? 'até '.\App\Support\Dinheiro::brl($opcao['custo']) : 'grátis');
                $paga = ($opcao['pago'] ?? false) || $opcao['custo'] > 0;
                $testePorta = ($opcao['tipo'] ?? null) === 'porta';
                $aviso = $testePorta
                    ? 'Teste de PORTA. A verificação usa '.$custo.' e mede apenas se a origem responde. Rodar agora?'
                    : 'Pedir verificação com custo '.$custo.'?';
            @endphp
            <form method="POST" action="{{ route('app.admin.sessoes.fontes.verificar', $linha['chave']) }}"
                @if ($paga) onsubmit="if (!confirm(@js($aviso))) return false; this.elements.confirmado.value = '1';" @endif>
                @csrf
                <input type="hidden" name="_gaveta" value="fontes-proprias">
                <input type="hidden" name="confirmado" value="0">
                <button type="submit" class="odBotao">{{ $testePorta ? 'Testar porta' : 'Verificar agora' }}</button>
                <span class="rt">{{ $custo }}</span>
                @if ($testePorta)
                    <span class="rt">A prova de porta não prova consulta.</span>
                @endif
            </form>
        @endif
    </article>
@empty
    <p class="vazio">Nenhuma fonte própria neste recorte.</p>
@endforelse
