<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\Participante;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\Exceptions\CapGratuitoAtingido;
use App\Services\Consultas\Exceptions\SaldoInsuficiente;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Support\Api\CamposDeAlvo;
use App\Support\Api\RespostaApi;
use App\Support\Cnpj;
use App\Support\Cpf;
use App\Support\Documento;
use App\Support\PapelParticipante;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * `POST /v1/consultas/{slug}` — o endpoint que COBRA.
 *
 * 🔴 Ele não executa nada por conta própria: monta o alvo, roda a MESMA matriz de aplicabilidade da
 * tela e entrega ao {@see ExecutarLoteAvulsoService}, que é o único lugar onde a consulta à la
 * carte debita. Reimplementar o débito aqui seria um segundo caminho de dinheiro — e dois caminhos
 * de dinheiro divergem no primeiro estorno novo (foi o lote 339: R$ 27,04 cobrados por um caminho
 * que nenhum teste do motor olhava).
 *
 * Preço: **o mesmo da tela**, R$ 1,00 por consulta descendo com o tier do assinante até R$ 0,40
 * (`PrecoAvulsaInfosimplesResolver`, decidido em 2026-08-22). Fonte de repasse não entra nessa
 * escada — lá o preço é emolumento do cartório + margem do tier.
 *
 * A resposta é **`202` com protocolo** (§4.2): a consulta roda na fila, e segurar a conexão do
 * cliente até a origem responder é o que faz pedido órfão pago quando o PHP-FPM desiste.
 *
 * §1.3, §3 e §4 de docs/plataforma/api/padrao-de-implementacao.md.
 */
class ExecutarConsultaController extends Controller
{
    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly CatalogoFontesAvulsas $fontes,
        private readonly AplicabilidadeMatriz $matriz,
        private readonly ExecutarLoteAvulsoService $executor,
    ) {}

    public function __invoke(Request $request, string $slug): JsonResponse
    {
        if (! in_array($this->catalogo->porSlug($slug)?->chaveFonte(), ['pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao'], true)) {
            return $this->executar($request, $slug);
        }

        $conta = Auth::guard('sanctum')->user();

        try {
            return \Illuminate\Support\Facades\Cache::lock('api:consulta:conta:'.$conta->id, 120)
                ->block(5, fn () => $this->executar($request, $slug));
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            return RespostaApi::erroTransporte(429, 'Outra consulta está sendo aceita nesta conta. Tente novamente.', [], $request);
        }
    }

    private function executar(Request $request, string $slug): JsonResponse
    {
        $spec = $this->catalogo->porSlug($slug);
        $chaveFonte = $spec?->chaveFonte();

        if ($spec === null || $chaveFonte === null) {
            return RespostaApi::erroTransporte(404, 'Consulta não encontrada.', [
                "Não existe API publicada com o slug `{$slug}`.",
            ], $request);
        }

        // 🔴 Card publicado ≠ endpoint no ar. O catálogo é o roteador desta rota genérica, então
        // uma spec registrada só para o marketplace mostrar o card ligaria a COBRANÇA junto. Quem
        // ainda não tem endpoint responde 404 aqui, e o card diz "em construção" lá.
        // API em teste interno (`somenteAdmin`) também cai aqui fora de admin (2026-10-16).
        if (! app(\App\Services\Api\CatalogoApisProprias::class)->abertaPara($spec, Auth::guard('sanctum')->user())) {
            return RespostaApi::erroTransporte(404, 'Consulta ainda não integrável.', [
                "A API `{$slug}` está publicada no catálogo, mas ainda não tem endpoint de consulta.",
                'Acompanhe o estado dela em /app/apis — quando abrir, o contrato é o que já está documentado lá.',
            ], $request);
        }

        /** @var Account $conta */
        $conta = Auth::guard('sanctum')->user();
        /** @var User|null $dono */
        $dono = $conta->owner;

        if ($dono === null) {
            // Conta sem dono é defeito NOSSO, e pré-condição nossa é `fatal` — nunca
            // `erro_participante`, que é a única classe que não estorna.
            return RespostaApi::resultado6xx(601, 'Conta sem titular.', [
                'Esta conta não tem titular resolvível. Fale com o suporte.',
            ], $request);
        }

        // Teto de TRABALHO em andamento (§9 do padrão): antes de qualquer efeito — o alvo ainda não
        // nasceu no cadastro e nada foi cobrado.
        if (($recusa = $this->recusaPorCarga($request, $dono)) !== null) {
            return $recusa;
        }

        if ($chaveFonte === 'tjgo_projudi_processos') {
            $request->validate(['pagina' => ['sometimes', 'integer', 'min:1', 'max:40'],
                'status_processo' => ['nullable', 'in:arquivado']]);
        }

        $validado = $request->validate([
            'cpf_cnpj' => ['required', 'string', 'max:20'],
            'uf' => ['nullable', 'string', \App\Support\Uf::regra('UF da consulta')],
            'municipio' => ['nullable', 'string', 'max:80'],
            'nome' => ['nullable', 'string', 'max:200'],
            // LGPD (F5 do alvo avulso): criar cadastro de PF exige finalidade declarada. Só é
            // exigida quando o alvo AINDA NÃO existe — repetir a exigência para quem já está no
            // cadastro seria pedir declaração para um dado que já foi declarado.
            'finalidade' => ['nullable', 'string', 'max:2000'],
            // A quem o alvo fica associado. Omitido, vale a empresa própria da conta — a mesma
            // regra da tela (`VinculoParticipante::donoPadrao`): participante nunca nasce órfão.
            'cliente_id' => ['nullable', 'integer'],
        ]);

        $documento = Documento::normalizar((string) $validado['cpf_cnpj']) ?? '';
        $tipoPessoa = strlen($documento) === 14 ? 'PJ' : 'PF';
        $valido = $tipoPessoa === 'PJ' ? Cnpj::valido($documento) : Cpf::valido($documento);

        if (! $valido) {
            return RespostaApi::erroTransporte(422, 'Documento inválido.', [
                'O `cpf_cnpj` precisa ser um CPF (11 dígitos) ou CNPJ (14 dígitos) válido.',
            ], $request);
        }

        $finalidade = trim((string) ($validado['finalidade'] ?? ''));
        $existente = $this->alvoExistente($dono, $documento);
        $jaCadastrado = $existente !== null;

        // Nome de PESSOA exigido pela origem (`obrigatorio_pf` no parâmetro `nome` da spec). Recusa
        // AQUI, antes de cobrar: depois, o pedido morria no `422` da origem com estorno e ficava
        // parado (lotes 904/905). Nome já conhecido no cadastro da conta vale.
        $nomeParam = collect($spec?->parametros() ?? [])->firstWhere('nome', 'nome');
        $nomeConhecido = trim((string) ($validado['nome'] ?? '')) ?: trim((string) ($existente['nome'] ?? ''));
        if ($tipoPessoa === 'PF' && ($nomeParam['obrigatorio_pf'] ?? false) === true && $nomeConhecido === '') {
            return RespostaApi::erroTransporte(422, 'Nome obrigatório para CPF.', [
                "A consulta `{$slug}` exige o `nome` da pessoa pesquisada quando o documento é um CPF: a origem não aceita o pedido sem ele.",
                'Para CNPJ o nome é opcional — usamos a razão social da Receita Federal.',
            ], $request);
        }

        if ($tipoPessoa === 'PF' && ! $jaCadastrado && mb_strlen($finalidade) < 10) {
            return RespostaApi::erroTransporte(422, 'Finalidade obrigatória.', [
                'Cadastrar uma pessoa física exige `finalidade` declarada (mínimo 10 caracteres).',
                'A base legal é do sistema; a finalidade é sua, e fica na trilha de auditoria.',
            ], $request);
        }

        // 🔴 Fonte sensível (LGPD art. 11) exige finalidade A CADA consulta, e não só ao cadastrar o
        // alvo — é a mesma regra da tela (`advocacia.fontes_sensiveis`), que pede declaração por
        // consulta e grava trilha. Até 2026-08-28 o escopo destas fontes simplesmente não era
        // emissível; a decisão de vender por API moveu o controle para cá, onde ele é verificável.
        // Um cabeçalho `Bearer` não declara finalidade nenhuma: por isso o campo é obrigatório.
        if (in_array($chaveFonte, $this->fontes->chavesSensiveis(), true) && mb_strlen($finalidade) < 10) {
            return RespostaApi::erroTransporte(422, 'Finalidade obrigatória.', [
                "A consulta `{$slug}` devolve dado pessoal sensível de terceiro e exige `finalidade` declarada (mínimo 10 caracteres) em toda chamada.",
                'A base legal é do sistema; a finalidade é sua, e fica na trilha de auditoria junto com o token que pediu.',
            ], $request);
        }

        // 🔴 Segunda porta da liberação POR CONTA (`App\Support\FonteSensivel`). A primeira é o
        // catálogo, e ela não cobre este caminho: o escopo sensível É emissível de propósito
        // (`EscoposApi::emissiveis()`), então um `Bearer` válido chegaria ao motor sem passar por
        // `chavesDisponiveis()`. Recusa ANTES de resolver o alvo, que é o primeiro efeito — o
        // participante nasceria gravado numa consulta que não podia acontecer.
        //
        // Lê o DONO da conta do token, não um ator: em rota de API não há pessoa na requisição.
        if (! \App\Support\FonteSensivel::liberadaPara($dono, (string) $chaveFonte)) {
            return RespostaApi::erroTransporte(403, 'Fonte não liberada para esta conta.', [
                "A consulta `{$slug}` devolve dado pessoal de terceiro e é habilitada conta a conta pela nossa operação.",
                'Fale com o suporte para entrar na fila — a assinatura e o escopo do token já estão em dia.',
            ], $request);
        }

        $clienteId = $this->clienteDoAlvo($dono, $validado['cliente_id'] ?? null);

        if (! $jaCadastrado && $clienteId === null) {
            // `participantes.cliente_id` é NOT NULL: o alvo pertence a alguém desde o primeiro dia,
            // e é isso que impede o cadastro de virar um monte de documento sem dono. Na tela quem
            // preenche esse campo sozinho é a empresa própria, criada por middleware do `web` —
            // que não roda aqui. Sem ela, o cliente precisa dizer a quem o alvo pertence.
            return RespostaApi::erroTransporte(422, 'Alvo sem cliente associado.', [
                'Esta conta ainda não tem empresa própria cadastrada, então informe `cliente_id` — é a quem o alvo consultado fica associado.',
            ], $request);
        }

        $referencia = $this->resolverAlvo($dono, $documento, $tipoPessoa, $validado['nome'] ?? null, $finalidade, $clienteId);
        $alvo = $this->montarAlvo($request, $referencia, $documento, $tipoPessoa, $dono, $spec);

        // Passos 3 e 4 da §1.3: a fonte roda neste alvo? `Modo::EXECUCAO` porque o dinheiro sai
        // agora — é o modo que cota preço real e enxerga pedido vigente na origem.
        $matriz = $this->matriz->montar([$chaveFonte], [$alvo], Modo::EXECUCAO);

        if (! in_array($chaveFonte, $matriz->fontesDe($alvo), true)) {
            $exclusao = $matriz->exclusoesDe($alvo)[$chaveFonte] ?? [];

            // 🔴 `602` (fatal permanente) e **sem cobrar**: a célula não rodou, então não há o que
            // faturar. `errors[]` nomeia o campo que falta — sem isso, diagnosticar exigiria uma
            // consulta paga.
            return RespostaApi::resultado6xx(
                602,
                (string) ($exclusao['detalhe'] ?? 'Esta consulta não se aplica ao alvo informado.'),
                array_merge(
                    [(string) ($exclusao['detalhe'] ?? 'Consulta inaplicável ao alvo.')],
                    array_map(fn ($c) => "Campo obrigatório ausente: `{$c}`.", (array) ($exclusao['campos'] ?? [])),
                ),
                $request,
            );
        }

        try {
            $execucao = $this->executor->executar($dono, $matriz, [
                // A API não tem aba de navegador. O `tab_id` continua sendo a chave do progresso
                // no cache (contrato do SSE), então cada chamada recebe o seu — nunca um fixo, que
                // faria duas integrações escreverem no mesmo canal.
                //
                // 🔴 UUID cru, sem prefixo: a coluna é `varchar(36)`, exatamente o tamanho de um
                // UUID. Um `api-` na frente estoura em 4 caracteres e derruba a chamada inteira no
                // INSERT do lote — depois de o saldo já ter sido debitado.
                'tab_id' => (string) Str::uuid(),
                'rotulo' => "Consulta por API · {$spec->nome()}",
                'modo' => 'api',
            ]);
        } catch (SaldoInsuficiente $e) {
            // `402` é transporte: o pedido está correto e o cliente é que precisa recarregar.
            return RespostaApi::erroTransporte(402, 'Saldo insuficiente.', [
                'Faltou saldo para esta consulta: são necessários R$ '.number_format($e->valorNecessario, 2, ',', '.')
                    .' e há R$ '.number_format($e->saldoDisponivel, 2, ',', '.').'.',
            ], $request);
        } catch (CapGratuitoAtingido $e) {
            return RespostaApi::erroTransporte(402, 'Limite de consultas gratuitas atingido.', [
                "Esta conta atingiu o limite de {$e->cap['limite']} consultas gratuitas. Adicione saldo para continuar.",
            ], $request);
        } catch (\Throwable) {
            // O serviço já estornou o que tiver sido debitado e marcou o lote como erro.
            return RespostaApi::resultado6xx(601, 'Falha ao iniciar a consulta.', [
                'Nada foi cobrado: o valor voltou para o seu saldo. Tente de novo.',
            ], $request);
        }

        $lote = $execucao['lote'];
        $limites = $spec->limites();
        $intervalo = $limites['intervalo_consulta_segundos'] ?? $limites['latencia_p50_s'] ?? 30;

        return RespostaApi::json(202, RespostaApi::envelope(
            code: 202,
            codeMessage: 'Consulta aceita e em execução.',
            data: [[
                'protocolo' => (string) $lote->id,
                'estado' => 'processando',
                'consultar_em' => '/'.config('api.versao', 'v1').'/consultas/'.$lote->id,
                // A fonte pode orientar uma checagem curta sem alterar a latência medida.
                'intervalo_consulta_segundos' => $intervalo,
                'escada_polling_s' => isset($limites['intervalo_consulta_segundos'])
                    ? [$intervalo, $intervalo, 30, 60]
                    : [$intervalo, 30, 60, 120],
                'alvo' => ['documento' => '***'.substr($documento, -4), 'tipo_pessoa' => $tipoPessoa],
            ]],
            // 🔴 `true` já aqui: o saldo do cliente cai na ACEITAÇÃO, como na tela. Declarar
            // `false` agora e `true` depois faria o cliente somar a mesma consulta duas vezes.
            // Falha estornável devolve o valor, e a devolução aparece no extrato.
            billable: true,
            price: (float) $execucao['custo_total'],
            request: $request,
        ), $request);
    }

    /**
     * Teto de consultas EM ANDAMENTO pela API (`api.em_voo`), por conta e somando todas.
     *
     * 🔴 O rate limit conta requisições; isto conta TRABALHO. Cada consulta aceita vira job na fila
     * `api` e, nas de cartório e tribunal, pedido no robô que a tela também usa (~50/hora por conta
     * ONR). Sem teto, um lote de 300 alvos põe horas de robô na frente do advogado que clicou
     * depois — o integrador derrubaria a experiência de quem nem usa a API.
     *
     * `429` com `Retry-After`, sem cobrar e sem criar alvo; a recusa não fica gravada na
     * `Idempotency-Key` ({@see \App\Http\Middleware\Api\ExigeIdempotencia}), então repetir com a
     * mesma chave depois que liberar executa. Lote mais velho que `janela_minutos` não conta:
     * travado não pode prender a conta para sempre.
     */
    private function recusaPorCarga(Request $request, User $dono): ?JsonResponse
    {
        $cfg = (array) config('api.em_voo', []);
        $retry = ['Retry-After' => (string) ((int) ($cfg['retry_after_s'] ?? 30))];
        $abertos = fn () => ConsultaLote::query()
            ->where('origem', ConsultaLote::ORIGEM_API)
            ->whereIn('status', [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO])
            ->where('created_at', '>=', now()->subMinutes((int) ($cfg['janela_minutos'] ?? 120)));

        $porConta = (int) ($cfg['por_conta'] ?? 5);
        if ($porConta > 0 && ($daConta = $abertos()->where('user_id', $dono->id)->count()) >= $porConta) {
            return RespostaApi::erroTransporte(429, 'Limite de consultas simultâneas da conta.', [
                "Esta conta tem {$daConta} consultas em andamento pela API, e o limite simultâneo é {$porConta}.",
                'Aguarde uma concluir (acompanhe pelo protocolo) e tente novamente — nada foi cobrado. Se enviou um identificador opcional, preserve-o.',
            ], $request, $retry);
        }

        $global = (int) ($cfg['global'] ?? 15);
        if ($global > 0 && $abertos()->count() >= $global) {
            return RespostaApi::erroTransporte(429, 'API com fila cheia no momento.', [
                'Há muitas consultas em andamento pela API agora. Repita depois do intervalo em `Retry-After` com a mesma `Idempotency-Key` — nada foi cobrado.',
            ], $request, $retry);
        }

        return null;
    }

    /**
     * A quem o alvo novo fica associado: o `cliente_id` informado (conferido contra a conta) ou a
     * empresa própria. `null` significa que não há a quem associar — e aí o cadastro não nasce.
     */
    private function clienteDoAlvo(User $dono, ?int $informado): ?int
    {
        if ($informado !== null) {
            // Conferir a posse é obrigatório: `cliente_id` vem do cliente, e sem esta linha uma
            // conta associaria o próprio alvo ao cliente de outra.
            return Cliente::where('user_id', $dono->id)->where('id', $informado)->exists() ? $informado : null;
        }

        return \App\Support\VinculoParticipante::donoPadrao($dono);
    }

    /** Participante ou Cliente já cadastrado com este documento — no mesmo usuário é um OU outro. */
    private function alvoExistente(User $user, string $documento): ?array
    {
        $cliente = Cliente::where('user_id', $user->id)->where('documento', $documento)->first();
        if ($cliente !== null) {
            return ['tipo' => 'cliente', 'id' => (int) $cliente->id, 'nome' => $cliente->nome ?? $cliente->razao_social];
        }

        $participante = Participante::where('user_id', $user->id)->where('documento', $documento)->first();

        return $participante === null
            ? null
            : ['tipo' => 'participante', 'id' => (int) $participante->id, 'nome' => $participante->razao_social];
    }

    /**
     * O alvo do lote precisa existir no cadastro: é ele que o motor consulta e onde o resultado é
     * persistido. Documento novo vira `Participante` — nunca `Cliente`, que é uma promoção
     * deliberada e não pode acontecer por causa de uma chamada de API.
     *
     * @return array{tipo: string, id: int, nome: ?string}
     */
    private function resolverAlvo(User $user, string $documento, string $tipoPessoa, ?string $nome, string $finalidade, ?int $clienteId): array
    {
        $existente = $this->alvoExistente($user, $documento);
        if ($existente !== null) {
            return $existente;
        }

        $nome = trim((string) $nome) ?: null;

        $ref = ['fonte' => 'api_publica', 'criado_em' => now()->toIso8601String()];
        if ($tipoPessoa === 'PF' && $finalidade !== '') {
            $ref['lgpd'] = [
                'finalidade' => $finalidade,
                'base_legal' => config('advocacia.sensivel.base_legal'),
                'declarado_em' => now()->toIso8601String(),
            ];
        }

        $participante = Participante::create([
            'user_id' => $user->id,
            'cliente_id' => $clienteId,
            'documento' => $documento,
            'tipo_documento' => $tipoPessoa,
            'razao_social' => $nome,
            'origem_tipo' => 'MANUAL',
            'origem_ref' => $ref,
            'papel' => PapelParticipante::PADRAO,
        ]);

        return ['tipo' => 'participante', 'id' => (int) $participante->id, 'nome' => $nome];
    }

    /**
     * Alvo no formato que a matriz e o motor já entendem — o mesmo de
     * `ConsultaController::contextoDePreco` mais a identidade do cadastro.
     *
     * @param  array{tipo: string, id: int, nome: ?string}  $referencia
     * @return array<string, mixed>
     */
    private function montarAlvo(Request $request, array $referencia, string $documento, string $tipoPessoa, User $dono, ?EspecificacaoApi $spec = null): array
    {
        $alvo = [
            'tipo' => $referencia['tipo'],
            'id' => $referencia['id'],
            'documento' => $documento,
            'tipo_pessoa' => $tipoPessoa,
            'razao_social' => $referencia['nome'],
            'nome' => $referencia['nome'],
        ];

        // Os campos de endereçamento vêm do {@see CamposDeAlvo}, que é a MESMA lista que o
        // orçamento usa. Enquanto cada controller montava a sua, o `imovel_finalidade` das duas do
        // RI Digital chegava ao executar e sumia no orçar — e orçar num formato próprio é orçar
        // outra coisa.
        // 🔴 As chaves decididas pelo SERVIDOR entram DEPOIS do payload, nunca antes. `array_merge`
        // deixa o segundo vencer, e `canal`/`user_id` decidem QUANTO se cobra e de QUEM: se um dia
        // uma spec publicar um parâmetro com um desses nomes, o cliente escolheria a própria margem
        // (ou o próprio pagador) mandando um campo. Nenhuma publica hoje — e é justamente por isso
        // que a ordem tem de ser esta, antes de alguém publicar sem perceber.
        return array_merge($alvo, CamposDeAlvo::daRequisicao($request, $spec), [
            // Quem paga, para o eixo de tier da margem.
            'user_id' => (int) $dono->id,
            // 🔴 A venda pela API paga a margem do CANAL (`config('api.margem_onr_pct')`), não a do
            // tier — quem integra é revendedor e precisa de margem própria em cima da nossa. Tem de
            // estar nos DOIS controllers: orçamento que não bate com a fatura é pior que não orçar.
            'canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API,
            '_preco_onr' => [$spec->chaveFonte() => \App\Support\Consultas\PrecoOnr::condicao($spec->chaveFonte(), [
                'user_id' => (int) $dono->id,
                'canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API,
            ])],
        ]);
    }
}
