{{--
    Gaveta armazenamento: o que /app/admin/armazenamento mostra. Capacidade do disco, resumo das
    quotas e o uso por conta, com a mesma busca, ordem e paginação, por GET nesta tela.
--}}
@php
    $discoVps = $armazenamentoDados['disco'];
    $resumoQuota = $armazenamentoDados['resumoArmazenamento'];
    $tomQuota = fn (?string $status) => match ($status) {
        'critico', 'limite' => 'rs',
        'atencao' => 'at',
        'ilimitado', 'indisponivel', null => 'ci',
        default => 'ok',
    };
@endphp
@component('admin.partials.gaveta', ['id' => 'armazenamento', 'parametros' => ['q', 'ordenar', 'page'], 'titulo' => 'Armazenamento', 'icone' => 'doc', 'larga' => true])
    <section class="bloco adm-item" aria-labelledby="sistema-disco-titulo">
        <h3 id="sistema-disco-titulo">Capacidade Física da VPS</h3>
        <span class="chip adm-chip-texto {{ $tomQuota($discoVps['status']) }}">{{ $discoVps['status_label'] }}</span>
        <div class="adm-dados">
            <div><span class="rt">Usado</span><strong>{{ $discoVps['usado_formatado'] }}</strong></div>
            <div><span class="rt">Total</span><strong>{{ $discoVps['total_formatado'] }}</strong></div>
            <div><span class="rt">Livre</span><strong>{{ $discoVps['livre_formatado'] }}</strong></div>
            <div><span class="rt">Ocupação</span><strong>{{ $discoVps['percentual'] === null ? '-' : number_format((float) $discoVps['percentual'], 1, ',', '.').'%' }}</strong></div>
        </div>
        <p class="rt">{{ match ($discoVps['status']) {
            'critico' => 'A capacidade está em nível crítico. Planeje a liberação ou expansão do disco imediatamente.',
            'atencao' => 'O disco já cruzou o limite preventivo de 70%. Acompanhe o crescimento e prepare a expansão.',
            'saudavel' => 'A ocupação está abaixo do limite preventivo de 70%.',
            default => 'O sistema de arquivos não informou capacidade e espaço livre nesta leitura.',
        } }} Leitura em {{ \App\Support\HoraBr::agora() }}.</p>
    </section>

    <section class="bloco adm-item" aria-labelledby="sistema-quotas-titulo">
        <h3 id="sistema-quotas-titulo">Quotas dos Planos</h3>
        <div class="adm-dados">
            <div><span class="rt">Uso Lógico Total</span><strong>{{ $resumoQuota['uso_logico_formatado'] }}</strong><span class="rt">Soma que Consome Quota</span></div>
            <div><span class="rt">Arquivos Privados</span><strong>{{ $resumoQuota['uso_filesystem_formatado'] }}</strong><span class="rt">Uploads e Comprovantes</span></div>
            <div><span class="rt">Contas</span><strong>{{ $resumoQuota['contas_total'] }}</strong></div>
            <div><span class="rt">Contas em Risco</span><strong>{{ $resumoQuota['contas_criticas'] }}</strong><span class="rt">{{ $resumoQuota['contas_acima_quota'] }} acima da quota</span></div>
        </div>
        @if ($resumoQuota['erros_leitura'] > 0)
            <p class="adm-aviso at">{{ $resumoQuota['erros_leitura'] }} arquivos ou pastas não puderam ser lidos. O total pode estar parcial.</p>
        @endif
        @if ($resumoQuota['nao_atribuido_bytes'] > 0)
            <p class="adm-aviso at">{{ $resumoQuota['nao_atribuido_formatado'] }} pertencem a pastas cujo usuário já não existe.</p>
        @endif
    </section>

    <section class="bloco" aria-labelledby="sistema-contas-titulo">
        <div class="bt"><h3 id="sistema-contas-titulo">Uso por Conta</h3></div>
        <form class="adm-form ln" method="get" action="{{ route('app.admin.sistema') }}">
            <input type="hidden" name="gaveta" value="armazenamento">
            <div class="adm-campos">
                <label>Buscar Conta
                    <input type="search" name="q" value="{{ $armazenamentoDados['buscaArmazenamento'] }}" placeholder="Nome, e-mail, empresa, CNPJ ou plano">
                </label>
                <label>Ordem
                    <select name="ordenar">
                        @foreach (['uso_desc' => 'Maior Consumo Primeiro', 'percentual_desc' => 'Maior Percentual da Quota', 'nome_asc' => 'Nome, de A a Z'] as $valorOrdem => $rotuloOrdem)
                            <option value="{{ $valorOrdem }}" @selected($armazenamentoDados['ordemArmazenamento'] === $valorOrdem)>{{ $rotuloOrdem }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="odBotao principal" type="submit">Buscar</button>
            </div>
        </form>
        @forelse ($armazenamentoDados['contas'] as $contaQuota)
            @php $donoQuota = $contaQuota['usuario']; @endphp
            {{-- A linha inteira leva à ficha da conta: um alvo só, do tamanho da linha. --}}
            <a class="ln ln-botao" href="{{ route('app.admin.cliente', $donoQuota->id) }}">
                <span class="tx">
                    <span class="dd">{{ trim($donoQuota->name.' '.$donoQuota->sobrenome) ?: 'Usuário '.$donoQuota->id }}</span>
                    <span class="rt">{{ implode(', ', array_filter([$donoQuota->email, $contaQuota['plano_nome']])) }}</span>
                    <span class="rt">Uploads {{ $contaQuota['uploads_formatado'] }}, comprovantes {{ $contaQuota['comprovantes_formatado'] }}</span>
                </span>
                <span><span class="rt">Usado</span><strong>{{ $contaQuota['usado_formatado'] }} de {{ $contaQuota['quota_formatada'] }}</strong></span>
                <span class="adm-selo"><span class="chip adm-chip-texto {{ $tomQuota($contaQuota['status']) }}">{{ $contaQuota['status_label'] }}</span></span>
                @include('admin.partials.icone', ['nome' => 'seta', 'tamanho' => 18])
            </a>
        @empty
            <p class="vazio">Nenhuma conta com esses filtros.</p>
        @endforelse
        @include('admin.partials.paginacao', ['lista' => $armazenamentoDados['contas']])
    </section>
@endcomponent
