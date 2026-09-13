@extends('reports.layout')

@section('titulo', 'Comprovante de consulta')
@section('rodape_hash', $hashDoc)

@section('meta')
    <div>Fonte: {{ $fonteLabel }}</div>
    <div>Emitido em: {{ $emitidoEm }}</div>
@endsection

@section('conteudo')
    @php
        // Colunas EFETIVAS: só as que aparecem em pelo menos um registro. A fonte declara o mapa
        // inteiro (`colunasComprovante`), mas imprimir coluna vazia gasta largura numa folha A4 e
        // sugere dado que a origem não devolveu.
        $registros = collect($registros ?? []);
        $procedencia = collect($procedencia ?? []);
        $capturas = collect($capturas ?? []);
        // 🔴 A SEGUNDA forma do comprovante, ao lado da tabela.
        //
        // `registros[] × colunas[]` nasceu para CETESB/SIAM, onde a origem devolve N linhas IGUAIS —
        // e ali a tabela é a leitura certa. Não serve o que veio depois: `/telefone` é UM registro
        // com endereço, `/cpf3` é um dossiê de seções heterogêneas e `/placa` é ficha + lista de
        // restrições. Achatar isso em tabela destrói exatamente a estrutura que carrega o valor —
        // uma linha de 14 colunas com "cor" e "combustível" ao lado de "alienação fiduciária" faz o
        // advogado perder o campo que decide se há o que penhorar.
        //
        // `fichas` é uma lista de seções: `{titulo, itens[{rotulo, valor, nota}], listas[{titulo,
        // linhas[]}]}`. Quem monta é a Fonte, que é a única que sabe a hierarquia do próprio dado.
        $fichas = collect($fichas ?? []);
        // Localização do endereço que a consulta devolveu. Fica SEPARADA de `capturas` de propósito:
        // aquela seção se chama "Imagem da tela da origem", e satélite/fachada não são tela da
        // origem nenhuma — são leitura NOSSA, feita depois, sobre o endereço que a origem informou.
        // Imprimir as duas coisas sob o mesmo rótulo seria atribuir à origem uma imagem que ela
        // nunca devolveu.
        $localizacoes = collect($localizacoes ?? []);
        $colunasUsadas = collect($colunas ?? [])
            ->filter(fn ($rotulo, $campo) => $registros->contains(fn ($r) => trim((string) ($r[$campo] ?? '')) !== ''))
            ->all();
    @endphp

    @php
        // 🔴 O badge olhava SÓ `registros`, e com a chegada da ficha isso virou sinal invertido: um
        // comprovante que trazia titular, documento e endereço abria com "NADA CONSTA" em verde,
        // três centímetros acima dos dados que a origem devolveu. Numa peça que vai para dentro de
        // um processo, a primeira linha contradizendo o corpo é pior do que não ter a linha.
        //
        // O que decide é a pergunta do leitor — a origem respondeu alguma coisa? —, e ela tem duas
        // respostas possíveis no documento: linhas na tabela ou conteúdo na ficha.
        $temFicha = $fichas->contains(fn ($f) => collect($f['itens'] ?? [])->contains(fn ($i) => trim((string) ($i['valor'] ?? '')) !== '')
            || collect($f['listas'] ?? [])->contains(fn ($l) => ! empty($l['linhas'])));
        $vazio = $registros->isEmpty() && ! $temFicha;
    @endphp

    <div class="secao">
        <div class="secao-header">Resultado da consulta</div>
        <div class="secao-body">
            <table>
                <tr>
                    <td style="width:130px;">
                        @if($vazio)
                            <span class="badge" style="background-color:#047857;">Nada consta</span>
                        @else
                            {{-- 🔴 Teal, nunca verde/vermelho de certidão: esta peça registra O QUE a
                                 origem devolveu, não um veredito de regularidade. --}}
                            <span class="badge" style="background-color:#0f766e;">
                                @if($registros->isNotEmpty())
                                    {{ $registros->count() }} {{ $registros->count() === 1 ? 'registro' : 'registros' }}
                                @else
                                    Dados obtidos
                                @endif
                            </span>
                        @endif
                    </td>
                    <td class="muted" style="font-size:8px;">
                        @if($vazio)
                            A fonte consultada não retornou registros para o documento informado.
                        @elseif($registros->isNotEmpty())
                            A fonte consultada retornou os registros relacionados abaixo para o documento informado.
                        @else
                            A fonte consultada respondeu com os dados reproduzidos abaixo.
                        @endif
                    </td>
                </tr>
            </table>
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">Dados da consulta</div>
        <div class="secao-body">
            <table class="table">
                <tr><td class="muted" style="width:170px;">Fonte</td><td>{{ $fonteLabel }}</td></tr>
                <tr><td class="muted">Alvo</td><td>{{ $alvoNome !== '' ? $alvoNome : '—' }}</td></tr>
                <tr><td class="muted">Documento</td><td class="mono">{{ $documento !== '' ? $documento : '—' }}</td></tr>
                <tr><td class="muted">Data/hora da consulta</td><td>{{ ($consultadoEm ?? null) ?: $emitidoEm }}</td></tr>
                @if(!empty($codigo))
                    <tr><td class="muted">Código de retorno da origem</td><td>{{ $codigo }}</td></tr>
                @endif
                @if($mensagemOrigem !== '')
                    <tr><td class="muted">Mensagem da origem</td><td>{{ $mensagemOrigem }}</td></tr>
                @endif
            </table>
        </div>
    </div>

    {{-- Ficha: a forma do dado que NÃO é tabela. Vem antes das imagens e da tabela porque é o
         conteúdo que o leitor procura primeiro — quem consulta um telefone quer o titular e o
         endereço, não a procedência. --}}
    @foreach($fichas as $ficha)
        @php
            $itens = collect($ficha['itens'] ?? [])->filter(fn ($i) => trim((string) ($i['valor'] ?? '')) !== '');
            $listas = collect($ficha['listas'] ?? [])->filter(fn ($l) => ! empty($l['linhas']));
        @endphp
        @if($itens->isNotEmpty() || $listas->isNotEmpty())
            <div class="secao">
                <div class="secao-header">
                    {{ $ficha['titulo'] ?? 'Resultado' }}
                    @if(trim((string) ($ficha['meta'] ?? '')) !== '')
                        <span class="meta">{{ $ficha['meta'] }}</span>
                    @endif
                </div>
                <div class="secao-body">
                    @if($itens->isNotEmpty())
                        <table class="table">
                            @foreach($itens as $item)
                                <tr>
                                    <td class="muted" style="width:170px;">{{ $item['rotulo'] }}</td>
                                    <td @if(!empty($item['mono'])) class="mono" @endif>
                                        {{ $item['valor'] }}
                                        {{-- A nota mora COLADA no valor, não num rodapé de seção: a
                                             ressalva da data do CRV lida três parágrafos abaixo já
                                             não é lida junto com a data que ela ressalva. --}}
                                        @if(trim((string) ($item['nota'] ?? '')) !== '')
                                            <div class="muted" style="font-size:7px; margin-top:1px;">{{ $item['nota'] }}</div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </table>
                    @endif

                    @foreach($listas as $lista)
                        <div style="margin-top:6px;">
                            <div class="muted" style="font-size:8px; margin-bottom:2px;">{{ $lista['titulo'] }}</div>
                            <table class="table" style="font-size:7.5px;">
                                @foreach($lista['linhas'] as $linha)
                                    <tr><td>{{ $linha }}</td></tr>
                                @endforeach
                            </table>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    @endforeach

    {{-- Localização do endereço informado pela origem.

         🔴 A legenda não é acabamento jurídico: ela é o que impede a imagem de afirmar o que não
         afirma. Satélite e fachada provam como É o imóvel daquele endereço, nunca que o alvo mora
         nele — o endereço veio de base agregada privada, sem método declarado. Sem a ressalva, uma
         foto de porta ao lado de um nome dentro de um PDF carimbado vira, na leitura de quem
         recebe, "a plataforma afirma que ele mora aqui".

         O VALOR real é anterior à prova: é filtro pré-diligência. Satélite de terreno baldio diz
         que o endereço envelheceu ANTES de o escritório pagar um oficial de justiça para ir lá, e a
         fachada diz se é casa, prédio ou galpão — o que muda quem pode receber a citação. --}}
    @foreach($localizacoes as $local)
        @php $imagens = collect($local['imagens'] ?? [])->filter(); @endphp
        @if($imagens->isNotEmpty())
            <div class="secao" style="page-break-inside:avoid;">
                <div class="secao-header">
                    Localização do endereço informado
                    @if(trim((string) ($local['endereco'] ?? '')) !== '')
                        <span class="meta">{{ $local['endereco'] }}</span>
                    @endif
                </div>
                <div class="secao-body">
                    @foreach($imagens as $img)
                        <div style="margin-bottom:6px;">
                            <div class="muted" style="font-size:7.5px; margin-bottom:2px;">
                                {{ $img['titulo'] ?? 'Imagem' }}
                                @if(trim((string) ($img['capturada_em'] ?? '')) !== '')
                                    — imagem de {{ $img['capturada_em'] }}
                                @endif
                            </div>
                            <img src="{{ $img['dados'] }}" style="width:100%; border:1px solid #e5e7eb;">
                        </div>
                    @endforeach
                    <p class="muted" style="font-size:7px;">
                        Imagens obtidas por nós a partir do endereço que a origem informou, e não
                        fornecidas por ela. Mostram como é o imóvel naquele endereço na data da
                        captura — não comprovam residência, posse nem vínculo do consultado com o
                        local. O endereço vem de base agregada privada, que não declara desde quando
                        nem como o vinculou à pessoa.
                    </p>
                </div>
            </div>
        @endif
    @endforeach

    @foreach($capturas as $captura)
        @php $imagens = collect($captura['imagens'] ?? []); @endphp
        @if($imagens->isNotEmpty())
            {{-- Da SEGUNDA tela em diante cada uma começa em folha nova: o dompdf não corta
                 imagem entre páginas, e uma tira alta encavalada na quebra sairia espremida. A
                 primeira NÃO força quebra — ela tem de aparecer o quanto antes, e imagem é bloco
                 atômico: se não couber, o próprio dompdf a empurra. --}}
            <div class="secao" @if(! $loop->first) style="page-break-before:always;" @endif>
                <div class="secao-header">
                    Imagem da tela da origem
                    @if(trim((string) ($captura['titulo'] ?? '')) !== '')
                        <span class="meta">{{ $captura['titulo'] }}</span>
                    @endif
                </div>
                <div class="secao-body">
                    @foreach($imagens as $imagem)
                        <img src="{{ $imagem }}" style="width:100%; border:1px solid #e5e7eb; margin-bottom:6px;">
                    @endforeach
                    @if(!empty($captura['cortado']))
                        <p class="muted" style="font-size:7.5px;">
                            A tela da origem é mais longa que o espaço reproduzido aqui. A relação completa
                            do que ela devolveu está na tabela de registros deste comprovante.
                        </p>
                    @endif
                </div>
            </div>
        @endif
    @endforeach

    @if($registros->isNotEmpty() && $colunasUsadas !== [])
        <div class="secao">
            <div class="secao-header">Registros retornados pela origem ({{ $registros->count() }})</div>
            <div class="secao-body">
                <table class="table" style="font-size:7.5px;">
                    <thead>
                        <tr>
                            @foreach($colunasUsadas as $rotulo)
                                <th style="text-align:left;">{{ $rotulo }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($registros as $registro)
                            <tr>
                                @foreach($colunasUsadas as $campo => $rotulo)
                                    <td>{{ trim((string) ($registro[$campo] ?? '')) !== '' ? $registro[$campo] : '—' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if(($totalRegistros ?? $registros->count()) > $registros->count())
                    {{-- O corte precisa aparecer no papel: comprovante que mostra 500 de 900 sem
                         dizer isso vira prova de que só existem 500. --}}
                    <p class="muted" style="font-size:7.5px; margin-top:4px;">
                        Exibindo {{ $registros->count() }} de {{ $totalRegistros }} registros retornados pela origem.
                    </p>
                @endif
            </div>
        </div>
    @endif

    @if($procedencia->isNotEmpty())
        {{-- 🔴 A parte que transforma "a OficialData afirma" em "este endereço, nesta hora,
             devolveu estes bytes". A origem não emite documento nenhum: procedência é a única
             coisa verificável que existe aqui, e o SHA-256 amarra a página arquivada à captura. --}}
        <div class="secao">
            <div class="secao-header">Procedência — endereços consultados na origem</div>
            <div class="secao-body">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:38%;">Página</th>
                            <th style="width:8%;" class="center">HTTP</th>
                            <th>Impressão digital dos bytes recebidos (SHA-256)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($procedencia as $pagina)
                            @php
                                $params = collect($pagina['params'] ?? [])
                                    ->filter(fn ($v) => trim((string) $v) !== '')
                                    ->map(fn ($v, $k) => $k.'='.$v)
                                    ->implode(' · ');
                            @endphp
                            <tr>
                                <td>
                                    <strong>{{ trim((string) ($pagina['titulo'] ?? '')) !== '' ? $pagina['titulo'] : 'Página da origem' }}</strong><br>
                                    <span class="mono" style="font-size:6.5px;">{{ $pagina['metodo'] ?? '' }} {{ $pagina['url'] ?? '' }}</span>
                                    @if($params !== '')
                                        <br><span class="muted mono" style="font-size:6.5px;">{{ $params }}</span>
                                    @endif
                                </td>
                                <td class="center">{{ $pagina['http'] ?? '—' }}</td>
                                <td>
                                    <span class="mono" style="font-size:6.5px;">{{ $pagina['sha256'] ?? '—' }}</span>
                                    @if(!empty($pagina['bytes']))
                                        <br><span class="muted" style="font-size:6.5px;">{{ number_format((int) $pagina['bytes'], 0, ',', '.') }} bytes</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="muted" style="font-size:7px; margin-top:4px;">
                    O SHA-256 identifica os bytes que a origem devolveu. A página arquivada junto a esta
                    consulta produz exatamente esse valor — é o que permite conferir, depois, que a imagem
                    e a tabela acima saíram dela.
                </p>
            </div>
        </div>
    @endif

    <div class="card-slate" style="margin-top:6px;">
        <span class="muted" style="font-size:7.5px;">
            Este comprovante é gerado pelo OficialData e atesta que a consulta acima foi realizada na
            data indicada, com o resultado reproduzido neste documento.
            <strong>Não é a certidão oficial do órgão</strong> — a fonte respondeu sem emitir documento
            próprio para este alvo. O código de verificação (Doc, no rodapé) identifica esta consulta
            de forma reproduzível.
            @if($capturas->isNotEmpty())
                As imagens reproduzem a tela da origem renderizada a partir dos bytes recebidos na
                consulta — não de uma visita posterior ao portal.
            @endif
        </span>
    </div>
@endsection
