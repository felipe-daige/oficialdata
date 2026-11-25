@extends('reports.layout')

@section('titulo', 'Pesquisa Prévia de imóveis')
@section('rodape_hash', $hashDoc)

@section('meta')
    <div>Registro de imóveis · {{ $uf ?: 'UF não informada' }}</div>
    <div>Protocolo {{ $protocolo ?: 'não informado' }}</div>
@endsection

@section('cabecalho')
    <div class="pp-cabecalho" style="top:{{ 6 - ($margemSuperior ?? 96) }}px;">
        <table class="pp-cabecalho-linha">
            <tr>
                <td class="pp-cabecalho-marca">
                    <span class="pp-cabecalho-simbolo"><img src="{{ \App\Support\PdfReport::simboloDataUri() }}" alt="" width="24" height="24"></span>
                    <span class="pp-cabecalho-nome">{{ \App\Support\Marca::nome() }}</span>
                </td>
                <td class="pp-cabecalho-titulo">
                    <p>Pesquisa Prévia</p>
                    <span>Registro de imóveis · {{ $uf ?: 'UF não informada' }}</span>
                </td>
                <td class="pp-cabecalho-protocolo">
                    <p class="pp-cabecalho-rotulo">Protocolo da pesquisa</p>
                    <p class="pp-cabecalho-codigo">{{ $protocolo ?: 'Não informado' }}</p>
                    <p class="pp-cabecalho-data">Emitido em {{ $emitidoEm }}</p>
                </td>
            </tr>
        </table>
        <div class="pp-cabecalho-regua"></div>
    </div>
@endsection

@push('estilos')
    @include('reports.partials._pesquisa-previa-estilos')
@endpush

@section('rodape_conteudo')
    <div class="pdf-rodape pp-rodape">
        <div class="pp-rodape-regua"></div>
        <table class="pp-rodape-linha">
            <tr>
                <td class="pp-rodape-marca">
                    <p>{{ \App\Support\Marca::nome() }}</p>
                    <span>{{ \App\Support\PdfReport::emissor() }}</span>
                </td>
                <td class="pp-rodape-documento">
                    <p>Código do documento</p>
                    <span>{{ $hashDoc }}</span>
                </td>
                <td class="pp-rodape-pagina">
                    <p>Página</p>
                    {{-- A numeração definitiva é desenhada pelo callback compartilhado do rodapé. --}}
                    <span>&nbsp;</span>
                </td>
            </tr>
        </table>
    </div>
@endsection

@section('conteudo')
    {{--
        🔴 O veredito vem PRIMEIRO e com a cor invertida em relação às certidões: aqui ACHAR é o
        resultado que o cliente comprou. Verde para achado, âmbar para ausência — nunca vermelho:
        não encontrar não é irregularidade de ninguém, é ausência na base consultada.
    --}}
    <div class="pp-abertura">
        <p class="pp-edicao">Pesquisa patrimonial · Registro de imóveis</p>
        <h1>{{ $pesquisadoNome ?: 'Pesquisa por documento' }}</h1>
        <p class="pp-documento"><x-documento-pdf :valor="$pesquisadoDocumento" /> <span>· {{ $uf ?: 'UF não informada' }}</span></p>
        <p class="pp-meta">Pesquisa na origem: {{ $dataPesquisa ?: 'data não informada' }}</p>
    </div>

    <div class="pp-resultado" style="border-left-color:{{ $ocorrencia ? '#047857' : '#b45309' }}">
        <p class="pp-rotulo">Resultado da pesquisa</p>
        <h2>{{ $ocorrencia ? $totalRegistros.' '.($totalRegistros === 1 ? 'matrícula localizada' : 'matrículas localizadas') : 'Nenhuma matrícula localizada' }}</h2>
        <p class="pp-leitura">{{ $ocorrencia
            ? 'O CPF/CNPJ aparece nos registros abaixo. O apontamento pode ser atual ou histórico e não confirma propriedade atual.'
            : 'Não foram localizados apontamentos nas bases consultadas. Isso não comprova que o pesquisado não possui imóveis.' }}</p>
        @if(($provisorio ?? false) || ($cobertura['leitura_parcial'] ?? false))
            <p class="pp-pendente"><strong>Resultado provisório ou incompleto.</strong> Há leitura parcial ou cartórios a retentar. Reconfira antes de concluir.</p>
        @endif
    </div>

    <table class="pp-indicadores">
        <tr>
            <td><p class="pp-numero">{{ $cobertura['cartorios_consultados'] ?? '-' }}</p><p>Cartórios consultados</p></td>
            <td><p class="pp-numero">{{ $cobertura['indisponiveis'] ?? 0 }}</p><p>Indisponíveis na busca</p></td>
            <td><p class="pp-numero">{{ $cobertura['acervo_incompleto'] ?? 0 }}</p><p>Com acervo incompleto</p></td>
        </tr>
    </table>

    @if($imoveis !== [])
        <div class="secao">
            <div class="secao-header">Matrículas encontradas</div>
            <div class="secao-body">
                <table class="table pp-matriculas">
                    <thead>
                    <tr>
                        <th style="width:24%;">Matrícula</th>
                        <th style="width:55%;">Cartório</th>
                        <th style="width:14%;">CNS</th>
                        <th style="width:7%;">UF</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($imoveis as $imovel)
                        <tr>
                            <td class="pp-matricula-numero">{{ $imovel['matricula'] ?: '-' }}</td>
                            <td>
                                {{ $imovel['cartorio'] ?: '-' }}
                                @if($imovel['acervo_incompleto'] || $imovel['indisponivel'])
                                    <br><span class="muted" style="font-size:9pt;">
                                        Atenção: {{ collect([
                                            $imovel['acervo_incompleto'] ? 'acervo incompleto' : null,
                                            $imovel['indisponivel'] ? 'serventia indisponível na busca' : null,
                                        ])->filter()->implode('; ') }}
                                    </span>
                                @endif
                            </td>
                            <td class="mono">{{ $imovel['cns'] ?: '-' }}</td>
                            <td>{{ $imovel['uf'] ?: '-' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @if(($imoveisTotal ?? count($imoveis)) > count($imoveis))
                    <p class="pp-nota">Este documento lista as primeiras {{ number_format(count($imoveis), 0, ',', '.') }} de {{ number_format($imoveisTotal, 0, ',', '.') }} matrículas lidas. A lista completa está na planilha, no resultado da consulta no OficialData.</p>
                @endif
            </div>
        </div>
    @endif

    <div class="secao pp-ficha">
        <div class="secao-header">Identificação da consulta</div>
        <div class="secao-body">
            <table class="ident">
                <tr>
                    <td><p class="ident-k">Protocolo na origem</p><p class="ident-v">{{ $protocolo ?: '-' }}</p></td>
                    <td><p class="ident-k">Pesquisa na origem</p><p class="ident-v">{{ $dataPesquisa ?: '-' }}</p></td>
                </tr>
                <tr>
                    <td><p class="ident-k">Solicitante</p><p class="ident-v">{{ $solicitante ?: '-' }}</p></td>
                    <td><p class="ident-k">Relatório gerado em</p><p class="ident-v">{{ $emitidoEm }}</p></td>
                </tr>
            </table>
            <p class="pp-nota">Nome informado na solicitação; a única chave da busca é o CPF/CNPJ. Fonte: Pesquisa Prévia, Penhora Nacional de Bens, serviço de registro de imóveis.</p>
        </div>
    </div>

    {{--
        A prova de ALCANCE. É o que separa "não tem imóvel" de "procuramos em 328 cartórios" — e é
        o que dá ou tira valor de um resultado negativo. Sem estes números, uma ausência não é
        auditável e o documento não serve como peça.
    --}}
    <div class="secao">
        <div class="secao-header">Alcance da busca</div>
        <div class="secao-body">
            <table class="ident pp-cobertura">
                {{-- Linhas, não serventias: a origem devolve uma linha por matrícula achada, então
                     este número passa do total de cartórios sempre que há ocorrência. Rotular como
                     "cartórios" foi o que inflou o alcance de 59 para 76 no lote 353. --}}
                <tr>
                    <td><p class="ident-k">Linhas devolvidas pela origem</p><p class="ident-v">{{ $cobertura['linhas_na_origem'] ?? $cobertura['cartorios_na_origem'] ?? '-' }}</p></td>
                    <td><p class="ident-k">Cidades alcançadas</p><p class="ident-v">{{ $cobertura['cidades_consultadas'] ?? '-' }}</p></td>
                </tr>
                @if(($cobertura['com_ocorrencia'] ?? null) !== null)
                    <tr>
                        <td><p class="ident-k">Cartórios com ocorrência</p><p class="ident-v">{{ $cobertura['com_ocorrencia'] }}</p></td>
                        <td><p class="ident-k">Cartórios sem ocorrência</p><p class="ident-v">{{ $cobertura['sem_ocorrencia'] ?? '-' }}</p></td>
                    </tr>
                @endif
                @if($cobertura['numeros_da_origem'] ?? false)
                    {{-- A procedência do número vai IMPRESSA: quem audita precisa saber se conferir
                         contra o ONR ou contra a nossa contagem. --}}
                    <tr>
                        <td colspan="2"><p class="pp-nota">Alcance informado pelo serviço de registro de imóveis, pelas estatísticas da pesquisa. Matrículas e linhas devolvidas não equivalem ao número de cartórios.</p></td>
                    </tr>
                @endif
                @if(($finalidade ?? '') !== '')
                    {{-- A finalidade é DECLARAÇÃO feita ao cartório em nome do cliente. Ela pertence
                         ao documento: é o que ele assinou, ainda que por nosso intermédio. --}}
                    <tr><td colspan="2"><p class="ident-k">Finalidade declarada</p><p class="ident-v">{{ $finalidade }}</p></td></tr>
                @endif
                {{--
                    🔴 NÃO afirmar procedência que não temos. Este documento dizia "obtido da base
                    do CNJ pelo documento" sempre que `nome_digitado_manualmente` era falso — e esse
                    campo sai HARDCODED como `false` no nosso RPA (docker/rpa/src/onr/pnb.js). Pior:
                    o ONR devolve no resultado exatamente o nome que MANDAMOS no pedido (conferido
                    no lote 351: enviamos "Joao Salomão", voltou "Joao Salomão", sem normalizar).
                    Ou seja, o documento carimbava origem oficial num dado que é eco do nosso input.
                    Quem confere o pedido pelo nome ficava sem defesa contra um CPF trocado.
                --}}
                <tr><td colspan="2"><p class="pp-nota">Nome repetido pela origem sem conferência contra o documento.@if(($statusOrigem ?? '') !== '') Situação na origem: <strong>{{ $statusOrigem }}</strong>.@endif</p></td></tr>
                @if($cobertura['leitura_parcial'] ?? false)
                    <tr>
                        <td colspan="2"><p class="pp-nota"><strong>Leitura incompleta</strong>: reconfira antes de concluir.</p></td>
                    </tr>
                @endif
            </table>
        </div>
    </div>

    @if(($recibo['valor'] ?? '') !== '')
        {{-- Prova de pagamento do ato, com a data que a ORIGEM registrou. É o que separa "pedimos"
             de "pagamos" numa auditoria — e o ONR não devolve isso dentro do relatório dele. --}}
        <div class="secao">
            <div class="secao-header">Pagamento do emolumento</div>
            <div class="secao-body">
                <table class="ident">
                    <tr>
                        <td><p class="ident-k">Valor do emolumento</p><p class="ident-v">R$ {{ number_format((float) $recibo['valor'], 2, ',', '.') }}</p></td>
                        <td><p class="ident-k">Efetivado em</p><p class="ident-v">{{ ($recibo['data_efetivacao'] ?? '') !== '' ? \Illuminate\Support\Carbon::parse($recibo['data_efetivacao'])->timezone(config('app.timezone'))->format('d/m/Y H:i') : '-' }}</p></td>
                    </tr>
                    @if(($recibo['protocolo'] ?? '') !== '')
                        <tr><td colspan="2"><p class="pp-nota">Protocolo do recibo: {{ $recibo['protocolo'] }}</p></td></tr>
                    @endif
                </table>
            </div>
        </div>
    @endif

    <div class="secao pp-metodologia">
        <div class="secao-header">Como interpretar o resultado</div>
        <div class="secao-body">
            @if($ocorrencia)
                <p><strong>Isto não é uma lista de imóveis do pesquisado.</strong> O Indicador Pessoal inclui proprietários atuais e anteriores, cônjuges anuentes, fiadores, usufrutuários, credores, herdeiros e partes em penhora. A venda não apaga o apontamento.</p>
                <p><strong>Não há data dos atos no retorno.</strong> As datas impressas são da pesquisa e do relatório. Confirme direitos vigentes pela Pesquisa Qualificada (registros desde 01/01/1976; até 5 dias úteis) ou certidão de inteiro teor de cada matrícula.</p>
            @endif
            @if($mensagem !== '')
                <p class="pp-nota"><strong>Retorno da consulta:</strong> {{ $mensagem }}</p>
            @endif
        </div>
    </div>

    <p class="pp-fecho-nota">Relatório gerado pelo OficialData a partir da Pesquisa Prévia do serviço de registro de imóveis, protocolo acima. <strong>Não é certidão nem matrícula</strong>; o apontamento não comprova titularidade atual. Atos anteriores a 01/01/1976 podem estar em transcrições não alcançadas. Ausência vale somente nas bases consultadas. O código Doc identifica esta consulta.</p>
@endsection
