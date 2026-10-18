{{-- Corpo do relatório de UM processo. Fonte única do individual e do lote — dois markups para o
     mesmo documento divergiriam, e o que divergiria primeiro é a ressalva.
     Payload: ['processo' => Processo, 'eventos' => Collection, 'previaValor' => ?array,
               'calculoSalvo' => ?array{calculo,memoria}]
     Spec: docs/verticais/advocacia/feats/relatorio-pdf-do-processo.md --}}
@php
    $brl = fn ($cents) => 'R$ '.number_format(((int) $cents) / 100, 2, ',', '.');
    $polos = array_filter($processo->polos ?? [], fn ($v) => trim((string) $v) !== '');
    $vinculos = $processo->vinculos ?? collect();
    $calculoSalvo = $calculoSalvo ?? null;
@endphp

@include('reports.partials._sintese', [
    'tituloSintese' => 'Resultado do acompanhamento',
    'fonteSintese' => \App\Support\NomeFonte::de((string) $processo->fonte_chave) ?: ($processo->tribunal ?: 'Acervo processual da conta'),
    'dataSintese' => \App\Support\HoraBr::de($processo->ultima_verificacao_em ?? $processo->ultima_vez_visto_em),
    'procedenciaSintese' => 'Dados do processo e eventos armazenados; cálculos usam parâmetros definidos pelo escritório',
    'indicadoresSintese' => array_filter([
        ['label' => 'Valor da ação', 'valor' => $processo->valor_acao !== null ? 'R$ '.number_format((float) $processo->valor_acao, 2, ',', '.') : '—'],
        !empty($calculoSalvo) ? ['label' => 'Total do débito salvo', 'valor' => $brl($calculoSalvo['memoria']['total_geral_cents'])] : null,
        ['label' => 'Eventos no recorte', 'valor' => $eventos->count()],
    ]),
    'pendenciasSintese' => $processo->possivel_lacuna ? ['Há possível lacuna no histórico; confira o recorte e a origem antes de concluir.'] : [],
    'detalhesSintese' => 'identificação, cálculo salvo e eventos do recorte',
])

<div class="secao">
    <div class="secao-header">
        Identificação
        <span class="meta mono">{{ $processo->numero_formatado ?: $processo->numero_cnj }}</span>
    </div>
    <div class="secao-body">
        <table class="ident">
            <tr>
                <td>
                    <div class="ident-k">Classe</div>
                    <div class="ident-v">{{ $processo->classe ?: '—' }}</div>
                </td>
                <td>
                    <div class="ident-k">Assunto</div>
                    <div class="ident-v">{{ $processo->assunto ?: '—' }}</div>
                </td>
            </tr>
            <tr>
                <td>
                    <div class="ident-k">Área</div>
                    <div class="ident-v">{{ $processo->area ?: '—' }}</div>
                </td>
                <td>
                    <div class="ident-k">Distribuição</div>
                    <div class="ident-v">{{ $processo->distribuicao_em?->format('d/m/Y') ?: '—' }}</div>
                </td>
            </tr>
            <tr>
                <td>
                    <div class="ident-k">Valor da ação</div>
                    <div class="ident-v">
                        {{ $processo->valor_acao ? 'R$ '.number_format((float) $processo->valor_acao, 2, ',', '.') : '—' }}
                    </div>
                </td>
                <td>
                    <div class="ident-k">Tribunal · Grau</div>
                    <div class="ident-v">
                        {{ $processo->tribunal ?: '—' }}@if($processo->grau) · {{ $processo->grau }}º grau @endif
                    </div>
                </td>
            </tr>
        </table>

        @if(!empty($processo->numeros_alternativos))
            <div class="small muted" style="margin-top:5px;">
                Também consta como
                @foreach($processo->numerosAlternativosDetalhados() as $i => $alt)@if($i > 0) · @endif<span class="mono">{{ $alt['numero'] }}</span>@if($alt['outro_tribunal']) ({{ $alt['sigla'] }})@endif @endforeach
            </div>
        @endif
    </div>
</div>

{{-- Débito apurado: vem do CÁLCULO SALVO do usuário, com os juros, a multa e os honorários que ele
     próprio definiu. Fica ACIMA da prévia porque é o número que responde "quanto se cobra deste
     processo" — a prévia responde outra pergunta (quanto o valor da causa vale hoje) e, sozinha,
     subestimaria o débito num documento que vai ao cliente final.
     Ver docs/verticais/advocacia/feats/relatorio-pdf-do-processo.md (F3). --}}
@if(!empty($calculoSalvo))
    @php
        $memoria = $calculoSalvo['memoria'];
        $calculo = $calculoSalvo['calculo'];
        $honorarios = (int) $memoria['sucumbenciais_cents'] + (int) $memoria['contratados_cents'];
    @endphp
    <div class="secao">
        <div class="secao-header">
            Débito atualizado
            <span class="meta">cálculo salvo{{ $calculo->titulo ? ' · '.$calculo->titulo : '' }}</span>
        </div>
        <div class="secao-body">
            <table class="ident">
                <tr>
                    <td>
                        <div class="ident-k">Principal atualizado</div>
                        <div class="ident-v">{{ $brl($memoria['principal_atualizado_cents']) }}</div>
                    </td>
                    <td>
                        <div class="ident-k">Juros</div>
                        <div class="ident-v">{{ $brl($memoria['juros_total_cents']) }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <div class="ident-k">Multa</div>
                        <div class="ident-v">{{ $brl($memoria['multa_cents']) }}</div>
                    </td>
                    <td>
                        <div class="ident-k">Total do débito</div>
                        <div class="ident-v">{{ $brl($memoria['total_geral_cents']) }}</div>
                    </td>
                </tr>
            </table>
            {{-- Honorários FORA do total, nunca somados a ele: sucumbenciais e contratados têm
                 credor e momento próprios, e embuti-los no débito é erro de conta que o executado
                 impugna. É a mesma regra do Motor. --}}
            @if($honorarios > 0)
                <table class="ident" style="margin-top:4px;">
                    <tr>
                        <td>
                            <div class="ident-k">Honorários sucumbenciais</div>
                            <div class="ident-v">{{ $brl($memoria['sucumbenciais_cents']) }}</div>
                        </td>
                        <td>
                            <div class="ident-k">Honorários contratados</div>
                            <div class="ident-v">{{ $brl($memoria['contratados_cents']) }}</div>
                        </td>
                    </tr>
                </table>
            @endif
            @php
                // Montado em PHP e não com diretivas coladas: `@endif@if` seguidos quebram o
                // compilador do Blade, e a linha precisa sair sem espaço antes do ponto final.
                $criterio = implode(' · ', array_filter([
                    $memoria['regime_label'] ?? null,
                    $memoria['base_legal'] ?? null,
                    $calculo->data_correcao ? 'atualizado até '.$calculo->data_correcao->format('d/m/Y') : null,
                ]));
            @endphp
            <div class="small muted" style="margin-top:5px;">
                {{ $criterio }}.
                @if($honorarios > 0)<strong>Honorários não entram no total do débito.</strong>@endif
                {{-- Quem assina o número é o usuário: os parâmetros são dele, e o documento precisa
                     dizer isso a quem o recebe. --}}
                Parâmetros definidos no cálculo salvo do escritório.
                @if(!empty($memoria['defasado']))<strong>Índice ainda não publicado para todo o período</strong> — o valor cobre até a última competência disponível.@endif
            </div>
        </div>
    </div>
@endif

{{-- Valor atualizado: só correção monetária desde a distribuição. Vem com a base explícita porque
     o número circula fora do produto — sem dizer de onde parte, vira compromisso que a fonte do
     tribunal não sustenta. --}}
@if(!empty($previaValor))
    <div class="secao">
        <div class="secao-header">
            Valor da causa atualizado
            <span class="meta">apenas correção monetária</span>
        </div>
        <div class="secao-body">
            <table class="ident">
                <tr>
                    <td>
                        <div class="ident-k">Na distribuição ({{ $previaValor['data_base']->format('d/m/Y') }})</div>
                        <div class="ident-v">{{ $brl($previaValor['base_cents']) }}</div>
                    </td>
                    <td>
                        <div class="ident-k">Corrigido pelo {{ $previaValor['indice_label'] }}</div>
                        <div class="ident-v">{{ $brl($previaValor['total_cents']) }}</div>
                    </td>
                </tr>
            </table>
            <div class="small muted" style="margin-top:5px;">
                {{-- Sem espaço antes do ponto final: a diretiva quebrada em duas linhas deixava
                     " ." no PDF. --}}
                Correção de {{ $brl($previaValor['correcao_cents']) }}@if(!empty($previaValor['corrigido_ate'])) · índice disponível até {{ $previaValor['corrigido_ate'] }}@endif.
                <strong>Não inclui juros, multa, custas ou honorários</strong> — o valor da causa é o
                declarado na distribuição, não o débito apurado do processo.
            </div>
        </div>
    </div>
@endif

<div class="secao">
    <div class="secao-header">Onde tramita</div>
    <div class="secao-body">
        <table class="ident">
            <tr>
                <td>
                    <div class="ident-k">Foro</div>
                    <div class="ident-v">{{ $processo->foro ?: '—' }}</div>
                </td>
                <td>
                    <div class="ident-k">Vara</div>
                    <div class="ident-v">{{ $processo->vara ?: '—' }}</div>
                </td>
            </tr>
            <tr>
                <td>
                    <div class="ident-k">Juiz</div>
                    <div class="ident-v">{{ $processo->juiz ?: '—' }}</div>
                </td>
                <td>
                    <div class="ident-k">Controle</div>
                    <div class="ident-v mono">{{ $processo->extras['controle'] ?? '—' }}</div>
                </td>
            </tr>
        </table>
    </div>
</div>

@if(!empty($polos))
    <div class="secao">
        <div class="secao-header">Partes</div>
        <div class="secao-body">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width:90px;">Polo</th>
                        <th>Parte</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($polos as $papel => $parte)
                        <tr>
                            <td class="mono">{{ $papel }}</td>
                            <td>{{ $parte }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

@if($vinculos->isNotEmpty())
    <div class="secao">
        <div class="secao-header">
            Processos ligados
            <span class="meta">{{ $vinculos->count() }}</span>
        </div>
        <div class="secao-body">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width:130px;">Número</th>
                        <th style="width:70px;">Relação</th>
                        <th>Classe / motivo</th>
                        <th class="center" style="width:60px;">Desde</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($vinculos as $v)
                        <tr>
                            <td class="mono">{{ $v->numeroFormatado() }}</td>
                            <td>{{ $v->rotulo() }}</td>
                            <td>{{ trim(implode(' — ', array_filter([$v->classe, $v->motivo]))) ?: '—' }}</td>
                            <td class="center">{{ $v->vinculado_em?->format('d/m/Y') ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<div class="secao">
    <div class="secao-header">
        Linha do tempo
        <span class="meta">{{ $eventos->count() }} {{ $eventos->count() === 1 ? 'evento' : 'eventos' }} · {{ $recorte['rotulo'] }}</span>
    </div>
    <div class="secao-body">
        @if($eventos->isEmpty())
            <p class="muted">Nenhum evento no recorte selecionado.</p>
        @else
            <table class="table">
                <thead>
                    <tr>
                        <th style="width:52px;">Data</th>
                        <th style="width:74px;">Tipo</th>
                        <th>Evento</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($eventos as $ev)
                        <tr>
                            <td class="mono">{{ $ev['data']->format('d/m/Y') }}</td>
                            <td>
                                {{-- Cor inline: é a MESMA de LinhaDoTempoProcesso::GRUPOS, para o PDF
                                     e a tela nomearem os grupos do mesmo jeito. --}}
                                <span class="badge" style="background-color: {{ $ev['cor'] }};">{{ $ev['badge'] }}</span>
                            </td>
                            <td>
                                <strong>{{ $ev['titulo'] }}</strong>
                                @if(($ev['tipo'] ?? null) === 'alteracao')
                                    <div class="small muted">
                                        de {{ $ev['de'] ?: '—' }} para {{ $ev['para'] ?: '—' }}
                                        · detectado nesta data (o tribunal não informa quando mudou)
                                    </div>
                                @elseif(!empty($ev['texto']) && $ev['texto'] !== $ev['titulo'])
                                    <div class="small muted">{{ $ev['texto'] }}</div>
                                @endif
                                @if(!empty($ev['prazo_em']))
                                    <div class="small"><strong>Prazo a partir de {{ $ev['prazo_em']->format('d/m/Y') }}</strong></div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="small muted" style="margin-top:6px;">
                O tribunal devolve apenas as 5 últimas movimentações por consulta: a trilha de
                andamentos começa em
                {{ $processo->primeira_vez_em?->format('d/m/Y') ?? '—' }}, quando este processo passou
                a ser acompanhado. Petições, audiências e histórico de classes vêm com profundidade
                maior na mesma resposta.
            </div>
        @endif
    </div>
</div>
