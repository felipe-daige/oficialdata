@php
    use App\Support\Pdf\Ficha;

    $maximo = Ficha::LINHAS_MAX;
    // Família e veículos lado a lado quando os dois cabem; senão, um embaixo do outro.
    $blocosPessoas = [];
    if (! $f['pj'] && $parte === 'patrimonio' && $f['familia']) {
        $blocosPessoas[] = ['titulo' => 'Família', 'icone' => 'pessoas', 'total' => count($f['familia']), 'unidade' => count($f['familia']) === 1 ? 'Parente' : 'Parentes',
            'comercial' => (bool) array_filter(array_column($f['familia'], 'comercial')),
            'linhas' => array_map(fn ($p) => ['icone' => 'perfil', 'placa' => null, 'texto' => $p['nome'], 'sub' => $p['detalhe'], 'pilula' => $p['papel'], 'valor' => null, 'selos' => []], array_slice($f['familia'], 0, $maximo))];
    }
    if ($f['veiculos'] && ($f['pj'] ? $parte === 'socios' : $parte === 'patrimonio')) {
        $blocosPessoas[] = ['titulo' => 'Veículos', 'icone' => 'carro', 'total' => count($f['veiculos']), 'unidade' => count($f['veiculos']) === 1 ? 'Veículo' : 'Veículos', 'comercial' => true,
            'linhas' => array_map(fn ($v) => ['icone' => 'carro', 'placa' => $v['placa'], 'texto' => $v['modelo'], 'sub' => $v['ano'], 'pilula' => null, 'valor' => $v['fipe'],
                'selos' => $v['restricoes'] ? array_map(fn ($r) => ['texto' => $r, 'tom' => 'alerta'], $v['restricoes']) : [['texto' => 'Sem Restrição', 'tom' => 'ok']]], array_slice($f['veiculos'], 0, $maximo))];
    }
    $lado = count($blocosPessoas) === 2 && max(array_map(fn ($b) => count($b['linhas']), $blocosPessoas)) <= 8;
@endphp

@if ($parte === 'patrimonio')
    @include('pdf._secao', ['titulo' => 'Patrimônio Localizado', 'icone' => 'cartao', 'notaSecao' => null])
    <div class="faixa numeros inteiro">
        <table>
            <tr>
                @foreach ($f['patrimonio'] as $numero)
                    <td style="width: 33%">
                        <table>
                            <tr>
                                <td style="width: 52px"><div class="caixa"><img src="{{ $icone($numero['icone']) }}" width="16" height="16" alt=""></div></td>
                                <td>
                                    <div class="apoio" style="font-weight: 600">{{ $numero['rotulo'] }}</div>
                                    <div class="n">{{ number_format($numero['n'], 0, ',', '.') }}</div>
                                    <div class="apoio">{{ $numero['apoio'] }}</div>
                                </td>
                            </tr>
                        </table>
                    </td>
                @endforeach
            </tr>
        </table>
    </div>

    @php
        $enderecos = $f['contatos']['localizacao'];
        $principal = $enderecos[0] ?? null;
        $outrosContatos = array_merge(array_slice($enderecos, 1), $f['contatos']['telefone'], $f['contatos']['email']);
        $totalContatos = count($outrosContatos);
        $outrosContatos = array_slice($outrosContatos, 0, $maximo);
        $comercialContato = (bool) array_filter(array_column(array_merge(...array_values($f['contatos'])), 'comercial'));
        $partesContato = array_filter([
            count($enderecos) ? number_format(count($enderecos), 0, ',', '.').(count($enderecos) === 1 ? ' Endereço' : ' Endereços') : null,
            count($f['contatos']['telefone']) ? number_format(count($f['contatos']['telefone']), 0, ',', '.').(count($f['contatos']['telefone']) === 1 ? ' Telefone' : ' Telefones') : null,
            count($f['contatos']['email']) ? number_format(count($f['contatos']['email']), 0, ',', '.').(count($f['contatos']['email']) === 1 ? ' E-mail' : ' E-mails') : null,
        ]);
    @endphp
    @include('pdf._secao', ['titulo' => 'Contatos', 'icone' => 'alfinete', 'notaSecao' => implode(', ', $partesContato)])
    @if ($comercialContato)
        <div style="position: relative; height: 0"><div style="position: absolute; right: 0; top: -34px">@include('pdf._selo', ['estado' => 'Comercial', 'tom' => 'fonte'])</div></div>
    @endif
    @if ($totalContatos > $maximo)
        @include('pdf._ressalva', ['rotuloRessalva' => 'Recortado', 'texto' => 'Mostra '.$maximo.' de '.number_format($totalContatos, 0, ',', '.').' contatos. A lista inteira fica na ficha, na plataforma.'])
    @endif
    @if ($principal)
        <div class="quadro inteiro" style="padding: 16px 20px">
            <table>
                <tr>
                    <td style="width: 52px; vertical-align: middle"><div class="caixa" style="width: 40px; height: 40px; background-color: #edf1f6; border-radius: 8px; text-align: center"><img src="{{ $icone('alfinete') }}" width="16" height="16" style="margin-top: 12px" alt=""></div></td>
                    <td style="vertical-align: middle">
                        <div style="font-size: 16px; line-height: 20px; font-weight: 700">{{ $principal['linha'] }}</div>
                        @if ($principal['local'] !== '')
                            <div class="apoio" style="margin-top: 4px">{{ $principal['local'] }}</div>
                        @endif
                    </td>
                    <td style="width: 150px; text-align: right; vertical-align: middle">
                        @include('pdf._selo', ['estado' => $f['pj'] ? 'Sede' : 'Mais Recente', 'tom' => 'info'])
                        <div class="apoio" style="margin-top: 4px">{{ str_replace('Visto em', 'Em', $periodo($principal['inicio'], $principal['fim'])) }}</div>
                    </td>
                </tr>
            </table>
        </div>
    @endif
    @if ($outrosContatos)
        <table class="tabela" @if ($principal) style="margin-top: 8px" @endif>
            @foreach ($outrosContatos as $contato)
                <tr>
                    <td style="width: 20px"><img src="{{ $icone(isset($contato['tipo']) ? ($contato['tipo'] === 'E-mail' ? 'email' : 'telefone') : 'alfinete') }}" width="16" height="16" class="icone" alt=""></td>
                    @if (isset($contato['tipo']))
                        <td style="width: 290px" class="mono junto">{{ $contato['linha'] }}</td>
                        <td style="width: 140px; text-align: center">@include('pdf._pilula', ['texto' => $contato['tipo']])</td>
                    @else
                        <td style="width: 438px" colspan="2">{{ $contato['linha'] }}@if ($contato['local'] !== '')<div class="sub">{{ $contato['local'] }}</div>@endif</td>
                    @endif
                    <td style="width: 140px" class="apoio">{{ $periodo($contato['inicio'], $contato['fim']) }}</td>
                </tr>
            @endforeach
        </table>
        @if ($totalContatos > $maximo)
            <div class="apoio inteiro" style="margin-top: 8px"><strong>Fim do Recorte, {{ $maximo }} de {{ number_format($totalContatos, 0, ',', '.') }}.</strong></div>
        @endif
    @elseif (! $principal)
        <div class="apoio">Nenhum endereço, telefone ou e-mail nas fontes consultadas.</div>
    @endif
@endif

@if ($parte === 'socios')
    @include('pdf._secao', ['titulo' => 'Sócios', 'icone' => 'pessoas', 'notaSecao' => number_format($f['empresas']['totalSocios'], 0, ',', '.').($f['empresas']['totalSocios'] === 1 ? ' Sócio' : ' Sócios')])
    @if ($f['empresas']['totalSocios'] > $maximo)
        @include('pdf._ressalva', ['rotuloRessalva' => 'Recortado', 'texto' => 'Mostra '.$maximo.' de '.number_format($f['empresas']['totalSocios'], 0, ',', '.').' sócios. A lista inteira fica na ficha, na plataforma.'])
    @endif
    @if ($f['empresas']['socios'])
        <table class="tabela">
            <thead>
                <tr><th style="width: 20px"></th><th style="width: 300px">Sócio</th><th style="width: 160px; text-align: center">Cargo</th><th style="width: 70px">Desde</th><th style="width: 92px; text-align: center">Tem Ficha</th></tr>
            </thead>
            @foreach (array_slice($f['empresas']['socios'], 0, $maximo) as $socio)
                <tr>
                    <td><img src="{{ $icone('perfil') }}" width="16" height="16" class="icone" alt=""></td>
                    <td><div class="forte">{{ $socio['nome'] }}</div>@if ($socio['documento'] !== '')<div class="sub mono junto">{{ $socio['documento'] }}</div>@endif</td>
                    <td style="text-align: center">@include('pdf._pilula', ['texto' => $socio['papel']])</td>
                    <td>{{ $socio['inicio'] ?? '-' }}</td>
                    <td style="text-align: center">@if ($socio['ficha'])@include('pdf._selo', ['estado' => 'Sim', 'tom' => 'info'])@else<span class="apoio">Não</span>@endif</td>
                </tr>
            @endforeach
        </table>
    @else
        <div class="apoio">Nenhum sócio nas fontes consultadas.</div>
    @endif
@endif

@if ($blocosPessoas)
    @if ($lado)<table style="margin-top: 0"><tr>@endif
    @foreach ($blocosPessoas as $blocoPessoas)
        @if ($lado)<td style="width: 331px; padding-{{ $loop->first ? 'right' : 'left' }}: 10px">@endif
        <table class="secao" style="page-break-after: avoid">
            <tr>
                <td style="width: 32px"><div class="icone-secao"><img src="{{ $icone($blocoPessoas['icone']) }}" width="16" height="16" style="margin-top: 4px" alt=""></div></td>
                <td>{{ $blocoPessoas['titulo'] }}<span class="apoio" style="font-weight: 400; margin-left: 8px">{{ number_format($blocoPessoas['total'], 0, ',', '.') }} {{ $blocoPessoas['unidade'] }}</span></td>
                @if ($blocoPessoas['comercial'])
                    <td style="width: 100px; text-align: right">@include('pdf._selo', ['estado' => 'Comercial', 'tom' => 'fonte'])</td>
                @endif
            </tr>
        </table>
        @if ($blocoPessoas['total'] > $maximo)
            @include('pdf._ressalva', ['rotuloRessalva' => 'Recortado', 'texto' => 'Mostra '.$maximo.' de '.number_format($blocoPessoas['total'], 0, ',', '.').'. A lista inteira fica na ficha, na plataforma.'])
        @endif
        <table class="tabela">
            @foreach ($blocoPessoas['linhas'] as $linhaPessoas)
                <tr>
                    <td style="width: 20px"><img src="{{ $icone($linhaPessoas['icone']) }}" width="16" height="16" class="icone" alt=""></td>
                    @if ($linhaPessoas['placa'] !== null)
                        <td style="width: 84px"><span class="placa">{{ $linhaPessoas['placa'] }}</span></td>
                    @endif
                    <td>
                        <div class="forte">{{ $linhaPessoas['texto'] }}</div>
                        @if (filled($linhaPessoas['sub']))
                            <div class="sub">{{ $linhaPessoas['sub'] }}</div>
                        @endif
                    </td>
                    @if (! $lado && $linhaPessoas['selos'])
                        <td style="width: 200px; text-align: center">@foreach ($linhaPessoas['selos'] as $seloLinha)@include('pdf._selo', ['estado' => $seloLinha['texto'], 'tom' => $seloLinha['tom']]) @endforeach</td>
                    @endif
                    <td style="width: {{ $lado ? 84 : 120 }}px; text-align: {{ $linhaPessoas['pilula'] ? 'center' : 'right' }}">
                        @if ($linhaPessoas['pilula'])
                            @include('pdf._pilula', ['texto' => $linhaPessoas['pilula']])
                        @elseif ($linhaPessoas['valor'])
                            <span class="forte junto">{{ $linhaPessoas['valor'] }}</span>
                        @endif
                        @if ($lado && $linhaPessoas['selos'] && $linhaPessoas['selos'][0]['tom'] !== 'ok')
                            <div style="margin-top: 4px">@include('pdf._selo', ['estado' => 'Restrição', 'tom' => 'alerta'])</div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </table>
        @if ($blocoPessoas['total'] > $maximo)
            <div class="apoio inteiro" style="margin-top: 8px"><strong>Fim do Recorte, {{ $maximo }} de {{ number_format($blocoPessoas['total'], 0, ',', '.') }}.</strong></div>
        @endif
        @if ($lado)</td>@endif
    @endforeach
    @if ($lado)</tr></table>@endif
@endif

@if ($parte === 'patrimonio')
    @php($listaEmpresas = $f['empresas']['lista'])
    @include('pdf._secao', ['titulo' => $f['pj'] ? 'Participações' : 'Empresas', 'icone' => 'predio',
        'notaSecao' => $f['empresas']['total'] ? number_format($f['empresas']['total'], 0, ',', '.').($f['empresas']['total'] === 1 ? ' Empresa' : ' Empresas') : null])
    @if ($f['empresas']['total'] > $maximo)
        @include('pdf._ressalva', ['rotuloRessalva' => 'Recortado', 'texto' => 'Mostra '.$maximo.' de '.number_format($f['empresas']['total'], 0, ',', '.').' empresas. A lista inteira fica na ficha, na plataforma.'])
    @endif
    @if ($listaEmpresas)
        <table class="tabela">
            <thead>
                <tr><th style="width: 20px"></th><th style="width: 146px">CNPJ</th><th style="width: 216px">Empresa</th><th style="width: 120px; text-align: center">Papel</th><th style="width: 86px; text-align: center">Situação</th><th style="width: 46px">Desde</th></tr>
            </thead>
            @foreach (array_slice($listaEmpresas, 0, $maximo) as $empresa)
                <tr>
                    <td><img src="{{ $icone('predio') }}" width="16" height="16" class="icone" alt=""></td>
                    <td class="mono junto" style="font-size: 12px">{{ $empresa['documento'] }}</td>
                    <td class="forte">{{ $empresa['nome'] }}</td>
                    <td style="text-align: center">@include('pdf._pilula', ['texto' => $empresa['papel']])</td>
                    <td style="text-align: center">@if ($empresa['situacao'] !== '')@include('pdf._selo', ['estado' => $empresa['situacao'], 'tom' => $empresa['tom']])@endif</td>
                    <td>{{ $empresa['inicio'] ?? '-' }}</td>
                </tr>
            @endforeach
        </table>
        @if ($f['empresas']['total'] > $maximo)
            <div class="apoio inteiro" style="margin-top: 8px"><strong>Fim do Recorte, {{ $maximo }} de {{ number_format($f['empresas']['total'], 0, ',', '.') }}.</strong></div>
        @endif
    @else
        <div class="apoio">Nenhuma empresa nas fontes consultadas.</div>
    @endif
@endif
