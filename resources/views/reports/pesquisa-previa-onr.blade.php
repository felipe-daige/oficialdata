@extends('reports.layout')

@section('titulo', 'Pesquisa Prévia de imóveis — serviço de registro de imóveis')
@section('rodape_hash', $hashDoc)

@section('meta')
    <div>Fonte: Pesquisa Prévia — Penhora Nacional de Bens (serviço de registro de imóveis)</div>
    <div>Emitido em: {{ $emitidoEm }}</div>
@endsection

@section('conteudo')
    {{--
        🔴 O veredito vem PRIMEIRO e com a cor invertida em relação às certidões: aqui ACHAR é o
        resultado que o cliente comprou. Verde para achado, âmbar para ausência — nunca vermelho:
        não encontrar não é irregularidade de ninguém, é ausência na base consultada.
    --}}
    <div class="secao">
        <div class="secao-header">Resultado da pesquisa</div>
        <div class="secao-body">
            <table>
                <tr>
                    <td style="width:150px;">
                        @if($ocorrencia)
                            <span class="badge" style="background-color:#047857;">
                                {{ $totalRegistros }} {{ $totalRegistros === 1 ? 'matrícula' : 'matrículas' }}
                            </span>
                        @else
                            <span class="badge" style="background-color:#b45309;">Nenhuma matrícula</span>
                        @endif
                    </td>
                    <td class="muted" style="font-size:8px;">{{ $mensagem }}</td>
                </tr>
            </table>
        </div>
    </div>

    {{--
        🔴 O AVISO VEM COLADO NO VEREDITO, não no rodapé.

        Um cliente que lê "18 matrículas" e para de ler já tomou a decisão errada. Esta é a
        informação mais cara de errar do produto inteiro e estava em cinza-claro no fim da página,
        misturada com a boilerplate de "não é certidão".

        Só sai no positivo: no negativo não há o que ser mal interpretado como titularidade, e o
        aviso que importa lá (ausência ≠ não tem bens) já é o próprio veredito.
    --}}
    @if($ocorrencia)
        <div class="card-slate" style="margin-top:6px;">
            <span style="font-size:8px;">
                <strong>ISTO NÃO É UMA LISTA DE IMÓVEIS DO PESQUISADO.</strong> O relatório mostra
                as matrículas em que o CPF/CNPJ <strong>aparece</strong>, e o serviço de registro de imóveis não qualifica em
                que papel — pode ser proprietário atual, mas também ex-proprietário que vendeu há
                décadas, cônjuge que apenas assinou dando anuência, fiador, usufrutuário, credor
                hipotecário, herdeiro em inventário ou parte em penhora. A busca lê o
                <strong>Indicador Pessoal</strong> do cartório (Livro nº 5), que por lei é o
                repositório dos nomes de todas as pessoas que figurarem nos livros, "ativa ou
                passivamente, direta ou indiretamente" (Lei 6.015/73, art. 180) — e o nome não é
                apagado quando a pessoa vende.
                <br><br>
                <strong>O retorno não traz a data do ato.</strong> Não há como saber por este
                documento se o apontamento é de 1980 ou de ontem; as datas impressas aqui são as da
                pesquisa. Por isso é normal que uma pessoa com um único imóvel apareça em muitas
                matrículas.
                <br><br>
                <strong>Para saber o que está em nome dele hoje:</strong> peça a Pesquisa
                Qualificada no cartório indicado — ela responde sobre direitos ainda vigentes, sai
                em até 5 dias úteis e alcança registros a partir de 01/01/1976 — ou a certidão de
                inteiro teor de cada matrícula, que traz a cadeia completa de atos.
            </span>
        </div>
    @endif

    <div class="secao">
        <div class="secao-header">Dados da consulta</div>
        <div class="secao-body">
            <table class="table">
                <tr><td class="muted" style="width:190px;">Nome informado na solicitação</td><td>{{ $pesquisadoNome ?: '—' }}</td></tr>
                <tr><td class="muted">Documento pesquisado</td><td class="mono">{{ $pesquisadoDocumento ?: '—' }}</td></tr>
                <tr><td class="muted">Estado varrido</td><td>{{ $uf ?: '—' }}</td></tr>
                <tr><td class="muted">Protocolo no serviço de registro de imóveis</td><td class="mono">{{ $protocolo ?: '—' }}</td></tr>
                <tr><td class="muted">Data da pesquisa na origem</td><td>{{ $dataPesquisa ?: '—' }}</td></tr>
                @if($solicitante)
                    <tr><td class="muted">Solicitante junto ao serviço de registro de imóveis</td><td>{{ $solicitante }}</td></tr>
                @endif
                <tr><td class="muted">Emitido em</td><td>{{ $emitidoEm }}</td></tr>
            </table>
        </div>
    </div>

    @if($imoveis !== [])
        <div class="secao">
            <div class="secao-header">Matrículas encontradas</div>
            <div class="secao-body">
                <table class="table">
                    <tr>
                        <td class="muted" style="width:70px;">Matrícula</td>
                        <td class="muted">Cartório</td>
                        <td class="muted" style="width:60px;">CNS</td>
                        <td class="muted" style="width:30px;">UF</td>
                    </tr>
                    @foreach($imoveis as $imovel)
                        <tr>
                            <td class="mono">{{ $imovel['matricula'] ?: '—' }}</td>
                            <td>
                                {{ $imovel['cartorio'] ?: '—' }}
                                @if($imovel['acervo_incompleto'] || $imovel['indisponivel'])
                                    <br><span class="muted" style="font-size:7.5px;">
                                        ⚠ {{ collect([
                                            $imovel['acervo_incompleto'] ? 'acervo incompleto' : null,
                                            $imovel['indisponivel'] ? 'serventia indisponível na busca' : null,
                                        ])->filter()->implode('; ') }}
                                    </span>
                                @endif
                            </td>
                            <td class="mono">{{ $imovel['cns'] ?: '—' }}</td>
                            <td>{{ $imovel['uf'] ?: '—' }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        </div>
    @endif

    {{--
        A prova de ALCANCE. É o que separa "não tem imóvel" de "procuramos em 328 cartórios" — e é
        o que dá ou tira valor de um resultado negativo. Sem estes números, uma ausência não é
        auditável e o documento não serve como peça.
    --}}
    @if($provisorio ?? false)
        {{-- 🔴 No topo e em caixa alta: um resultado que a origem ainda não fechou não pode ser
             lido como conclusão. O ONR retenta cartório sem resposta; até lá, ausência é
             provisória. --}}
        <div class="card-slate" style="margin-top:6px;">
            <span style="font-size:8px;"><strong>RESULTADO PROVISÓRIO.</strong> A origem ainda tem
            cartório a retentar nesta pesquisa. Reconfira antes de concluir — a ausência de
            matrícula aqui não é definitiva.</span>
        </div>
    @endif

    <div class="secao">
        <div class="secao-header">Alcance da busca</div>
        <div class="secao-body">
            <table class="table">
                <tr><td class="muted" style="width:190px;">Cartórios consultados</td><td>{{ $cobertura['cartorios_consultados'] ?? '—' }}</td></tr>
                {{-- Linhas, não serventias: a origem devolve uma linha por matrícula achada, então
                     este número passa do total de cartórios sempre que há ocorrência. Rotular como
                     "cartórios" foi o que inflou o alcance de 59 para 76 no lote 353. --}}
                <tr><td class="muted">Linhas devolvidas pela origem</td><td>{{ $cobertura['linhas_na_origem'] ?? $cobertura['cartorios_na_origem'] ?? '—' }}</td></tr>
                <tr><td class="muted">Indisponíveis no momento da busca</td><td>{{ $cobertura['indisponiveis'] ?? 0 }}</td></tr>
                <tr><td class="muted">Com acervo incompleto</td><td>{{ $cobertura['acervo_incompleto'] ?? 0 }}</td></tr>
                @if(($cobertura['cidades_consultadas'] ?? null) !== null)
                    <tr><td class="muted">Cidades alcançadas</td><td>{{ $cobertura['cidades_consultadas'] }}</td></tr>
                @endif
                @if(($cobertura['com_ocorrencia'] ?? null) !== null)
                    <tr><td class="muted">Cartórios com ocorrência</td><td>{{ $cobertura['com_ocorrencia'] }}</td></tr>
                    <tr><td class="muted">Cartórios sem ocorrência</td><td>{{ $cobertura['sem_ocorrencia'] ?? '—' }}</td></tr>
                @endif
                @if($cobertura['numeros_da_origem'] ?? false)
                    {{-- A procedência do número vai IMPRESSA: quem audita precisa saber se conferir
                         contra o ONR ou contra a nossa contagem. --}}
                    <tr>
                        <td class="muted">Procedência dos números</td>
                        <td>Informados pelo serviço de registro de imóveis (endpoint de estatísticas da pesquisa)</td>
                    </tr>
                @endif
                @if(($finalidade ?? '') !== '')
                    {{-- A finalidade é DECLARAÇÃO feita ao cartório em nome do cliente. Ela pertence
                         ao documento: é o que ele assinou, ainda que por nosso intermédio. --}}
                    <tr><td class="muted">Finalidade declarada</td><td>{{ $finalidade }}</td></tr>
                @endif
                @if(($statusOrigem ?? '') !== '')
                    <tr><td class="muted">Situação na origem</td><td>{{ $statusOrigem }}</td></tr>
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
                <tr>
                    <td class="muted">Procedência do nome</td>
                    <td>Informado na solicitação. O serviço de registro de imóveis o repete no resultado sem conferi-lo contra
                        o documento — <strong>a única chave da busca é o CPF/CNPJ</strong>.</td>
                </tr>
                @if($cobertura['leitura_parcial'] ?? false)
                    <tr>
                        <td class="muted">Leitura do resultado</td>
                        <td><strong>INCOMPLETA</strong> — reconfira antes de concluir</td>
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
                <table class="table">
                    <tr><td class="muted" style="width:190px;">Valor do emolumento</td><td>R$ {{ number_format((float) $recibo['valor'], 2, ',', '.') }}</td></tr>
                    @if(($recibo['data_efetivacao'] ?? '') !== '')
                        <tr><td class="muted">Efetivado em</td><td>{{ \Illuminate\Support\Carbon::parse($recibo['data_efetivacao'])->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td></tr>
                    @endif
                    @if(($recibo['protocolo'] ?? '') !== '')
                        <tr><td class="muted">Protocolo do recibo</td><td>{{ $recibo['protocolo'] }}</td></tr>
                    @endif
                </table>
            </div>
        </div>
    @endif

    <div class="card-slate" style="margin-top:6px;">
        <span class="muted" style="font-size:7.5px;">
            Comprovante gerado pelo OficialData a partir da resposta da Pesquisa Prévia do serviço de registro de imóveis
            (Penhora Nacional de Bens), protocolo acima. <strong>Não é certidão nem matrícula</strong>:
            a Pesquisa Prévia indica que o documento do pesquisado CONSTA na matrícula, não a que
            título — é INDÍCIO de titularidade, e quem confirma é a certidão de inteiro teor da
            matrícula. O sistema de matrícula vigora desde 01/01/1976; ato anterior a essa data está
            em transcrição e pode não ser alcançado. Ausência de resultado é ausência NAS BASES CONSULTADAS na data
            indicada, nunca prova de que o pesquisado não possui imóveis. O código de verificação
            (Doc, no rodapé) identifica esta consulta de forma reproduzível.
        </span>
    </div>
@endsection
