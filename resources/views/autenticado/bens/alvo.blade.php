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
     * ─────────────────────────────────────────────────────────────────────────────────────────
     * 🔴 HIERARQUIA (2026-09-05). A tela media 3.424px no desktop e 5.442px no celular, com 1.627
     * palavras, 81 parágrafos e — no DOM — UM `h1`, nenhum `h3` e nenhum `section`. Todo bloco
     * usava o mesmo cartão branco com a mesma etiqueta cinza maiúscula: ficha, rede, loja, bens e
     * limites tinham peso visual idêntico, então nada dizia o que importava. Três mudanças:
     *
     *   1. **A resposta vem antes da prova.** O topo passa a dizer o que foi encontrado — "10
     *      imóveis rurais · 2.061,44 ha · Itiquira/MT" — em número grande. Antes essa frase não
     *      existia em lugar nenhum: o leitor a montava rolando 3.400px e comparando 12 blocos
     *      quase iguais.
     *   2. **Uma linha por bem; o resto abre.** A linha carrega só o que distingue (nome, medida,
     *      selo que varia). Ficha da fonte, bloco registral, documentos em mãos e botões de
     *      aprofundamento vivem dentro do `details`. Nada foi removido — passou a ser pedido.
     *   3. **A loja desce e fecha.** "Ampliar a busca" ficava ENTRE a identidade e os bens: quem
     *      abria o dossiê para ver o que tem via primeiro uma vitrine de 6 itens. Agora é gaveta
     *      no rodapé — e abre sozinha quando não há bem nenhum, que é quando ela é a única ação.
     *
     * A prosa não foi cortada: virou selo com o texto no `title` mais o parágrafo dentro da
     * gaveta. Aviso que fica aberto o tempo todo é aviso que se aprende a pular.
     * ─────────────────────────────────────────────────────────────────────────────────────────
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
    // `truncada_sem_expansao` virava código morto dentro de um bloco condicional que não entrava.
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
    // primeira pessoa, que nada foi consultado, e a gaveta de compra abre sozinha logo abaixo com
    // as bases uma a uma e o preço. Repetir ali viraria a terceira cópia da mesma frase numa tela
    // que não tem resultado nenhum para explicar — e aviso repetido é aviso que se aprende a pular.
    $nuncaConsultadasNoAlarme = $bens->isEmpty() && $coberturaReal !== null && $nuncaConsultadas !== [];
    $temRessalva = ($coberturaReal && (
        ($coberturaReal['paginacao_parcial'] ?? []) !== []
        || ($coberturaReal['truncada_sem_expansao'] ?? []) !== []
        || ($coberturaReal['nao_consultadas'] ?? []) !== []
    )) || $nuncaConsultadasNoAlarme;

    // 🔴 O RESUMO da ressalva, em uma linha. O texto inteiro continua existindo — mudou de lugar,
    // para dentro da gaveta. Quatro parágrafos de prosa amarela permanentemente abertos no topo
    // eram o bloco que o leitor aprendia a pular, e com ele ia embora a única frase que importa:
    // "o número abaixo é o mínimo".
    $ressalvaResumo = [];
    if (($coberturaReal['paginacao_parcial'] ?? []) !== []) {
        $ressalvaResumo[] = 'a relação veio truncada na primeira página';
    }
    if (($coberturaReal['truncada_sem_expansao'] ?? []) !== []) {
        $ressalvaResumo[] = 'a origem tem mais registros do que os exibidos';
    }
    if (($qtdNaoResp = count($coberturaReal['nao_consultadas'] ?? [])) > 0) {
        $ressalvaResumo[] = $qtdNaoResp.($qtdNaoResp === 1 ? ' fonte não respondeu' : ' fontes não responderam');
    }
    if ($nuncaConsultadasNoAlarme) {
        $ressalvaResumo[] = count($nuncaConsultadas).' '.(count($nuncaConsultadas) === 1 ? 'base nunca consultada' : 'bases nunca consultadas');
    }
    $ressalvaResumo = $ressalvaResumo === []
        ? 'Esta busca não trouxe tudo.'
        : 'Esta busca não trouxe tudo: '.implode(' · ', $ressalvaResumo).'.';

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
     * 🔴 O ORDINAL DA ORIGEM não é parte do número da matrícula.
     *
     * O SIGEF devolve `"4528 (2 de 12)"`: matrícula 4528, item 2 de uma lista de 12. A tela lia a
     * string inteira como identificador e imprimia dez títulos diferentes — "Matrícula 4528 (2 de
     * 12)", "(3 de 12)", … — para o MESMO registro, enquanto GLEBA A…J, o único campo que de fato
     * variava, ficava rebaixado a subtítulo. Separando os dois, a matrícula fatora para o cabeçalho
     * do grupo (é igual em todas) e o "de 12" vira o que ele sempre foi: a prova numérica de que a
     * relação veio truncada, que sobe para o resumo em vez de sujar dez títulos.
     */
    $ordinalOrigem = '/\s*\((\d+)\s+de\s+(\d+)\)\s*$/u';
    $matriculaBase = function ($bem) use ($ordinalOrigem) {
        $matricula = trim((string) ($bem->registro()['matricula'] ?? ''));

        return $matricula === '' ? null : trim(preg_replace($ordinalOrigem, '', $matricula) ?? $matricula);
    };
    // O total que a origem numera ("de 12"), quando ela numera. É o registro mais duro de que há
    // mais lá fora do que aqui — mais duro que o banner, porque veio da própria fonte.
    $totalNaOrigem = function (array $linhas) use ($ordinalOrigem) {
        foreach ($linhas as $linha) {
            if (preg_match($ordinalOrigem, (string) ($linha->registro()['matricula'] ?? ''), $m)) {
                return (int) $m[2];
            }
        }

        return null;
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


    /**
     * Rótulo da linha: o que identifica ESTE bem depois que o resto virou cabeçalho.
     *
     * A matrícula manda quando existe E quando distingue. Sem ela — ou quando ela é a mesma em todo
     * o grupo e já subiu para o cabeçalho — quem nomeia é uma descrição curta (a gleba da fazenda,
     * a razão social do sócio, o nome da marca), que diz mais que "Imóvel com matrícula ·
     * 062661/11216", o identificador interno com cara de código de erro. Descrição longa (o crédito
     * do BCB é um parágrafo) cai no título curto do model.
     *
     * `$matriculaSubiu` é o que impede dez linhas com o mesmo título: se a matrícula fatorou para o
     * cabeçalho, repeti-la em cada linha é imprimir o campo que NÃO distingue no lugar de honra.
     */
    $rotuloLinha = function ($bem, bool $matriculaSubiu = false) use ($matriculaBase) {
        $matricula = $matriculaBase($bem);

        if ($matricula !== null && ! $matriculaSubiu) {
            return 'Matrícula '.$matricula;
        }

        $descricao = trim((string) $bem->descricao);

        if ($descricao !== '' && mb_strlen($descricao) <= 60) {
            return $descricao;
        }

        return $matricula !== null ? 'Matrícula '.$matricula : $bem->titulo();
    };

    /**
     * 🔴 O PREFIXO REPETIDO também é repetição — a regra do `$comum()` aplicada DENTRO do texto.
     *
     * Dez linhas chamadas "Fazenda Rio Corrente - GLEBA A" … "GLEBA J" imprimem "Fazenda Rio
     * Corrente" dez vezes para distinguir uma letra. O que não varia sobe para o cabeçalho do grupo
     * e some das linhas, exatamente como cartório, fonte e data.
     *
     * ⚠️ Corta SÓ em separador (" - ", " · ", "/", ", ") e só se sobrar rótulo: cortar no meio da
     * palavra produziria "ENDA Rio Corrente", e rótulo mutilado é pior que rótulo repetido.
     */
    $prefixoComum = function (array $rotulos): ?string {
        if (count($rotulos) < 2) {
            return null;
        }

        $melhor = null;

        foreach ([' - ', ' — ', ' · ', ' / ', ', ', '/'] as $separador) {
            $partes = explode($separador, $rotulos[0]);
            array_pop($partes);

            while ($partes !== []) {
                $candidato = implode($separador, $partes).$separador;
                $serve = mb_strlen(trim($candidato, " -—·/,\t\n")) >= 4;

                foreach ($rotulos as $rotulo) {
                    if (! str_starts_with($rotulo, $candidato) || mb_strlen(mb_substr($rotulo, mb_strlen($candidato))) < 2) {
                        $serve = false;
                        break;
                    }
                }

                if ($serve) {
                    $melhor = $melhor === null || mb_strlen($candidato) > mb_strlen($melhor) ? $candidato : $melhor;
                    break;
                }

                array_pop($partes);
            }
        }

        return $melhor;
    };

    /**
     * 🔴 O RESUMO DO ACHADO — a frase que a tela nunca disse.
     *
     * "10 imóveis rurais · 2.061,44 ha · Itiquira/MT" não existia em parte nenhuma do dossiê: quem
     * queria saber o tamanho do patrimônio localizado somava dez áreas na cabeça enquanto rolava.
     * A soma só sai quando TODAS as linhas do tipo medem a mesma coisa — hectare com metro quadrado
     * dá um número que não significa nada, e valor em reais somado a área é pior ainda.
     */
    $resumoGrupos = [];
    foreach ($porTipo as $tipoResumo => $linhasResumo) {
        $medidas = collect($linhasResumo)->pluck('medida_tipo')->filter()->unique();
        $somaMedida = null;

        if ($medidas->count() === 1 && collect($linhasResumo)->every(fn ($b) => $b->medida_valor !== null && $b->medida_valor !== '')) {
            $soma = collect($linhasResumo)->sum(fn ($b) => (float) str_replace(',', '.', (string) $b->medida_valor));
            $somaMedida = $soma > 0 ? Bem::medidaSomada($medidas->first(), $soma) : null;
        }

        $locais = collect($linhasResumo)->map($localDe)->filter()->unique()->values();

        $resumoGrupos[] = [
            'tipo' => $tipoResumo,
            'quantidade' => count($linhasResumo),
            'medida' => $somaMedida,
            'local' => match (true) {
                $locais->count() === 1 => $locais->first(),
                $locais->count() > 1 => $locais->count().' municípios',
                default => null,
            },
            'total_na_origem' => $totalNaOrigem($linhasResumo),
        ];
    }

    // Situação e sede saem da ficha para o cabeçalho: a ficha vira gaveta fechada, e o que não pode
    // sumir com ela é justamente o que identifica o alvo em uma linha.
    $fichaItens = collect($ficha['itens'] ?? [])->keyBy('label');
    $fichaResumo = array_values(array_filter([
        $ficha['situacao'] ?? null,
        $fichaItens['Município/UF']['valor'] ?? null,
        $fichaItens['Natureza jurídica']['valor'] ?? null,
    ]));

    // Classes do disparador de gaveta. Repetidas em cinco lugares desta tela — a constante evita
    // que uma delas perca o `[&::-webkit-details-marker]:hidden` e volte a mostrar o triângulo
    // nativo do Safari só naquela seção.
    $gavetaSumario = 'list-none [&::-webkit-details-marker]:hidden cursor-pointer select-none';
@endphp

<div class="bens-dossie min-h-screen bg-gray-100">
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-6">

    {{-- ══ 1. QUEM É ═══════════════════════════════════════════════════════════════════════ --}}

    <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
        <div class="min-w-0">
            <a href="/app/bens" data-link class="text-sm text-gray-500 hover:text-gray-800">← Patrimônio localizado</a>
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900 break-words">{{ $nome }}</h1>
            <p class="text-sm text-gray-500">
                {{ $docFmt }} · {{ $tipoPessoa === 'PF' ? 'Pessoa física' : 'Pessoa jurídica' }}@if($fichaResumo !== []) · {{ implode(' · ', $fichaResumo) }}@endif
            </p>
        </div>
        <div class="flex flex-wrap items-center justify-end gap-2">
            @foreach($documentosRegistrais['relatorios'] as $relatorio)
                @if($relatorio['disponivel'])
                    <a href="{{ $relatorio['preview_url'] }}" target="_blank" rel="noopener"
                       class="inline-flex items-center rounded border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Relatório da busca
                    </a>
                @endif
            @endforeach
            {{-- 🔴 O botão "Buscar de novo · R$ 3,60" saiu daqui em 2026-08-25. Ele era o KIT: uma
                 compra fechada das quatro fontes de descoberta, que revendia o que já tinha sido
                 pago, não dizia qual base seria consultada e não comportava a Pesquisa Prévia do
                 ONR (que cobra por estado). O lugar da compra passou a ser o painel "Ampliar a
                 busca" — desde 2026-09-05, a gaveta do rodapé — à la carte, com o que falta já
                 marcado. O kit continua existindo e é aplicado SOZINHO no checkout quando a seleção
                 bate com ele (`CatalogoFontesAvulsas::kitPara`), então escolher as quatro à mão não
                 perde o desconto. Um segundo botão de compra aqui em cima seria o controle
                 duplicado que a sidebar e o sino de alertas já ensinaram a não repetir. --}}
            @if(! $bens->isEmpty())
                {{-- Atalho para a gaveta de compra, que agora fica no rodapé. Botão e não âncora:
                     `href="#id"` rola até um `details` fechado e o deixa fechado — o usuário chega
                     na seção certa e não vê nada. --}}
                <button type="button" data-bens-abrir="bensAmpliar"
                        class="inline-flex items-center rounded border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer">
                    Ampliar a busca
                </button>
            @endif
        </div>
    </div>

    {{-- ══ 2. O QUE ENCONTRAMOS ════════════════════════════════════════════════════════════ --}}

    @if($resumoGrupos !== [])
        {{-- 🔴 A resposta antes da prova. Números em corpo grande e figura PROPORCIONAL — o
             `tabular-nums` alarga cada dígito para a largura de um zero e afrouxa "10" em corpo de
             display; ele fica reservado para as colunas de área da lista, que precisam alinhar. --}}
        <div class="rounded border border-gray-300 bg-white px-4 sm:px-5 py-4 mb-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-6">
                @foreach($resumoGrupos as $resumo)
                    <div class="min-w-0">
                        <p class="text-3xl font-semibold leading-none text-gray-900">{{ $resumo['quantidade'] }}</p>
                        <p class="text-sm font-semibold text-gray-700 mt-1.5">
                            {{ Bem::contagemTipo($resumo['tipo'], $resumo['quantidade']) }}
                        </p>
                        @php
                            $resumoMeta = array_values(array_filter([$resumo['medida'], $resumo['local']]));
                        @endphp
                        @if($resumoMeta !== [])
                            <p class="text-sm text-gray-500 leading-relaxed">{{ implode(' · ', $resumoMeta) }}</p>
                        @endif
                        @if($resumo['total_na_origem'] && $resumo['total_na_origem'] > $resumo['quantidade'])
                            {{-- A prova aritmética do truncamento, dita pela própria origem. Vale
                                 mais que o banner: o banner é nossa leitura, isto é a numeração
                                 que veio na resposta. --}}
                            <p class="text-sm font-semibold leading-relaxed mt-0.5" style="color: var(--ui-tint-amber-text)">
                                de {{ $resumo['total_na_origem'] }} que a origem numera
                            </p>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- ⚠️ Ressalva da BUSCA, não da vitrine. Fica ACIMA do resultado e vale nos dois estados:
         com bens, avisa que a relação veio truncada; sem bens, separa "a base não tem" de "a base
         não respondeu" — conclusões processuais opostas. A cobertura estática do rodapé não sabe
         nada disso, porque não olha o resultado deste alvo. Ver estado-atual.md §8.2.

         🔴 Virou gaveta em 2026-09-05, com o motivo resumido na linha e o texto integral dentro.
         Nada saiu; o que mudou é que a tela não abre mais com quatro parágrafos de prosa amarela
         permanentemente expostos — que é como um aviso deixa de ser lido. Fica ABERTA quando não
         há bem: ali a ressalva não explica um resultado, ela É o resultado. --}}
    @if($temRessalva)
        <details class="group rounded mb-4" @if($bens->isEmpty()) open @endif
                 style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border)">
            <summary class="{{ $gavetaSumario }} px-4 py-2.5 flex items-center gap-2"
                     style="color: var(--ui-tint-amber-text)">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" class="shrink-0" aria-hidden="true">
                    <path d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"
                          stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="text-sm font-semibold flex-1 leading-relaxed">{{ $ressalvaResumo }}</span>
                <span class="text-sm font-medium shrink-0 group-open:hidden">entenda</span>
                <span class="text-sm font-medium shrink-0 hidden group-open:inline">fechar</span>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" class="shrink-0 transition-transform group-open:rotate-180" aria-hidden="true">
                    <path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </summary>

            <div class="px-4 pb-3 pt-0.5" style="color: var(--ui-tint-amber-text)">
                @if(($coberturaReal['paginacao_parcial'] ?? []) !== [])
                    <p class="text-sm mt-1.5 leading-relaxed">
                        <strong>Relação truncada na primeira página:</strong>
                        {{ implode(' · ', $coberturaReal['paginacao_parcial']) }}.
                        A origem devolve o resultado paginado e só a página 1 foi trazida. As páginas
                        seguintes disponíveis podem ser contratadas na tela do resultado, dentro do
                        limite técnico da origem. O número de registros acima é <strong>o mínimo</strong>,
                        não o total.
                    </p>
                @endif

                {{-- Truncada SEM expansão vendável. Separada da de cima porque a saída é outra:
                     oferecer "consulta paga à parte" aqui venderia um botão que não existe. --}}
                @if(($coberturaReal['truncada_sem_expansao'] ?? []) !== [])
                    <p class="text-sm mt-1.5 leading-relaxed">
                        <strong>Relação parcial:</strong>
                        {{ implode(' · ', $coberturaReal['truncada_sem_expansao']) }}.
                        A origem tem mais registros do que os exibidos e ainda não conseguimos trazer o
                        restante, o número acima é <strong>o mínimo</strong>, não o total. Para o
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
                        <p class="text-sm mt-1.5 leading-relaxed">
                            <strong>{{ count($fontesDoMotivo) === 1 ? 'Fonte que não respondeu nesta busca:' : 'Fontes que não responderam nesta busca:' }}</strong>
                            {{ implode(' · ', $fontesDoMotivo) }}. {{ $motivo }}
                        </p>
                    @endforeach
                    <p class="text-sm mt-1.5 leading-relaxed">
                        Ausência aqui é ausência de <em>resposta</em>, não de bem.
                    </p>
                @endif

                {{-- ⚠️ Só quando NÃO há bem. Com bens na tela, base não contratada é escopo, não
                     defeito, e pintá-la de amarelo ao lado da origem que caiu ensina o usuário a
                     ignorar o amarelo — a gaveta de compra já oferece cada uma com o preço ao lado.
                     Sem bem nenhum é o contrário: "nenhum bem localizado" com as portas principais
                     nunca abertas é exatamente a leitura que o produto não pode permitir. --}}
                @if($nuncaConsultadasNoAlarme)
                    <p class="text-sm mt-1.5 leading-relaxed">
                        <strong>{{ count($nuncaConsultadas) === 1 ? 'Base nunca consultada para este documento:' : 'Bases nunca consultadas para este documento:' }}</strong>
                        {{ implode(' · ', $nuncaConsultadas) }}.
                        Ausência aqui é ausência de <em>consulta</em>, não de bem, e a busca continua
                        logo abaixo, base por base.
                    </p>
                @endif
            </div>
        </details>
    @endif

    {{-- ══ 3. O QUE FOI ENCONTRADO ═════════════════════════════════════════════════════════ --}}

    @if($bens->isEmpty())
        {{-- ⚠️ Estado vazio é o ponto mais perigoso do produto: é aqui que "não achamos" vira
             "não tem" na cabeça de quem lê. A frase e a lista de onde se procurou ficam juntas,
             porque separá-las já é permitir a leitura errada. --}}
        <div class="bg-white rounded border border-gray-300 px-4 py-6 mb-4">
            {{-- 🔴 "Não achamos" e "não procuramos" são frases diferentes, e a segunda nunca pode
                 sair vestida da primeira. Sem NENHUMA busca patrimonial no acervo (`coberturaReal`
                 nulo), "nenhum bem localizado nas bases consultadas" atribui um resultado a bases
                 que nunca rodaram. --}}
            @if($coberturaReal === null)
                <p class="text-[15px] font-semibold text-gray-900">
                    Nenhuma busca patrimonial foi feita para este documento ainda.
                </p>
                <p class="text-sm text-gray-600 mt-1 max-w-2xl leading-relaxed">
                    A tela está vazia porque nada foi consultado, não porque as bases responderam
                    que não há bens. Escolha abaixo onde procurar; cada base é cobrada à parte e o
                    débito acontece no painel de consultas.
                </p>
            @else
                <p class="text-[15px] font-semibold text-gray-900">
                    Nenhum bem localizado nas bases consultadas.
                </p>
                <p class="text-sm text-gray-600 mt-1 max-w-2xl leading-relaxed">
                    Isso significa que este documento não aparece no escopo consultado, <strong>não</strong>
                    que a pessoa não tenha bens. Veículos e contas bancárias continuam fora das bases
                    acessíveis; imóveis urbanos são localizados pela Pesquisa Nacional de Bens do serviço de registro de imóveis,
                    por UF, e comprovados pela visualização da matrícula ou pela certidão de inteiro teor.
                </p>
            @endif
            @if(($coberturaReal['consultadas'] ?? []) !== [])
                <p class="mt-3 text-base font-semibold text-gray-900">Fontes consultadas nesta busca</p>
                <ul class="mt-1.5 flex flex-wrap gap-1.5">
                    @foreach($coberturaReal['consultadas'] as $fonte)
                        <li class="px-1.5 py-0.5 rounded text-sm font-semibold"
                            style="background-color: var(--ui-canvas); border: 1px solid var(--ui-border-soft); color: var(--ui-text-soft)">{{ $fonte }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @else
        <div class="space-y-4 mb-4">
            @foreach($porTipo as $tipo => $linhas)
                @php
                    // Fatoração só com 2+ linhas (ver cabeçalho do arquivo).
                    $fatora = count($linhas) > 1;
                    // A matrícula sobe ANTES da ordenação: é ela que decide o rótulo da linha, e
                    // ordenar por um rótulo que ainda vai mudar produz a ordem de outro título.
                    $cMatricula = $fatora ? $comum($linhas, $matriculaBase) : null;
                    $rotuloDe = fn ($b) => $rotuloLinha($b, $cMatricula !== null);

                    // Ordem dentro do grupo: prova mais forte primeiro (a ordenação global do
                    // serviço), e o desempate é NATURAL — "Matrícula 9732" antes de "Matrícula
                    // 10142". A ordem de inserção fazia a lista sair 11216, 12562, 14709, 15237,
                    // 10142, o que não é ordem nenhuma para quem procura um número.
                    usort($linhas, function ($a, $b) use ($rotuloDe) {
                        $forca = Bem::forca($b->confianca) <=> Bem::forca($a->confianca);

                        return $forca !== 0 ? $forca : strnatcasecmp($rotuloDe($a), $rotuloDe($b));
                    });

                    $possiveisDoGrupo = collect($linhas)->filter(
                        fn ($bem) => $bem->fonte === 'pesquisa_previa_bens' && $bem->confianca === Bem::CONFIANCA_INDICIO
                    )->count();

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

                    // O que todo rótulo do grupo tem em comum ("Fazenda Rio Corrente - ") sai das
                    // linhas e entra na meta, como qualquer outro campo fatorado.
                    $prefixoGrupo = $prefixoComum(array_map($rotuloDe, $linhas));
                    $rotuloCurtoDe = fn ($b) => $prefixoGrupo === null
                        ? $rotuloDe($b)
                        : mb_substr($rotuloDe($b), mb_strlen($prefixoGrupo));

                    $metaGrupo = array_filter([
                        'Identificação' => $prefixoGrupo === null ? null : trim($prefixoGrupo, " -—·/,\t\n"),
                        'Matrícula' => $cMatricula,
                        'Localização' => $cLocal,
                        'Cartório' => $cCartorio,
                        'Fonte' => $cFonte,
                        'Consultado em' => $cData,
                    ], fn ($valor) => $valor !== null && $valor !== '');

                    // O rótulo "Possível imóvel" substitui a confiança quando a linha é indício da
                    // prévia do ONR — ali "Indício" sozinho não diz o que é possível.
                    $rotuloConfiancaDe = fn ($b) => $b->fonte === 'pesquisa_previa_bens' && $b->confianca === Bem::CONFIANCA_INDICIO
                        ? 'Possível imóvel'
                        : $b->rotuloConfianca();

                    $idGrupo = 'grupo-'.$tipo;
                @endphp
                <section class="bg-white rounded border border-gray-300 overflow-hidden" aria-labelledby="{{ $idGrupo }}">
                    <div class="bg-gray-50 px-4 sm:px-5 py-4 border-b border-gray-200">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            {{-- 🔴 `h2` de verdade. O DOM inteiro desta tela tinha um único título;
                                 leitor de tela e sumário do navegador liam uma parede de div. --}}
                            <h2 id="{{ $idGrupo }}" class="text-lg font-bold text-gray-900">
                                {{ Bem::rotuloTipo($tipo) }}
                                <span class="font-normal text-gray-500">·
                                    @if($possiveisDoGrupo === count($linhas))
                                        {{ $possiveisDoGrupo }} {{ $possiveisDoGrupo === 1 ? 'possível' : 'possíveis' }}
                                    @else
                                        {{ count($linhas) }} {{ count($linhas) === 1 ? 'registro' : 'registros' }}
                                    @endif
                                </span>
                            </h2>
                            @if(count($linhas) > 1)
                                {{-- Abre e fecha as linhas do grupo de uma vez. Quem confere um
                                     lote inteiro não quer dar dez cliques; quem procura um número
                                     não quer dez fichas abertas. --}}
                                <button type="button" data-bens-expandir="{{ $idGrupo }}"
                                        class="shrink-0 text-sm font-semibold text-blue-700 hover:text-blue-900 cursor-pointer">
                                    expandir tudo
                                </button>
                            @endif
                        </div>

                        {{-- Matrícula, local, cartório, fonte e data comuns ao grupo. Saíram das linhas. --}}
                        @if($metaGrupo !== [])
                            <dl class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-x-6 gap-y-4 mt-4">
                                @foreach($metaGrupo as $label => $valor)
                                    <div class="min-w-0">
                                        <dt class="text-sm text-gray-600">{{ $label }}</dt>
                                        <dd class="text-base font-medium text-gray-900 break-words mt-1">{{ $valor }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        @endif

                        {{-- ⚠️ A explicação do vínculo continua no CORPO da tela, não só no tooltip:
                             tooltip não existe em toque, e é justamente esta frase que impede o
                             leitor de tratar ocupação de terreno da União como propriedade. Ela
                             mudou de lugar (uma vez por grupo em vez de uma por linha), nunca de
                             existência. --}}
                        @if($cConfianca || $cVinculo)
                            <div class="flex flex-wrap items-center gap-2 mt-4">
                                @if($cConfianca)
                                    <span class="px-1.5 py-0.5 rounded text-sm font-semibold text-white"
                                          style="background-color: {{ Bem::corConfianca($cConfianca) }}"
                                          title="{{ Bem::explicacaoConfianca($cConfianca) }}">
                                        {{ $rotuloConfiancaDe($linhas[0]) }}
                                    </span>
                                @endif
                                @if($cVinculo)
                                    <span class="px-1.5 py-0.5 rounded text-sm font-semibold"
                                          style="background-color: var(--ui-canvas); border: 1px solid var(--ui-border-soft); color: var(--ui-text-soft)"
                                          title="{{ Bem::explicacaoVinculo($cVinculo) }}">
                                        {{ Bem::rotuloVinculo($cVinculo) }}
                                    </span>
                                    <span class="w-full text-sm text-gray-600 leading-relaxed">{{ Bem::explicacaoVinculo($cVinculo) }}</span>
                                @endif
                            </div>
                        @endif

                        {{-- Preço uma vez, quando é o mesmo em todas as linhas. O botão da linha
                             fica com o rótulo; o valor mora aqui. --}}
                        @if($cOfertas)
                            <p class="text-sm text-gray-500 mt-1.5 leading-relaxed">
                                Aprofundar cada registro:
                                @foreach($cOfertas as $i => $oferta)
                                    {{ $i > 0 ? ', ' : '' }}<span class="text-gray-700">{{ $oferta['rotulo'] ?? $oferta['titulo'] }}</span>
                                    @if(($oferta['estado'] ?? null) === 'restrita')
                                        <x-acesso-restrito :nome="$oferta['nome']" :oferta="$oferta" />
                                    @elseif(isset($oferta['cota']))
                                        <x-selo-consumo :cota="$oferta['cota']" />
                                    @else
                                        {{ ($oferta['preco_variavel'] ? 'a partir de ' : '').\App\Support\Dinheiro::brl($oferta['preco']) }}
                                    @endif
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

                    <ul class="divide-y divide-gray-200" data-bens-lista="{{ $idGrupo }}">
                        @foreach($linhas as $iLinha => $bem)
                            @php
                                $reg = $bem->registro();
                                // O que a ficha da fonte diz SÓ desta linha — o comum já subiu.
                                $detalhesLinha = array_diff_key($detalhesPorLinha[$iLinha] ?? [], $detalhesComuns);
                                $ofertas = $ofertaPara($bem);
                                $docsDoBem = $documentosPara($bem);

                                // Meta que a linha ainda precisa dizer: só o que NÃO subiu. A medida
                                // saiu daqui — ela é a coluna alinhada do sumário, não mais um item
                                // solto no meio de "Itiquira/MT · 175,6627 ha · INCRA/SIGEF · 31/08".
                                $metaLinha = array_values(array_filter([
                                    $cMatricula || ! $matriculaBase($bem) ? null : 'Matrícula '.$matriculaBase($bem),
                                    $cLocal ? null : $localDe($bem),
                                    $cCartorio ? null : $cartorioDe($bem),
                                    $cFonte ? null : $fonteDe($bem),
                                    $cData ? null : $dataDe($bem),
                                ]));

                                // Descrição só quando acrescenta: "Matrícula 10142 · CARTÓRIO X"
                                // ao lado de um rótulo "Matrícula 10142" sob um cabeçalho que já
                                // nomeia o cartório é a mesma frase pela terceira vez.
                                $rotulo = $rotuloDe($bem);
                                $rotuloCurto = $rotuloCurtoDe($bem);
                                $descricao = trim((string) $bem->descricao);
                                $mostraDescricao = $descricao !== ''
                                    && $descricao !== $rotulo
                                    && ! str_contains($descricao, $rotulo);

                                // 🔴 A ficha da fonte não repete o que a linha já diz. O SIGEF grava
                                // `nome` = "Fazenda Rio Corrente - GLEBA B" (o rótulo) e `area_ha` =
                                // 174,7988 (a medida da coluna direita): aberta a gaveta, o leitor
                                // encontrava "NOME: <o título que acabou de ler>" e "AREA HA: <o
                                // número que está na mesma altura, à direita>". A comparação é pelo
                                // VALOR, e não pela chave, então vale para qualquer fonte que batize
                                // o campo de outro jeito.
                                $medida = $bem->medidaFormatada();
                                $medidaNumero = $medida === null
                                    ? null
                                    : trim(preg_replace('/\s*(ha|m²|R\$)\s*/u', '', $medida) ?? $medida);
                                $detalhesLinha = array_filter(
                                    $detalhesLinha,
                                    fn ($item) => ! in_array(trim((string) $item['valor']), array_filter([$rotulo, $descricao, $medidaNumero]), true)
                                );

                                $identificador = trim((string) $bem->identificador);
                                $mostraIdentificador = $identificador !== ''
                                    && ! str_contains($rotulo, $identificador)
                                    && ! in_array($bem->tipo, Bem::TIPOS_IMOVEL_COM_MATRICULA, true);

                                $assoc = $bem->associacaoUsuario();

                                // 🔴 O bloco registral: o que sobra depois que matrícula e cartório
                                // já foram ditos é a SITUAÇÃO, e ela é o que paga a chamada. "Não
                                // confirmado" significa que o INCRA não liga essa matrícula a esta
                                // parcela — pedi-la é apostar o emolumento.
                                $registroExtra = array_values(array_filter([
                                    $reg && ! $cCartorio && $cartorioDe($bem) && ! $mostraDescricao ? $cartorioDe($bem) : null,
                                ]));
                                $mostraRegistro = $reg && (($reg['situacao'] ?? null) || $registroExtra !== []);
                                $registroSuspeito = $reg && ($reg['confirmado'] ?? null) === false;

                                // A gaveta só existe se tiver o que mostrar. `details` que abre para
                                // o vazio é um controle que mente — e mentindo dez vezes seguidas
                                // ensina a não clicar em nenhum.
                                $temGaveta = $metaLinha !== []
                                    || $mostraDescricao
                                    || $detalhesLinha !== []
                                    || $mostraRegistro
                                    || $docsDoBem !== []
                                    || ($bem->aceitaAprofundamento() && $ofertas !== [])
                                    || $bem->aceitaClassificacao()
                                    || ($donosVeiculo[$bem->id] ?? []) !== []
                                    || $assoc
                                    || ! $cVinculo;
                            @endphp
                            <li>
                                {{-- ⚠️ Sem nada para abrir, a linha NÃO é `details`. Um disparador
                                     focável pelo teclado que não revela nada é um controle que
                                     mente — e mentindo numa lista de dez ensina a não clicar em
                                     nenhuma. As duas aberturas fecham no `@endif` do rodapé da
                                     linha; a marcação é feia de propósito, porque Blade não tem
                                     tag condicional e duplicar o sumário inteiro seria pior. --}}
                                @if($temGaveta)
                                <details class="group">
                                    <summary class="{{ $gavetaSumario }} hover:bg-gray-50 px-4 sm:px-5 py-4 grid grid-cols-[1rem_minmax(0,1fr)] lg:grid-cols-[1rem_minmax(0,1fr)_auto] items-start gap-x-3 gap-y-2">
                                @else
                                <div>
                                    <div class="px-4 sm:px-5 py-4 grid grid-cols-[1rem_minmax(0,1fr)] lg:grid-cols-[1rem_minmax(0,1fr)_auto] items-start gap-x-3 gap-y-2">
                                @endif
                                        @if($temGaveta)
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"
                                                 class="mt-0.5 shrink-0 text-gray-400 transition-transform group-open:rotate-90">
                                                <path d="m9 18 6-6-6-6" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                                            </svg>
                                        @else
                                            <span class="w-3.5 shrink-0" aria-hidden="true"></span>
                                        @endif

                                        <span class="min-w-0 flex-1">
                                            <span class="block text-base font-semibold text-gray-900">
                                                {{ $rotuloCurto }}
                                                @if($mostraIdentificador)
                                                    <span class="block mt-1 font-normal text-sm text-gray-600 break-all">
                                                        {{ strlen(preg_replace('/\D/', '', $identificador) ?? '') === 14 && preg_match('/^\d+$/', $identificador)
                                                            ? 'CNPJ '.\App\Support\Cnpj::formatar($identificador)
                                                            : $identificador }}
                                                    </span>
                                                @endif
                                            </span>
                                        </span>

                                        {{-- A coluna da direita do sumário: medida alinhada e só os
                                             selos que VARIAM dentro do grupo — os iguais já estão no
                                             cabeçalho. `tabular-nums` aqui sim: é coluna de números
                                             que precisa alinhar linha a linha.
                                             Hex inline: classe Tailwind de cor em background de
                                             badge não renderiza em todo browser (v4 compila oklch). --}}
                                        <span class="col-start-2 lg:col-start-3 min-w-0 flex flex-wrap items-center lg:justify-end gap-2">
                                            @if($registroSuspeito)
                                                {{-- O parágrafo "Registro não confirmado pelo INCRA…"
                                                     virou selo com o texto no título; ele continua
                                                     inteiro dentro da gaveta, onde quem for gastar
                                                     emolumento vai ler antes de clicar. --}}
                                                <span class="px-1.5 py-0.5 rounded text-sm font-semibold"
                                                      style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)"
                                                      title="A matrícula consta do cadastro, mas o INCRA não confirma que ela corresponde a esta parcela.">
                                                    Registro não confirmado
                                                </span>
                                            @endif
                                            @if($docsDoBem !== [])
                                                <span class="px-1.5 py-0.5 rounded text-sm font-semibold"
                                                      style="background-color: var(--ui-tint-green-bg); border: 1px solid var(--ui-tint-green-border); color: var(--ui-tint-green-text)"
                                                      title="Documento já emitido para esta matrícula.">
                                                    {{ count($docsDoBem) === 1 ? 'Documento em mãos' : count($docsDoBem).' documentos em mãos' }}
                                                </span>
                                            @endif
                                            @if(! $cConfianca)
                                                <span class="px-1.5 py-0.5 rounded text-sm font-semibold text-white"
                                                      style="background-color: {{ Bem::corConfianca($bem->confianca) }}"
                                                      title="{{ Bem::explicacaoConfianca($bem->confianca) }}">
                                                    {{ $rotuloConfiancaDe($bem) }}
                                                </span>
                                            @endif
                                            @if(! $cVinculo)
                                                <span class="px-1.5 py-0.5 rounded text-sm font-semibold"
                                                      style="background-color: var(--ui-canvas); border: 1px solid var(--ui-border-soft); color: var(--ui-text-soft)"
                                                      title="{{ Bem::explicacaoVinculo($bem->vinculo) }}">
                                                    {{ $bem->rotuloVinculo() }}
                                                </span>
                                            @endif
                                            @if($medida)
                                                <span class="text-base font-semibold text-gray-900 tabular-nums">{{ $medida }}</span>
                                            @endif
                                        </span>
                                    @if($temGaveta)
                                    </summary>
                                    @else
                                    </div>
                                    @endif

                                    @if($temGaveta)
                                        <div class="px-4 sm:px-5 py-4 space-y-4 border-t border-gray-200">
                                            @if($mostraDescricao)
                                                <p class="text-sm text-gray-700 leading-relaxed">{{ $descricao }}</p>
                                            @endif
                                            @if($metaLinha !== [])
                                                <p class="text-sm text-gray-500 leading-relaxed">{{ implode(' · ', $metaLinha) }}</p>
                                            @endif

                                            @if(! $cVinculo)
                                                <p class="text-sm text-gray-500 leading-relaxed mt-1.5 border-l-2 border-gray-200 pl-2">
                                                    {{ Bem::explicacaoVinculo($bem->vinculo) }}
                                                </p>
                                            @endif

                                            {{-- Zona/domínio: o registro de imóveis não os publica, e
                                                 quem leu a matrícula pode gravá-los aqui. --}}
                                            @if($bem->aceitaClassificacao())
                                                <div class="mt-1.5">
                                                    @include('autenticado.bens._classificacao', ['bem' => $bem])
                                                </div>
                                            @endif

                                            {{-- Dono de HOJE da placa, e se ele já está no cadastro
                                                 desta conta. --}}
                                            @if(($donosVeiculo[$bem->id] ?? []) !== [])
                                                @include('autenticado.bens._donos-veiculo', ['donos' => $donosVeiculo[$bem->id]])
                                            @endif

                                            {{-- 🔴 A declaração do usuário anda COLADA no bem, e diz
                                                 quem a escreveu. Uma linha que entrou no acervo por
                                                 clique e parece igual às que a origem trouxe é o
                                                 defeito que o selo "Autodeclarado" existe para evitar
                                                 — aqui vem o motivo, que o selo sozinho não carrega. --}}
                                            @if($assoc)
                                                <p class="mt-1.5 text-sm text-gray-500 leading-relaxed"
                                                   title="{{ $assoc['por_nome'] ? $assoc['por_nome'].' associou'.($assoc['em'] ? ' em '.\App\Support\DataBr::formatar($assoc['em']) : '') : 'Associado por você' }}">
                                                    <span class="font-semibold text-gray-600">Associado por você:</span>
                                                    {{ $assoc['nota'] }}
                                                    <button type="button" data-associacao-desfazer
                                                            data-url="{{ route('app.bens.desassociar-placa', ['bemId' => $bem->id]) }}"
                                                            class="ml-1 cursor-pointer text-sm text-blue-700 underline underline-offset-2 hover:text-blue-900"
                                                            title="{{ $bem->ehAssociacaoManual()
                                                                ? 'Remove esta linha do acervo. Só existe porque você a digitou.'
                                                                : 'Retira o seu comentário. O bem continua: uma consulta paga já o confirmou.' }}">
                                                        desfazer
                                                    </button>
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
                                                 a linha parecia idêntica. --}}
                                            @if($mostraRegistro)
                                                <div class="mt-1.5 rounded px-2.5 py-1.5"
                                                     style="background-color: {{ $registroSuspeito ? 'var(--ui-tint-amber-bg)' : 'var(--ui-surface-muted)' }};
                                                            border: 1px solid {{ $registroSuspeito ? 'var(--ui-tint-amber-border)' : 'var(--ui-border-soft)' }}">
                                                    @if($registroExtra !== [])
                                                        <p class="text-sm leading-relaxed"
                                                           style="color: {{ $registroSuspeito ? 'var(--ui-tint-amber-text)' : 'var(--ui-text-soft)' }}">
                                                            {{ implode(' · ', $registroExtra) }}
                                                        </p>
                                                    @endif

                                                    @if($reg['situacao'])
                                                        <p class="text-sm leading-relaxed"
                                                           style="color: {{ $registroSuspeito ? 'var(--ui-tint-amber-text)' : 'var(--ui-text-muted)' }}">
                                                            @if($registroSuspeito)
                                                                <strong>Registro não confirmado pelo INCRA.</strong>
                                                                A matrícula consta do cadastro, mas o INCRA não
                                                                confirma que ela corresponde a esta parcela, 
                                                                pedir o documento antes de checar é gastar
                                                                emolumento por conta e risco.
                                                            @else
                                                                Situação do registro: {{ $reg['situacao'] }}.
                                                            @endif
                                                        </p>
                                                    @endif
                                                </div>
                                            @endif

                                            {{-- Documento já emitido para esta matrícula: chip, não card.
                                                 O selo do sumário anuncia que existe; aqui estão os links. --}}
                                            @if($docsDoBem !== [])
                                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                                    <span class="text-base font-semibold" style="color: var(--ui-tint-green-text)">Documentos em mãos</span>
                                                    @foreach($docsDoBem as $documentoRegistral)
                                                        <span class="inline-flex items-center gap-1.5 rounded px-2 py-0.5 text-sm"
                                                              style="background-color: var(--ui-tint-green-bg); border: 1px solid var(--ui-tint-green-border); color: var(--ui-tint-green-text)"
                                                              title="{{ $documentoRegistral['fe_publica'] ? 'Documento oficial com fé pública' : 'Consulta visual do registro' }}">
                                                            {{ $documentoRegistral['titulo'] }}
                                                            @if($documentoRegistral['disponivel'])
                                                                <a href="{{ $documentoRegistral['preview_url'] }}" target="_blank" rel="noopener"
                                                                   class="font-semibold underline">Abrir</a>
                                                                <a href="{{ $documentoRegistral['download_url'] }}" class="font-semibold underline">Baixar</a>
                                                            @else
                                                                <span class="rounded px-1 text-sm font-semibold" style="background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text)">Em emissão</span>
                                                            @endif
                                                        </span>
                                                    @endforeach
                                                </div>
                                            @endif

                                            {{-- 🔴 A COMPRA fica na gaveta, ao lado do que ela compra.
                                                 Trinta botões de três tipos, repetidos com preço em
                                                 dez linhas idênticas, é vitrine, não dossiê — e o
                                                 preço deixa de ser lido justamente por estar em toda
                                                 parte. Texto e condição vêm do serviço: o canvas de
                                                 investigação vende a mesma oferta e tem de dizer a
                                                 mesma coisa. --}}
                                            @if($bem->aceitaAprofundamento() && $ofertas !== [])
                                                @include('autenticado.bens._ofertas', ['ofertas' => $ofertas])
                                            @endif
                                        </div>
                                    @endif
                                @if($temGaveta)
                                </details>
                                @else
                                </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
            @if(collect($bens)->contains(fn ($bem) => in_array($bem->tipo, Bem::TIPOS_IMOVEL_COM_MATRICULA, true) && filled($matriculaBase($bem))))
                <x-convite-ficha origem="bens" />
            @endif
        </div>
    @endif

    {{-- ══ 4. GAVETAS — contexto, compra e limites ═════════════════════════════════════════
         Tudo daqui para baixo responde a uma pergunta que o leitor faz DEPOIS de ver o que tem.
         Fechado por padrão, com o resumo na linha do disparador: o peso visual de uma gaveta
         precisa ser menor que o do achado, senão volta a ser tudo do mesmo tamanho. --}}

    {{-- 🔴 O dossiê abre por QUEM é o documento, não pelo que ele tem (2026-08-25). A ficha é peça
         única com o painel de consultas (`App\Support\FichaCadastralAlvo` + este parcial), aqui em
         modo LEITURA: IE e IM se editam lá, onde a consulta vai usá-las — dois formulários para o
         mesmo par de campos é onde dois estados do mesmo dado nascem.
         Em 2026-09-05 ela virou gaveta e o essencial (situação, sede, natureza) subiu para a linha
         sob o nome: nome, CNPJ e situação são a identidade; CNAE, porte e capital são consulta. --}}
    <details class="group rounded border border-gray-300 bg-white mb-4 overflow-hidden">
        <summary class="{{ $gavetaSumario }} px-4 py-4 flex flex-wrap items-center gap-3 hover:bg-gray-50">
            <span class="text-sm font-semibold text-gray-900 shrink-0">Ficha cadastral</span>
            <span class="text-sm text-gray-600 basis-full sm:basis-auto sm:flex-1 break-words">
                {{ $fichaResumo !== [] ? implode(' · ', $fichaResumo) : 'situação, CNAE, porte, capital e contato' }}
            </span>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"
                 class="shrink-0 text-gray-400 transition-transform group-open:rotate-180">
                <path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </summary>
        <div class="bens-ficha px-4 py-4 border-t border-gray-200">
            @include('autenticado.consulta.partials._ficha-alvo', ['ficha' => $ficha ?? []])
        </div>
    </details>

    {{-- A rede: empresas, pessoas e contatos. Metade da pergunta de execução é "com quem ele se
         liga", e ela só existia no canvas. --}}
    @include('autenticado.bens._relacoes')

    {{-- Ampliar a busca: à la carte, com o que ainda não rodou já marcado e a Pesquisa Prévia do
         ONR por estado. Substituiu a faixa que vendia o kit inteiro e não sabia distinguir base
         nunca consultada de base já paga. Desde 2026-09-05 desceu para cá e abre fechada — exceto
         quando não há bem nenhum, que é quando ela é a única ação possível na tela. --}}
    @include('autenticado.bens._recomendacoes', ['recAberto' => $bens->isEmpty()])

    {{-- Associar uma placa à mão. Fica JUNTO da loja de propósito: alvo sem bem nenhum é justamente
         quando o usuário já sabe da placa e a máquina ainda não. --}}
    @include('autenticado.bens._associar-placa', ['alvoTipo' => $alvoTipo, 'alvoId' => $alvoId])

    {{-- Cobertura declarada — os limites do produto, nos DOIS estados da tela.
         Com bens: a lista acima parece completa, e sem esta faixa o leitor conclui que ali está
         TODO o patrimônio do alvo. Sem bens: até 2026-08-25 ela não aparecia, e era justamente
         quando mais fazia falta — a compra ficou nesta tela, e quem procura veículo penhorável tem
         de ler que este produto não acha veículo ANTES de pagar por quatro bases que nunca o
         consultam, não depois. A regra de leitura sobe para a linha do disparador: é a frase que
         não pode depender de um clique. --}}
    <details class="group rounded border border-gray-300 bg-white overflow-hidden">
        <summary class="{{ $gavetaSumario }} px-4 py-2.5 flex items-start gap-2 hover:bg-gray-50">
            <span class="min-w-0 flex-1">
                <span class="block text-sm font-semibold text-gray-900">
                    O que este levantamento não alcança
                    <span class="font-normal text-gray-500">· {{ count($cobertura['fora_de_alcance']) }} {{ count($cobertura['fora_de_alcance']) === 1 ? 'limite' : 'limites' }}</span>
                </span>
                <span class="block text-sm text-gray-500 leading-relaxed mt-0.5">{{ $cobertura['regra_de_leitura'] }}</span>
            </span>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"
                 class="mt-0.5 shrink-0 text-gray-400 transition-transform group-open:rotate-180">
                <path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </summary>
        <ul class="px-4 pb-3 pt-2 space-y-1 border-t border-gray-200">
            @foreach($cobertura['fora_de_alcance'] as $limite)
                <li class="text-sm leading-relaxed text-gray-600">, {{ $limite }}</li>
            @endforeach
        </ul>
    </details>

</div>
</div>

<script>
    // "Expandir tudo" por grupo. Sem framework e sem estado: lê o próprio DOM para decidir se
    // abre ou fecha, então continua correto depois de o usuário abrir linhas na mão.
    (function () {
        document.querySelectorAll('[data-bens-expandir]').forEach(function (botao) {
            if (botao.dataset.ligado) {
                return;
            }
            botao.dataset.ligado = '1';
            botao.addEventListener('click', function () {
                var lista = document.querySelector('[data-bens-lista="' + botao.dataset.bensExpandir + '"]');
                if (!lista) {
                    return;
                }
                var gavetas = lista.querySelectorAll('details');
                var abrir = Array.prototype.some.call(gavetas, function (d) { return !d.open; });
                gavetas.forEach(function (d) { d.open = abrir; });
                botao.textContent = abrir ? 'recolher tudo' : 'expandir tudo';
            });
        });

        // Atalho do cabeçalho para uma gaveta do rodapé: abre ANTES de rolar, senão o usuário
        // aterrissa numa seção fechada e conclui que o botão não fez nada.
        document.querySelectorAll('[data-bens-abrir]').forEach(function (botao) {
            if (botao.dataset.ligado) {
                return;
            }
            botao.dataset.ligado = '1';
            botao.addEventListener('click', function () {
                var alvo = document.getElementById(botao.dataset.bensAbrir);
                if (!alvo) {
                    return;
                }
                alvo.open = true;
                alvo.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        });
    })();
</script>
