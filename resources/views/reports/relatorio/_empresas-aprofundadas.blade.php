@use('App\Services\Relatorios\MontarRelatorio')
<div>
    <table class="sec"><tr><td class="sec-n-td"><span class="sec-n">{{ $num['empresas'] }}</span></td><td class="sec-t">Diligência nas empresas vinculadas</td></tr></table>
    <p class="nota">Empresas ativas vinculadas diretamente ao alvo, selecionadas por maior capital social. O vínculo da base RFB é um indício quando identificado por CPF mascarado e nome. Apontamentos da empresa não são dívidas ou processos pessoais do alvo e não alteram sua classificação. Não inclui crédito nem pesquisa recursiva.</p>
    @if(empty($empresasAprofundadas))
        <p class="txt">Não foi possível localizar empresas ativas elegíveis na base consultada. Isso não prova ausência de vínculos. O adicional reservado para empresas não encontradas foi devolvido ao saldo.</p>
    @endif
    @foreach($empresasAprofundadas ?? [] as $empresa)
        <div class="bloco" style="margin-top:5mm;">
            <h3>{{ $empresa['alvo']['nome'] }}</h3>
            <p class="nota">CNPJ <span style="white-space:nowrap;">{{ $empresa['alvo']['documento'] }}</span> · Vínculo do alvo: {{ $empresa['vinculo'] }}</p>
            <p class="txt">Classificação da empresa: <strong>{{ $empresa['semaforo']['rotulo'] }}</strong></p>
            @foreach($empresa['achados'] as $achado)<p class="nota">{{ $achado }}</p>@endforeach
            <table class="t">
                <thead><tr><th>FONTE · COBERTURA</th><th>RESULTADO DA EMPRESA</th></tr></thead>
                <tbody>
                @foreach(array_merge($empresa['certidoes'], $empresa['dividas'], $empresa['sancoes']) as $fonte)
                    <tr><td>{{ $fonte['rotulo'] }}@if($fonte['uf'] && $comUf($fonte)) · {{ $fonte['uf'] }}@endif</td><td>{{ MontarRelatorio::badge($fonte['situacao'])[0] }}@if($fonte['status_texto'])<div class="det">{{ $fonte['status_texto'] }}</div>@endif</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @foreach($empresa['processos'] as $tribunal)
            <div style="margin-top:4mm;">
                <h4>{{ $empresa['alvo']['nome'] }} · {{ $tribunal['rotulo'] }}</h4>
                <p class="nota">{{ $tribunal['total'] }} processos informados. {{ MontarRelatorio::badge($tribunal['situacao'])[0] }}</p>
                @if($tribunal['aviso'])<p class="aviso">{{ $tribunal['aviso'] }}</p>@endif
                @if(!empty($tribunal['mostrados']))
                    <table class="t proc"><thead><tr><th>NÚMERO · DISTRIBUIÇÃO</th><th>CLASSE · ASSUNTO</th><th class="r">VALOR</th></tr></thead><tbody>
                    @foreach($tribunal['mostrados'] as $processo)
                        <tr><td>{{ $processo['numero'] }}<div class="det">{{ $processo['distribuicao'] }}</div></td><td>{{ $processo['classe'] }}<div class="det">{{ $processo['assunto'] }}</div></td><td class="r">{{ $processo['valor'] ?: 'Não informado' }}</td></tr>
                    @endforeach
                    </tbody></table>
                @endif
            </div>
        @endforeach
        @foreach($empresa['nao_consultadas'] as $fonte)
            <p class="nota">{{ $empresa['alvo']['nome'] }} · {{ $fonte['rotulo'] }}: não consultada. {{ $fonte['motivo_exclusao'] ?? '' }}</p>
        @endforeach
    @endforeach
    @php $devolvido = (float) data_get($pedido->composicao, 'estornos_parciais.empresas', 0); @endphp
    @if($devolvido > 0)<p class="nota">Adicional devolvido por empresas não encontradas: R$ {{ number_format($devolvido, 2, ',', '.') }}.</p>@endif
</div>
