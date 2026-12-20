<?php

namespace App\Services\Assistente;

use App\Http\Controllers\Dashboard\ConsultaController;
use App\Models\AssistenteConversa;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\Participante;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Assistente\Exceptions\UsoRecusado;
use App\Services\Clearance\CnpjMascaradoResolver;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Matriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\PrivCpfDataService;
use App\Support\Cnpj;
use App\Support\Consultas\DescobreDocumento;
use App\Support\Cpf;
use App\Support\Documento;
use App\Support\EscopoConsulta;
use App\Support\NomeFonte;
use App\Support\VinculoParticipante;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Consulta paga a partir do chat, em três tempos: PREPARAR (ferramenta do modelo ou clique na cesta;
 * confere alvo, fontes e dado faltando, R$ 0), COTAR (o preço que a tela de Consultas mostraria) e
 * CONFIRMAR (o clique humano).
 *
 * 🔴 Não existe caminho de dinheiro aqui. Cotar e confirmar chamam os MESMOS métodos da tela
 * (`ConsultaController::calcularCustoFontes`, `resolverAlvo` e `executarFontes`): preço, cota, saldo,
 * finalidade de LGPD, idempotência e estorno são os de lá, e correção feita lá vale aqui sem tocar
 * neste arquivo. O que este serviço acrescenta é só o que é do chat: o pedido guardado no servidor
 * atrás de um token que o modelo nunca recebe, os tetos diários do `PoliticaUso` e a confirmação
 * isolada do ato de cartório.
 */
class CestaConsulta
{
    /** Quanto tempo a pessoa tem para ler o cartão e clicar. O preço é recalculado no clique. */
    public const TTL_MINUTOS = 30;

    private const FONTES_MAX = 15;

    public function __construct(
        private CatalogoFontesAvulsas $catalogo,
        private AplicabilidadeMatriz $aplicabilidade,
        private PrivCpfDataService $perfilPf,
    ) {}

    /**
     * Confere o pedido sem gastar nada. Devolve um de quatro estados: `falta_alvo`, `falta_dado`,
     * `nada_aplicavel` ou `pronta` — só o último guarda o pedido e emite o token do botão.
     *
     * @param  array<string, mixed>  $args  alvo_tipo, alvo_id, documento, nome, fontes, dados|dados_json
     */
    public function preparar(array $args, User $dono, AssistenteConversa $conversa): array
    {
        if (is_string($args['dados_json'] ?? null)) {
            $dados = json_decode($args['dados_json'] === '' ? '{}' : $args['dados_json'], true);
            if (! is_array($dados)) {
                throw ValidationException::withMessages(['dados_json' => 'Envie um objeto JSON com os dados do alvo, ou {}.']);
            }
            $args['dados'] = $dados;
        }
        $in = Validator::make($args, [
            'alvo_tipo' => 'nullable|string|in:participante,cliente,documento',
            'alvo_id' => 'nullable|integer|min:0',
            'documento' => 'nullable|string|max:20',
            'nome' => 'nullable|string|max:200',
            'fontes' => 'required|array|min:1|max:'.self::FONTES_MAX,
            'fontes.*' => 'string|max:40',
            'dados' => 'nullable|array|max:40',
        ], ['fontes.required' => 'Informe as chaves das fontes (vêm de catalogo_fontes ou roteiro_consulta).'])->validate();

        $fontes = array_values(array_unique(array_map('strval', $in['fontes'])));
        $disponiveis = $this->catalogo->chavesDisponiveis(userId: $dono->id);
        $fora = [];
        foreach (array_diff($fontes, $disponiveis) as $chave) {
            $fora[] = ['fonte' => NomeFonte::de($chave), 'motivo' => 'Não está disponível para esta conta agora.'];
        }
        $fontes = array_values(array_intersect($fontes, $disponiveis));
        if ($fontes === []) {
            throw ValidationException::withMessages(['fontes' => 'Nenhuma das chaves informadas é uma fonte disponível '
                .'para esta conta. Use as chaves devolvidas por catalogo_fontes ou roteiro_consulta.']);
        }

        // Ato de cartório nunca entra em bloco: emolumento é dinheiro de terceiro e pede confirmação própria.
        $cartorio = array_values(array_filter($fontes, fn (string $c) => $this->catalogo->temPrecoDinamico([$c])));
        if ($cartorio !== [] && count($fontes) > 1) {
            throw ValidationException::withMessages(['fontes' => 'Ato de cartório ('.implode(', ', array_map(NomeFonte::de(...), $cartorio))
                .') é confirmado sozinho, um por pedido. Prepare cada ato de cartório em um pedido só dele e as demais fontes em outro.']);
        }
        $faixa = $cartorio !== [] ? 3 : 2;

        $dados = $this->limparDados((array) ($in['dados'] ?? []));
        $reenvio = ['alvo_tipo' => (string) ($in['alvo_tipo'] ?? ''), 'alvo_id' => (int) ($in['alvo_id'] ?? 0),
            'documento' => (string) ($in['documento'] ?? ''), 'nome' => (string) ($in['nome'] ?? ''),
            'fontes' => $fontes, 'dados' => $dados];
        $nomesFontes = array_map(fn (string $c) => ['chave' => $c, 'nome' => NomeFonte::de($c),
            'sensivel' => $this->catalogo->selecaoTemSensivel([$c])], $fontes);

        $alvo = $this->resolverAlvo($in, $dono);
        if ($alvo === null) {
            return ['tipo' => 'cesta_consulta', 'estado' => 'falta_alvo', 'fontes' => $nomesFontes, 'fora' => $fora,
                'para_tela' => ['reenvio' => $reenvio],
                'observacao' => 'Nada foi consultado nem cobrado.',
                'orientacao' => 'Falta o alvo. Peça o CPF ou CNPJ em uma frase (ou use buscar_alvo se a pessoa deu um nome) '
                    .'e chame preparar_consulta de novo com as mesmas fontes.'];
        }
        // Conversa 50 (26/11/2026): alvo que já é um CPF não recebe a busca que acha o CPF pelo nome.
        if ($alvo['tipo_pessoa'] === 'PF') {
            foreach (array_filter($fontes, [DescobreDocumento::class, 'descobreCpf']) as $chave) {
                $fora[] = ['fonte' => NomeFonte::de($chave), 'motivo' => DescobreDocumento::motivo()];
            }
            $fontes = array_values(array_filter($fontes, fn (string $c) => ! DescobreDocumento::descobreCpf($c)));
            $nomesFontes = array_values(array_filter($nomesFontes, fn (array $f) => ! DescobreDocumento::descobreCpf($f['chave'])));
        }

        $linha = $this->alvoParaMatriz($alvo, $dados);
        $matriz = $this->aplicabilidade->montar($fontes, [$linha], Modo::OFERTA);
        $aplicaveis = $matriz->fontesDe($linha);
        $faltando = [];
        foreach ($matriz->exclusoesDe($linha) as $chave => $exclusao) {
            if ($exclusao['motivo'] !== Matriz::FALTA_DADO) {
                $fora[] = ['fonte' => NomeFonte::de($chave), 'motivo' => (string) $exclusao['detalhe']];

                continue;
            }
            foreach ($exclusao['campos'] as $campo) {
                $faltando[$campo] ??= ['campo' => $campo, 'rotulo' => (string) config("advocacia.rotulos_campos.{$campo}", $campo), 'fontes' => []];
                $faltando[$campo]['fontes'][] = NomeFonte::de($chave);
            }
        }
        $faltando = array_values($faltando);
        $alvoTela = ['tipo' => $alvo['tipo'], 'id' => $alvo['id'], 'nome' => $alvo['nome'], 'tipo_pessoa' => $alvo['tipo_pessoa'],
            'documento' => Documento::formatar($alvo['documento']), 'novo' => $alvo['novo']];
        $prontas = array_values(array_filter($nomesFontes, fn ($f) => in_array($f['chave'], $aplicaveis, true)));
        $dadosTela = [];
        foreach ($dados as $campo => $valor) {
            $dadosTela[] = ['rotulo' => (string) config("advocacia.rotulos_campos.{$campo}", $campo), 'valor' => $valor];
        }
        $base = ['tipo' => 'cesta_consulta', 'alvo' => $alvoTela, 'fontes' => $prontas, 'fora' => $fora, 'dados' => $dadosTela];

        if ($faltando !== []) {
            return $base + ['estado' => 'falta_dado', 'faltando' => $faltando,
                'para_tela' => ['reenvio' => $reenvio],
                'observacao' => 'Nada foi consultado nem cobrado.',
                'orientacao' => 'Falta dado. Peça TODOS os campos de "faltando" em UMA mensagem, pelo rótulo, sem explicar o '
                    .'porquê de cada um. Quando a pessoa responder, chame preparar_consulta de novo com o mesmo alvo, as mesmas '
                    .'fontes e dados_json completo (o que já tinha + o que ela informou). Nunca invente nem deduza esses dados.'];
        }
        if ($aplicaveis === []) {
            return $base + ['estado' => 'nada_aplicavel',
                'observacao' => 'Nenhuma das fontes pedidas roda para este alvo. Nada foi consultado nem cobrado.',
                'orientacao' => 'Diga em uma frase o motivo (está em "fora") e sugira fonte que sirva ao tipo do alvo.'];
        }

        $sensivel = $this->catalogo->selecaoTemSensivel($aplicaveis);
        $bloqueio = $faixa === 3 && ! config('assistente.faixa3_ativa')
            ? 'Ato de cartório pelo chat ainda não está ligado nesta conta. Use a tela de Consultas para este pedido.' : null;
        $urlTela = '/app/consultas?fonte='.implode(',', $aplicaveis)
            .($alvo['novo'] ? '' : '&alvo='.$alvo['tipo'].':'.$alvo['id']);
        $saida = $base + ['estado' => 'pronta', 'faixa' => $faixa, 'sensivel' => $sensivel,
            'exige_finalidade' => $sensivel || ($alvo['novo'] && $alvo['tipo_pessoa'] === 'PF'),
            'finalidade_min' => (int) config('advocacia.sensivel.finalidade_min', 10),
            'url_tela' => $urlTela];
        if ($bloqueio !== null) {
            return $saida + ['bloqueio' => $bloqueio, 'observacao' => 'Nada foi consultado nem cobrado.',
                'orientacao' => 'Este ato não pode ser confirmado pelo chat agora; a tela mostra o botão para a tela de Consultas. Diga isso em uma frase.'];
        }

        $token = Str::random(48);
        $pedido = (string) Str::uuid();
        Cache::put($this->chave($dono, $conversa, $token), [
            'dono' => $dono->id, 'pedido' => $pedido, 'alvo' => $alvo, 'fontes' => $aplicaveis, 'dados' => $dados,
            'faixa' => $faixa, 'sensivel' => $sensivel, 'lote_id' => null, 'resposta' => null,
        ], now()->addMinutes(self::TTL_MINUTOS));
        // Índice pedido → token, com a mesma validade: o cartão repintado retoma por aqui (`retomavel`).
        Cache::put($this->chavePedido($dono, $pedido), ['conversa_id' => $conversa->id, 'token' => $token],
            now()->addMinutes(self::TTL_MINUTOS));

        return $saida + ['pedido' => $pedido, 'confirmacao' => $token,
            'expira_em' => now()->addMinutes(self::TTL_MINUTOS)->toIso8601String(),
            'observacao' => 'Nada foi consultado nem cobrado ainda. A consulta só sai com o seu clique em Confirmar.',
            'orientacao' => 'Pedido pronto: a tela mostra o cartão com o preço desta conta e o botão Confirmar. Responda em UMA '
                .'frase mandando conferir e confirmar. Não cite preço, não repita a lista e NUNCA diga que a consulta foi feita: '
                .'você não executou nada, só o clique da pessoa executa.'];
    }

    /** O preço que a tela de Consultas mostraria para este pedido. Não consome o token. */
    public function cotar(Request $request, User $dono, AssistenteConversa $conversa, string $token): array
    {
        $cesta = Cache::get($this->chave($dono, $conversa, $token));
        if (! is_array($cesta)) {
            return [409, ['message' => 'Este pedido expirou. Peça de novo para consultar.']];
        }

        return $this->cotarCesta($request, $cesta);
    }

    /**
     * O clique humano. Sob trava, na ordem: replay devolve o lote já aberto; ato de cartório exige o
     * aceite próprio; o teto diário da faixa é conferido contra o preço de AGORA; alvo novo é cadastrado
     * pela rota da tela; e a execução é o `executarFontes`, idempotente pelo `pedido` da cesta.
     *
     * @param  array{nome?: ?string, associacao?: ?string, finalidade?: ?string, aceite_cartorio?: bool, total_confirmado?: ?float}  $extras
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function confirmar(Request $request, User $dono, AssistenteConversa $conversa, string $token, array $extras): array
    {
        $chave = $this->chave($dono, $conversa, $token);

        return Cache::lock($chave.':lock', 120)->block(3, function () use ($chave, $request, $dono, $extras) {
            $cesta = Cache::get($chave);
            if (! is_array($cesta)) {
                return [409, ['message' => 'Este pedido expirou ou já foi encerrado. Peça de novo para consultar.']];
            }
            if ($cesta['lote_id'] !== null) {
                return [200, $cesta['resposta']];
            }
            if ($cesta['faixa'] >= 3 && ! ($extras['aceite_cartorio'] ?? false)) {
                return [422, ['message' => 'Marque a autorização do ato de cartório para confirmar.']];
            }

            [$status, $cotacao] = $this->cotarCesta($request, $cesta);
            if ($status !== 200) {
                return [$status, $cotacao];
            }
            $total = (float) ($cotacao['custo_total_reais'] ?? 0);
            if (isset($extras['total_confirmado']) && round($total * 100) !== round($extras['total_confirmado'] * 100)) {
                return [422, ['message' => 'O valor mudou. Confira a nova cotação antes de confirmar.']];
            }
            $politica = app(PoliticaUso::class);
            if ($total > 0) {
                try {
                    $politica->autorizarGasto($dono, $total, (int) $cesta['faixa']);
                } catch (UsoRecusado $e) {
                    return [$e->getStatusCode(), ['message' => $e->getMessage().' Este pedido continua disponível na tela de Consultas.']];
                }
            }

            $finalidade = trim((string) ($extras['finalidade'] ?? ''));
            if ($cesta['alvo']['novo']) {
                [$status, $criado] = $this->chamarTela($request, 'resolverAlvo', [
                    'documento' => $cesta['alvo']['documento'],
                    'nome' => trim((string) ($extras['nome'] ?? '')) ?: $cesta['alvo']['nome'],
                    'associacao' => in_array($extras['associacao'] ?? null, [VinculoParticipante::PROPRIA, VinculoParticipante::NOVO_CLIENTE], true)
                        ? $extras['associacao'] : VinculoParticipante::PROPRIA,
                    'finalidade' => $finalidade,
                ]);
                if ($status !== 200 || ! in_array($criado['status'] ?? '', ['criado', 'existente'], true)) {
                    return [$status === 200 ? 422 : $status, ['message' => (string) ($criado['error'] ?? 'Não foi possível cadastrar o alvo.')]];
                }
                $cesta['alvo'] = ['tipo' => (string) $criado['tipo'], 'id' => (int) $criado['id'], 'novo' => false] + $cesta['alvo'];
                // Cadastro feito: uma segunda tentativa (saldo, finalidade) não pode cadastrar de novo.
                Cache::put($chave, $cesta, now()->addMinutes(self::TTL_MINUTOS));
            }

            $alvo = $cesta['alvo'];
            [$status, $execucao] = $this->chamarTela($request, 'executarFontes', [
                $alvo['tipo'] === 'cliente' ? 'cliente_ids' : 'participante_ids' => [$alvo['id']],
                'fontes' => $cesta['fontes'],
                // `pedido_busca` liga a idempotência da própria tela: o mesmo pedido nunca debita duas vezes.
                'tab_id' => $cesta['pedido'], 'pedido_busca' => $cesta['pedido'],
                'total_confirmado' => isset($extras['total_confirmado']) ? $cotacao['total_lote_reais'] : null,
                'finalidade_sensivel' => $finalidade,
                'dados_pf' => [['tipo' => $alvo['tipo'], 'id' => $alvo['id']] + $cesta['dados']],
            ]);
            if ($status !== 200 || ! ($execucao['success'] ?? false)) {
                return [$status === 200 ? 422 : $status, ['message' => (string) ($execucao['error'] ?? 'Não foi possível iniciar a consulta.'),
                    'requer_finalidade' => (bool) ($execucao['requer_finalidade_sensivel'] ?? false),
                    'lote_id' => $execucao['consulta_lote_id'] ?? null]];
            }

            $cobrado = (float) ($execucao['valor_cobrado_reais'] ?? 0);
            if ($cobrado > 0) {
                $politica->registrarGasto($dono, $cobrado, (int) $cesta['faixa']);
            }
            $loteId = (int) $execucao['consulta_lote_id'];
            $resposta = ['lote_id' => $loteId, 'url' => '/app/consulta/lote/'.$loteId, 'pedido' => $cesta['pedido'],
                'valor_cobrado_reais' => $cobrado, 'novo_saldo_reais' => $execucao['novo_saldo_reais'] ?? null,
                'mensagem' => 'Consulta iniciada.'];
            $cesta['lote_id'] = $loteId;
            $cesta['resposta'] = $resposta;
            Cache::put($chave, $cesta, now()->addMinutes(self::TTL_MINUTOS));
            // Trilha: quem autorizou o quê, quando. O lote guarda o resto (fontes, valor, estorno).
            Log::info('Assistente IA: consulta confirmada', ['dono' => $dono->id, 'ator' => $request->user()?->id,
                'ip' => $request->ip(), 'lote' => $loteId, 'faixa' => $cesta['faixa'], 'fontes' => $cesta['fontes'],
                'valor' => $cobrado, 'pedido' => $cesta['pedido']]);

            return [200, $resposta];
        });
    }

    /**
     * Situação do lote aberto por um pedido do chat. `null` = o pedido nunca foi confirmado.
     *
     * Desde 20/11/2026 traz a LINHA DO TEMPO do cartão: o retrato por fonte da "rede oficial" da tela
     * do lote (`RedeOficialPresenter`), que lê o que o job GRAVOU por chave — nunca a posição na lista
     * do job, que não é `fontes_selecionadas`. Leitura local, R$ 0, nenhuma origem tocada.
     * `leitura`/`selo` só em fonte que respondeu (`VereditoFonte`, a mesma do e-mail de conclusão);
     * `pdf_url` só para comprovante ARQUIVADO. `agora` deixa o relógio da tela imune ao do aparelho.
     */
    public function situacao(User $dono, string $pedido): ?array
    {
        $lote = ConsultaLote::where('user_id', $dono->id)->where('tab_id', $pedido)->first();
        if ($lote === null) {
            return null;
        }
        $rede = app(\App\Services\Consultas\RedeOficialPresenter::class)->snapshot($lote);
        $alvo = $rede['alvos'][0] ?? null;
        // Prévia do resultado: os blocos da tela do lote, calculados UMA vez por leitura e só se alguém respondeu.
        $respondeuAlguma = collect((array) ($alvo['fontes'] ?? []))->contains(fn ($f) => ($f['estado'] ?? '') === 'recebida');
        $linha = $respondeuAlguma && ($alvo['resultado_id'] ?? null)
            ? $lote->resultados()->with(['participante', 'cliente'])->find($alvo['resultado_id']) : null;
        $blocos = $linha ? app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos($linha) : [];
        $fontes = [];
        foreach ((array) ($alvo['fontes'] ?? []) as $f) {
            if (($f['estado'] ?? '') === 'nao_aplicada') {
                continue;
            }
            $respondeu = ($f['estado'] ?? '') === 'recebida';
            $chave = (string) ($f['chave'] ?? '');
            $fontes[] = ['chave' => $chave, 'nome' => (string) ($f['nome'] ?? $chave), 'estado' => (string) ($f['estado'] ?? 'espera'),
                'label' => (string) ($f['label'] ?? ''), 'em' => $f['em'] ?? null, 'aviso' => (string) ($f['aviso'] ?? ''),
                'leitura' => $respondeu ? \App\Support\Mail\VereditoFonte::linha($chave, $f['veredito'] ?? null) : null,
                'selo' => $respondeu ? \App\Support\Mail\VereditoFonte::badge($chave, $f['veredito'] ?? null) : null,
                'pdf_url' => ($alvo['resultado_id'] ?? null) && ($f['documento'] ?? null)
                    ? route('app.consulta.comprovante', [$alvo['resultado_id'], $f['documento']], false) : null,
                'previa' => $respondeu ? $this->previaDaFonte($blocos, $chave, (string) ($f['executada'] ?? $chave)) : null,
                'espera' => in_array($f['estado'] ?? '', ['recebida', 'falha'], true) ? null : $this->esperaDaFonte($chave)];
        }

        $emAndamento = in_array($lote->status, [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO], true);
        [$refazer, $reconsultaDesconto] = $emAndamento ? [null, false] : $this->refazerFalhas($lote, $dono, $fontes);

        return ['lote_id' => $lote->id, 'status' => (string) $lote->status, 'url' => '/app/consulta/lote/'.$lote->id,
            'em_andamento' => $emAndamento,
            'refazer' => $refazer, 'reconsulta_desconto' => $reconsultaDesconto,
            'iniciado_em' => $rede['iniciado_em'] ?? null, 'encerrado_em' => $rede['encerrado_em'] ?? null,
            'agora' => now()->toIso8601String(),
            'alvo' => $alvo ? ['nome' => (string) $alvo['nome'], 'documento' => (string) $alvo['documento']] : null,
            'fontes' => $fontes];
    }

    /**
     * O que o cartão oferece quando uma fonte NÃO concluiu (lote #1155, 20/11/2026: CNDT falhou do nosso
     * lado e o chat não tinha saída nenhuma). Dois caminhos, os mesmos da tela do lote:
     *  - `refazer`: falha nossa já estornada (`TentarNovamenteLote`) — os argumentos do `preparar`, para o
     *    clique montar um PEDIDO NOVO que ainda passa pelo Confirmar. Nada é cobrado sem o clique;
     *  - `reconsulta_desconto`: falha que a reconsulta com desconto cobre — essa mora na tela do lote.
     *
     * @param  list<array<string, mixed>>  $fontes
     * @return array{0: ?array<string, mixed>, 1: bool}
     */
    private function refazerFalhas(ConsultaLote $lote, User $dono, array $fontes): array
    {
        if (! collect($fontes)->contains(fn (array $f) => $f['estado'] === 'falha')) {
            return [null, false];
        }
        $pendentes = app(\App\Services\Consultas\RetryConsultaService::class)->pendentesRetry($lote);
        $oferta = app(\App\Services\Consultas\TentarNovamenteLote::class)->oferta($lote, (int) $dono->id, $pendentes);
        $refazer = null;
        if ($oferta !== null && count($oferta['alvos']) === 1 && count($oferta['fontes']) <= self::FONTES_MAX) {
            $alvo = $oferta['alvos'][0];
            $refazer = ['alvo_tipo' => $alvo['tipo'], 'alvo_id' => $alvo['id'], 'fontes' => $oferta['fontes'],
                'dados' => $this->limparDados(array_diff_key($oferta['dados_pf'][0], ['tipo' => true, 'id' => true]))];
        }

        return [$refazer, ($pendentes['elegiveis'] ?? []) !== []];
    }

    /**
     * Recorte da resposta de UMA fonte para o cartão do chat: os blocos que a tela do lote mostra para ela
     * (mesmo filtro de `ConsultaController::respostaRede`), reduzidos a mensagem, 6 campos e o tamanho das
     * listas. O resto fica em "Ver resultado completo": o chat é prévia, não a tela inteira.
     *
     * @return array{mensagem: ?string, itens: list<array{label: string, valor: string}>, listas: list<array{titulo: string, total: int, amostra: list<string>}>}|null
     */
    private function previaDaFonte(array $blocos, string $chave, string $executada): ?array
    {
        $chaves = array_unique(array_merge([$chave, $executada],
            app(\App\Services\Consultas\FonteRegistry::class)->get($executada)?->fornece() ?? []));
        $seus = array_values(array_filter($blocos, fn ($b) => in_array($b['chave'] ?? '', $chaves, true)));
        if ($seus === []) {
            return null;
        }
        [$itens, $listas, $mensagem] = [[], [], null];
        foreach ($seus as $b) {
            $mensagem ??= trim((string) ($b['mensagem'] ?? '')) ?: null;
            foreach ((array) ($b['itens'] ?? []) as $item) {
                $valor = is_scalar($item['valor'] ?? null) ? trim((string) $item['valor']) : '';
                if ($valor !== '' && count($itens) < 6) {
                    $itens[] = ['label' => (string) ($item['label'] ?? ''), 'valor' => \Illuminate\Support\Str::limit($valor, 160)];
                }
            }
            foreach ((array) ($b['listas'] ?? []) as $l) {
                $linhas = array_values((array) ($l['linhas'] ?? []));
                $listas[] = ['titulo' => (string) ($l['titulo'] ?? ''), 'total' => count($linhas),
                    'amostra' => array_map(fn ($x) => \Illuminate\Support\Str::limit((string) $x, 140), array_slice($linhas, 0, 3))];
            }
        }

        return ['mensagem' => $mensagem, 'itens' => $itens, 'listas' => $listas];
    }

    /**
     * Fonte ASSÍNCRONA (duas etapas, entrega por e-mail): o aviso de espera é o MESMO da vitrine — a
     * especificidade de peso "entrega" do catálogo. O chat não inventa prazo; fonte síncrona devolve null.
     *
     * @return array{rotulo: string, texto: string}|null
     */
    private function esperaDaFonte(string $chave): ?array
    {
        $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get($chave);
        if ($fonte === null) {
            return null;
        }
        foreach (app(CatalogoFontesAvulsas::class)->especificidades($chave, $fonte) as $e) {
            if (($e['peso'] ?? null) === CatalogoFontesAvulsas::PESO_ENTREGA && trim((string) ($e['texto'] ?? '')) !== '') {
                return ['rotulo' => (string) ($e['rotulo'] ?? ''), 'texto' => (string) $e['texto']];
            }
        }

        return null;
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    private function cotarCesta(Request $request, array $cesta): array
    {
        $alvo = $cesta['alvo'];
        $linha = ['tipo_pessoa' => $alvo['tipo_pessoa'], 'documento' => $alvo['documento']] + $cesta['dados'];
        if (! $alvo['novo']) {
            $linha = ['tipo' => $alvo['tipo'], 'id' => $alvo['id']] + $linha;
        }
        [$status, $c] = $this->chamarTela($request, 'calcularCustoFontes', [
            'fontes' => $cesta['fontes'], 'quantidade' => 1, 'tab_id' => $cesta['pedido'],
            'tipos_pessoa' => [$alvo['tipo_pessoa']], 'dados_pf' => [$linha],
        ]);
        if ($status !== 200 || ! ($c['success'] ?? false)) {
            return [$status === 200 ? 422 : $status, ['message' => (string) ($c['error'] ?? 'Não foi possível calcular o preço agora.')]];
        }

        return [200, ['custo_total_reais' => (float) ($c['custo_total_reais'] ?? 0),
            'total_lote_reais' => (float) ($c['total_lote_reais'] ?? $c['custo_total_reais'] ?? 0),
            'preco_estimado' => (bool) ($c['preco_estimado'] ?? false),
            'na_cota' => (int) ($c['franquia_unidades'] ?? 0),
            'franquia_por_eixo' => $c['franquia_por_eixo'] ?? [],
            'saldo_disponivel_reais' => (float) ($c['saldo_disponivel_reais'] ?? 0),
            'saldo_suficiente' => (bool) ($c['saldo_suficiente'] ?? false),
            'fontes' => array_map(fn ($f) => ['nome' => $f['nome'], 'roda' => ($f['aplicaveis'] ?? 0) > 0,
                'detalhe' => $f['detalhes'][0] ?? null], (array) ($c['fontes_resumo'] ?? []))]];
    }

    /**
     * Chama o método da tela de Consultas com a identidade e a sessão da requisição real. O `Referer`
     * viaja junto: é dele que o lote tira a origem (`TelaOrigemConsulta` → "Assistente IA").
     *
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function chamarTela(Request $origem, string $metodo, array $payload): array
    {
        // Mesmo host da requisição real: a origem do lote só é lida de `Referer` do próprio host.
        $sub = Request::create($origem->getSchemeAndHttpHost().'/app/consulta/nova/fontes', 'POST', $payload);
        $sub->headers->set('Accept', 'application/json');
        $sub->headers->set('referer', (string) $origem->headers->get('referer', url('/app/assistente')));
        $sub->server->set('REMOTE_ADDR', $origem->ip());
        $sub->setUserResolver($origem->getUserResolver());
        if ($origem->hasSession()) {
            $sub->setLaravelSession($origem->session());
        }
        $sub->attributes->add($origem->attributes->all());
        try {
            $resposta = app(ConsultaController::class)->{$metodo}($sub);
        } catch (ValidationException $e) {
            return [422, ['success' => false, 'error' => (string) collect($e->errors())->flatten()->first()]];
        } catch (HttpException $e) {
            return [$e->getStatusCode(), ['success' => false, 'error' => $e->getMessage() ?: 'Pedido recusado.']];
        }

        return [$resposta->getStatusCode(), (array) $resposta->getData(true)];
    }

    /**
     * Alvo do acervo (por id, com dono conferido) ou documento digitado. Documento que já existe no
     * acervo vira o cadastro existente; o que não existe segue como `novo` e só nasce no clique.
     *
     * @return array{tipo: string, id: int, novo: bool, documento: string, tipo_pessoa: string, nome: string, uf: ?string, municipio: ?string, data_inicio_atividade: ?string}|null
     */
    private function resolverAlvo(array $in, User $dono): ?array
    {
        $tipo = (string) ($in['alvo_tipo'] ?? '');
        $id = (int) ($in['alvo_id'] ?? 0);
        $registro = null;
        if (in_array($tipo, ['participante', 'cliente'], true) && $id > 0) {
            $registro = ($tipo === 'cliente' ? Cliente::query() : Participante::query())
                ->where('user_id', $dono->id)->find($id);
            if ($registro === null) {
                throw ValidationException::withMessages(['alvo_id' => 'Alvo não encontrado no acervo desta conta. Use buscar_alvo ou informe o documento.']);
            }
        }
        $documento = Documento::normalizar((string) ($registro?->documento ?? $in['documento'] ?? ''));
        if ($registro === null && (string) $documento === '') {
            return null;
        }
        $tipoPessoa = match (strlen((string) $documento)) {
            11 => Cpf::valido($documento) ? 'PF' : null,
            14 => ! app(CnpjMascaradoResolver::class)->estaMascarado($documento) && Cnpj::valido($documento) ? 'PJ' : null,
            default => null,
        };
        if ($tipoPessoa === null) {
            throw ValidationException::withMessages(['documento' => 'O documento do alvo não é um CPF (11 dígitos) ou CNPJ (14) válido. Peça à pessoa para conferir.']);
        }
        if ($registro === null) {
            // O acervo tem documento gravado com e sem máscara: compara pelos caracteres úteis.
            $porDocumento = fn ($q) => $q->where('user_id', $dono->id)
                ->whereRaw("regexp_replace(documento, '[^0-9A-Za-z]', '', 'g') = ?", [$documento]);
            if ($registro = $porDocumento(Cliente::query())->first()) {
                $tipo = 'cliente';
            } elseif ($registro = $porDocumento(Participante::query())->first()) {
                $tipo = 'participante';
            }
        }
        if ($registro === null) {
            return ['tipo' => 'novo', 'id' => 0, 'novo' => true, 'documento' => $documento, 'tipo_pessoa' => $tipoPessoa,
                'nome' => trim((string) ($in['nome'] ?? '')), 'uf' => null, 'municipio' => null, 'data_inicio_atividade' => null];
        }
        $inicio = $registro->data_inicio_atividade ?? null;

        return ['tipo' => $tipo, 'id' => (int) $registro->id, 'novo' => false, 'documento' => $documento, 'tipo_pessoa' => $tipoPessoa,
            'nome' => trim((string) ($registro->razao_social ?: ($registro->nome ?? ''))),
            'uf' => trim((string) ($registro->uf ?? '')) ?: null, 'municipio' => trim((string) ($registro->municipio ?? '')) ?: null,
            'data_inicio_atividade' => $inicio instanceof \DateTimeInterface ? $inicio->format('Y-m-d') : (trim((string) $inicio) ?: null)];
    }

    /**
     * O alvo como a matriz de aplicabilidade o julga: cadastro, identidade PF já conhecida (perfil
     * durável por CPF, a mesma releitura do `executarFontes`) e, por cima, o que a pessoa informou.
     */
    private function alvoParaMatriz(array $alvo, array $dados): array
    {
        $pf = $alvo['tipo_pessoa'] === 'PF';
        $linha = ['tipo' => $alvo['novo'] ? 'preview' : $alvo['tipo'], 'id' => $alvo['id'], 'tipo_pessoa' => $alvo['tipo_pessoa'],
            'documento' => $alvo['documento'], 'cpf' => $pf ? $alvo['documento'] : null, 'cnpj' => $pf ? null : $alvo['documento'],
            'nome' => $alvo['nome'], 'razao_social' => $alvo['nome'], 'uf' => $alvo['uf'], 'municipio' => $alvo['municipio'],
            'data_inicio_atividade' => $alvo['data_inicio_atividade']];
        if ($pf) {
            $identidade = (array) ($this->perfilPf->identidadesConhecidas([$alvo['documento']])[$alvo['documento']]['dados_pf'] ?? []);
            foreach ($identidade as $campo => $valor) {
                // UF do perfil fica de fora: lá ela é escopo da consulta, não atributo da pessoa.
                if ($campo !== 'uf' && trim((string) ($linha[$campo] ?? '')) === '' && trim((string) $valor) !== '') {
                    $linha[$campo] = (string) $valor;
                }
            }
        }

        return $dados + $linha;
    }

    /**
     * Só campos que o catálogo conhece (`advocacia.rotulos_campos` + escopo territorial), como texto
     * curto. A validação fina de formato é a da tela, no cotar e no confirmar — nunca uma cópia aqui.
     *
     * @return array<string, string>
     */
    private function limparDados(array $dados): array
    {
        $permitidos = array_diff(array_unique([...array_keys((array) config('advocacia.rotulos_campos', [])),
            ...EscopoConsulta::TODOS, 'data_inicio_atividade']), ['documento_identidade_pf']);
        $limpos = [];
        foreach ($dados as $campo => $valor) {
            if (! is_string($campo) || ! in_array($campo, $permitidos, true) || ! is_scalar($valor)) {
                continue;
            }
            $valor = Str::limit(trim((string) $valor), 200, '');
            if ($valor === '') {
                continue;
            }
            $limpos[$campo] = match (true) {
                str_starts_with($campo, 'uf') || str_ends_with($campo, '_uf') => strtoupper($valor),
                $campo === 'placa' => strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $valor)),
                $campo === 'telefone' => (string) preg_replace('/\D+/', '', $valor),
                default => $valor,
            };
        }

        return $limpos;
    }

    /**
     * Pedido vivo e ainda sem clique: o token de volta para o cartão REPINTADO (recarga, conversa aberta
     * pela gaveta, voltar do navegador). O histórico não guarda o token (`HistoricoConversa::
     * registrarAssistente`), então sem isto qualquer repintura dentro da validade deixava o cartão sem
     * botão, "não foi confirmado" (20/11/2026). Só o ator da conversa, só conversa aberta, só o mesmo
     * nonce: reiniciar continua cancelando o pedido. `null` = nada a retomar.
     *
     * @return array{confirmacao: string, conversa_id: int}|null
     */
    public function retomavel(User $ator, User $dono, string $pedido): ?array
    {
        $indice = Cache::get($this->chavePedido($dono, $pedido));
        if (! is_array($indice)) {
            return null;
        }
        $conversa = AssistenteConversa::doAtor($ator->id)->whereNull('encerrada_em')
            ->where('user_id', $dono->id)->find((int) ($indice['conversa_id'] ?? 0));
        if ($conversa === null || ($conversa->nonce ?? '') === '') {
            return null;
        }
        $token = (string) ($indice['token'] ?? '');
        $cesta = Cache::get($this->chave($dono, $conversa, $token));
        if (! is_array($cesta) || $cesta['lote_id'] !== null || ($cesta['pedido'] ?? null) !== $pedido) {
            return null;
        }

        return ['confirmacao' => $token, 'conversa_id' => (int) $conversa->id];
    }

    private function chavePedido(User $dono, string $pedido): string
    {
        return 'assistente:cesta-pedido:'.$dono->id.':'.hash('sha256', $pedido);
    }

    /** Dono + conversa + nonce da conversa + token: reiniciar a conversa invalida os pedidos pendentes. */
    private function chave(User $dono, AssistenteConversa $conversa, string $token): string
    {
        if ($conversa->nonce === null || $conversa->nonce === '') {
            $conversa->forceFill(['nonce' => Str::random(32)])->save();
        }

        return 'assistente:cesta:'.$dono->id.':'.hash('sha256', $conversa->id.':'.$conversa->nonce.':'.$token);
    }
}
