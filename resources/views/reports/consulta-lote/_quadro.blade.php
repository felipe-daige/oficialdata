{{-- Quadro de fontes ($quadro, de QuadroFontesPdf): três números, o que exige leitura, e uma
     linha por fonte agrupada por assunto. Usado pelo relatório de consulta e pelo dossiê. --}}
        {{-- 1. Os três números que respondem "deu alguma coisa?". --}}
        <div class="secao">
        <table class="quadro-kpis">
            <tr>
                <td>
                    <div class="quadro-kpi-v">{{ $quadro['total'] }}</div>
                    <div class="quadro-kpi-k">{{ $quadro['total'] === 1 ? 'fonte consultada' : 'fontes consultadas' }}</div>
                </td>
                <td>
                    <div class="quadro-kpi-v" @if(count($quadro['apontamentos'])) style="color:#b91c1c;" @endif>{{ count($quadro['apontamentos']) }}</div>
                    <div class="quadro-kpi-k">com apontamento</div>
                </td>
                <td class="ultimo">
                    <div class="quadro-kpi-v" @if(count($quadro['pendentes'])) style="color:#b45309;" @endif>{{ count($quadro['pendentes']) }}</div>
                    <div class="quadro-kpi-k">{{ count($quadro['pendentes']) === 1 ? 'não confirmada' : 'não confirmadas' }}</div>
                </td>
            </tr>
        </table>

        {{-- 2. O que exige leitura, com o motivo dito pela própria fonte. --}}
        @if(count($quadro['apontamentos']) || count($quadro['pendentes']) || count($quadro['achados'] ?? []))
            @foreach(['Apontamentos' => [$quadro['apontamentos'], '#b91c1c', '#fef2f2'], 'Respostas não confirmadas' => [$quadro['pendentes'], '#b45309', '#fffbeb'], 'Achados a favor do consultado' => [$quadro['achados'] ?? [], '#0f766e', '#f0fdfa']] as $tituloDestaque => [$linhasDestaque, $corDestaque, $fundoDestaque])
                @if(count($linhasDestaque))
                    <div class="quadro-destaque" style="border-left-color: {{ $corDestaque }}; background-color: {{ $fundoDestaque }};">
                        <div class="quadro-destaque-titulo" style="color: {{ $corDestaque }};">{{ $tituloDestaque }}</div>
                        @foreach($linhasDestaque as $linhaDestaque)
                            <div class="quadro-destaque-linha">
                                <strong>{{ $linhaDestaque['titulo'] }}</strong> — {{ $linhaDestaque['rotulo'] }}@if($linhaDestaque['fatos']) · {{ implode(' · ', $linhaDestaque['fatos']) }}@endif
                                @if($linhaDestaque['motivo'] !== '')<div class="quadro-destaque-motivo">{{ $linhaDestaque['motivo'] }}</div>@endif
                            </div>
                        @endforeach
                    </div>
                @endif
            @endforeach
        @elseif($quadro['total'] > 0)
            <div class="quadro-destaque" style="border-left-color:#047857; background-color:#f0fdf4;">
                <div class="quadro-destaque-linha">Nenhuma das fontes consultadas retornou apontamento ou resposta pendente.</div>
            </div>
        @endif
        </div>

        {{-- 3. Todas as fontes, uma linha cada, por assunto. --}}
        @forelse($quadro['grupos'] as $grupoQuadro)
            <div class="secao">
                <div class="secao-header">{{ $grupoQuadro['tema'] }} <span class="meta">{{ count($grupoQuadro['linhas']) }} {{ count($grupoQuadro['linhas']) === 1 ? 'fonte' : 'fontes' }}</span></div>
                <table class="quadro-fontes">
                    <thead>
                        <tr>
                            <th>Fonte</th>
                            <th style="width:32%;">Resultado</th>
                            @if($grupoQuadro['com_registros'])<th style="width:16%; text-align:right;">Registros</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($grupoQuadro['linhas'] as $linhaQuadro)
                        <tr>
                            <td style="border-left:3pt solid {{ $linhaQuadro['hex'] }};">
                                <span class="semi">{{ $linhaQuadro['orgao'] }}</span>@if($linhaQuadro['complemento'] !== '') <span class="quadro-complemento">· {{ $linhaQuadro['complemento'] }}</span>@endif
                                @if($linhaQuadro['marcas'])<sup class="quadro-marca">{{ implode(', ', $linhaQuadro['marcas']) }}</sup>@endif
                            </td>
                            <td><span class="semi" style="color: {{ $linhaQuadro['situacao'] === 'dados' ? '#334155' : $linhaQuadro['hex'] }};">{{ $linhaQuadro['rotulo'] }}</span>@if($linhaQuadro['cartao']) <span class="quadro-complemento">· detalhe {{ str_pad((string) $linhaQuadro['cartao'], 2, '0', STR_PAD_LEFT) }}</span>@endif</td>
                            @if($grupoQuadro['com_registros'])<td style="text-align:right;">{{ $linhaQuadro['registros'] ?? '—' }}</td>@endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @empty
            <div class="secao"><div class="msg">Nenhum resultado por fonte disponível nesta consulta.</div></div>
        @endforelse

        @if($quadro['leituras'] || $quadro['notas'])
            <div class="quadro-notas">
                @if($quadro['leituras'])
                    <div class="quadro-notas-titulo">Abrangência de cada fonte</div>
                    @foreach($quadro['leituras'] as $leituraQuadro)
                        <div><sup class="quadro-marca">{{ $loop->iteration }}</sup> {{ $leituraQuadro }}</div>
                    @endforeach
                @endif
                @foreach($quadro['notas'] as $notaQuadro)
                    <div class="quadro-nota-comum"><strong>Vale para {{ $notaQuadro['fontes'] }} fontes deste relatório.</strong> {{ $notaQuadro['texto'] }}</div>
                @endforeach
            </div>
        @endif

