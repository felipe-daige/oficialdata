@php
    /**
     * Dossiê patrimonial de um alvo — uma linha por BEM (não por fonte).
     *
     * 🔴 Nenhuma frase desta tela afirma propriedade. Cada linha carrega o VÍNCULO (a que título o
     * alvo aparece) e a CONFIANÇA (quanto aquilo vale como prova), porque "imóvel de Fulano" é
     * exatamente o que a fonte não disse: a SPU cadastra ocupante de área da União, e o INCRA
     * certifica detentor de parcela. Quem confirma dono é a matrícula.
     *
     * O estado vazio diz "nada localizado NAS BASES CONSULTADAS", nunca "não tem bens".
     *
     * 🔴 **O que é IGUAL em todas as linhas do grupo sobe para o cabeçalho e some das linhas**
     * (2026-08-25). Um alvo com 18 matrículas no mesmo cartório imprimia, 18 vezes, o mesmo
     * cartório, a mesma fonte, a mesma data, os mesmos dois selos, a mesma explicação de vínculo e
     * os mesmos dois preços — e ainda repetia matrícula + cartório DENTRO da linha, no bloco
     * registral. Sobravam ~4.000px de rolagem para uma informação que varia só no número da
     * matrícula. A regra é `$comum()`: campo idêntico em todas as linhas vira cabeçalho; campo que
     * varia continua na linha. Nada é escondido — é fatorado.
     *
     * ⚠️ A fatoração só vale com 2+ linhas. Com uma linha, "fatorar" esvaziaria a linha e jogaria
     * tudo no cabeçalho de um grupo que não é grupo.
     *
     * Spec: docs/produtos/busca-de-bens/README.md §1
     */
    use App\Support\Bem;

    $bens = $bens ?? collect();
    $aprofundamentos = $aprofundamentos ?? [];
    $documentosRegistrais = $documentosRegistrais ?? ['relatorios' => [], 'matriculas' => []];
    $cobertura = $cobertura ?? ['fora_de_alcance' => [], 'regra_de_leitura' => ''];
    $coberturaReal = $coberturaReal ?? null;
    // 🔴 As TRÊS listas contam. `paginacao_parcial` só recebe fonte `FontePaginada`, e nenhuma das
    // do kit de bens é — então checar só ela e `nao_consultadas` fazia o banner NUNCA abrir no caso
    // que motivou a feature (94 parcelas exibindo 10, com as 4 fontes respondendo). O parágrafo de
    // `truncada_sem_expansao` virava código morto dentro de um @if que não entrava.
    //
    // ⚠️ `fora_da_busca` só entra no alarme QUANDO NÃO HÁ BEM. Com bens na tela, fonte não
    // contratada é escopo, não defeito: pintá-la de amarelo ao lado da origem que caiu ensina o
    // usuário a ignorar o amarelo. Sem bens é o contrário — "nenhum bem localizado" com três das
    // quatro fontes nunca consultadas é exatamente a leitura que o produto não pode permitir, e
    // ali o aviso tem de gritar junto com o resto.
    //
    // 🔴 A lista do alarme mudou de fonte em 2026-08-25: era `fora_da_busca` (fonte ausente do
    // ÚLTIMO lote) e passou a ser "nunca rodou para este documento", que vem da recomendação. As
    // duas coincidem enquanto houver um lote só e divergem no segundo: quem comprou o kit em
    // agosto e só a societária em setembro lia "SPU, SIGEF, INPI e BCB não foram consultadas"
    // sobre quatro fontes já pagas — dizer "não procuramos ali" onde se procurou é a mesma classe
    // de erro do falso "nada consta", com o sinal trocado.
    $recomendacoes = $recomendacoes ?? ['fontes' => [], 'previa' => null];
    $nuncaConsultadas = collect($recomendacoes['fontes'] ?? [])
        ->reject(fn ($fonte) => $fonte['ja_consultada'])
        ->pluck('nome')
        ->all();
    // A Pesquisa Prévia entra na conta por UF, e sem NENHUMA UF pesquisada ela é a ausência que
    // mais pesa: é a única porta que acha imóvel MATRICULADO — urbano ou rural — a partir do
    // CPF/CNPJ. O registro não separa zona, e por isso ela alcança a fazenda que o SIGEF só vê
    // quando já foi georreferenciada.
    if (($recomendacoes['previa'] ?? null) !== null && ($recomendacoes['previa']['historico'] ?? []) === []) {
        $nuncaConsultadas[] = $recomendacoes['previa']['nome'];
    }
    // ⚠️ Sem NENHUMA busca no acervo o alarme não abre: o cartão do estado vazio já diz, em
    // primeira pessoa, que nada foi consultado, e o painel logo acima lista as bases uma a uma com
    // preço. Repetir ali viraria a terceira cópia da mesma frase numa tela que não tem resultado
    // nenhum para explicar — e aviso repetido é aviso que se aprende a pular.
    $nuncaConsultadasNoAlarme = $bens->isEmpty() && $coberturaReal !== null && $nuncaConsultadas !== [];
    $temRessalva = ($coberturaReal && (
        ($coberturaReal['paginacao_parcial'] ?? []) !== []
        || ($coberturaReal['truncada_sem_expansao'] ?? []) !== []
        || ($coberturaReal['nao_consultadas'] ?? []) !== []
    )) || $nuncaConsultadasNoAlarme;
    $documento = $documento ?? '';
    $docFmt = strlen($documento) === 11
        ? \App\Support\Cpf::formatar($documento)
        : \App\Support\Cnpj::formatar($documento);

    // Agrupa por classe de bem: o usuário lê "imóveis" e "marcas", não uma lista plana em que um
    // terreno da União aparece entre duas marcas.
    $porTipo = [];
    foreach ($bens as $bem) {
        $porTipo[$bem->tipo][] = $bem;
    }

    // Oferta por BEM, não por tipo: o aprofundamento que já foi comprado precisa sumir. Filtrar só
    // por tipo fazia o dossiê vender de novo o detalhe da parcela com o cartório já impresso acima.
    //
    // 🔴 A regra (filtro + prefill da URL) morava AQUI, dentro do template. Mudou para
    // `App\Services\Patrimonio\OfertasPatrimonio` quando o canvas de investigação passou a
    // oferecer as mesmas coisas no nó do bem: regra de prefill copiada é regra que diverge, e
    // divergir aqui protocola no cartório errado — emolumento pago não estorna.
    $servicoOfertas = app(\App\Services\Patrimonio\OfertasPatrimonio::class);
    $cacheOfertas = [];
    $ofertaPara = function ($bem) use ($servicoOfertas, $documento, $aprofundamentos, &$cacheOfertas) {
        // Memoiza: o cabeçalho do grupo compara as ofertas de todas as linhas antes de decidir se
        // fatora o preço, e sem cache o serviço rodaria 3x por bem.
        return $cacheOfertas[$bem->id] ??= $servicoOfertas->paraBem($bem, $documento, $aprofundamentos);
    };
    $chaveMatricula = fn ($valor) => mb_strtoupper(preg_replace('/[^\pL\pN]/u', '', (string) $valor) ?? '');
    $documentosPara = function ($bem) use ($documentosRegistrais, $chaveMatricula) {
        $matricula = $bem->registro()['matricula'] ?? null;

        return $documentosRegistrais['matriculas'][$chaveMatricula($matricula)] ?? [];
    };

    /**
     * O valor que TODAS as linhas do grupo compartilham, ou null se alguma difere.
     *
     * Null é a resposta que mantém o campo na linha: enquanto houver uma linha diferente, mover o
     * campo para o cabeçalho afirmaria do grupo inteiro o que vale só para parte dele.
     */
    $comum = function (array $linhas, callable $get) {
        $primeiro = $get($linhas[0]);

        if ($primeiro === null || $primeiro === '') {
            return null;
        }

        foreach ($linhas as $linha) {
            if ($get($linha) !== $primeiro) {
                return null;
            }
        }

        return $primeiro;
    };

    $localDe = fn ($b) => trim(($b->municipio ?? '').($b->uf ? '/'.$b->uf : ''), '/') ?: null;
    $fonteDe = fn ($b) => (string) config('consultas.fonte_nome.'.$b->fonte, $b->fonte);
    $dataDe = fn ($b) => $b->consultado_em?->format('d/m/Y');
    $cartorioDe = function ($b) {
        $reg = $b->registro();

        if (! $reg || ! ($reg['cartorio'] ?? null)) {
            return null;
        }

        return $reg['cartorio'].($reg['cns'] ? ' (CNS '.$reg['cns'].')' : '');
    };
    // Assinatura da oferta: rótulo + preço + ressalva. Preço só sai da linha quando as ofertas são
    // IDÊNTICAS em todas — emolumento varia por cartório, e um grupo com cartórios diferentes tem
    // preços diferentes. Fatorar ali anunciaria o preço de um cartório para o documento de outro.
    $assinaturaOfertas = fn ($b) => collect($ofertaPara($b))
        ->map(fn ($o) => ($o['rotulo'] ?? $o['titulo']).'|'.$o['preco'].'|'.($o['preco_variavel'] ? 'v' : 'f').'|'.($o['ressalva'] ?? ''))
        ->implode(';');

    $precoOferta = fn ($o) => $o['preco_variavel']
        ? 'a partir de '.\App\Support\Dinheiro::brl($o['preco'])
        : \App\Support\Dinheiro::brl($o['preco']);

    /**
     * Rótulo da linha: o que identifica ESTE bem depois que o resto virou cabeçalho.
     *
     * A matrícula manda quando existe — é o número que o usuário procura e o que ele vai pedir no
     * cartório. Sem ela, uma descrição curta (razão social do sócio, nome da marca) diz mais que
     * "Imóvel com matrícula · 062661/11216", que é o identificador interno com cara de código de erro.
     * Descrição longa (o crédito do BCB é um parágrafo) cai no título curto do model.
     */
    $rotuloLinha = function ($bem) {
        $matricula = $bem->registro()['matricula'] ?? null;

        if ($matricula) {
            return 'Matrícula '.$matricula;
        }

        $descricao = trim((string) $bem->descricao);

        return $descricao !== '' && mb_strlen($descricao) <= 60 ? $descricao : $bem->titulo();
    };
@endphp

<div class="min-h-screen bg-gray-100">
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-6">

    <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
        <div class="min-w-0">
            <a href="/app/bens" data-link class="text-[11px] text-gray-500 hover:text-gray-800">← Patrimônio localizado</a>
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 truncate">{{ $nome }}</h1>
            <p class="text-xs text-gray-500">{{ $docFmt }} · {{ $tipoPessoa === 'PF' ? 'Pessoa física' : 'Pessoa jurídica' }}</p>
        </div>
        <div class="flex flex-wrap items-center justify-end gap-2">
            @foreach($documentosRegistrais['relatorios'] as $relatorio)
                @if($relatorio['disponivel'])
                    <a href="{{ $relatorio['preview_url'] }}" target="_blank" rel="noopener"
                       class="inline-flex items-center rounded border border-gray-300 bg-white px-3 py-2 text-[12px] font-semibold text-gray-700 hover:bg-gray-50">
                        Relatório da busca
                    </a>
                @endif
            @endforeach
            {{-- 🔴 O botão "Buscar de novo · R$ 3,60" saiu daqui em 2026-08-25. Ele era o KIT: uma
                 compra fechada das quatro fontes de descoberta, que revendia o que já tinha sido
                 pago, não dizia qual base seria consultada e não comportava a Pesquisa Prévia do
                 ONR (que cobra por estado). O lugar da compra passou a ser o painel "Ampliar a
                 busca", logo abaixo — à la carte, com o que falta já marcado. O kit continua
                 existindo e é aplicado SOZINHO no checkout quando a seleção bate com ele
                 (`CatalogoFontesAvulsas::kitPara`), então escolher as quatro à mão não perde o
                 desconto. Um segundo botão de compra aqui em cima seria o controle duplicado que a
                 sidebar e o sino de alertas já ensinaram a não repetir. --}}
        </div>
    </div>

    {{-- ⚠️ Ressalva da BUSCA, não da vitrine. Fica ACIMA do resultado e vale nos dois estados:
         com bens, avisa que a relação veio truncada; sem bens, separa "a base não tem" de "a base
         não respondeu" — conclusões processuais opostas. A cobertura estática do rodapé não sabe
         nada disso, porque não olha o resultado deste alvo. Ver estado-atual.md §8.2. --}}
    @if($temRessalva)
        <div class="rounded px-4 py-3 mb-4"
             style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
            <p class="text-[12px] font-semibold">Esta busca não trouxe tudo.</p>

            @if(($coberturaReal['paginacao_parcial'] ?? []) !== [])
                <p class="text-[12px] mt-1.5 leading-snug">
                    <strong>Relação truncada na primeira página:</strong>
                    {{ implode(' · ', $coberturaReal['paginacao_parcial']) }}.
                    A origem devolve o resultado paginado e só a página 1 foi trazida. As páginas
                    seguintes disponíveis podem ser contratadas na tela do resultado, dentro do
                    limite técnico da origem. O número de registros abaixo é <strong>o mínimo</strong>,
                    não o total.
                </p>
            @endif

            {{-- Truncada SEM expansão vendável. Separada da de cima porque a saída é outra:
                 oferecer "consulta paga à parte" aqui venderia um botão que não existe. --}}
            @if(($coberturaReal['truncada_sem_expansao'] ?? []) !== [])
                <p class="text-[12px] mt-1.5 leading-snug">
                    <strong>Relação parcial:</strong>
                    {{ implode(' · ', $coberturaReal['truncada_sem_expansao']) }}.
                    A origem tem mais registros do que os exibidos e ainda não conseguimos trazer o
                    restante — o número abaixo é <strong>o mínimo</strong>, não o total. Para o
                    levantamento completo, a consulta direta na origem é o caminho.
                </p>
            @endif

            {{-- 🔴 Agrupado por MOTIVO. Quatro fontes fora pelo mesmo motivo imprimiam quatro
                 linhas com a mesma frase repetida ao final de cada uma; o motivo é a informação,
                 o nome da fonte é a lista. --}}
            @if(($coberturaReal['nao_consultadas'] ?? []) !== [])
                @php
                    $porMotivo = [];
                    foreach ($coberturaReal['nao_consultadas'] as $fonteNome => $motivo) {
                        $porMotivo[(string) $motivo][] = (string) $fonteNome;
                    }
                @endphp
                @foreach($porMotivo as $motivo => $fontesDoMotivo)
                    <p class="text-[12px] mt-1.5 leading-snug">
                        <strong>{{ count($fontesDoMotivo) === 1 ? 'Fonte que não respondeu nesta busca:' : 'Fontes que não responderam nesta busca:' }}</strong>
                        {{ implode(' · ', $fontesDoMotivo) }}. {{ $motivo }}
                    </p>
                @endforeach
                <p class="text-[12px] mt-1.5 leading-snug">
                    Ausência aqui é ausência de <em>resposta</em>, não de bem.
                </p>
            @endif

            {{-- ⚠️ Só quando NÃO há bem. Com bens na tela, base não contratada é escopo, não
                 defeito, e pintá-la de amarelo ao lado da origem que caiu ensina o usuário a
                 ignorar o amarelo — o painel abaixo já oferece cada uma com o preço ao lado. Sem
                 bem nenhum é o contrário: "nenhum bem localizado" com as portas principais nunca
                 abertas é exatamente a leitura que o produto não pode permitir. --}}
            @if($nuncaConsultadasNoAlarme)
                <p class="text-[12px] mt-1.5 leading-snug">
                    <strong>{{ count($nuncaConsultadas) === 1 ? 'Base nunca consultada para este documento:' : 'Bases nunca consultadas para este documento:' }}</strong>
                    {{ implode(' · ', $nuncaConsultadas) }}.
                    Ausência aqui é ausência de <em>consulta</em>, não de bem — e a busca continua
                    logo abaixo, base por base.
                </p>
            @endif
        </div>
    @endif

    {{-- 🔴 O dossiê abre por QUEM é o documento, não pelo que ele tem (2026-08-25). Antes a tela
         começava numa lista de matrículas e o leitor voltava para `/app/consultas` só para conferir
         situação cadastral, CNAE ou capital do mesmo CNPJ. Peça única com o painel de consultas
         (`App\Support\FichaCadastralAlvo` + este parcial), aqui em modo LEITURA: IE e IM se editam
         lá, onde a consulta vai usá-las — dois formulários para o mesmo par de campos é onde dois
         estados do mesmo dado nascem. --}}
    <div class="mb-4">
        @include('autenticado.consulta.partials._ficha-alvo', ['ficha' => $ficha ?? []])
    </div>

    {{-- A rede: empresas, pessoas e contatos. Metade da pergunta de execução é "com quem ele se
         liga", e ela só existia no canvas. --}}
    @include('autenticado.bens._relacoes')

    {{-- Ampliar a busca: à la carte, com o que ainda não rodou já marcado e a Pesquisa Prévia do
         ONR por estado. Substituiu a faixa "Fora desta busca ... Consultar as 4 — R$ 3,60", que
         vendia o kit inteiro e não sabia distinguir base nunca consultada de base já paga. --}}
    @include('autenticado.bens._recomendacoes')

    {{-- Associar uma placa à mão. Fica ANTES do estado vazio de propósito: alvo sem bem nenhum é
         justamente quando o usuário já sabe da placa e a máquina ainda não. --}}
    @include('autenticado.bens._associar-placa', ['alvoTipo' => $alvoTipo, 'alvoId' => $alvoId])

    @if($bens->isEmpty())
        {{-- ⚠️ Estado vazio é o ponto mais perigoso do produto: é aqui que "não achamos" vira
             "não tem" na cabeça de quem lê. A frase e a lista de onde se procurou ficam juntas,
             porque separá-las já é permitir a leitura errada. --}}
        <div class="bg-white rounded border border-gray-300 px-4 py-6">
            {{-- 🔴 "Não achamos" e "não procuramos" são frases diferentes, e a segunda nunca pode
                 sair vestida da primeira. Sem NENHUMA busca patrimonial no acervo (`coberturaReal`
                 nulo), "nenhum bem localizado nas bases consultadas" atribui um resultado a bases
                 que nunca rodaram. --}}
            @if($coberturaReal === null)
                <p class="text-[14px] font-semibold text-gray-900">
                    Nenhuma busca patrimonial foi feita para este documento ainda.
                </p>
                <p class="text-[12px] text-gray-600 mt-1 max-w-2xl leading-snug">
                    A tela está vazia porque nada foi consultado — não porque as bases responderam
                    que não há bens. Escolha acima onde procurar; cada base é cobrada à parte e o
                    débito acontece no painel de consultas.
                </p>
            @else
                <p class="text-[14px] font-semibold text-gray-900">
                    Nenhum bem localizado nas bases consultadas.
                </p>
                <p class="text-[12px] text-gray-600 mt-1 max-w-2xl leading-snug">
                    Isso significa que este documento não aparece no escopo consultado — <strong>não</strong>
                    que a pessoa não tenha bens. Veículos e contas bancárias continuam fora das bases
                    acessíveis; imóveis urbanos são localizados pela Pesquisa Nacional de Bens do ONR,
                    por UF, e comprovados pela visualização da matrícula ou pela certidão de inteiro teor.
                </p>
            @endif
            @if(($coberturaReal['consultadas'] ?? []) !== [])
                <p class="mt-3 text-[10px] font-semibold uppercase tracking-widest text-gray-400">Fontes consultadas nesta busca</p>
                <ul class="mt-1.5 flex flex-wrap gap-1.5">
                    @foreach($coberturaReal['consultadas'] as $fonte)
                        <li class="px-1.5 py-0.5 rounded text-[10px] font-semibold"
                            style="background-color: var(--ui-canvas); border: 1px solid var(--ui-border-soft); color: var(--ui-text-soft)">{{ $fonte }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @else
        <div class="space-y-4">
            @foreach($porTipo as $tipo => $linhas)
                @php
                    // Ordem dentro do grupo: prova mais forte primeiro (a ordenação global do
                    // serviço), e o desempate é NATURAL — "Matrícula 9732" antes de "Matrícula
                    // 10142". A ordem de inserção fazia a lista sair 11216, 12562, 14709, 15237,
                    // 10142, o que não é ordem nenhuma para quem procura um número.
                    usort($linhas, function ($a, $b) use ($rotuloLinha) {
                        $forca = Bem::forca($b->confianca) <=> Bem::forca($a->confianca);

                        return $forca !== 0 ? $forca : strnatcasecmp($rotuloLinha($a), $rotuloLinha($b));
                    });

                    $possiveisDoGrupo = collect($linhas)->filter(
                        fn ($bem) => $bem->fonte === 'pesquisa_previa_bens' && $bem->confianca === Bem::CONFIANCA_INDICIO
                    )->count();

                    // Fatoração só com 2+ linhas (ver cabeçalho do arquivo).
                    $fatora = count($linhas) > 1;
                    $cLocal = $fatora ? $comum($linhas, $localDe) : null;
                    $cCartorio = $fatora ? $comum($linhas, $cartorioDe) : null;
                    $cFonte = $fatora ? $comum($linhas, $fonteDe) : null;
                    $cData = $fatora ? $comum($linhas, $dataDe) : null;
                    $cConfianca = $fatora ? $comum($linhas, fn ($b) => $b->confianca) : null;
                    $cVinculo = $fatora ? $comum($linhas, fn ($b) => $b->vinculo) : null;
                    $cOfertas = $fatora && $comum($linhas, $assinaturaOfertas) !== null
                        ? $ofertaPara($linhas[0])
                        : null;

                    // 🔴 O jsonb da fonte em rótulo/valor. Até 2026-08-25 ele NÃO chegava à tela
                    // fora do bloco registral: a participação societária grava vinte campos por
                    // empresa (situação cadastral, porte, capital, CNAE, endereço, quadro
                    // societário, entrada do alvo na sociedade) e a linha imprimia razão social,
                    // cargo e CNPJ — dado pago, já em mãos, invisível. Fonte única do que cada
                    // chave significa: `App\Support\DetalhesBem`.
                    //
                    // A fatoração é a MESMA das outras colunas: campo idêntico em todas as linhas
                    // sobe para o cabeçalho do grupo, campo que varia fica na linha. Sem ela, um
                    // alvo com 18 matrículas do mesmo cartório repetiria a data da pesquisa e o
                    // protocolo 18 vezes — que foi o defeito que a fatoração nasceu para matar.
                    $detalhesPorLinha = [];
                    foreach ($linhas as $iDetalhe => $bemDetalhe) {
                        $detalhesPorLinha[$iDetalhe] = collect(\App\Support\DetalhesBem::itens($bemDetalhe))
                            ->keyBy('label')
                            ->all();
                    }

                    // Compara pelo VALOR (o resto do item é como desenhar, não o que dizer).
                    $detalhesComuns = [];
                    if ($fatora) {
                        foreach ($detalhesPorLinha[0] ?? [] as $labelDetalhe => $itemDetalhe) {
                            foreach ($detalhesPorLinha as $listaDetalhe) {
                                if (($listaDetalhe[$labelDetalhe]['valor'] ?? null) !== $itemDetalhe['valor']) {
                                    continue 2;
                                }
                            }

                            $detalhesComuns[$labelDetalhe] = $itemDetalhe;
                        }
                    }

                    $metaGrupo = array_values(array_filter([$cLocal, $cCartorio, $cFonte, $cData]));

                    // O rótulo "Possível imóvel" substitui a confiança quando a linha é indício da
                    // prévia do ONR — ali "Indício" sozinho não diz o que é possível.
                    $rotuloConfiancaDe = fn ($b) => $b->fonte === 'pesquisa_previa_bens' && $b->confianca === Bem::CONFIANCA_INDICIO
                        ? 'Possível imóvel'
                        : $b->rotuloConfianca();
                @endphp
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">
                                {{ Bem::rotuloTipo($tipo) }}
                            </span>
                            <span class="text-[11px] text-gray-500">
                                @if($possiveisDoGrupo === count($linhas))
                                    {{ $possiveisDoGrupo }} {{ $possiveisDoGrupo === 1 ? 'possível imóvel' : 'possíveis imóveis' }}
                                @else
                                    {{ count($linhas) }} {{ count($linhas) === 1 ? 'registro' : 'registros' }}
                                @endif
                            </span>
                        </div>

                        {{-- Local, cartório, fonte e data comuns ao grupo. Saíram das linhas. --}}
                        @if($metaGrupo !== [])
                            <p class="text-[11px] text-gray-600 mt-1 leading-snug">{{ implode(' · ', $metaGrupo) }}</p>
                        @endif

                        {{-- ⚠️ A explicação do vínculo continua no CORPO da tela, não só no tooltip:
                             tooltip não existe em toque, e é justamente esta frase que impede o
                             leitor de tratar ocupação de terreno da União como propriedade. Ela
                             mudou de lugar (uma vez por grupo em vez de uma por linha), nunca de
                             existência. --}}
                        @if($cConfianca || $cVinculo)
                            <div class="flex flex-wrap items-center gap-1.5 mt-1.5">
                                @if($cConfianca)
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold text-white"
                                          style="background-color: {{ Bem::corConfianca($cConfianca) }}"
                                          title="{{ Bem::explicacaoConfianca($cConfianca) }}">
                                        {{ $rotuloConfiancaDe($linhas[0]) }}
                                    </span>
                                @endif
                                @if($cVinculo)
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold"
                                          style="background-color: var(--ui-canvas); border: 1px solid var(--ui-border-soft); color: var(--ui-text-soft)"
                                          title="{{ Bem::explicacaoVinculo($cVinculo) }}">
                                        {{ Bem::rotuloVinculo($cVinculo) }}
                                    </span>
                                    <span class="text-[11px] text-gray-500 leading-snug">{{ Bem::explicacaoVinculo($cVinculo) }}</span>
                                @endif
                            </div>
                        @endif

                        {{-- Preço uma vez, quando é o mesmo em todas as linhas. O botão da linha
                             fica com o rótulo; o valor mora aqui. --}}
                        @if($cOfertas)
                            <p class="text-[11px] text-gray-500 mt-1.5 leading-snug">
                                Aprofundar cada registro:
                                @foreach($cOfertas as $i => $oferta)
                                    {{ $i > 0 ? ' · ' : '' }}<span class="text-gray-700">{{ $oferta['rotulo'] ?? $oferta['titulo'] }}</span> {{ $precoOferta($oferta) }}
                                @endforeach
                            </p>
                        @endif

                        {{-- Ficha da fonte, na parte que vale para TODAS as linhas do grupo. --}}
                        @if($detalhesComuns !== [])
                            <div class="pt-2 mt-1.5 border-t border-gray-200">
                                @include('autenticado.bens._detalhes', [
                                    'itens' => array_values($detalhesComuns),
                                    'nomeAlvo' => $nome,
                                ])
                            </div>
                        @endif
                    </div>

                    <ul class="divide-y divide-gray-200">
                        @foreach($linhas as $iLinha => $bem)
                            @php
                                $reg = $bem->registro();
                                // O que a ficha da fonte diz SÓ desta linha — o comum já subiu.
                                $detalhesLinha = array_diff_key($detalhesPorLinha[$iLinha] ?? [], $detalhesComuns);
                                $ofertas = $ofertaPara($bem);
                                $docsDoBem = $documentosPara($bem);

                                // Meta que a linha ainda precisa dizer: só o que NÃO subiu.
                                $metaLinha = array_values(array_filter([
                                    $cLocal ? null : $localDe($bem),
                                    $bem->medidaFormatada(),
                                    $cCartorio ? null : $cartorioDe($bem),
                                    $cFonte ? null : $fonteDe($bem),
                                    $cData ? null : $dataDe($bem),
                                ]));

                                // Descrição só quando acrescenta: "Matrícula 10142 · CARTÓRIO X"
                                // ao lado de um rótulo "Matrícula 10142" sob um cabeçalho que já
                                // nomeia o cartório é a mesma frase pela terceira vez.
                                $rotulo = $rotuloLinha($bem);
                                $descricao = trim((string) $bem->descricao);
                                $mostraDescricao = $descricao !== ''
                                    && $descricao !== $rotulo
                                    && ! str_contains($descricao, $rotulo);

                                $identificador = trim((string) $bem->identificador);
                                $mostraIdentificador = $identificador !== ''
                                    && ! str_contains($rotulo, $identificador)
                                    && ! in_array($bem->tipo, Bem::TIPOS_IMOVEL_COM_MATRICULA, true);
                            @endphp
                            <li class="px-4 py-2">
                                <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1.5">
                                    <div class="min-w-0">
                                        <p class="text-[13px] font-semibold text-gray-900">
                                            {{ $rotulo }}
                                            @if($mostraIdentificador)
                                                <span class="font-normal text-[11px] text-gray-500">
                                                    {{ strlen(preg_replace('/\D/', '', $identificador) ?? '') === 14 && preg_match('/^\d+$/', $identificador)
                                                        ? 'CNPJ '.\App\Support\Cnpj::formatar($identificador)
                                                        : $identificador }}
                                                </span>
                                            @endif
                                        </p>
                                        @if($mostraDescricao)
                                            <p class="text-[12px] text-gray-600 leading-snug">{{ $descricao }}</p>
                                        @endif
                                        @if($metaLinha !== [])
                                            <p class="text-[11px] text-gray-500 leading-snug">{{ implode(' · ', $metaLinha) }}</p>
                                        @endif
                                        {{-- Zona/domínio: o registro de imóveis não os publica, e
                                             quem leu a matrícula pode gravá-los aqui. Fica na
                                             COLUNA DA ESQUERDA, junto da identidade do bem — é
                                             atributo do imóvel, não selo de evidência (que é o que
                                             a coluna da direita reúne). --}}
                                        @if($bem->aceitaClassificacao())
                                            <div class="mt-1">
                                                @include('autenticado.bens._classificacao', ['bem' => $bem])
                                            </div>
                                        @endif
                                        {{-- Dono de HOJE da placa, e se ele já está no cadastro
                                             desta conta. Fica na coluna da esquerda porque é
                                             identidade do bem, não selo de evidência. --}}
                                        @if(($donosVeiculo[$bem->id] ?? []) !== [])
                                            @include('autenticado.bens._donos-veiculo', ['donos' => $donosVeiculo[$bem->id]])
                                        @endif
                                        {{-- 🔴 A declaração do usuário anda COLADA no bem, e diz
                                             quem a escreveu. Uma linha que entrou no acervo por
                                             clique e parece igual às que a origem trouxe é o
                                             defeito que o selo "Autodeclarado" existe para evitar
                                             — aqui vem o motivo, que o selo sozinho não carrega. --}}
                                        @php
                                            $assoc = $bem->associacaoUsuario();
                                        @endphp
                                        @if($assoc)
                                            <p class="mt-1 text-[11px] text-gray-500 leading-snug"
                                               title="{{ $assoc['por_nome'] ? $assoc['por_nome'].' associou'.($assoc['em'] ? ' em '.\App\Support\DataBr::formatar($assoc['em']) : '') : 'Associado por você' }}">
                                                <span class="font-semibold text-gray-600">Associado por você:</span>
                                                {{ $assoc['nota'] }}
                                                <button type="button" data-associacao-desfazer
                                                        data-url="{{ route('app.bens.desassociar-placa', ['bemId' => $bem->id]) }}"
                                                        class="ml-1 cursor-pointer text-[10px] text-blue-700 underline underline-offset-2 hover:text-blue-900"
                                                        title="{{ $bem->ehAssociacaoManual()
                                                            ? 'Remove esta linha do acervo. Só existe porque você a digitou.'
                                                            : 'Retira o seu comentário. O bem continua: uma consulta paga já o confirmou.' }}">
                                                    desfazer
                                                </button>
                                            </p>
                                        @endif
                                    </div>

                                    <div class="flex flex-wrap items-center justify-end gap-1.5 shrink-0">
                                        {{-- Selos só quando variam dentro do grupo; iguais em todas,
                                             já estão no cabeçalho.
                                             Hex inline: classe Tailwind de cor em background de badge
                                             não renderiza em todo browser (v4 compila oklch). --}}
                                        @if(! $cConfianca)
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold text-white"
                                                  style="background-color: {{ Bem::corConfianca($bem->confianca) }}"
                                                  title="{{ Bem::explicacaoConfianca($bem->confianca) }}">
                                                {{ $rotuloConfiancaDe($bem) }}
                                            </span>
                                        @endif
                                        @if(! $cVinculo)
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold"
                                                  style="background-color: var(--ui-canvas); border: 1px solid var(--ui-border-soft); color: var(--ui-text-soft)"
                                                  title="{{ Bem::explicacaoVinculo($bem->vinculo) }}">
                                                {{ $bem->rotuloVinculo() }}
                                            </span>
                                        @endif

                                        @if($bem->aceitaAprofundamento() && $ofertas !== [])
                                            @foreach($ofertas as $oferta)
                                                <a href="{{ $oferta['url'] }}" data-link data-no-active
                                                   class="inline-flex items-center gap-1 px-2 py-1 rounded text-[11px] border border-gray-300 text-gray-700 hover:bg-gray-50 cursor-pointer"
                                                   title="{{ $oferta['explicacao'] }}">
                                                    {{-- ⚠️ Quando o INCRA não confirma o vínculo, o rótulo
                                                         carrega a ressalva e NOMEIA a matrícula: o aviso
                                                         é parágrafo, e quem age lê o botão. O texto vem
                                                         pronto do serviço — o canvas de investigação
                                                         vende a mesma oferta e tem de dizer o mesmo. --}}
                                                    {{ $oferta['rotulo'] ?? $oferta['titulo'] }}
                                                    @unless($cOfertas)
                                                        <span class="text-gray-500">{{ $precoOferta($oferta) }}</span>
                                                    @endunless
                                                </a>
                                            @endforeach
                                        @endif
                                    </div>
                                </div>

                                @if(! $cVinculo)
                                    <p class="text-[11px] text-gray-500 leading-snug mt-1 border-l-2 border-gray-200 pl-2">
                                        {{ Bem::explicacaoVinculo($bem->vinculo) }}
                                    </p>
                                @endif

                                {{-- 🔴 Ficha da fonte para ESTE bem. É a resposta a "por que o
                                     dossiê mostra menos do que a consulta trouxe": o `detalhes`
                                     (jsonb) ficava no banco inteiro sem render. Aqui não há
                                     seleção editorial — sai tudo que a fonte gravou, menos o que
                                     outra parte da tela já diz (ver `DetalhesBem::OCULTOS`). --}}
                                @if($detalhesLinha !== [])
                                    @include('autenticado.bens._detalhes', [
                                        'itens' => array_values($detalhesLinha),
                                        'nomeAlvo' => $nome,
                                    ])
                                @endif

                                {{-- Bloco registral. É o que o aprofundamento pago compra, e até
                                     2026-08-15 ficava no jsonb sem chegar à tela: depois de pagar,
                                     a linha parecia idêntica.

                                     🔴 Desde 2026-08-25 ele só imprime o que ainda NÃO foi dito —
                                     com o cartório no cabeçalho e a matrícula no rótulo, o bloco
                                     inteiro era a terceira cópia da mesma frase. O que sobra é a
                                     SITUAÇÃO, e ela é o que paga a chamada: "Não confirmado"
                                     significa que o INCRA não liga essa matrícula a esta parcela
                                     (pedi-la é apostar o emolumento). --}}
                                @php
                                    $registroExtra = array_values(array_filter([
                                        $reg && ! $cCartorio && $cartorioDe($bem) && ! $mostraDescricao ? $cartorioDe($bem) : null,
                                    ]));
                                    $mostraRegistro = $reg && (($reg['situacao'] ?? null) || $registroExtra !== []);
                                @endphp
                                @if($mostraRegistro)
                                    <div class="mt-1.5 rounded px-2.5 py-1.5"
                                         style="background-color: {{ $reg['confirmado'] === false ? 'var(--ui-tint-amber-bg)' : 'var(--ui-surface-muted)' }};
                                                border: 1px solid {{ $reg['confirmado'] === false ? 'var(--ui-tint-amber-border)' : 'var(--ui-border-soft)' }}">
                                        @if($registroExtra !== [])
                                            <p class="text-[11px] leading-snug"
                                               style="color: {{ $reg['confirmado'] === false ? 'var(--ui-tint-amber-text)' : 'var(--ui-text-soft)' }}">
                                                {{ implode(' · ', $registroExtra) }}
                                            </p>
                                        @endif

                                        @if($reg['situacao'])
                                            <p class="text-[11px] leading-snug"
                                               style="color: {{ $reg['confirmado'] === false ? 'var(--ui-tint-amber-text)' : 'var(--ui-text-muted)' }}">
                                                @if($reg['confirmado'] === false)
                                                    <strong>Registro não confirmado pelo INCRA.</strong>
                                                    A matrícula consta do cadastro, mas o INCRA não
                                                    confirma que ela corresponde a esta parcela —
                                                    pedir o documento antes de checar é gastar
                                                    emolumento por conta e risco.
                                                @else
                                                    Situação do registro: {{ $reg['situacao'] }}.
                                                @endif
                                            </p>
                                        @endif
                                    </div>
                                @endif

                                {{-- Documento já emitido para esta matrícula: chip, não card. É
                                     estado do bem ("está em mãos"), e um bloco de 90px por linha
                                     empurrava as outras matrículas para fora da tela. --}}
                                @if($docsDoBem !== [])
                                    <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                        <span class="text-[10px] font-semibold uppercase tracking-widest" style="color: var(--ui-tint-green-text)">Documentos em mãos</span>
                                        @foreach($docsDoBem as $documentoRegistral)
                                            <span class="inline-flex items-center gap-1.5 rounded px-2 py-0.5 text-[11px]"
                                                  style="background-color: var(--ui-tint-green-bg); border: 1px solid var(--ui-tint-green-border); color: var(--ui-tint-green-text)"
                                                  title="{{ $documentoRegistral['fe_publica'] ? 'Documento oficial com fé pública' : 'Consulta visual do registro' }}">
                                                {{ $documentoRegistral['titulo'] }}
                                                @if($documentoRegistral['disponivel'])
                                                    <a href="{{ $documentoRegistral['preview_url'] }}" target="_blank" rel="noopener"
                                                       class="font-semibold underline">Abrir</a>
                                                    <a href="{{ $documentoRegistral['download_url'] }}" class="font-semibold underline">Baixar</a>
                                                @else
                                                    <span class="rounded px-1 text-[10px] font-semibold" style="background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text)">Em emissão</span>
                                                @endif
                                            </span>
                                        @endforeach
                                    </div>
                                @endif

                                {{-- 🔴 Texto e condição vêm do serviço: o canvas de investigação
                                     vende a mesma oferta e tem de dizer a mesma coisa. --}}
                                @foreach($ofertas as $oferta)
                                    @if($oferta['ressalva'] ?? null)
                                        <p class="text-[10px] leading-snug mt-1" style="color: var(--ui-tint-amber-text)">{{ $oferta['ressalva'] }}</p>
                                    @endif
                                @endforeach
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>

    @endif

    {{-- Cobertura declarada — os limites do produto, nos DOIS estados da tela.
         Com bens: a lista acima parece completa, e sem esta faixa o leitor conclui que ali está
         TODO o patrimônio do alvo. Sem bens: até 2026-08-25 ela não aparecia, e era justamente
         quando mais fazia falta — o painel de compra ficou nesta tela, e quem procura veículo
         penhorável tem de ler que este produto não acha veículo ANTES de pagar por quatro bases
         que nunca o consultam, não depois. --}}
    <div class="mt-4 bg-white rounded border border-gray-300 px-4 py-3">
        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">O que este levantamento não alcança</span>
        <ul class="mt-2 space-y-1">
            @foreach($cobertura['fora_de_alcance'] as $limite)
                <li class="text-[11px] leading-snug text-gray-600">— {{ $limite }}</li>
            @endforeach
        </ul>
        <p class="text-[11px] text-gray-500 leading-snug mt-2 pt-2 border-t border-gray-200">
            {{ $cobertura['regra_de_leitura'] }}
        </p>
    </div>

</div>
</div>
