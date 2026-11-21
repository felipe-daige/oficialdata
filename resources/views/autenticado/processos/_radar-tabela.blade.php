{{-- Linhas no formato de RadarDistribuicaoService::linha(). Quatro colunas legíveis; grau,
     assunto, órgão, partes e o histórico do aviso ficam no detalhe expansível da linha. Painel
     estreito (container query) vira blocos com rótulo, sem rolagem lateral da página. --}}
<div class="rd-tabela-wrap">
    <table class="rd-tabela">
        <caption class="rd-sr">{{ $aba === 'previa' ? 'Prévia de 30 dias' : 'Novos processos' }}, do mais recente para o mais antigo</caption>
        <thead>
            <tr>
                <th scope="col">Processo</th>
                <th scope="col">Classe</th>
                <th scope="col">Comarca</th>
                <th scope="col" aria-sort="descending">Distribuição <span aria-hidden="true">↓</span></th>
                <th scope="col" class="rd-col-detalhe"><span class="rd-sr">Detalhes</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach($linhas as $l)
                @php $det = 'rd-det-'.$aba.'-'.$l['id']; @endphp
                <tr class="rd-linha">
                    <td data-rotulo="Processo">
                        <span class="rd-numero">{{ $l['numero'] }}</span>
                        @if($aba === 'previa')
                            @if($l['no_radar'] ?? false)
                                <span class="rd-selo rd-selo-radar">No radar</span>
                            @else
                                <span class="rd-selo rd-selo-previa">Só na prévia</span>
                            @endif
                        @endif
                    </td>
                    <td data-rotulo="Classe">{{ $l['classe'] }}</td>
                    <td data-rotulo="Comarca">{{ $l['localidade'] !== '' ? $l['localidade'] : '—' }}</td>
                    @php [$dia, $hora] = array_pad(explode(' ', (string) ($l['distribuido_em'] ?? '—'), 2), 2, null); @endphp
                    <td data-rotulo="Distribuição" class="rd-col-data">{{ $dia }}@if($hora)<span class="rd-hora">{{ $hora }}</span>@endif</td>
                    <td class="rd-col-detalhe">
                        <button type="button" class="rd-botao-icone rd-detalhe-botao" data-rd-detalhe aria-expanded="false" aria-controls="{{ $det }}">
                            <span class="rd-sr">Detalhes do processo {{ $l['numero'] }}</span>
                            <span class="rd-detalhe-rotulo" aria-hidden="true">Detalhes</span>
                            <svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                        </button>
                    </td>
                </tr>
                <tr class="rd-linha-detalhe" id="{{ $det }}" hidden>
                    <td colspan="5">
                        <dl class="rd-detalhes">
                            <div><dt>Grau</dt><dd>{{ $l['grau'] }}º grau</dd></div>
                            <div><dt>Assunto</dt><dd>{{ $l['assunto'] !== '' ? $l['assunto'] : '—' }}</dd></div>
                            <div class="rd-detalhes-largo"><dt>Órgão</dt><dd>{{ $l['orgao'] !== '' ? $l['orgao'] : '—' }}</dd></div>
                            <div class="rd-detalhes-largo"><dt>Polo ativo</dt><dd>{{ $l['ativo'] !== '' ? $l['ativo'] : '—' }}</dd></div>
                            <div class="rd-detalhes-largo"><dt>Polo passivo</dt><dd>{{ $l['passivo'] !== '' ? $l['passivo'] : '—' }}</dd></div>
                            @if($aba === 'novos')
                                <div><dt>Achado em</dt><dd>{{ $l['achado_em'] ?? '—' }}</dd></div>
                                <div><dt>Aviso por e-mail</dt><dd>{{ $l['notificado_em'] ? 'Enviado em '.$l['notificado_em'] : 'Ainda não enviado' }}</dd></div>
                            @else
                                <div class="rd-detalhes-largo"><dt>Situação</dt><dd>{{ ($l['no_radar'] ?? false) ? 'Também está em Novos processos: entrou no aviso do radar.' : 'Só na prévia: anterior aos filtros atuais (ou distribuído com o radar pausado). Não gera aviso.' }}</dd></div>
                            @endif
                        </dl>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
