<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Api\BuscaNacional\FatiasBuscaNacional;
use App\Services\Api\BuscaNacional\ReaproveitamentoBuscaNacional;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoBuscaProcessualNacional;
use App\Services\Api\ResolvedorAlvoApi;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\Exceptions\CapGratuitoAtingido;
use App\Services\Consultas\Exceptions\SaldoInsuficiente;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Support\Api\RespostaApi;
use App\Support\Cnpj;
use App\Support\Cpf;
use App\Support\Documento;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * `POST /v1/consultas/busca-processual-nacional` — um CPF/CNPJ, todos os tribunais com prova de busca
 * por documento, numa chamada (Fase B do preço único, 11/11/2026).
 *
 * 🔴 Não executa nem debita por conta própria: monta o alvo pelo MESMO {@see ResolvedorAlvoApi} do
 * endpoint por fonte e entrega ao {@see ExecutarLoteAvulsoService}, o único caminho de débito, com
 * o preço da busca ({@see \App\Support\Api\PrecoBuscaNacional}) e a cadeia de fatias. A exceção é o
 * reaproveitamento de 24 h, que não roda robô e debita R$ 0,30 em {@see ReaproveitamentoBuscaNacional}.
 *
 * Responde `202` com protocolo; o resultado sai em `GET /v1/consultas/{protocolo}`.
 *
 * Spec: docs/plataforma/api/busca-processual-nacional.md §3.
 */
class BuscaProcessualNacionalController extends Controller
{
    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly AplicabilidadeMatriz $matriz,
        private readonly ExecutarLoteAvulsoService $executor,
        private readonly ResolvedorAlvoApi $resolvedor,
        private readonly ReaproveitamentoBuscaNacional $reaproveitamento,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var EspecificacaoBuscaProcessualNacional $spec */
        $spec = $this->catalogo->porSlug(EspecificacaoBuscaProcessualNacional::SLUG);
        /** @var Account $conta */
        $conta = Auth::guard('sanctum')->user();

        if ($spec === null || ! $this->catalogo->abertaPara($spec, $conta)) {
            return RespostaApi::erroTransporte(404, 'Consulta ainda não integrável.', [
                'A busca processual nacional está publicada no catálogo, mas ainda não tem endpoint de consulta.',
            ], $request);
        }

        /** @var User|null $dono */
        $dono = $conta->owner;
        if ($dono === null) {
            return RespostaApi::resultado6xx(601, 'Conta sem titular.', [
                'Esta conta não tem titular resolvível. Fale com o suporte.',
            ], $request);
        }

        $validado = $request->validate([
            'cpf_cnpj' => ['required', 'string', 'max:20'],
            'nome' => ['nullable', 'string', 'max:200'],
            'cliente_id' => ['nullable', 'integer'],
            'nova_busca' => ['sometimes', 'boolean'],
        ]);

        $documento = Documento::normalizar((string) $validado['cpf_cnpj']) ?? '';
        $tipoPessoa = strlen($documento) === 14 ? 'PJ' : 'PF';
        if (! ($tipoPessoa === 'PJ' ? Cnpj::valido($documento) : Cpf::valido($documento))) {
            return RespostaApi::erroTransporte(422, 'Documento inválido.', [
                'O `cpf_cnpj` precisa ser um CPF (11 dígitos) ou CNPJ (14 dígitos) válido.',
            ], $request);
        }

        // 🔴 Dois POSTs do mesmo documento ao mesmo tempo passariam juntos pelo "não há busca em
        // andamento" e cobrariam duas buscas. A trava é por conta E documento.
        try {
            return Cache::lock("api:busca-nacional:{$conta->id}:{$documento}", 120)
                ->block(5, fn () => $this->aceitar($request, $spec, $dono, $documento, $tipoPessoa, $validado));
        } catch (LockTimeoutException) {
            return RespostaApi::erroTransporte(429, 'Já existe uma busca deste documento sendo aceita.', [
                'Repita em alguns segundos, nada foi cobrado.',
            ], $request, ['Retry-After' => '5']);
        }
    }

    /** @param  array<string, mixed>  $validado */
    private function aceitar(Request $request, EspecificacaoBuscaProcessualNacional $spec, User $dono, string $documento, string $tipoPessoa, array $validado): JsonResponse
    {
        $existente = $this->resolvedor->alvoExistente($dono, $documento);
        $clienteId = $this->resolvedor->clienteDoAlvo($dono, $validado['cliente_id'] ?? null);
        if ($existente === null && $clienteId === null) {
            return RespostaApi::erroTransporte(422, 'Alvo sem cliente associado.', [
                'Esta conta ainda não tem empresa própria cadastrada, então informe `cliente_id`, é a quem o alvo consultado fica associado.',
            ], $request);
        }

        $referencia = $this->resolvedor->resolverAlvo($dono, $documento, $tipoPessoa, $validado['nome'] ?? null, $clienteId);
        $alvo = $this->resolvedor->comNomeDoCadastro(
            $this->resolvedor->montarAlvo($request, $referencia, $documento, $tipoPessoa, $dono, $spec),
            $referencia['nome'] ?? null,
        );
        // A busca não entrega documento (não há `/documento` neste produto): `documento_oficial`
        // no corpo faria cada tribunal arquivar PDF para ninguém ver.
        $alvo['documento_oficial'] = false;

        $matriz = $this->matriz->montar($spec->fontesPara($tipoPessoa, (int) $dono->id), [$alvo], Modo::EXECUCAO);
        $fontes = $matriz->fontesDe($alvo);
        if ($fontes === []) {
            return RespostaApi::resultado6xx(602, 'Nenhum tribunal se aplica ao documento informado.', [
                'Nenhum tribunal da busca nacional atende este documento agora. Nada foi cobrado.',
            ], $request);
        }

        // Reaproveitamento DEPOIS da matriz: só vale busca que cobriu os tribunais que rodariam agora.
        if (! (bool) ($validado['nova_busca'] ?? false)
            && ($recente = $this->reaproveitamento->recente($dono, $documento, $fontes)) !== null) {
            // Guardada com tribunal que falhou (20/11/2026): roda de novo SÓ esses, cobrando a parte
            // deles, e herda o resto — devolver a mesma falha por R$ 0,30 não serve a ninguém.
            $complemento = $this->reaproveitamento->emAndamento($recente) ? null
                : $this->reaproveitamento->complemento($recente, $fontes);
            if ($complemento === null) {
                return $this->reaproveitar($request, $dono, $recente, $documento, $tipoPessoa);
            }
            $matriz = $this->matriz->montar($complemento['falhas'], [$alvo], Modo::EXECUCAO);
            $fontes = $matriz->fontesDe($alvo);
            if ($fontes === []) {
                return $this->reaproveitar($request, $dono, $recente, $documento, $tipoPessoa);
            }
            $complemento['origem'] = (int) $recente->id;
        }

        // 🔴 Checar a carga e criar o lote numa trava SÓ: a trava de cima é por conta + documento, e
        // dois documentos ao mesmo tempo passavam juntos pelo "nenhuma em andamento" e furavam
        // `por_conta` e `global` (revisão de 11/11/2026).
        try {
            return Cache::lock('api:busca-nacional:carga', 120)
                ->block(5, fn () => $this->iniciar($request, $spec, $dono, $matriz, $fontes, $documento, $tipoPessoa, $complemento ?? null));
        } catch (LockTimeoutException) {
            return RespostaApi::erroTransporte(429, 'Outra busca nacional está sendo aceita agora.', [
                'Repita em alguns segundos, nada foi cobrado.',
            ], $request, ['Retry-After' => '5']);
        }
    }

    /** @param  list<string>  $fontes */
    /** @param  array{falhas: list<string>, herdadas: list<string>, preco: float, origem: int}|null  $complemento */
    private function iniciar(Request $request, EspecificacaoBuscaProcessualNacional $spec, User $dono, \App\Services\Consultas\Aplicabilidade\Matriz $matriz, array $fontes, string $documento, string $tipoPessoa, ?array $complemento = null): JsonResponse
    {
        if (($recusa = $this->recusaPorCarga($request, $dono)) !== null) {
            return $recusa;
        }

        try {
            $execucao = $this->executor->executar($dono, $matriz, [
                // UUID cru: `tab_id` é varchar(36) (ver `ExecutarConsultaController`).
                'tab_id' => (string) Str::uuid(),
                'rotulo' => 'Consulta por API · Busca processual nacional',
                'modo' => 'api',
                'api_slug' => $spec->slug(),
                'busca_nacional' => true,
                'fatias' => FatiasBuscaNacional::de($fontes),
                'fila' => (string) config('api.busca_nacional.fila', 'api-busca'),
            ] + ($complemento === null ? [] : [
                'preco_busca' => $complemento['preco'],
                'complementa' => $complemento['origem'],
                'herdadas' => $complemento['herdadas'],
            ]));
        } catch (SaldoInsuficiente $e) {
            return RespostaApi::erroTransporte(402, $e->motivo ?? 'Saldo insuficiente.', [
                'Faltou saldo para esta busca: são necessários R$ '.number_format($e->valorNecessario, 2, ',', '.')
                    .' e há R$ '.number_format($e->saldoDisponivel, 2, ',', '.').'.',
            ], $request);
        } catch (CapGratuitoAtingido $e) {
            return RespostaApi::erroTransporte(402, 'Limite de consultas gratuitas atingido.', [
                "Esta conta usou as {$e->cap['limite']} consultas grátis de hoje. Elas voltam amanhã; para continuar agora, assine um plano.",
            ], $request);
        } catch (\Throwable) {
            return RespostaApi::resultado6xx(601, 'Falha ao iniciar a busca.', [
                'Nada foi cobrado: o valor voltou para o seu saldo. Tente de novo.',
            ], $request);
        }

        return $this->aceite($request, $execucao['lote'], 'processando', $documento, $tipoPessoa, count($fontes),
            reaproveitado: false, billable: true, price: (float) $execucao['custo_total']);
    }

    private function reaproveitar(Request $request, User $dono, ConsultaLote $recente, string $documento, string $tipoPessoa): JsonResponse
    {
        $previstos = count((array) ($recente->resultado_resumo['busca_nacional']['fontes'] ?? []));

        // Ainda rodando: o MESMO protocolo, sem cobrar de novo — pagar R$ 0,30 por um resultado que
        // nem existe ainda, ou rodar duas buscas iguais em paralelo, seriam os dois piores desfechos.
        if ($this->reaproveitamento->emAndamento($recente)) {
            return $this->aceite($request, $recente, 'processando', $documento, $tipoPessoa, $previstos,
                reaproveitado: true, billable: false, price: 0.0);
        }

        try {
            $lote = $this->reaproveitamento->entregar($dono, $recente);
        } catch (SaldoInsuficiente $e) {
            return RespostaApi::erroTransporte(402, 'Saldo insuficiente.', [
                'Faltou saldo para devolver o resultado guardado: são necessários R$ '.number_format($e->valorNecessario, 2, ',', '.').'.',
            ], $request);
        }

        return $this->aceite($request, $lote, 'concluido', $documento, $tipoPessoa, $previstos,
            reaproveitado: true, billable: true, price: (float) $lote->creditos_cobrados);
    }

    private function aceite(Request $request, ConsultaLote $lote, string $estado, string $documento, string $tipoPessoa, int $previstos, bool $reaproveitado, bool $billable, float $price): JsonResponse
    {
        $intervalo = (int) config('api.busca_nacional.intervalo_consulta_segundos', 60);

        return RespostaApi::json(202, RespostaApi::envelope(
            code: 202,
            codeMessage: $estado === 'concluido' ? 'Resultado guardado disponível.' : 'Busca aceita e em execução.',
            data: [[
                'protocolo' => (string) $lote->id,
                'estado' => $estado,
                'consultar_em' => '/'.config('api.versao', 'v1').'/consultas/'.$lote->id,
                'intervalo_consulta_segundos' => $intervalo,
                'escada_polling_s' => [$intervalo, $intervalo, 120, 300],
                'alvo' => ['documento' => '***'.substr($documento, -4), 'tipo_pessoa' => $tipoPessoa],
                'tribunais_previstos' => $previstos,
                // Pesquisas ≠ tribunais (20/11/2026): o TJBA são seis pesquisas e um tribunal.
                'tribunais_distintos' => app(\App\Services\Api\BuscaNacional\ProjecaoBuscaNacional::class)
                    ->tribunaisDistintos((array) ($lote->resultado_resumo['busca_nacional']['fontes'] ?? [])),
                'reaproveitado' => $reaproveitado,
            ]],
            billable: $billable,
            price: $price,
            request: $request,
        ), $request);
    }

    /**
     * Teto PRÓPRIO de buscas em andamento (`api.busca_nacional.em_voo`): uma busca ocupa robô por
     * 10–15 min, então o teto geral da API (pensado em consultas de segundos) não a protege.
     */
    private function recusaPorCarga(Request $request, User $dono): ?JsonResponse
    {
        $cfg = (array) config('api.busca_nacional.em_voo', []);
        $retry = ['Retry-After' => (string) ((int) ($cfg['retry_after_s'] ?? 60))];
        $abertas = fn () => ConsultaLote::query()
            ->where('origem', ConsultaLote::ORIGEM_API)
            ->where('resultado_resumo->api_slug', EspecificacaoBuscaProcessualNacional::SLUG)
            ->whereIn('status', [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO])
            ->where('created_at', '>=', now()->subMinutes((int) config('api.busca_nacional.janela_lote_minutos', 90)));

        $porConta = (int) ($cfg['por_conta'] ?? 1);
        if ($porConta > 0 && ($daConta = $abertas()->where('user_id', $dono->id)->count()) >= $porConta) {
            return RespostaApi::erroTransporte(429, 'Limite de buscas nacionais simultâneas da conta.', [
                "Esta conta tem {$daConta} busca(s) nacional(is) em andamento, e o limite simultâneo é {$porConta}.",
                'Aguarde a atual concluir (acompanhe pelo protocolo), nada foi cobrado.',
            ], $request, $retry);
        }

        $global = (int) ($cfg['global'] ?? 3);
        if ($global > 0 && $abertas()->count() >= $global) {
            return RespostaApi::erroTransporte(429, 'Busca nacional com fila cheia no momento.', [
                'Há muitas buscas nacionais em andamento agora. Repita depois do intervalo em `Retry-After`, nada foi cobrado.',
            ], $request, $retry);
        }

        return null;
    }
}
