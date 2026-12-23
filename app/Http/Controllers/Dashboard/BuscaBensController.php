<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\BemEncontrado;
use App\Models\Cliente;
use App\Models\Participante;
use App\Services\Consultas\Cartorio\CoberturaOnr;
use App\Services\Investigacao\RelatorioAcervo;
use App\Services\Patrimonio\AssociarPlaca;
use App\Services\Patrimonio\DonosDeVeiculo;
use App\Services\Patrimonio\OfertasPatrimonio;
use App\Services\Patrimonio\PatrimonioService;
use App\Services\Patrimonio\RecomendacoesBusca;
use App\Services\Patrimonio\RelacoesDoAlvo;
use App\Services\PrivCpfDataService;
use App\Support\Bem;
use App\Support\BuscaBens;
use App\Support\Documento;
use App\Support\FichaCadastralAlvo;
use App\Support\Telegram\ComandoSkynet;
use App\Support\Uf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Acervo patrimonial — bens já localizados, agrupados por CPF/CNPJ.
 *
 * A Investigação é a superfície operacional: cria o caso, amplia a rede e delega consultas ao
 * checkout canônico. Este controller permanece como leitura consolidada entre casos e como dossiê
 * detalhado de um alvo. Não há segundo caminho de cobrança neste módulo: o único POST
 * (`classificarBem`) grava o que o usuário descobriu sobre zona e domínio do imóvel, sem tocar
 * origem nem saldo.
 *
 * O dossiê continua declarando a cobertura real de cada busca. A lista geral não repete catálogo,
 * roadmap ou cobertura geográfica: essas informações vivem no painel de Consultas, antes do débito.
 *
 * Estado vivo: docs/produtos/busca-de-bens/estado-atual.md.
 */
class BuscaBensController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(
        private PatrimonioService $patrimonio,
        private OfertasPatrimonio $ofertas,
        private RecomendacoesBusca $recomendacoes,
        private RelacoesDoAlvo $relacoes,
        private PrivCpfDataService $identidadesPf,
        private RelatorioAcervo $relatorioAcervo,
        private DonosDeVeiculo $donosVeiculo,
        private AssociarPlaca $associarPlaca,
    ) {}

    /**
     * O acervo da conta em PDF, por período.
     *
     * 🔴 Leitura pura: não consulta origem e não cobra. É a prestação de contas que antes só
     * existia como print de tela — o que foi executado, o que foi encontrado e o que custou.
     */
    public function relatorioAcervo(Request $request)
    {
        [$user, $erro] = $this->contaParaRelatorio();

        if ($erro !== null) {
            return $erro;
        }

        return response($this->relatorioAcervo->pdf($user, $request->query('de'), $request->query('ate')), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="acervo-'.now()->format('Ymd').'.pdf"',
        ]);
    }

    /** O mesmo período em CSV — prestação de contas costuma virar planilha. */
    public function relatorioAcervoCsv(Request $request)
    {
        [$user, $erro] = $this->contaParaRelatorio();

        if ($erro !== null) {
            return $erro;
        }

        return response($this->relatorioAcervo->csv($user, $request->query('de'), $request->query('ate')), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="acervo-'.now()->format('Ymd').'.csv"',
        ]);
    }

    /**
     * A ficha completa de UM alvo, sem precisar montar investigação.
     *
     * Linha do tempo do que a conta guardou sobre o documento: consultas, bens, certidões e processos.
     */
    public function relatorioAlvo(string $tipo, int $id)
    {
        [$user, $erro] = $this->contaParaRelatorio();

        if ($erro !== null) {
            return $erro;
        }

        $alvo = $tipo === BemEncontrado::ALVO_PARTICIPANTE
            ? Participante::where('user_id', $user->id)->find($id)
            : Cliente::where('user_id', $user->id)->find($id);

        if (! $alvo) {
            abort(404);
        }

        $documento = Documento::normalizar((string) ($alvo->documento ?? '')) ?? '';
        $nome = $alvo->razao_social ?: ($alvo->nome ?? null) ?: $documento;

        return response($this->relatorioAcervo->pdfDoAlvo($user, $documento, $nome), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="ficha-'.$documento.'.pdf"',
        ]);
    }

    /** @return array{0:?\App\Models\User,1:mixed} */
    private function contaParaRelatorio(): array
    {
        if (! Auth::check()) {
            return [null, redirect()->route('login')];
        }

        if (! BuscaBens::acervoLiberado()) {
            return [null, abort(403)];
        }

        return [Auth::user(), null];
    }

    public function index(Request $request)
    {
        if (! Auth::check()) {
            return $this->isAjaxRequest($request)
                ? response('Não autenticado', 401)
                : redirect()->route('login');
        }

        $user = Auth::user();

        if (! BuscaBens::acervoLiberado()) {
            return $this->vitrineEmBreve($request);
        }

        $view = 'autenticado.bens.index';
        $documentosRegistrais = $this->patrimonio->documentosRegistrais($user->id);

        $data = [
            'alvos' => $this->patrimonio->alvosComBens($user->id),
            'totalBens' => BemEncontrado::doUsuario($user->id)->count(),
            'documentosRegistrais' => $documentosRegistrais,
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * Grava o que o USUÁRIO descobriu sobre o imóvel: zona (urbana/rural) e domínio (União ou não).
     *
     * 🔴 **Único POST do módulo, e ele NÃO cobra nem consulta origem.** Existe porque o registro de
     * imóveis não publica zona: a Pesquisa Prévia devolve matrícula e cartório, e só. Quem lê a
     * matrícula — emitida aqui pelo `registradores_certidao` ou no balcão do cartório — sabe o que
     * o sistema não tem como saber, e antes disso não havia onde guardar. O achado morria no
     * caderno do advogado e a tela seguia dizendo "zona não informada" para sempre.
     *
     * 🔴 A declaração é FATO DO USUÁRIO, não da origem, e a tela nunca as confunde: o valor viaja
     * com `origem = usuario`, o nome de quem declarou e a data. É a mesma disciplina de
     * `identidades_declaradas` no canvas ([[project-identidade-socio-mascarado-canvas]]) — declarar
     * é permitido, passar-se por registro oficial não.
     *
     * Vazio APAGA a declaração (volta ao que a origem sabia), porque errar o clique não pode virar
     * um carimbo permanente sem desfazer.
     */
    public function classificarBem(Request $request, int $bemId)
    {
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        if (! BuscaBens::acervoLiberado()) {
            return response()->json(['erro' => 'Módulo indisponível'], 403);
        }

        $user = Auth::user();

        $dados = $request->validate([
            'zona' => ['nullable', 'string', 'in:'.implode(',', array_keys(Bem::ZONAS))],
            'dominio' => ['nullable', 'string', 'in:'.implode(',', array_keys(Bem::DOMINIOS))],
        ]);

        // 🔴 Escopo de CONTA no WHERE, não depois: sem isto o id de outro usuário responderia 200.
        $bem = BemEncontrado::doUsuario($user->id)->find($bemId);

        if (! $bem) {
            abort(404);
        }

        if (! $bem->aceitaClassificacao()) {
            return response()->json([
                'erro' => 'Zona e domínio só existem para imóvel.',
            ], 422);
        }

        $zona = $dados['zona'] ?? null;
        $dominio = $dados['dominio'] ?? null;

        $detalhes = (array) ($bem->detalhes ?? []);

        if ($zona === null && $dominio === null) {
            unset($detalhes[BemEncontrado::CLASSIFICACAO_USUARIO]);
        } else {
            $detalhes[BemEncontrado::CLASSIFICACAO_USUARIO] = array_filter([
                'zona' => $zona,
                'dominio' => $dominio,
                // O ATOR, nunca o dono da conta: em conta com equipe, `Auth::user()` numa rota de
                // conta é o dono, e a trilha diria que foi ele quem declarou.
                'por_nome' => trim((string) ($this->ator()->name ?? '')) ?: null,
                'por_id' => $this->ator()->id ?? null,
                'em' => now()->toDateString(),
            ], fn ($v) => $v !== null);
        }

        $bem->detalhes = $detalhes;
        $bem->save();

        return response()->json([
            'ok' => true,
            'classificacao' => $bem->classificacao(),
        ]);
    }

    /**
     * Liga uma PLACA a este alvo por decisão do usuário — inclusive quando ele não é o dono.
     *
     * 🔴 **Segundo POST do módulo, e ele também NÃO cobra nem consulta origem.** Existe porque a
     * base de veículos responde uma pergunta só — de quem é o registro hoje — e o carro que o
     * alvo dirige costuma estar no nome de outra pessoa. Ver {@see AssociarPlaca} para por que a
     * linha nasce `DECLARADO` e o que acontece quando uma consulta paga chega depois.
     *
     * 🔴 O motivo é obrigatório: a linha afirma algo novo sobre alguém que pode não ser o alvo, e
     * sem ele o dossiê não se defende quando questionado.
     */
    public function associarPlaca(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        if (! BuscaBens::acervoLiberado()) {
            return response()->json(['erro' => 'Módulo indisponível'], 403);
        }

        $user = Auth::user();

        $dados = $request->validate([
            'alvo_tipo' => ['required', 'string', 'in:'.BemEncontrado::ALVO_PARTICIPANTE.','.BemEncontrado::ALVO_CLIENTE],
            'alvo_id' => ['required', 'integer'],
            'placa' => ['required', 'string', 'max:10'],
            'vinculo' => ['required', 'string', 'in:'.implode(',', AssociarPlaca::VINCULOS)],
            'nota' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        // 🔴 Escopo de CONTA no WHERE, não depois: sem isto o id de outro usuário responderia 200.
        $alvo = $dados['alvo_tipo'] === BemEncontrado::ALVO_PARTICIPANTE
            ? Participante::where('user_id', $user->id)->find($dados['alvo_id'])
            : Cliente::where('user_id', $user->id)->find($dados['alvo_id']);

        if (! $alvo) {
            abort(404);
        }

        // Placa fora do padrão brasileiro não vira bem: o identificador é a CHAVE de dedup, e uma
        // chave inventada criaria um carro fantasma que nenhuma consulta futura casaria.
        if (ComandoSkynet::Placa->normalizar($dados['placa']) === null) {
            return response()->json([
                'erro' => ComandoSkynet::Placa->exigencia(),
            ], 422);
        }

        $bem = $this->associarPlaca->associar(
            $this->ator(),
            $alvo,
            $dados['alvo_tipo'],
            $dados['placa'],
            $dados['vinculo'],
            trim($dados['nota']),
        );

        return response()->json([
            'ok' => true,
            'bem_id' => $bem->id,
            'placa' => $bem->identificador,
            'vinculo_rotulo' => $bem->rotuloVinculo(),
            'confianca_rotulo' => $bem->rotuloConfianca(),
            'associacao' => $bem->associacaoUsuario(),
        ]);
    }

    /**
     * Desfaz a associação manual.
     *
     * ⚠️ `apagou_linha` não é `ok`: a linha que uma consulta paga já promoveu NÃO some por clique
     * — só perde a declaração. Apagá-la jogaria fora dado comprado.
     */
    public function desassociarPlaca(Request $request, int $bemId)
    {
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        if (! BuscaBens::acervoLiberado()) {
            return response()->json(['erro' => 'Módulo indisponível'], 403);
        }

        $bem = BemEncontrado::doUsuario(Auth::id())->find($bemId);

        if (! $bem) {
            abort(404);
        }

        return response()->json([
            'ok' => true,
            'apagou_linha' => $this->associarPlaca->desassociar($bem),
        ]);
    }

    /** Quem está operando — o ator, que em conta com equipe não é o dono. */
    private function ator(): ?\App\Models\User
    {
        return app()->bound(\App\Support\AccountContext::class)
            ? app(\App\Support\AccountContext::class)->actor()
            : Auth::user();
    }

    /** Dossiê patrimonial de um alvo: uma linha por bem, mais forte primeiro. */
    public function alvo(Request $request, string $tipo, int $id)
    {
        if (! Auth::check()) {
            return $this->isAjaxRequest($request)
                ? response('Não autenticado', 401)
                : redirect()->route('login');
        }

        $user = Auth::user();

        if (! BuscaBens::acervoLiberado()) {
            return $this->vitrineEmBreve($request);
        }

        $alvo = $tipo === BemEncontrado::ALVO_PARTICIPANTE
            ? Participante::where('user_id', $user->id)->find($id)
            : Cliente::where('user_id', $user->id)->find($id);

        if (! $alvo) {
            abort(404);
        }

        $documento = Documento::normalizar((string) ($alvo->documento ?? '')) ?? '';
        $view = 'autenticado.bens.alvo';
        $documentosRegistrais = $this->patrimonio->documentosRegistrais($user->id);
        $alvoChave = $tipo.':'.$documento;

        // A rede: empresas, pessoas e contatos ligados a este documento. Sai do MESMO `GrafoService`
        // que desenha o canvas, com orçamento zero de chamada pública — ver `RelacoesDoAlvo`.
        // Resolvida antes do array porque a ficha se completa com o que ela trouxe da origem.
        $relacoes = $this->relacoes->paraAlvo($user->id, $documento);
        $bens = $this->patrimonio->doAlvo($user->id, $tipo, $documento);

        $data = [
            'alvoTipo' => $tipo,
            'alvoId' => $id,
            'documento' => $documento,
            'tipoPessoa' => strlen($documento) === 11 ? 'PF' : 'PJ',
            'nome' => $alvo->razao_social ?: ($alvo->nome ?? null) ?: $documento,
            'bens' => $bens,
            // Quem consta hoje como dono/possuidor de cada placa, já casado com o cadastro desta
            // conta. Derivado na leitura e em UMA query — vale retroativo para todo veículo já no
            // banco, sem reprocessar lote e sem pagar de novo (spec §2.1).
            'donosVeiculo' => $this->donosVeiculo->paraBens($user->id, $bens),
            'documentosRegistrais' => $documentosRegistrais[$alvoChave] ?? ['relatorios' => [], 'matriculas' => []],
            'cobertura' => $this->coberturaDeclarada(),
            // Cobertura REAL desta busca (fonte que não respondeu, relação truncada na página 1).
            // `coberturaDeclarada()` guarda apenas limites gerais; não sabe o que aconteceu com
            // ESTE alvo. Sem a cobertura real, o dossiê da Petrobras mostraria 20 marcas de 1.022
            // sem avisar — ver docs/produtos/busca-de-bens/estado-atual.md §8.2.
            'coberturaReal' => $this->coberturaRealRotulada($user->id, $tipo, $documento),
            // Aprofundamentos com preço à vista. Cada um é um clique do usuário, nunca automático:
            // fan-out multiplicaria emolumento (regra do encadeamento, spec §5.3).
            'aprofundamentos' => $this->aprofundamentos($documento),
            // Ampliar a busca, à la carte. Substituiu o botão único "Buscar de novo R$ 3,60", que
            // era o kit inteiro: ele revendia as quatro fontes mesmo quando três já tinham sido
            // pagas, escondia QUAL base seria consultada e não tinha como oferecer a Pesquisa
            // Prévia do ONR, que cobra por estado e não cabe em preço único.
            'recomendacoes' => $this->recomendacoes->paraAlvo(
                $user->id,
                $tipo,
                $documento,
                strlen($documento) === 11 ? 'PF' : 'PJ',
            ),
            // Identidade do alvo, do cadastro local: um dossiê que abre listando matrículas sem
            // dizer QUEM é o documento obriga o leitor a voltar para a tela de consultas para
            // conferir situação cadastral, CNAE ou capital. Mesma peça de `/app/consultas`
            // (`App\Support\FichaCadastralAlvo` + o parcial `_ficha-alvo`), em modo leitura: IE e
            // IM se editam lá, onde a consulta vai usá-las.
            // A ficha COMPLETA o que o cadastro local não tem com o que a RFB já publicou (o
            // cache gratuito que o grafo lê). Sem isto, um CNPJ nunca consultado por aqui abria
            // "Cadastro ainda sem dados da Receita" logo acima de uma rede que mostrava razão
            // social, situação ATIVA, capital e CNAE do mesmo documento.
            'ficha' => FichaCadastralAlvo::completar(
                FichaCadastralAlvo::de($alvo, $tipo, editavel: false),
                $this->fichaDeOrigem($relacoes, $documento),
            ),
            'relacoes' => $relacoes,
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * O que a origem já publicou sobre o alvo, para completar os buracos do cadastro local.
     *
     * Duas fontes, porque o sistema tem duas: o grafo lê o cache gratuito da Minha Receita (PJ) e o
     * perfil durável de CPF guarda o que a consulta cadastral PF já devolveu. Sem juntar as duas
     * aqui, a ficha de uma PESSOA abria "Cadastro ainda sem dados da Receita para este documento"
     * mesmo com a `cadastro_pf` paga e arquivada no acervo — a mesma contradição que o lado PJ
     * tinha, com a rede logo abaixo exibindo o que a ficha dizia não ter.
     *
     * @param  array<string, mixed>  $relacoes
     * @return array{itens: array<string, string>, situacao: string|null}
     */
    private function fichaDeOrigem(array $relacoes, string $documento): array
    {
        $origem = $relacoes['ficha_origem'] ?? ['itens' => [], 'situacao' => null];

        if (strlen($documento) !== 11) {
            return $origem;
        }

        $identidade = $this->identidadesPf->identidadeConhecida($documento);

        // ⚠️ `DataBr::formatar()` devolve NULL quando não há data, e o perfil de CPF é parcial por
        // natureza — o cast é o que impede um dossiê de PF sem nascimento de virar 500.
        $origem['itens'] += array_filter([
            'Nascimento' => (string) \App\Support\DataBr::formatar($identidade['birthdate'] ?? null),
            'UF' => trim((string) ($identidade['uf'] ?? '')),
        ], fn (string $valor) => $valor !== '');

        return $origem;
    }

    /**
     * Rol de cartórios de uma UF, por município — o que a tela mostra quando o usuário abre um
     * estado no painel da prévia.
     *
     * 🔴 **O rótulo é metade da entrega.** Esta lista sai da cascata pública do ONR no serviço de
     * CERTIDÃO: são os cartórios que atendem o documento naquele município. **Não é** a lista dos
     * integrados ao PNB (a prévia declara o total por UF, e a origem não publica o rol) — números
     * próximos, medições diferentes. Vender uma como a outra seria a mesma classe de erro do falso
     * "nada consta", e por isso a advertência viaja no PRÓPRIO payload, não só no blade.
     *
     * UF ainda não medida devolve `medido_em` vazio e lista vazia: "não medido" e "não tem" são
     * respostas diferentes, e a varredura leva horas — o snapshot é parcial por natureza.
     */
    public function cartorios(Request $request, string $uf)
    {
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        if (! BuscaBens::acervoLiberado()) {
            return response()->json(['erro' => 'Indisponível'], 403);
        }

        $uf = Uf::normalizar($uf);
        if (! Uf::valida($uf)) {
            return response()->json(['erro' => 'UF inválida'], 422);
        }

        $mapa = CoberturaOnr::cartoriosDaUf($uf);
        $medidoEm = (string) (CoberturaOnr::cartoriosDados()['ufs'][$uf]['medido_em'] ?? '');

        $municipios = [];
        foreach ($mapa as $municipio => $cartorios) {
            $municipios[] = ['municipio' => (string) $municipio, 'cartorios' => array_values($cartorios)];
        }

        return response()->json([
            'uf' => $uf,
            'nome' => Uf::nome($uf),
            'medido_em' => $medidoEm,
            'municipios' => $municipios,
            'total_municipios' => count($municipios),
            'total_cartorios' => array_sum(array_map(fn ($x) => count($x['cartorios']), $municipios)),
            'fonte' => 'Cascata pública do serviço de registro de imóveis, serviço de certidão de inteiro teor, cartórios que '
                .'atendem o documento no município. A prévia varre os cartórios integrados ao PNB, '
                .'cujo rol a origem não publica.',
        ]);
    }

    /**
     * Vitrine para quem ainda não está na janela de abertura (ver `App\Support\BuscaBens`).
     *
     * É tela, não 403: o destino continua no menu, e quem chega por lá, por link do painel da
     * imobiliária ou pelo Ctrl+K precisa entender que o produto existe e ainda não abriu — um
     * erro de permissão diria "você não pode", que é outra coisa. Nada de preço nem de botão de
     * compra aqui: a execução mora no painel à la carte e continua sendo o único caminho que cobra.
     */
    private function vitrineEmBreve(Request $request)
    {
        $view = 'autenticado.bens.em-breve';

        if ($this->isAjaxRequest($request)) {
            return response(view($view)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, ['initialView' => $view]);
    }

    /**
     * O que a busca cobre e — a parte que importa — o que ela NÃO cobre.
     *
     * A coluna "fora de alcance" não é disclaimer defensivo: é a informação que decide se o
     * cliente compra. Quem procura veículo penhorável precisa saber ANTES que este produto não
     * acha veículo, e não depois de pagar por fontes patrimoniais que nunca o consultam.
     */
    private function coberturaDeclarada(): array
    {
        return [
            // 🔴 Estes itens são exatamente os que o mercado assume que um "levantamento de bens"
            // traz. Omiti-los aqui transformaria expectativa em reclamação — e, no vertical
            // advocacia, em decisão processual tomada sobre informação que nunca existiu.
            'fora_de_alcance' => [
                'Contas bancárias, investimentos e saldos, nenhuma base pública expõe isso por documento.',
                // 🔴 A frase anterior dizia "imóvel rural não certificado não aparece nesta busca",
                // e ela nasceu quando a única porta rural era o SIGEF. Com a Pesquisa Nacional de
                // Bens no ar isso deixou de ser verdade: o registro de imóveis matricula a fazenda
                // e o apartamento na mesma serventia, e a prévia varre o Indicador Pessoal sem
                // separar zona. O que continua fora é o que nunca chegou ao registro.
                'Imóvel que nunca foi matriculado nem georreferenciado: posse sem registro e '
                    .'fazenda fora do SIGEF não estão em base nenhuma que se consulte por CPF/CNPJ.',
                'Aeronave (ANAC/RAB), embarcação (Tribunal Marítimo) e escritura (CENSEC/CEP), '
                    .'registros públicos ainda sem porta consultável por documento no catálogo.',
                'Registros anteriores a 1º/01/1976: atos daquela época são "transcrição", fora de '
                    .'qualquer busca registral moderna.',
            ],
            'regra_de_leitura' => 'Não localizar um bem significa que ele não apareceu no escopo '
                .'consultado, não que a pessoa não o tenha. A Pesquisa Nacional de Bens localiza a '
                .'matrícula como indício, sem dizer se o imóvel é urbano ou rural: o registro não '
                .'separa zona; a visualização ou a certidão de inteiro teor é o documento que '
                .'comprova o registro atual.',
        ];
    }

    /**
     * Cobertura real da última busca, com o slug já trocado pelo nome que o usuário lê.
     *
     * Devolve `null` quando o alvo ainda não tem busca: não há resultado sobre o qual declarar
     * fonte ausente ou paginação parcial.
     *
     * @return array<string, mixed>|null
     */
    private function coberturaRealRotulada(int $userId, string $tipo, string $documento): ?array
    {
        $real = $this->patrimonio->coberturaDoAlvo($userId, $tipo, $documento);

        if ($real === null) {
            return null;
        }

        $nome = fn (string $slug): string => \App\Support\NomeFonte::de($slug);

        return [
            'completa' => (bool) ($real['completa'] ?? false),
            'consultado_em' => $real['consultado_em'] ?? null,
            'consultadas' => array_map($nome, $real['consultadas'] ?? []),
            // Relação truncada: a fonte respondeu, mas trouxe só a página 1.
            //
            // 🔴 Separado em DUAS listas porque a saída é diferente e prometer a errada é pior que
            // não avisar. `FontePaginada` é quem aceita expansão paga (`ExpansaoPaginasService`);
            // SIGEF passou a expandir em 2026-08-30, após a página pública oficial confirmar o
            // parâmetro `pagina`; a própria origem limita a coleta às cinco primeiras páginas.
            'paginacao_parcial' => array_map($nome, $this->comExpansao($real['paginacao_parcial'] ?? [], true)),
            'truncada_sem_expansao' => array_map($nome, $this->comExpansao($real['paginacao_parcial'] ?? [], false)),
            // Fonte que não respondeu. Sem isto, "nenhum bem localizado" mistura "a base não tem"
            // com "a base não foi consultada", que são conclusões processuais opostas.
            //
            // 🔴 Separado de `fora_da_busca` (2026-08-25). O serviço devolve os dois no mesmo mapa,
            // e a tela os pintava com o mesmo alarme amarelo: um dossiê cuja última busca foi a
            // societária abria "Esta busca não trouxe tudo" acusando SPU, SIGEF, INPI e BCB de não
            // responder — sendo que nenhuma delas foi comprada. Falha da origem é defeito; fonte
            // não contratada é escopo, e escopo se declara sem alarme (e com o preço do kit ao lado).
            'nao_consultadas' => collect($real['nao_consultadas'] ?? [])
                ->reject(fn (string $motivo) => $motivo === PatrimonioService::MOTIVO_FORA_DA_BUSCA)
                ->mapWithKeys(fn (string $motivo, string $slug) => [$nome($slug) => $motivo])
                ->all(),
            'fora_da_busca' => collect($real['nao_consultadas'] ?? [])
                ->filter(fn (string $motivo) => $motivo === PatrimonioService::MOTIVO_FORA_DA_BUSCA)
                ->keys()
                ->map($nome)
                ->values()
                ->all(),
        ];
    }

    /**
     * Separa as fontes truncadas entre as que aceitam expansão paga e as que só truncam.
     *
     * @param  list<string>  $chaves
     * @return list<string>
     */
    private function comExpansao(array $chaves, bool $expansivel): array
    {
        $registry = app(\App\Services\Consultas\FonteRegistry::class);

        return array_values(array_filter($chaves, function (string $chave) use ($registry, $expansivel) {
            $fonte = $registry->get($chave);

            return ($fonte instanceof \App\Services\Consultas\Contracts\FontePaginada) === $expansivel;
        }));
    }

    /**
     * Próximos passos vendáveis a partir de um bem já localizado.
     *
     * A regra mora em `OfertasPatrimonio` porque o canvas de investigação oferece as MESMAS coisas
     * a partir do nó do bem. Enquanto o catálogo ficava aqui e o filtro por bem morava na blade,
     * um segundo consumidor teria de copiar a metade do template — e prefill divergente protocola
     * no cartório errado, com emolumento que não estorna.
     *
     * @return list<array<string, mixed>>
     */
    private function aprofundamentos(string $documento): array
    {
        return $this->ofertas->catalogo($documento);
    }
}
