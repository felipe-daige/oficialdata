<?php

namespace App\Services\Investigacao;

use App\Models\BemEncontrado;
use App\Models\Certidao;
use App\Models\Investigacao;
use App\Models\ProcessoMovimentacao;
use App\Providers\AppServiceProvider;
use App\Services\Entitlements\EntitlementService;
use App\Services\Patrimonio\RecomendacoesBusca;
use App\Support\Documento;
use App\Support\Investigacao\GrafoImagem;
use App\Support\Mapas\PreviaLocalizacao;
use App\Support\PdfReport;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * SPIKE DE MEDIÇÃO (2026-08-26) — monta o payload do dossiê exportável de uma investigação.
 *
 * Existe para responder UMA pergunta antes de virar feature: **o dompdf aguenta?** Ver
 * `docs/produtos/investigacao/dossie-exportavel-prospeccao.md` §6 e §9 (F13.1).
 *
 * 🔴 Orçamento ZERO de chamada paga. Tudo aqui é `select` no acervo do usuário + o que
 * `GrafoService::derivarLocal()` e `DossieDoNo::paraDocumento()` já fazem sem ir à origem.
 * A exceção é `$comImagens`, que é justamente o que este spike mede — ver `imagens()`.
 */
final class DossieExport
{
    public function __construct(
        private GrafoService $grafo,
        private DossieDoNo $dossie,
        private PreviaLocalizacao $previa,
        private FichaCadastralPublica $fichaPublica,
        private LeituraAssistida $leitura,
        private RecomendacoesBusca $recomendacoes,
    ) {}

    /**
     * @return array<string,mixed>
     */
    public function montar(Investigacao $investigacao, bool $comImagens = false, bool $comLeitura = false): array
    {
        // 🔴 A figura tem de ser o MESMO quadro. Sem agrupar aqui, o PDF sairia com as 40 folhas
        // que o canvas recolheu em quatro pastas — e, pior, com elas empilhadas na coluna de
        // órfãos do `GrafoImagem`, porque o layout salvo passou a ter coordenada só para as
        // pastas. Nada se perde no documento: contato, endereço e bem são CONTEÚDO de ficha (ver
        // `documentosDaRede`), e continuam impressos por extenso lá.
        $rede = $this->grafo->agruparFolhas(
            $this->grafo->derivarLocal($investigacao->user_id, $investigacao->alvo_documento),
            $investigacao->expansoesInformacoes(),
            [
                ...array_keys(array_filter(
                    $investigacao->layoutPorNo(),
                    fn ($salvo) => is_array($salvo) && (bool) ($salvo['fixado'] ?? false),
                )),
                ...$investigacao->nosRemovidos(),
            ],
        );

        $layout = $investigacao->grafo ?? [];

        $fichas = [];
        $numero = 0;
        foreach ($this->documentosDaRede($rede, $investigacao->alvo_documento) as $documento => $rotulo) {
            $numero++;
            // 🔴 `comTetos: false`: os limites de `DossieDoNo` são de drawer. No papel eles
            // cortavam acervo em silêncio — a ficha imprimia 24 bens com 47 no total do caso.
            $ficha = $this->dossie->paraDocumento($investigacao->user_id, (string) $documento, comTetos: false);
            $ficha['documento'] = (string) $documento;
            $ficha['rotulo'] = $rotulo;
            $ficha['numero'] = $numero;
            $ficha['raiz'] = (string) $documento === (string) $investigacao->alvo_documento;
            $ficha['movimentacoes'] = $this->movimentacoesDoDossie($ficha);
            $ficha['imagens'] = $comImagens ? $this->imagens($ficha) : [];
            $ficha['peso'] = $this->peso($ficha);
            // A rede DESTE documento, em escala que se lê — o que a figura do caso inteiro não
            // consegue entregar assim que o quadro cresce. Ver `GrafoImagem::ramo()`.
            $ficha['ramo'] = GrafoImagem::ramo($rede, $layout, (string) $documento);
            // Toda consulta que sustenta esta ficha, sem teto — é a folha de proveniência.
            $ficha['proveniencia'] = $this->grafo->provenienciaDoDocumento($investigacao->user_id, (string) $documento);
            $ficha['cobertura'] = $this->cobertura($investigacao->user_id, $ficha, (string) $documento);
            $fichas[] = $ficha;
        }

        $figura = GrafoImagem::desenhar($rede, $layout, deitarNaPagina: true);

        // 🔴 A figura do caso inteiro só entra se ainda se LER. No caso 20 ela chegava à página com
        // título de 2,1 pt — um borrão vertical vendido como "a rede do caso". Quando não passa no
        // piso, o lugar dela é o mapa-índice: forma do caso, documentos numerados, texto nenhum,
        // e a leitura fina fica com o ramo de cada ficha.
        $mapa = $figura !== null && GrafoImagem::legivel($figura)
            ? null
            : GrafoImagem::mapa($rede, $layout, $this->numerosNoMapa($rede, $fichas));

        $dados = [
            'investigacao' => $investigacao,
            'rede' => $rede,
            // O quadro que o usuário arrumou, desenhado no servidor a partir do MESMO layout salvo.
            'grafo_imagem' => $mapa === null ? $figura : null,
            'grafo_mapa' => $mapa,
            'grafo_corpo_pt' => $figura === null ? 0.0 : round(GrafoImagem::corpoNaPagina($figura), 1),
            // 🔴 A figura não é consultável: ninguém acha "quem liga A a B" olhando um PNG. A
            // legenda das arestas é o que torna a rede auditável — e é o que carrega a confiança e
            // a fonte de cada linha, que a figura só sabe dizer por cor.
            'arestas' => $this->legendaDasArestas($rede),
            'fichas' => $fichas,
            'totais' => $this->totaisDoCaso($fichas),
            'cronologia' => $this->cronologia($fichas),
            'anexos' => $this->anexos($investigacao->user_id, $fichas),
            // 🔴 A marca d'água é decidida por um `View::composer` que lê `auth()->user()` — e
            // este relatório nasce NA FILA, sem sessão. Sem esta linha o composer resolveria
            // plano `null`, o `in_array` daria falso e o tier de entrada receberia documento
            // limpo: a regra comercial que um controller não pode remover seria removida pelo
            // worker, em silêncio. Aqui ela é calculada a partir do DONO da investigação.
            'marcaDagua' => $this->marcaDagua($investigacao),
            'emitidoEm' => now()->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            'hashDoc' => PdfReport::hashDocumento('dossie-inv', $investigacao->id, $investigacao->user_id),
        ];

        // 🔴 Escreve DEPOIS de tudo montado, e sobre o PAYLOAD — nunca sobre o banco e nunca
        // chamando fonte. Falha do modelo não derruba o dossiê: o bloco só não aparece.
        $dados['leitura'] = $comLeitura ? $this->leitura->paraDossie($dados) : null;

        return $dados;
    }

    /**
     * A regra global de marca d'água, aplicada ao DONO da investigação.
     *
     * Espelha `AppServiceProvider::TIERS_COM_MARCA_DAGUA` e a isenção do trial — a diferença é que
     * aqui a conta é lida do modelo, e não da sessão, porque na fila não há sessão.
     */
    private function marcaDagua(Investigacao $investigacao): bool
    {
        $user = $investigacao->user;

        if ($user === null) {
            // Sem saber de quem é, estampa. Errar para o lado da marca custa um documento feio;
            // errar para o outro entrega de graça o que o plano de topo paga.
            return true;
        }

        $plano = app(EntitlementService::class)->planFor($user);

        return in_array($plano->codigo, AppServiceProvider::TIERS_COM_MARCA_DAGUA, true)
            && ! $user->hasActiveTrial();
    }

    /**
     * CADERNO C — os anexos, com SHA-256 de cada um.
     *
     * 🔴 **É a cadeia de custódia.** O Provimento 188/2018 do CFOAB define investigação defensiva
     * como a constituição de *acervo probatório lícito*; acervo sem o documento original e sem
     * como provar que ele não foi alterado é palpite formatado. Cada anexo entra numerado (A-01),
     * com origem, tamanho e o hash do arquivo COMO ELE ESTÁ no disco desta conta.
     *
     * ⚠️ **O hash prova integridade a partir daqui, não autenticidade na origem.** Ele diz que o
     * PDF anexo é byte a byte o que esta conta arquivou no dia da consulta — não que o cartório o
     * emitiu. Quem prova origem é o código de controle da certidão, que a ficha já imprime.
     *
     * ⚠️ Arquivo que sumiu do disco entra como **ausente**, com o motivo. Some do ZIP, não do
     * manifesto: anexo que existia e não existe mais é informação, e escondê-lo faria a numeração
     * dos anexos pular sem explicação.
     *
     * @param  list<array<string,mixed>>  $fichas
     * @return list<array<string,mixed>>
     */
    private function anexos(int $userId, array $fichas): array
    {
        $disco = Storage::disk('local');
        $vistos = [];
        $anexos = [];

        $juntar = function (?string $path, string $titulo, string $origem, array $ficha) use ($disco, &$vistos, &$anexos) {
            if ($path === null || $path === '' || isset($vistos[$path])) {
                return;
            }

            $vistos[$path] = true;
            $existe = $disco->exists($path);
            $completo = $existe ? $disco->path($path) : null;

            $anexos[] = [
                'numero' => 'A-'.str_pad((string) (count($anexos) + 1), 2, '0', STR_PAD_LEFT),
                'titulo' => $titulo,
                'origem' => $origem,
                'documento' => $ficha['rotulo'] ?? null,
                'ficha' => $ficha['numero'] ?? null,
                'arquivo' => basename($path),
                'path' => $path,
                'existe' => $existe,
                'bytes' => $existe ? (int) $disco->size($path) : 0,
                // hash_file, e não `get()` + `hash()`: a matrícula escaneada chega a 47 MB (o caso
                // que criou o teto de 64 MB em `ComprovanteArquivador`) e carregá-la na memória
                // para calcular um hash derrubaria o dossiê pelo lado do PHP.
                'sha256' => $existe && $completo !== null ? hash_file('sha256', $completo) : null,
            ];
        };

        foreach ($fichas as $ficha) {
            foreach (Certidao::where('user_id', $userId)
                ->whereRaw("regexp_replace(coalesce(alvo_documento, ''), '\\D', '', 'g') = ?", [$ficha['documento']])
                ->whereNotNull('arquivo_path')
                ->orderByDesc('emitida_em')
                ->get(['orgao', 'tipo', 'certidao_codigo', 'emitida_em', 'arquivo_path']) as $certidao) {
                $juntar(
                    $certidao->arquivo_path,
                    'Certidão — '.($certidao->orgao ?: $certidao->tipo),
                    trim('Certidão emitida '.($certidao->emitida_em?->format('d/m/Y') ?? '').' '.($certidao->certidao_codigo ? '· código '.$certidao->certidao_codigo : '')),
                    $ficha,
                );
            }

            foreach (($ficha['proveniencia'] ?? []) as $execucao) {
                foreach (($execucao['comprovantes'] ?? []) as $comprovante) {
                    $juntar(
                        $comprovante['path'],
                        'Comprovante — '.$comprovante['fonte'],
                        'Consulta '.$execucao['protocolo'].($execucao['consultado_em'] ? ' · '.$this->dataBr(substr((string) $execucao['consultado_em'], 0, 10))?->format('d/m/Y') : ''),
                        $ficha,
                    );
                }
            }
        }

        return $anexos;
    }

    /**
     * A COBERTURA DECLARADA deste documento: o que rodou e, sobretudo, o que não rodou.
     *
     * 🔴 "Não procuramos" nunca é "não achamos". Um dossiê que lista três imóveis sem dizer que
     * veículo jamais foi consultado deixa o leitor concluir que não há veículo — e é ele quem vai
     * assinar a petição.
     *
     * ⚠️ **O tipo do alvo não pode ser chutado.** `RecomendacoesBusca` procura as execuções pela
     * relação `cliente` OU `participante`, uma por chamada. O mesmo documento pode existir nas
     * duas, e passar só uma esconderia consultas já pagas — que apareceriam na folha como fonte
     * "não consultada". Aqui as duas vias são perguntadas e o "já consultada" é a UNIÃO delas.
     *
     * @param  array<string,mixed>  $ficha
     * @return array<string,mixed>|null
     */
    private function cobertura(int $userId, array $ficha, string $documento): ?array
    {
        $tipos = [];

        foreach (($ficha['relacoes'] ?? []) as $relacao) {
            $tipo = (string) ($relacao['tipo'] ?? '');
            $tipos[$tipo === 'Participante' ? BemEncontrado::ALVO_PARTICIPANTE : BemEncontrado::ALVO_CLIENTE] = true;
        }

        if ($tipos === []) {
            return null;
        }

        $tipoPessoa = strlen($documento) === 11 ? 'PF' : 'PJ';
        $cobertura = null;

        foreach (array_keys($tipos) as $alvoTipo) {
            $atual = $this->recomendacoes->paraAlvo($userId, $alvoTipo, $documento, $tipoPessoa);

            if ($cobertura === null) {
                $cobertura = $atual;

                continue;
            }

            foreach ($atual['fontes'] as $indice => $fonte) {
                if (($fonte['ja_consultada'] ?? false) && isset($cobertura['fontes'][$indice])) {
                    $cobertura['fontes'][$indice]['ja_consultada'] = true;
                    $cobertura['fontes'][$indice]['recomendada'] = false;
                }
            }
        }

        return $cobertura;
    }

    /**
     * A CRONOLOGIA do caso: todos os fatos datados numa linha só.
     *
     * 🔴 É a peça que não existe em nenhuma outra tela do produto. Bem, sociedade, processo,
     * movimentação e certidão vivem cada um na sua lista, e a pergunta que fecha diligência —
     * *o que aconteceu, e em que ordem* — só se responde juntando tudo. A `janela_societaria` das
     * correlações é um caso particular disto.
     *
     * ⚠️ **Duas naturezas de data, e elas não se misturam.** `fato` é quando a coisa aconteceu no
     * mundo (entrada na sociedade, distribuição do processo, emissão da certidão). `descoberta` é
     * quando NÓS soubemos. Imprimir as duas como uma só faria a data da consulta parecer data de
     * aquisição — que é exatamente o erro que um dossiê patrimonial não pode cometer.
     *
     * @param  list<array<string,mixed>>  $fichas
     * @return list<array<string,mixed>>
     */
    private function cronologia(array $fichas): array
    {
        $eventos = [];

        $anotar = function (?string $data, string $natureza, string $titulo, ?string $detalhe, array $ficha) use (&$eventos) {
            $quando = $this->dataBr($data);

            if ($quando === null) {
                return;
            }

            $eventos[] = [
                'ordem' => $quando->format('Y-m-d'),
                'quando' => $quando->format('d/m/Y'),
                'natureza' => $natureza,
                'titulo' => $titulo,
                'detalhe' => $detalhe,
                'documento' => $ficha['rotulo'] ?? $ficha['documento'] ?? null,
                'ficha' => $ficha['numero'] ?? null,
            ];
        };

        foreach ($fichas as $ficha) {
            foreach ($this->comoLista($ficha['bens'] ?? []) as $bem) {
                foreach (($bem['fatos'] ?? []) as $fato) {
                    // A fonte publica a data junto do fato; o rótulo dela é o que dá sentido —
                    // "Entrada na sociedade" e "Pesquisa em" são coisas diferentes no mesmo campo.
                    $rotulo = (string) ($fato['label'] ?? '');

                    $anotar(
                        (string) ($fato['valor'] ?? ''),
                        str_contains(mb_strtolower($rotulo), 'pesquisa') ? 'descoberta' : 'fato',
                        $rotulo !== '' ? $rotulo : 'Fato datado',
                        (string) ($bem['descricao'] ?? $bem['identificador'] ?? ''),
                        $ficha,
                    );
                }

                $anotar($bem['consultado_em'] ?? null, 'descoberta', 'Bem localizado', (string) ($bem['descricao'] ?? ''), $ficha);
            }

            foreach ($this->comoLista($ficha['processos'] ?? []) as $processo) {
                $anotar(
                    $processo['distribuicao_em'] ?? null,
                    'fato',
                    'Distribuição do processo'.($processo['polo'] ? ' — alvo no polo '.$processo['polo'] : ''),
                    trim((string) ($processo['numero'] ?? '').' '.(string) ($processo['classe'] ?? '')),
                    $ficha,
                );
            }

            foreach (($ficha['movimentacoes'] ?? []) as $movimentacao) {
                $anotar(
                    $movimentacao['data'] ?? null,
                    'fato',
                    (string) ($movimentacao['rotulo'] ?: 'Movimentação processual'),
                    (string) ($movimentacao['texto'] ?? ''),
                    $ficha,
                );
            }

            foreach ($this->comoLista($ficha['certidoes'] ?? []) as $certidao) {
                $anotar(
                    $certidao['emitida_em'] ?? null,
                    'fato',
                    'Certidão emitida — '.(string) ($certidao['orgao'] ?? ''),
                    (string) ($certidao['status'] ?? ''),
                    $ficha,
                );
            }
        }

        // Do mais antigo para o mais novo: cronologia que começa por hoje não conta história.
        usort($eventos, fn ($a, $b) => $a['ordem'] <=> $b['ordem']);

        return $eventos;
    }

    /** @param  mixed  $valor */
    private function comoLista($valor): array
    {
        return is_object($valor) && method_exists($valor, 'all') ? $valor->all() : (array) $valor;
    }

    /**
     * Data brasileira ou ISO, o que vier — e `null` para o que não for data.
     *
     * ⚠️ Sem `strtotime` cru: ele lê "10.000" como data e encheria a cronologia de eventos que
     * nasceram de capital social.
     */
    private function dataBr(?string $valor): ?\Carbon\CarbonImmutable
    {
        $valor = trim((string) $valor);

        foreach (['d/m/Y' => '#^\d{2}/\d{2}/\d{4}$#', 'Y-m-d' => '#^\d{4}-\d{2}-\d{2}$#'] as $formato => $padrao) {
            if (preg_match($padrao, $valor)) {
                try {
                    return \Carbon\CarbonImmutable::createFromFormat($formato, $valor)->startOfDay();
                } catch (\Throwable) {
                    return null;
                }
            }
        }

        return null;
    }

    /**
     * Número da bolha de cada nó no mapa-índice = número da ficha no Caderno A.
     *
     * O mapa não tem texto; o número é a única ponte entre a forma da rede e a página onde o
     * documento é lido. Repetir a numeração da tabela "Quem foi investigado" evita que o leitor
     * tenha de aprender dois índices para o mesmo caso.
     *
     * @param  array<string,mixed>  $rede
     * @param  list<array<string,mixed>>  $fichas
     * @return array<string,int>
     */
    private function numerosNoMapa(array $rede, array $fichas): array
    {
        $porDocumento = [];

        foreach ($fichas as $ficha) {
            $porDocumento[(string) $ficha['documento']] = (int) $ficha['numero'];
        }

        $numeros = [];

        foreach (($rede['nos'] ?? []) as $no) {
            $documento = (string) ($no['documento'] ?? '');

            if ($documento !== '' && isset($porDocumento[$documento])) {
                $numeros[(string) $no['id']] = $porDocumento[$documento];
            }
        }

        return $numeros;
    }

    /**
     * Documentos únicos do quadro, raiz primeiro.
     *
     * 🔴 **Nó não é documento.** Medido em 2026-08-26: a investigação 4 tem 23 nós e 3 documentos;
     * a 7 tem 44 nós e 1. O resto são bens, localizações e contatos — que são CONTEÚDO de ficha,
     * não ficha. Paginar por nó produziria dezenas de páginas repetindo o mesmo imóvel.
     *
     * @param  array<string,mixed>  $rede
     * @return array<string,string>
     */
    private function documentosDaRede(array $rede, string $raiz): array
    {
        $documentos = [];

        foreach (($rede['nos'] ?? []) as $no) {
            $documento = $no['documento'] ?? null;

            if (! is_string($documento) || $documento === '') {
                continue;
            }

            $documentos[$documento] ??= (string) ($no['rotulo'] ?? $no['nome'] ?? $documento);
        }

        if (isset($documentos[$raiz])) {
            $documentos = [$raiz => $documentos[$raiz]] + $documentos;
        }

        return $documentos;
    }

    /**
     * O peso decide o formato da ficha, e o critério é CONTEÚDO, não escolha do usuário.
     *
     * `completa` ganha seção própria; `resumida` cabe numa linha da tabela do Caderno A — mas
     * continua no relatório, porque "procuramos e não achamos" é resultado, não ausência de
     * resultado.
     *
     * @param  array<string,mixed>  $ficha
     */
    private function peso(array $ficha): string
    {
        $totais = $ficha['totais'] ?? [];
        $volume = (int) ($totais['bens'] ?? 0)
            + (int) ($totais['processos'] ?? 0)
            + (int) ($totais['consultas'] ?? 0)
            + count($ficha['certidoes'] ?? []);

        return $volume > 0 ? 'completa' : 'resumida';
    }

    /**
     * ⚠️ ESTE é o passo que sai do orçamento zero — e o motivo do spike.
     *
     * O dompdf roda com `isRemoteEnabled => false`: imagem em PDF precisa vir como data URI, o que
     * obriga o SERVIDOR a baixar cada foto. As URLs que a tela usa são assinadas para a chave WEB
     * (restrita por referrer), então buscá-las daqui é o teste de fogo — ver §18.2 do README da
     * investigação.
     *
     * @param  array<string,mixed>  $ficha
     * @return array<string,mixed>
     */
    private function imagens(array $ficha): array
    {
        $endereco = $this->enderecoDaFicha($ficha);

        if ($endereco === null) {
            return [];
        }

        $preparado = $this->previa->preparar($endereco);
        $dados = $preparado['dados'] ?? null;

        if ($dados === null && isset($preparado['token'])) {
            $dados = $this->previa->resolverPorToken((string) $preparado['token']);
        }

        if (! is_array($dados)) {
            return [];
        }

        $saida = ['capturada_em' => $dados['fachada']['capturada_em'] ?? null];

        foreach (['satelite' => $dados['satelite']['preview'] ?? null, 'fachada' => $dados['fachada']['preview'] ?? null] as $chave => $url) {
            if (! is_string($url) || $url === '') {
                continue;
            }

            $bytes = $this->baixar($url);

            if ($bytes !== null) {
                $saida[$chave] = 'data:image/jpeg;base64,'.base64_encode($bytes);
                $saida[$chave.'_bytes'] = strlen($bytes);
            } else {
                $saida[$chave.'_erro'] = true;
            }
        }

        return $saida;
    }

    private function baixar(string $url): ?string
    {
        try {
            $resposta = Http::timeout(8)->get($url);

            return $resposta->successful() ? $resposta->body() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * 🔴 O geocodificador exige o endereço em PARTES (`cep`, `numero`, `logradouro`) — a linha
     * montada da ficha não serve: sem `numero`, `Coordenada::ehPrecisaParaFachada()` reprova e a
     * fachada nunca sai (§18.4). Quem produz as partes é `FichaCadastralPublica`, a mesma peça
     * que alimenta o card do canvas.
     *
     * @param  array<string,mixed>  $ficha
     * @return array<string,mixed>|null
     */
    private function enderecoDaFicha(array $ficha): ?array
    {
        $documento = Documento::normalizar((string) ($ficha['documento'] ?? ''));

        if (strlen((string) $documento) !== 14) {
            return null;
        }

        // `consultar()` devolve o envelope (`status`, `dados`, `do_cache`); `paraGrafo()` quer o
        // MIOLO. Passar o envelope devolve `endereco_partes => null` em silêncio.
        $resposta = $this->fichaPublica->consultar((string) $documento);
        $partes = $this->fichaPublica->paraGrafo($resposta['dados'] ?? [])['endereco_partes'] ?? null;

        return is_array($partes) && $partes !== [] ? $partes : null;
    }

    /**
     * 🔴 A tela corta em 3 movimentações por processo (`DossieDoNo::MOVIMENTACOES_POR_PROCESSO`)
     * porque é um drawer. O papel não tem esse limite, e teto NUMÉRICO é o corte errado: ele
     * descarta a penhora de setembro e mantém a intimação de pauta de ontem.
     *
     * Aqui o corte é por PESO, usando o `tier` que o classificador já grava: `CRITICO` e
     * `RELEVANTE` entram inteiros; `RUIDO` fica de fora da ficha (e é o que iria para o anexo).
     *
     * @param  array<string,mixed>  $ficha
     * @return list<array<string,mixed>>
     */
    private function movimentacoesDoDossie(array $ficha): array
    {
        $ids = collect($ficha['processos'] ?? [])->pluck('id')->filter()->all();

        if ($ids === []) {
            return [];
        }

        return ProcessoMovimentacao::whereIn('processo_id', $ids)
            ->where(fn ($query) => $query->whereNot('tier', 'RUIDO')->orWhereNull('tier'))
            ->orderByDesc('data')
            ->orderByDesc('id')
            ->get(['processo_id', 'data', 'texto', 'tier', 'rotulo'])
            ->map(fn (ProcessoMovimentacao $movimentacao) => [
                'processo_id' => $movimentacao->processo_id,
                'data' => $movimentacao->data?->format('d/m/Y'),
                'texto' => $movimentacao->texto,
                'tier' => $movimentacao->tier,
                'rotulo' => $movimentacao->rotulo,
            ])->values()->all();
    }

    /**
     * A legenda da rede, AGRUPADA POR ORIGEM — não uma linha por aresta.
     *
     * 🔴 Medido no caso 20 (2026-08-27): 108 arestas viravam cinco páginas de tabela chapada com
     * `Telefone associado · Indício · Fonte investigativa` repetido linha a linha. Isso não é
     * auditoria, é ruído com aparência de rigor — e é exatamente o despejo de painel que a §2.3 da
     * prospecção acusa no mercado. Agrupado por origem × vínculo × confiança × fonte, o mesmo
     * conteúdo cabe em poucas linhas e passa a responder a pergunta que se faz de verdade: **o que
     * este documento reúne, e com que confiança**. Nada é omitido: os itens do grupo saem por
     * extenso na própria linha.
     *
     * @param  array<string,mixed>  $rede
     * @return list<array<string,mixed>>
     */
    private function legendaDasArestas(array $rede): array
    {
        $rotulos = [];

        foreach (($rede['nos'] ?? []) as $no) {
            $rotulos[(string) $no['id']] = trim((string) ($no['rotulo'] ?? '').' '.(string) ($no['sub'] ?? ''));
        }

        $documentos = [];

        foreach (($rede['nos'] ?? []) as $no) {
            $documentos[(string) $no['id']] = (string) ($no['documento'] ?? '');
        }

        // 🔴 A pasta de folhas ("Telefones 6 números") não é origem de vínculo nenhum: ela é um
        // gesto de arrumação do canvas. Deixada como origem própria, o mesmo telefone saía duas
        // vezes na legenda — uma na linha do documento que aponta para a pasta, outra num bloco da
        // pasta. Aqui a pasta é ATRAVESSADA: quem afirma o telefone é o documento.
        $filhosDoGrupo = [];

        foreach (($rede['arestas'] ?? []) as $aresta) {
            $de = (string) ($aresta['de'] ?? '');

            if (str_starts_with($de, 'grp_')) {
                $filhosDoGrupo[$de][] = $aresta;
            }
        }

        $porOrigem = [];

        foreach (($rede['arestas'] ?? []) as $aresta) {
            $de = (string) ($aresta['de'] ?? '');

            if (str_starts_with($de, 'grp_')) {
                continue;
            }

            $para = (string) ($aresta['para'] ?? '');

            if (isset($filhosDoGrupo[$para])) {
                foreach ($filhosDoGrupo[$para] as $filho) {
                    $this->somarNaLegenda($porOrigem, $de, $filho, $rotulos, $documentos);
                }

                continue;
            }

            $this->somarNaLegenda($porOrigem, $de, $aresta, $rotulos, $documentos);
        }

        uasort($porOrigem, fn ($a, $b) => ($b['total'] ?? 0) <=> ($a['total'] ?? 0));

        $linhas = [];

        foreach ($porOrigem as $origem) {
            $grupos = [];

            foreach ($origem['grupos'] ?? [] as $grupo) {
                $desde = array_keys($grupo['desde'] ?? []);

                $grupos[] = [
                    'vinculo' => $grupo['vinculo'],
                    'confianca' => $grupo['confianca'],
                    'fonte' => $grupo['fonte'],
                    'explicacao' => $grupo['explicacao'],
                    'quantos' => count($grupo['itens']),
                    'itens' => $grupo['itens'],
                    // Período só quando é UM: quatro entradas societárias em datas diferentes
                    // resumidas numa data seriam uma data inventada.
                    'desde' => count($desde) === 1 ? $desde[0] : null,
                ];
            }

            usort($grupos, fn ($a, $b) => $b['quantos'] <=> $a['quantos']);

            $linhas[] = [
                'de' => $origem['rotulo'],
                'documento' => $origem['documento'],
                'total' => $origem['total'],
                'grupos' => $grupos,
            ];
        }

        return $linhas;
    }

    /**
     * @param  array<string,mixed>  $porOrigem
     * @param  array<string,mixed>  $aresta
     * @param  array<string,string>  $rotulos
     * @param  array<string,string>  $documentos
     */
    private function somarNaLegenda(array &$porOrigem, string $de, array $aresta, array $rotulos, array $documentos): void
    {
        $vinculo = (string) ($aresta['vinculo_rotulo'] ?? $aresta['rotulo'] ?? '—');
        $confianca = (string) ($aresta['confianca_rotulo'] ?? $aresta['confianca'] ?? '—');
        $fonte = (string) ($aresta['fonte_rotulo'] ?? $aresta['fonte'] ?? '—');
        $chave = $vinculo.'|'.$confianca.'|'.$fonte;

        $porOrigem[$de]['rotulo'] ??= $rotulos[$de] ?? $de;
        $porOrigem[$de]['documento'] ??= $documentos[$de] ?? '';
        $porOrigem[$de]['total'] = ($porOrigem[$de]['total'] ?? 0) + 1;

        $grupo = &$porOrigem[$de]['grupos'][$chave];
        $grupo['vinculo'] = $vinculo;
        $grupo['confianca'] = $confianca;
        $grupo['fonte'] = $fonte;
        $grupo['explicacao'] ??= (string) ($aresta['explicacao'] ?? '');
        $grupo['itens'][] = $rotulos[(string) ($aresta['para'] ?? '')] ?? (string) ($aresta['para'] ?? '');

        if (($desde = $aresta['desde'] ?? null) !== null) {
            $grupo['desde'][(string) $desde] = true;
        }

        unset($grupo);
    }

    /**
     * @param  list<array<string,mixed>>  $fichas
     * @return array<string,mixed>
     */
    private function totaisDoCaso(array $fichas): array
    {
        $totais = ['documentos' => count($fichas), 'bens' => 0, 'processos' => 0, 'consultas' => 0, 'certidoes' => 0, 'correlacoes' => 0, 'gasto' => 0.0];

        foreach ($fichas as $ficha) {
            $totais['bens'] += (int) ($ficha['totais']['bens'] ?? 0);
            $totais['processos'] += (int) ($ficha['totais']['processos'] ?? 0);
            $totais['consultas'] += (int) ($ficha['totais']['consultas'] ?? 0);
            $totais['certidoes'] += count($ficha['certidoes'] ?? []);
            $totais['correlacoes'] += count($ficha['correlacoes'] ?? []);
            $totais['gasto'] += (float) ($ficha['gasto']['reais'] ?? 0);
        }

        return $totais;
    }
}
