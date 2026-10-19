{{-- Linhas no formato de RadarDistribuicaoService::linha(). No celular, `data-rotulo` vira o
     rótulo de cada bloco (radar-distribuicao.css). --}}
<div class="rd-tabela-wrap">
    <table class="rd-tabela">
        <thead>
            <tr>
                <th scope="col">Processo</th>
                <th scope="col">Distribuído em</th>
                <th scope="col">Classe e assunto</th>
                <th scope="col">Local</th>
                <th scope="col">Partes</th>
            </tr>
        </thead>
        <tbody>
            @foreach($linhas as $l)
                <tr>
                    <td><span class="rd-numero">{{ $l['numero'] }}</span><span class="rd-sub">{{ $l['grau'] }}º grau</span></td>
                    <td data-rotulo="Distribuído em" style="white-space:nowrap">{{ $l['distribuido_em'] }}</td>
                    <td data-rotulo="Classe e assunto" class="rd-col-classe">{{ $l['classe'] }}@if($l['assunto'] !== '')<span class="rd-sub">{{ $l['assunto'] }}</span>@endif</td>
                    <td data-rotulo="Local" class="rd-col-local">{{ $l['localidade'] }}<span class="rd-sub">{{ $l['orgao'] }}</span></td>
                    <td data-rotulo="Partes" class="rd-col-partes">
                        <span class="rd-polo"><b>Ativo:</b> {{ $l['ativo'] !== '' ? $l['ativo'] : '—' }}</span>
                        <span class="rd-polo"><b>Passivo:</b> {{ $l['passivo'] !== '' ? $l['passivo'] : '—' }}</span>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
