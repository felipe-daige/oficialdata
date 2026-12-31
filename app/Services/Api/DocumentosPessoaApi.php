<?php

namespace App\Services\Api;

use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\BuscaNacional\CoberturaBuscaNacional;
use App\Services\ConsultaReportService;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\FonteForaDoCatalogo;
use App\Services\Consultas\FonteRegistry;
use App\Services\Relatorios\AlvoRelatorio;
use App\Services\Relatorios\CandidatosPorNome;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\CreditoRelatorio;
use App\Services\Relatorios\EnderecoRecentePessoa;
use App\Services\Relatorios\LaudoPessoaPdf;
use App\Services\Relatorios\LeitorResultados;
use App\Services\Relatorios\LoteRelatorio;
use App\Services\Relatorios\MontarRelatorioImovel;
use App\Support\Documento;
use App\Support\Ficha\MarcaFicha;
use App\Support\FonteSensivel;
use App\Support\JanelaFonte;
use App\Support\Marca;
use App\Support\Reports\MarcaCliente;
use App\Support\Reports\MarcaPdf;
use App\Support\Telegram\ComandoSkynet;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Consultas avulsas de pessoa para parceiro isento (Ficha do Imóvel, 11/12/2026): certidão trabalhista, cível do
 * TJ, Justiça Federal, protestos, débitos federais, dívidas, sanções, processos e localizar pessoa (endereço, contatos e CPF pelo nome), pela mesma rota dos documentos do ONR
 * (`/v1/documentos/{doc}`). Contrato em docs/plataforma/api/relatorios.md ("Consultas avulsas de pessoa").
 *
 * As chaves de cada consulta saem da composição do R1 (`ComposicaoEssencial`) para o tipo de pessoa e o estado,
 * só as que estão no ar e aceitam o tipo; no CPF, só a fonte que emite com nome e nascimento, que é o que a Ficha
 * pergunta. Preço = o do Gratuito de cada chave, somado (Felipe, 11/12/2026), sem cartório.
 *
 * Processos é a busca nacional (Felipe, 13/12/2026): os tribunais da busca processual nacional da API
 * (`EspecificacaoBuscaProcessualNacional::fontesPara`), sem estado, por preço fechado (`api.consultas_pessoa.preco_fixo`)
 * rateado entre eles, em fatias encadeadas na fila da busca nacional (não cabe num job só).
 */
class DocumentosPessoaApi
{
    /** Os slugs da rota, na ordem do catálogo da Ficha. */
    public const DOCS = ['certidao-trabalhista', 'certidao-civel-tj', 'certidao-justica-federal', 'protestos', 'debitos-federais', 'dividas', 'sancoes', 'processos', 'endereco-recente',
        'contatos-enderecos', 'endereco-completo', 'cpf-pelo-nome', self::EMPRESAS, ...self::RURAIS, self::SCORE, self::RENDA];

    /**
     * Rural por pessoa (25/12/2026), só caminho nosso: embargos e autos do Ibama e do ICMBio nas bases abertas (os débitos do
     * Ibama entram quando a revenda voltar), a lista de trabalho escravo do MTE e as parcelas do SIGEF em nome do CPF ou CNPJ.
     * Nacionais, sem estado.
     */
    public const RURAIS = ['ambiental', 'trabalho-escravo', 'terras-sigef'];

    public const EMPRESAS = 'empresas-socio';

    /**
     * Capacidade financeira (Felipe, 29/12/2026): score com cada negativação (CPF e CNPJ) e renda estimada (só CPF), do bureau
     * de crédito. Dado pessoal: motivo obrigatório, como em localizar pessoa. O resultado sai em `resultado.credito`.
     */
    public const SCORE = 'score-negativacoes';

    public const RENDA = 'renda-estimada';

    public const CREDITO_COMPLETO = 'credito-completo';

    public const CREDITO = [self::SCORE, self::RENDA, self::CREDITO_COMPLETO];

    /** Sem a marca da Ficha, as que entregam a própria certidão da origem quando só uma fonte respondeu; as outras, o PDF do lote. */
    private const CERTIDOES = ['certidao-trabalhista', 'certidao-civel-tj', 'certidao-justica-federal', 'debitos-federais'];

    private const FINALIDADE = 'Consulta avulsa da pessoa para negócio imobiliário';

    /** Tentativas de montar o PDF do lote antes de encerrar com tudo devolvido. */
    public const TENTATIVAS_PDF = 3;

    private const INDISPONIVEL = 'Esta consulta não está disponível para este CPF ou CNPJ neste estado.';

    private const SEM_NASCIMENTO = 'Informe a data de nascimento.';

    /** A consulta que é a busca nacional: sem estado, em fatias, preço fechado. */
    public const NACIONAL = 'processos';

    /**
     * O endereço mais recente de um CPF ou CNPJ, no bureau Quod (17/12/2026). É dado pessoal, não certidão: exige o motivo
     * de quem pede, que vai gravado no lote, e o resultado sai em `resultado.endereco`, sem fonte no cartão da pessoa
     * (achar um endereço não é apontamento).
     */
    public const ENDERECO = 'endereco-recente';

    /** Contatos e endereços de um CPF na base de localização (Skynet), sem parentes nem filiação. Só CPF. */
    public const CONTATOS = 'contatos-enderecos';

    /** As duas bases juntas, por preço fechado: a Quod dá a data, a de localização dá os contatos. Só CPF. */
    public const COMPLETO = 'endereco-completo';

    /** O CPF a partir do nome completo. Não tem documento de entrada: o resultado sai em `resultado.candidatos`. */
    public const NOME = 'cpf-pelo-nome';

    /** Localizar pessoa: motivo obrigatório, sem estado, sem apontamento no cartão da pessoa. */
    public const LOCALIZAR = [self::ENDERECO, self::CONTATOS, self::COMPLETO, self::NOME];

    /**
     * 🔴 As que usam a base de localização (Felipe, 18/12/2026): a conta do parceiro precisa ter a fonte liberada em
     * `accounts.fontes_sensiveis_liberadas` (`FonteSensivel`), e o parceiro libera os clientes dele um a um. O laudo é o
     * único PDF que sai: o comprovante da fonte e o PDF genérico do lote trazem parentes.
     */
    public const COM_LIBERACAO = [self::CONTATOS, self::COMPLETO, self::NOME];

    /** O preço é fechado: cada consulta só sai com TODAS as fontes dela no ar. */
    public const FONTES_LOCALIZAR = [self::ENDERECO => ['cadastro_quod'], self::CONTATOS => ['investigativa_cpf'],
        self::COMPLETO => ['investigativa_cpf', 'cadastro_quod'], self::NOME => ['busca_cpf_por_nome']];

    /** O nome da fonte no andamento, para não anunciar dado que não entregamos. */
    public const ROTULOS = ['cadastro_quod' => 'Quod, bureau de crédito', 'investigativa_cpf' => 'Base de localização', 'busca_cpf_por_nome' => 'Base de localização'];

    private const SEM_MOTIVO = 'Escreva o motivo da consulta.';

    private const SEM_LIBERACAO = 'Esta consulta não está liberada para esta conta.';

    /** A abrangência não muda a fila e o rateio exclusivos da busca processual. */
    public static function semEstado(string $doc): bool
    {
        return in_array($doc, [self::NACIONAL, 'certidao-justica-federal', 'protestos', 'dividas', 'sancoes', self::EMPRESAS, ...self::LOCALIZAR, ...self::RURAIS, ...self::CREDITO], true);
    }

    /** Dado pessoal de base privada: só sai com o motivo de quem pede, gravado no lote. */
    public static function exigeMotivo(string $doc): bool
    {
        return self::localiza($doc) || in_array($doc, self::CREDITO, true);
    }

    /** O resultado sai em campos próprios, sem comprovante da origem nem linha de apontamento. */
    public static function emCampos(string $doc): bool
    {
        return self::exigeMotivo($doc) || $doc === self::EMPRESAS;
    }

    public static function localiza(string $doc): bool
    {
        return in_array($doc, self::LOCALIZAR, true);
    }

    public static function exigeLiberacao(string $doc): bool
    {
        return in_array($doc, self::COM_LIBERACAO, true);
    }

    /** @var array<string, list<string>> fontes da busca nacional por tipo de pessoa (a composição custa ~0,5 s) */
    private array $nacional = [];

    /** @var list<string>|null fontes no ar, guardadas só enquanto `mapa()` monta (31/12/2026) */
    private ?array $noArDoMapa = null;

    public function __construct(
        private ComposicaoEssencial $essencial,
        private CatalogoFontesAvulsas $catalogo,
        private AlvoRelatorio $alvos,
        private LoteRelatorio $lotes,
        private LeitorResultados $leitor,
    ) {}

    /**
     * @return array{taxa: float, execucao: float, nosso: float, emolumento: float, total: float, desconto_sobre: float, piso: float, liberado: bool, motivo: ?string}
     *
     * @throws RuntimeException documento inválido
     */
    public function orcar(Account $conta, string $doc, array $dados): array
    {
        self::exigirCreditoCompleto($conta, $doc);
        [$documento, $tipo, , $uf, $nascimento] = $this->pessoa($dados, $doc);
        [$chaves, $preco] = $this->selecionar($conta, $doc, $dados, $documento, $tipo, $uf);
        $motivo = $this->motivo($chaves, $tipo, $nascimento);

        return array_diff_key($preco, ['por_chave' => true]) + ['liberado' => $motivo === null, 'motivo' => $motivo];
    }

    /** A referência pertence à conta parceira. A lista e o rateio vêm do lote fechado, nunca do navegador. */
    private function selecionar(Account $conta, string $doc, array $dados, string $documento, string $tipo, string $uf): array
    {
        if (! self::contaLiberada($doc, $conta->owner)) {
            throw new RuntimeException(self::SEM_LIBERACAO);
        }
        $ativas = $this->chaves($doc, $tipo, $uf);
        if (! isset($dados['reconsultar'])) {
            return [$ativas, $this->preco($ativas, $doc)];
        }

        $original = DocumentosApi::daReferencia($conta, $dados['reconsultar']);
        $dp = data_get($original?->resultado_resumo, 'documento_parceiro');
        $erro = 'Não há fontes disponíveis para repetir neste pedido.';
        if ($doc !== self::NACIONAL || ($dp['doc'] ?? null) !== self::NACIONAL
            || ! in_array($original->status, [ConsultaLote::STATUS_CONCLUIDO, ConsultaLote::STATUS_FINALIZADO], true)
            || ! $this->lotes->fechados([$original->id])) {
            throw new RuntimeException($erro);
        }
        $r = ConsultaResultado::with(['cliente', 'participante'])->where('consulta_lote_id', $original->id)->first();
        if (! $r || Documento::normalizar((string) (($r->cliente ?? $r->participante)?->documento ?? '')) !== $documento || ! is_array($r->resultado_dados)) {
            throw new RuntimeException($erro);
        }
        $falhas = CertidaoPedido::where('consulta_lote_id', $original->id)->where('estado', CertidaoPedido::FALHOU)->pluck('tipo')->all();
        $rateio = array_intersect_key((array) data_get($dp, 'preco.por_chave', []), array_flip($ativas));
        $rateio = array_filter($rateio, fn ($valor, $chave) => $valor > 0 && ! $this->entregue($r->resultado_dados, $chave, $falhas), ARRAY_FILTER_USE_BOTH);
        if (isset($dados['fontes'])) {
            $rateio = array_intersect_key($rateio, array_flip($dados['fontes']));
        }
        if (! $rateio) {
            throw new RuntimeException($erro);
        }
        $chaves = array_keys($rateio);

        return [$chaves, $this->preco($chaves, $doc, $rateio) + ['fontes' => $chaves]];
    }

    /**
     * Abre (ou devolve o que a mesma referência já abriu) o lote a R$ 0, como `DocumentosApi::pedir`: o parceiro
     * cobrou do cliente dele antes, e o lock é o mesmo dos relatórios.
     *
     * `preco_cotado` (opcional) é o total do orçamento que o parceiro cobrou: fonte que saiu do ar entre o orçamento
     * e o pedido não entra no lote, e a diferença volta no `devolvido` (`sem_fonte`), em vez de ficar com o parceiro.
     *
     * @throws RuntimeException mensagem pronta para o parceiro
     */
    public function pedir(Account $conta, string $doc, array $dados, string $referencia, ?array $marcaCliente = null): ConsultaLote
    {
        self::exigirCreditoCompleto($conta, $doc);

        return Cache::lock('relatorios-api:'.$conta->id, 60)->block(20, function () use ($conta, $doc, $dados, $referencia, $marcaCliente) {
            if (($existente = DocumentosApi::daReferencia($conta, $referencia)) !== null) {
                return $existente;
            }
            [$documento, $tipo, $nome, $uf, $nascimento] = $this->pessoa($dados, $doc);
            [$chaves, $preco] = $this->selecionar($conta, $doc, $dados, $documento, $tipo, $uf);
            if (($motivo = $this->motivo($chaves, $tipo, $nascimento)) !== null) {
                throw new RuntimeException($motivo);
            }
            $finalidade = self::exigeMotivo($doc) ? trim((string) ($dados['finalidade'] ?? '')) : self::FINALIDADE;
            if ($finalidade === '') {
                throw new RuntimeException(self::SEM_MOTIVO);
            }
            $cotado = is_numeric($dados['preco_cotado'] ?? null) ? round((float) $dados['preco_cotado'], 2) : null;
            $semFonte = $cotado === null ? 0.0 : max(0.0, round($cotado - $preco['total'], 2));
            $preco['total'] = round($preco['total'] + $semFonte, 2);
            $ref = $this->alvos->resolver($conta->owner, $documento, $tipo, $nome !== '' ? $nome : null, $finalidade);
            $alvo = ['user_id' => (int) $conta->owner_user_id, 'birthdate' => $tipo === 'PF' ? $nascimento : '']
                + DocumentosApi::alvoPessoa($ref, $documento, $tipo, $nome, $uf);
            $porNome = $doc === self::NOME ? trim((string) $dados['nome']) : null;
            if ($porNome !== null) {
                $alvo['nome_busca'] = $porNome;
            }
            // O laudo é o único PDF destas, com ou sem a marca pedida.
            $marcaFicha = ($dados['marca'] ?? null) === MarcaPdf::FICHA || self::exigeLiberacao($doc) || $doc === self::EMPRESAS || in_array($doc, self::CREDITO, true);
            $nacional = $doc === self::NACIONAL;
            if ($nacional) {
                // Como a busca nacional da API: cada tribunal arquivaria um PDF que ninguém vê; o PDF é o do lote.
                $alvo['documento_oficial'] = false;
            }

            return $this->lotes->abrirLote((int) $conta->owner_user_id, $tipo, $finalidade, $alvo, $chaves, 'doc-'.$referencia,
                ConsultaLote::ORIGEM_PARCEIRO,
                ['documento_parceiro' => ['referencia' => $referencia, 'doc' => $doc, 'pessoa' => true, 'chaves' => $chaves]
                    + array_filter(['nome_busca' => $porNome])
                    + ($marcaFicha ? ['marca' => MarcaPdf::FICHA, 'ficha_pedido' => (int) preg_replace('/\D/', '', $referencia)]
                        + array_filter(['marca_cliente' => $marcaCliente]) : [])
                    + [
                        'preco' => array_intersect_key($preco, array_flip(['taxa', 'execucao', 'emolumento', 'total', 'por_chave'])) + ['sem_fonte' => $semFonte]]],
                log: ['documento' => $doc, 'referencia' => $referencia],
                fatiado: $nacional, fila: $nacional ? (string) config('api.busca_nacional.fila', 'api-busca') : config('api.relatorios.fila'),
                conferidas: self::exigeLiberacao($doc) || $doc === self::CREDITO_COMPLETO ? $chaves : []);
        });
    }

    /**
     * No formato de `DocumentosApi::situacao`. Fechado o lote, cada fonte que não respondeu volta pelo preço dela
     * (`devolvido`); nenhuma = falhou, tudo de volta. Sem cartório, não há conferência.
     *
     * @return array{status: string, motivo: ?string, em_conferencia: bool, devolvido: float, preco: float, prazo: ?string, arquivo: ?string, fonte: ?string, orcamento: null}
     */
    public function situacao(ConsultaLote $lote, ?AndamentosParceiro $grupo = null): array
    {
        $dp = (array) data_get($lote->resultado_resumo, 'documento_parceiro', []);
        $porChave = array_map('floatval', (array) data_get($dp, 'preco.por_chave', []));
        $preco = round((float) data_get($dp, 'preco.total', 0), 2);
        $saida = ['status' => 'processando', 'motivo' => null, 'em_conferencia' => false, 'devolvido' => 0.0, 'preco' => $preco,
            'prazo' => null, 'arquivo' => null, 'fonte' => null, 'orcamento' => null];
        $fechado = in_array($lote->status, [ConsultaLote::STATUS_CONCLUIDO, ConsultaLote::STATUS_ERRO, ConsultaLote::STATUS_FINALIZADO], true)
            && ($grupo?->fechado($lote->id) ?? $this->lotes->fechados([$lote->id]));
        if (! $fechado) {
            return $saida;
        }
        $dados = $grupo?->dados($lote->id) ?? (array) (ConsultaResultado::where('consulta_lote_id', $lote->id)->value('resultado_dados') ?? []);
        $falhas = ($grupo?->certidoes($lote->id) ?? CertidaoPedido::where('consulta_lote_id', $lote->id)->get())
            ->where('estado', CertidaoPedido::FALHOU)->pluck('tipo')->all();
        $entregues = array_values(array_filter(array_keys($porChave), fn (string $c) => $this->entregue($dados, $c, $falhas)));
        if (($dp['doc'] ?? null) === self::CREDITO_COMPLETO) {
            $tipo = array_key_exists('credito_score_pj', $porChave) ? 'PJ' : 'PF';
            $credito = app(CreditoRelatorio::class)->reunir($dados, $tipo, array_keys($porChave));
            $entregues = array_values(array_filter($entregues, fn (string $chave) => CreditoRelatorio::respondeu($credito, $chave)));
        }
        if ($entregues === []) {
            return array_merge($saida, ['status' => 'falhou', 'devolvido' => $preco, 'motivo' => 'As fontes não responderam. O valor volta inteiro.']);
        }
        $devolvido = round(array_sum(array_diff_key($porChave, array_flip($entregues))) + (float) data_get($dp, 'preco.sem_fonte', 0), 2);
        [$arquivo, $tentativasEsgotadas] = $this->arquivo($lote, $dp, $dados, $entregues, $grupo);
        if ($tentativasEsgotadas) {
            return array_merge($saida, ['status' => 'falhou', 'devolvido' => $preco, 'motivo' => 'Não conseguimos montar o PDF. O valor volta inteiro.']);
        }
        if ($arquivo === null) {
            return $saida;
        }

        if ($grupo) {
            return array_merge($saida, ['status' => 'pronto', 'arquivo' => $arquivo]);
        }

        return array_merge($saida, ['status' => 'pronto', 'devolvido' => $devolvido, 'arquivo' => $arquivo,
            'fonte' => count($entregues) === 1 ? $entregues[0] : null, 'resultado' => ['pessoas' => $this->pessoas($lote, array_keys($porChave), $dados)] + $this->localizacao($lote, $dp, $dados, $entregues)]);
    }

    /**
     * A pessoa consultada e o resultado de cada fonte, no formato de `pessoas[]` dos relatórios (página Pessoas da Ficha,
     * 15/12/2026). Nome e documento são os do alvo do lote, que o parceiro informou.
     *
     * @param  list<string>  $chaves
     * @return list<array<string, mixed>>
     */
    private function pessoas(ConsultaLote $lote, array $chaves, array $dados): array
    {
        $doc = (string) data_get($lote->resultado_resumo, 'documento_parceiro.doc');
        $r = ConsultaResultado::with(['cliente', 'participante'])->where('consulta_lote_id', $lote->id)->first();
        $alvo = $r?->cliente ?? $r?->participante;
        $documento = (string) ($alvo->documento ?? '');
        // CPF pelo nome: o alvo do lote é a própria casa, não há pessoa consultada.
        if ($documento === '' || $doc === self::NOME) {
            return [];
        }
        $montar = app(MontarRelatorioImovel::class);
        // Cadastro e vínculos têm resposta própria. A situação da fonte não é um apontamento.
        $complementar = self::emCampos($doc);
        $linhas = $complementar ? [] : $montar->linhas(['' => $chaves], $dados);
        if ($doc === self::NACIONAL) {
            // Na busca nacional, toda fonte é de processos. O grupo do leitor só conhece as do Posso comprar?, e o resto
            // (PDPJ, PJe de vários estados, CEAT) cairia em "outros": o processo achado sumia da página da pessoa.
            $linhas = array_map(function (array $linha) use ($dados) {
                $linha['grupo'] = 'processos';
                $bloco = $dados[$linha['chave']] ?? [];
                if (isset($bloco['origem_por_grau'])) {
                    // O rótulo acompanha cada processo, inclusive se a reserva executou sob a chave vendida.
                    $linha['rotulo'] = $bloco['origem_por_grau'];
                    if (! empty($bloco['relacao_parcial'])) {
                        $linha['status_texto'] .= ' · Consulta parcial. Outros processos podem ter ficado de fora.';
                    }
                    $total = (int) ($bloco['total_registros'] ?? 0);
                    $exibidos = min(count($bloco['registros'] ?? []), MontarRelatorioImovel::PROCESSOS_POR_FONTE);
                    if ($exibidos < $total) {
                        $linha['status_texto'] .= " A lista exibe {$exibidos} de {$total} processos encontrados.";
                    }
                }

                return $linha;
            }, $linhas);
        }

        return [[...MontarRelatorioImovel::cartao(['documento' => $documento, 'nome' => (string) ($alvo->nome ?? $alvo->razao_social ?? ''),
            'tipo_pessoa' => strlen($documento) === 11 ? 'PF' : 'PJ', 'papel' => 'pessoa', 'linhas' => $linhas,
            'processos' => $montar->processos($linhas, $dados, null), 'protestos' => $montar->protestos($linhas, $dados)], 'informado', null), 'consultada' => ! $complementar]];
    }

    /**
     * O resultado em campos das consultas de localização, participação societária e capacidade financeira, o mesmo que o PDF lê.
     *
     * @param  list<string>  $entregues
     * @return array{endereco?: array<string, mixed>, candidatos?: array<string, mixed>, empresas?: array<string, mixed>, credito?: array<string, mixed>}
     */
    public function localizacao(ConsultaLote $lote, array $dp, array $dados, array $entregues): array
    {
        $doc = (string) ($dp['doc'] ?? '');
        if ($doc === self::EMPRESAS) {
            $r = ConsultaResultado::with(['cliente', 'participante'])->where('consulta_lote_id', $lote->id)->first();
            $documento = ($r?->cliente ?? $r?->participante)?->documento;
            $bloco = (array) $this->leitor->bloco($dados, 'participacao_societaria');

            return ['empresas' => EmpresasSocio::montar($bloco, Documento::ehCnpj($documento))];
        }
        if ($doc === self::CREDITO_COMPLETO) {
            $chaves = (array) ($dp['chaves'] ?? []);
            $tipo = in_array('credito_score_pj', $chaves, true) ? 'PJ' : 'PF';
            foreach (array_diff($chaves, $entregues) as $chave) {
                $dados['_fontes_erro'][$chave] = ['status' => 'erro'];
            }
            $credito = app(CreditoRelatorio::class)->reunir($dados, $tipo, $chaves);

            return ['credito' => ['tipo' => 'completo'] + $credito];
        }
        if (in_array($doc, self::CREDITO, true)) {
            return ['credito' => CreditoPessoa::montar($doc, (array) $this->leitor->bloco($dados, $entregues[0] ?? ''))];
        }
        if (! self::localiza($doc)) {
            return [];
        }
        $blocos = array_combine($entregues, array_map(fn (string $c) => (array) $this->leitor->bloco($dados, $c), $entregues));
        if ($doc === self::NOME) {
            return ['candidatos' => CandidatosPorNome::montar($blocos['busca_cpf_por_nome'] ?? [])];
        }
        $r = ConsultaResultado::with(['cliente', 'participante'])->where('consulta_lote_id', $lote->id)->first();
        $alvo = $r?->cliente ?? $r?->participante;

        return ['endereco' => app(EnderecoRecentePessoa::class)->dasBases($blocos, (array) ($dp['chaves'] ?? []), (string) ($alvo->documento ?? ''),
            (string) ($alvo->nome ?? $alvo->razao_social ?? ''))];
    }

    /** Esta conta pode pedir esta consulta? As da base de localização, só com a fonte liberada nela. A Ficha pergunta o mesmo dos clientes dela. */
    public static function contaLiberada(string $doc, ?User $dono): bool
    {
        if ($doc === self::CREDITO_COMPLETO) {
            return CreditoRelatorio::contaParceiraLiberada($dono?->ownedAccount()->value('id'));
        }

        return ! self::exigeLiberacao($doc) || ($dono !== null
            && collect(self::FONTES_LOCALIZAR[$doc])->every(fn (string $c) => FonteSensivel::liberadaPara($dono, $c)));
    }

    public static function exigirCreditoCompleto(Account $conta, string $doc): void
    {
        if ($doc === self::CREDITO_COMPLETO) {
            CreditoRelatorio::autorizar(null, (int) $conta->id);
        }
    }

    public static function ehPessoa(string $doc): bool
    {
        return $doc === self::CREDITO_COMPLETO || in_array($doc, self::DOCS, true);
    }

    /**
     * O que o lote roda para esta pessoa neste estado. Vazio = não vende.
     *
     * @return list<string>
     */
    public function chaves(string $doc, string $tipoPessoa, string $uf, ?array $fontesNacionais = null): array
    {
        if ($doc === self::CREDITO_COMPLETO) {
            $fontes = CreditoRelatorio::fontes($tipoPessoa);

            return collect($fontes)->every(fn (string $chave) => CreditoRelatorio::fonteDisponivel($chave, $tipoPessoa)) ? $fontes : [];
        }
        $uf = strtoupper($uf);
        $candidatas = match ($doc) {
            'certidao-trabalhista' => ['cndt'],
            'certidao-civel-tj' => (array) ($this->essencial->certidoesTj($uf, $tipoPessoa)['civel'] ?? []),
            'certidao-justica-federal' => ['certidao_trf'],
            // Felipe, 13/12/2026: só a consulta com datas (R$ 1,80 medido), preço único; o resumo não entra nem de reserva.
            'protestos' => ['protestos'],
            'debitos-federais' => ['cnd_federal'],
            self::ENDERECO, self::CONTATOS, self::COMPLETO, self::NOME => self::FONTES_LOCALIZAR[$doc],
            self::EMPRESAS => ['participacao_societaria'],
            self::SCORE => [$tipoPessoa === 'PF' ? 'credito_score_pf' : 'credito_score_pj'],
            self::RENDA => $tipoPessoa === 'PF' ? ['renda_presumida'] : [],
            'ambiental' => ['ambiental_documento', 'ibama_debitos'],
            'trabalho-escravo' => ['sit_trabalho_escravo'],
            'terras-sigef' => ['sigef_parcelas'],
            'dividas', 'sancoes' => (array) config("relatorios.composicao.{$doc}.{$tipoPessoa}", []),
            self::NACIONAL => $fontesNacionais ?? ($this->nacional[$tipoPessoa] ??= app(EspecificacaoBuscaProcessualNacional::class)->fontesPara($tipoPessoa, 0)),
            default => [],
        };

        if (self::exigeLiberacao($doc)) {
            return $this->todasNoAr($candidatas, $tipoPessoa);
        }

        return $this->filtrar($candidatas, $tipoPessoa);
    }

    /**
     * As consultas da base de localização: todas as fontes no ar ou nenhuma, porque o preço é fechado. O catálogo da tela
     * decide pela pessoa logada, e na API não há pessoa; aqui vale a fonte, e quem decide a conta é `contaLiberada`.
     *
     * @param  list<string>  $chaves
     * @return list<string>
     */
    private function todasNoAr(array $chaves, string $tipoPessoa): array
    {
        $registro = app(FonteRegistry::class);
        $noAr = $this->noAr();
        $ok = fn (string $c) => $this->catalogo->aceitaTipo($c, $tipoPessoa) && (FonteSensivel::exigeLiberacao($c)
            ? $registro->get($c)?->pronta() === true && ! $registro->indisponivel($c) && ! CatalogoFontesAvulsas::emManutencao($c) && ! JanelaFonte::emJanelaFechada($c)
            : in_array($c, $noAr, true));

        return collect($chaves)->every($ok) ? $chaves : [];
    }

    /**
     * Preço do Gratuito somado, ou o preço fechado da consulta (`api.consultas_pessoa.preco_fixo`) rateado entre as
     * fontes, para devolver a parte de quem falhar. O desconto do plano do parceiro (`desconto_sobre`) nunca desce
     * do custo (`piso`).
     *
     * @param  list<string>  $chaves
     * @return array{taxa: float, execucao: float, nosso: float, emolumento: float, total: float, desconto_sobre: float, piso: float, por_chave: array<string, float>}
     */
    public function preco(array $chaves, ?string $doc = null, ?array $rateio = null): array
    {
        $fixo = $doc === null ? null : config("api.consultas_pessoa.preco_fixo.{$doc}");
        $porChave = [];
        if ($rateio !== null) {
            $porChave = $rateio;
        } elseif (is_numeric($fixo) && $chaves !== [] && self::localiza((string) $doc)) {
            // Duas bases de preço diferente: cada uma leva a parte proporcional ao preço avulso dela, para a devolução de
            // quem não respondeu ser justa. Os centavos que sobram ficam com a última.
            $avulso = array_combine($chaves, array_map(fn (string $c) => $this->catalogo->precoGratuitoDe($c), $chaves));
            $soma = array_sum($avulso);
            foreach ($avulso as $c => $v) {
                $porChave[$c] = $c === array_key_last($avulso) ? round((float) $fixo - array_sum($porChave), 2)
                    : round((float) $fixo * ($soma > 0 ? $v / $soma : 1 / count($avulso)), 2);
            }
        } elseif (is_numeric($fixo) && $chaves !== []) {
            // Em centavos, e o que sobra da divisão vai de um em um: a soma é sempre o preço fechado, e nenhuma fonte
            // fica com uma parte maior que as outras (com 100 tribunais, a última levaria R$ 0,94 dos R$ 4,90).
            $centavos = (int) round((float) $fixo * 100);
            [$parte, $sobra] = [intdiv($centavos, count($chaves)), $centavos % count($chaves)];
            foreach (array_values($chaves) as $i => $c) {
                $porChave[$c] = round(($parte + ($i < $sobra ? 1 : 0)) / 100, 2);
            }
        } else {
            foreach ($chaves as $c) {
                $porChave[$c] = round($doc === self::CREDITO_COMPLETO ? $this->catalogo->precoDe($c) : $this->catalogo->precoGratuitoDe($c), 2);
            }
        }
        $total = round(array_sum($porChave), 2);
        $piso = round(array_sum(array_map(fn (string $c) => $this->catalogo->custoDe($c), $chaves)), 2);

        return ['taxa' => $total, 'execucao' => 0.0, 'nosso' => $total, 'emolumento' => 0.0, 'total' => $total,
            'desconto_sobre' => match ($doc) {
                self::EMPRESAS => 0.0,
                self::CREDITO_COMPLETO => round($total - ($porChave['serasa'] ?? 0) - ($porChave['quod_restritivo_acoes'] ?? 0), 2),
                default => $total,
            }, 'piso' => min($piso, $total), 'por_chave' => $porChave];
    }

    /**
     * Para `GET /v1/relatorios/opcoes`: o preço de cada consulta por estado e tipo; `null` onde não vende. As da base de
     * localização só aparecem para a conta liberada; sem dono informado, não aparecem.
     *
     * @return array<string, array<string, array{PF: ?float, PJ: ?float}>>
     */
    public function mapa(?User $dono = null): array
    {
        $saida = [];
        // Uma leitura do catálogo para o mapa inteiro. Refeita a cada documento, estado e tipo, a rota levava mais de 2 minutos.
        $this->noArDoMapa = $this->catalogo->chavesDisponiveis();
        try {
            foreach (self::DOCS as $doc) {
                if (! self::contaLiberada($doc, $dono)) {
                    $saida[$doc] = array_fill_keys(ComposicaoEssencial::UFS, ['PF' => null, 'PJ' => null]);

                    continue;
                }
                foreach (ComposicaoEssencial::UFS as $uf) {
                    foreach (['PF', 'PJ'] as $tipo) {
                        $chaves = $this->chaves($doc, $tipo, $uf);
                        $saida[$doc][$uf][$tipo] = $chaves === [] ? null : $this->preco($chaves, $doc)['total'];
                    }
                }
            }
        } finally {
            $this->noArDoMapa = null;
        }

        return $saida;
    }

    /**
     * A fonte entregou? Não, quando o motor da OficialData a devolveria a um cliente da tela: sem bloco, no livro de
     * erros (`_fontes_erro`), pedido de duas etapas que falhou (prazo vencido, recusa da origem), bloco
     * `INDISPONIVEL` (o que `CertidaoPedidoService` grava nesses casos) ou autorização pendente (falha nossa).
     *
     * @param  list<string>  $falhas  tipos dos `CertidaoPedido` que falharam neste lote
     */
    private function entregue(array $dados, string $chave, array $falhas): bool
    {
        $possiveis = array_filter([$chave, CaminhoDiretoResolver::CAMINHOS_DIRETOS[$chave] ?? null]);
        if (in_array($this->leitor->situacao($dados, $chave), [LeitorResultados::NAO_RESPONDEU, LeitorResultados::NAO_CONSULTADA], true)
            || $this->leitor->erroDe($dados, $chave) !== null || array_intersect($possiveis, $falhas) !== []) {
            return false;
        }
        $bloco = (array) $this->leitor->bloco($dados, $chave);
        if ($chave === 'participacao_societaria') {
            return in_array($bloco['status'] ?? null, ['Positiva', 'Negativa'], true);
        }
        if (in_array($chave, ['cadastro_quod', 'credito_score_pf', 'credito_score_pj', 'renda_presumida'], true) && ($bloco['status'] ?? null) === 'INDETERMINADO') {
            // A base respondeu sem dizer se há cadastro, negativação ou renda: não é resposta. "Não tem" (`Negativa`) é, e se cobra.
            return false;
        }

        return ($bloco['status_consulta'] ?? null) !== 'INDISPONIVEL' && ($bloco['status'] ?? null) !== 'AUTORIZACAO_PENDENTE';
    }

    /**
     * Entrega a certidão da origem em PDF ou monta o PDF do lote. Uma leitura por vez pode tentar
     * montá-lo, inclusive na terceira tentativa, para que outra leitura aguarde a gravação.
     *
     * @param  list<string>  $entregues
     * @return array{0: ?string, 1: bool} Caminho do arquivo e se as tentativas acabaram.
     */
    private function arquivo(ConsultaLote $lote, array $dp, array $dados, array $entregues, ?AndamentosParceiro $grupo): array
    {
        $disco = Storage::disk('local');
        $caminho = "comprovantes/{$lote->user_id}/consulta-pessoa-{$lote->id}.pdf";
        if (($dp['arquivo'] ?? null) === $caminho && $disco->exists($caminho)) {
            return [$caminho, false];
        }
        // Na Ficha, o laudo vai na frente e o original atrás, num PDF só (15/12/2026). Fora dela, se o original não puder
        // ser juntado (`original_so`) ou se o laudo falhar em todas as tentativas, sai o original sozinho: a certidão já
        // emitida é o que o cliente comprou, e defeito nosso no laudo não pode custá-la.
        $laudo = ($dp['marca'] ?? null) === MarcaPdf::FICHA && empty($dp['original_so']) && (int) ($dp['pdf_tentativas'] ?? 0) < self::TENTATIVAS_PDF;
        if (! $laudo && in_array((string) ($dp['doc'] ?? ''), self::CERTIDOES, true) && count($entregues) === 1) {
            $origem = $this->leitor->comprovante($dados, $entregues[0]);
            if ($origem !== null && str_starts_with($origem, "comprovantes/{$lote->user_id}/") && ! str_contains($origem, '..') && $disco->exists($origem)
                && str_starts_with((string) $disco->get($origem), '%PDF-')) {
                return [$origem, false];
            }
        }

        // A montagem sob demanda consulta os detalhes de cada PDF. O polling em lote
        // só lê arquivos existentes e reúne os que ainda precisam de montagem local.
        if ($grupo) {
            $esgotadas = (int) ($dp['pdf_tentativas'] ?? 0) >= self::TENTATIVAS_PDF;
            if (! $esgotadas) {
                $grupo->prepararPdf($lote);
            }

            return [null, $esgotadas];
        }

        return Cache::lock('consulta-pessoa-pdf:'.$lote->id, 300)->get(function () use ($lote, $caminho, $disco, $dados, $laudo, $entregues) {
            $resumo = (array) $lote->refresh()->resultado_resumo;
            $dp = $resumo['documento_parceiro'];
            if (($dp['arquivo'] ?? null) === $caminho && $disco->exists($caminho)) {
                return [$caminho, false];
            }

            $tentativas = (int) ($dp['pdf_tentativas'] ?? 0);
            if ($tentativas >= self::TENTATIVAS_PDF) {
                return [null, true];
            }
            data_set($resumo, 'documento_parceiro.pdf_tentativas', $tentativas + 1);
            $lote->update(['resultado_resumo' => $resumo]);

            try {
                $marca = ($dp['marca'] ?? null) === MarcaPdf::FICHA
                    ? MarcaPdf::ficha((int) ($dp['ficha_pedido'] ?? 0) ?: null, MarcaCliente::paraPdf($dp['marca_cliente'] ?? null)) : null;
                $pdf = $laudo ? app(LaudoPessoaPdf::class)->gerar($lote, (string) $dp['doc'], $dados, (array) $dp['chaves'], $marca,
                    $this->localizacao($lote, $dp, $dados, $entregues)) : null;
                if ($laudo && $pdf === null) {
                    // O original não pôde ser juntado: a próxima leitura entrega o original.
                    $resumo = (array) $lote->refresh()->resultado_resumo;
                    data_set($resumo, 'documento_parceiro.original_so', true);
                    $lote->update(['resultado_resumo' => $resumo]);
                    Log::warning('consulta de pessoa: original não juntado ao laudo, segue sozinho', ['lote' => $lote->id]);

                    return [null, false];
                }
                if ($pdf === null && (self::exigeLiberacao((string) ($dp['doc'] ?? '')) || in_array($dp['doc'] ?? '', [self::EMPRESAS, ...self::CREDITO], true))) {
                    // O PDF genérico do lote imprime a ficha inteira da base, com parentes: sem laudo, o pedido volta.
                    throw new RuntimeException('Sem o laudo não há PDF para esta consulta.');
                }
                $pdf ??= app(ConsultaReportService::class)->gerarPdf($lote, null, $marca !== null
                    ? ['emitente' => MarcaFicha::NOME, 'marcaPdf' => $marca] : ['emitente' => Marca::nome()])->output();
                if (! $disco->put($caminho, $pdf)) {
                    throw new RuntimeException('Não foi possível gravar o PDF no disco.');
                }
            } catch (\Throwable $e) {
                Log::warning('consulta de pessoa: PDF do lote não saiu', ['lote' => $lote->id, 'erro' => $e->getMessage()]);

                return [null, false];
            }

            $resumo = (array) $lote->refresh()->resultado_resumo;
            data_set($resumo, 'documento_parceiro.arquivo', $caminho);
            $lote->update(['resultado_resumo' => $resumo]);

            return [$caminho, false];
        }) ?: [null, false];
    }

    /**
     * O laudo de um pedido já entregue, montado de novo com a marca da imobiliária (Felipe, 16/12/2026: na Ficha, um botão
     * abre o relatório dela e outro gera o relatório com a marca da própria empresa). Só existe para o laudo da Ficha, não
     * cobra e não mexe no PDF entregue; fica guardado ao lado dele, um por marca, e a segunda chamada só o devolve.
     *
     * @param  array{nome: string, contato: ?string, logo: ?string}  $marcaCliente  já passada por `MarcaCliente::guardar`
     * @return ?string o caminho no disco; null quando o pedido não tem laudo da Ficha pronto
     */
    public function comMarca(ConsultaLote $lote, array $marcaCliente): ?string
    {
        $dp = (array) data_get($lote->resultado_resumo, 'documento_parceiro', []);
        if (($dp['marca'] ?? null) !== MarcaPdf::FICHA || ! empty($dp['original_so']) || ($s = $this->situacao($lote))['status'] !== 'pronto') {
            return null;
        }
        $disco = Storage::disk('local');
        $caminho = "comprovantes/{$lote->user_id}/consulta-pessoa-{$lote->id}-marca-".substr(hash('sha256', (string) json_encode($marcaCliente)), 0, 16).'.pdf';
        if ($disco->exists($caminho)) {
            return $caminho;
        }
        $dados = (array) (ConsultaResultado::where('consulta_lote_id', $lote->id)->value('resultado_dados') ?? []);
        $marca = MarcaPdf::ficha((int) ($dp['ficha_pedido'] ?? 0) ?: null, MarcaCliente::paraPdf($marcaCliente));
        try {
            $pdf = app(LaudoPessoaPdf::class)->gerar($lote, (string) $dp['doc'], $dados, (array) ($dp['chaves'] ?? []), $marca,
                array_intersect_key($s['resultado'], ['endereco' => true, 'candidatos' => true, 'empresas' => true, 'credito' => true]));
        } catch (\Throwable $e) {
            Log::warning('consulta de pessoa: laudo com a marca do cliente não saiu', ['lote' => $lote->id, 'erro' => $e->getMessage()]);

            return null;
        }

        return $pdf !== null && $disco->put($caminho, $pdf) ? $caminho : null;
    }

    /**
     * Para `GET /v1/relatorios/opcoes`: os tribunais da busca nacional, para a página da consulta de processos. As
     * contagens por tipo de pessoa e uma linha por estado e tribunal (fora da busca não entra).
     *
     * @return array{PF: int, PJ: int, linhas: list<array{uf: string, estado: string, tribunal: string, pf: bool, pj: bool}>}
     */
    public function tribunaisNacional(): array
    {
        $cobertura = app(CoberturaBuscaNacional::class)->montar();
        $linhas = [];
        foreach ((array) ($cobertura['linhas'] ?? []) as $l) {
            if (! empty($l['fora']) || (empty($l['PF']) && empty($l['PJ']))) {
                continue;
            }
            $linhas[] = ['uf' => (string) $l['uf'], 'estado' => (string) $l['estado'], 'tribunal' => (string) $l['tribunal'],
                'pf' => ! empty($l['PF']), 'pj' => ! empty($l['PJ'])];
        }

        return ['PF' => (int) data_get($cobertura, 'tipos.PF.tribunais', 0), 'PJ' => (int) data_get($cobertura, 'tipos.PJ.tribunais', 0), 'linhas' => $linhas];
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string, 4: string} documento, tipo, nome, UF e nascimento (AAAA-MM-DD ou vazio)
     *
     * @throws RuntimeException
     */
    private function pessoa(array $dados, string $doc = ''): array
    {
        if ($doc === self::NOME) {
            // O lote precisa de um documento: vai o da própria casa, que não é consultado nem aparece no resultado.
            if (ComandoSkynet::Nome->normalizar((string) ($dados['nome'] ?? '')) === null) {
                throw new RuntimeException('Escreva o nome completo da pessoa.');
            }

            return [Documento::normalizar(Marca::cnpj()), 'PJ', Marca::nome(), '', ''];
        }
        $documento = Documento::normalizar((string) ($dados['documento'] ?? ''));
        if (! Documento::valido($documento)) {
            throw new RuntimeException('Confira o CPF ou CNPJ.');
        }

        return [$documento, strlen($documento) === 11 ? 'PF' : 'PJ', trim((string) ($dados['nome'] ?? '')),
            strtoupper(trim((string) ($dados['uf'] ?? ''))), trim((string) ($dados['nascimento'] ?? ''))];
    }

    private static function foraDoCatalogoNoAr(string $chave): bool
    {
        $fonte = app(FonteRegistry::class)->get($chave);

        return $fonte instanceof FonteForaDoCatalogo && $fonte->pronta();
    }

    /** @param  list<string>  $chaves */
    private function motivo(array $chaves, string $tipo, string $nascimento): ?string
    {
        if ($chaves === []) {
            return self::INDISPONIVEL;
        }

        return $tipo === 'PF' && $nascimento === '' && collect($chaves)->contains(fn (string $c) => self::pedeNascimento($c)) ? self::SEM_NASCIMENTO : null;
    }

    /** No CPF, a fonte só sai com a data de nascimento? (já se sabe que sai com nome e nascimento: `filtrar`) */
    private static function pedeNascimento(string $chave): bool
    {
        $exigidos = array_merge((array) config("advocacia.requisitos_alvo.{$chave}", []), (array) config("advocacia.requisitos_pf.{$chave}", []));
        if (in_array('birthdate', $exigidos, true)) {
            return true;
        }
        $grupos = (array) config("advocacia.requisitos_pf_alternativos.{$chave}", []);

        return $grupos !== [] && ! collect($grupos)->contains(fn ($g) => array_diff((array) $g, ['nome']) === []);
    }

    /** @return list<string> fora do mapa a leitura é sempre nova: o processo da fila vive horas */
    private function noAr(): array
    {
        return $this->noArDoMapa ?? $this->catalogo->chavesDisponiveis();
    }

    /**
     * No ar, aceita o tipo e, no CPF, emite com nome e nascimento. A fonte que fica fora do catálogo da tela de propósito
     * (a CEAT por região, só da busca nacional) está no ar quando ela mesma diz que está.
     *
     * @param  list<string>  $chaves
     * @return list<string>
     */
    private function filtrar(array $chaves, string $tipoPessoa): array
    {
        $noAr = $this->noAr();

        return array_values(array_filter(array_unique($chaves), fn (string $c) => (in_array($c, $noAr, true) || self::foraDoCatalogoNoAr($c))
            && $this->catalogo->aceitaTipo($c, $tipoPessoa)
            && ($tipoPessoa !== 'PF' || ComposicaoImovel::saiComNomeENascimento($c))));
    }
}
