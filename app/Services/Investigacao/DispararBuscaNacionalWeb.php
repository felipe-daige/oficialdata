<?php

namespace App\Services\Investigacao;

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Api\BuscaNacional\FatiasBuscaNacional;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoBuscaProcessualNacional;
use App\Services\Api\ResolvedorAlvoApi;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Matriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\Exceptions\SaldoInsuficiente;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Dispara a Busca Processual Nacional (produto próprio) pela SESSÃO — canvas e Consultas —, espelhando
 * {@see \App\Http\Controllers\Api\V1\BuscaProcessualNacionalController::iniciar()}: monta a matriz pela
 * {@see EspecificacaoBuscaProcessualNacional} e entrega ao {@see ExecutarLoteAvulsoService}, o único
 * caminho de débito, com o preço único ({@see \App\Support\Api\PrecoBuscaNacional}) e as fatias. NÃO
 * reimplementa cobrança/estorno/cota.
 *
 * 🔴 Gate `podeBuscaNacional()` sobre o ATOR: a tela que esconde não é a única defesa. `modo:'web'`
 * (não `api`) para o lote NÃO disparar o webhook de API. A amarração do lote à origem (nó da
 * investigação / cliente) é de quem chama — este serviço devolve o lote e fica agnóstico à superfície.
 */
class DispararBuscaNacionalWeb
{
    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly AplicabilidadeMatriz $matriz,
        private readonly ExecutarLoteAvulsoService $executor,
        private readonly ResolvedorAlvoApi $resolvedor,
    ) {}

    public function disparar(User $ator, Request $request, string $documento, string $tipoPessoa, ?int $clienteId, ?string $finalidade = null, ?string $origem = null): ConsultaLote
    {
        abort_unless($ator->podeBuscaNacional(), 403, 'Busca processual nacional indisponível para esta conta.');

        // Dado judicial de pessoa: a finalidade vale em toda porta, não só no formulário. CNPJ não pede.
        $finalidade = trim((string) $finalidade) ?: null;
        $min = (int) config('advocacia.sensivel.finalidade_min', 10);
        abort_if($tipoPessoa !== 'PJ' && mb_strlen((string) $finalidade) < $min, 422, "Informe o motivo da consulta (mínimo {$min} caracteres).");

        $dono = $ator->accountOwner();

        /** @var EspecificacaoBuscaProcessualNacional|null $spec */
        $spec = $this->catalogo->porSlug(EspecificacaoBuscaProcessualNacional::SLUG);
        abort_if($spec === null, 503, 'Busca processual nacional indisponível no momento.');

        $cliente = $this->resolvedor->clienteDoAlvo($dono, $clienteId);
        abort_if(
            $this->resolvedor->alvoExistente($dono, $documento) === null && $cliente === null,
            422,
            'Alvo sem cliente associado.'
        );

        $referencia = $this->resolvedor->resolverAlvo($dono, $documento, $tipoPessoa, null, $cliente);
        $alvo = $this->resolvedor->comNomeDoCadastro(
            $this->resolvedor->montarAlvo($request, $referencia, $documento, $tipoPessoa, $dono, $spec),
            $referencia['nome'] ?? null,
        );
        $alvo['documento_oficial'] = false;

        $matriz = $this->matriz->montar($spec->fontesPara($tipoPessoa, (int) $dono->id), [$alvo], Modo::EXECUCAO);
        $fontes = $matriz->fontesDe($alvo);
        abort_if($fontes === [], 422, 'Nenhum tribunal da busca nacional atende este documento agora. Nada foi cobrado.');

        // A trava cobre escolher a vez e criar o lote: dois pedidos juntos não pegam a mesma vaga.
        try {
            $execucao = Cache::lock('busca-nacional:fila-web', 60)->block(20, fn () => $this->executar($dono, $matriz, $request, $spec, $fontes, $finalidade, $origem));
        } catch (SaldoInsuficiente $e) {
            abort(402, $e->motivo ?? 'Saldo insuficiente. Esta busca custa R$ '.number_format($e->valorNecessario, 2, ',', '.')
                .' e você tem R$ '.number_format($e->saldoDisponivel, 2, ',', '.').'.');
        } catch (LockTimeoutException) {
            abort(503, 'Muitos pedidos ao mesmo tempo. Tente de novo em instantes. Nada foi cobrado.');
        }

        return $execucao['lote'];
    }

    /** @return array<string, mixed> */
    private function executar(User $dono, Matriz $matriz, Request $request, EspecificacaoBuscaProcessualNacional $spec, array $fontes, ?string $finalidade, ?string $origem): array
    {
        $anterior = $this->naFrente($dono);

        return $this->executor->executar($dono, $matriz, [
            'tab_id' => (string) Str::uuid(),
            'rotulo' => 'Busca processual nacional',
            'modo' => 'web',
            'api_slug' => $spec->slug(),
            'busca_nacional' => true,
            'total_confirmado' => $request->attributes->get('consulta_total_confirmado'),
            'fatias' => FatiasBuscaNacional::de($fontes),
            'fila' => (string) config('api.busca_nacional.fila', 'api-busca'),
            'aguarda_lote' => $anterior?->id,
            'posicao_fila' => $anterior === null ? 0 : (int) ($anterior->resultado_resumo['busca_nacional']['posicao_fila'] ?? 0) + 1,
            // Sensível: a finalidade da diligência (herdada do quadro) vai para a trilha LGPD do lote.
            'finalidade_sensivel' => $finalidade,
            // Origem da TELA (ex. 'investigacao'); quem chama amarra o `investigacao_id` depois.
            'origem' => $origem,
        ]);
    }

    /**
     * A busca que esta espera, ou null se começa já. Rodam `em_voo.global` por vez, somando todas as
     * contas (acima disso elas intercalam nos workers e estouram a janela do lote), e uma por conta.
     * Todas nascem e são cobradas agora; cada uma começa quando a da frente fecha
     * (`ProcessarConsultaJob::aguardaBuscaAnterior`). Cada fila é uma corrente de `aguarda_lote`.
     */
    private function naFrente(User $dono): ?ConsultaLote
    {
        $abertas = ConsultaLote::whereNotNull('resultado_resumo->busca_nacional')
            ->whereIn('status', [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO])
            ->orderBy('id')->get(['id', 'user_id', 'resultado_resumo'])->keyBy('id');
        $espera = $abertas->map(fn (ConsultaLote $l) => $l->resultado_resumo['busca_nacional']['aguarda_lote'] ?? null);

        // Quem já tem busca aberta entra no fim da corrente dela.
        if ($propria = $abertas->where('user_id', $dono->id)->keys()->last()) {
            while (($seguinte = $espera->search($propria)) !== false) {
                $propria = $seguinte;
            }

            return $abertas[$propria];
        }

        $pontas = $abertas->except($espera->filter()->all());
        if ($pontas->count() < max(1, (int) config('api.busca_nacional.em_voo.global', 2))) {
            return null;
        }

        // A corrente mais curta agora: o que já fechou na frente não conta.
        return $pontas->sortBy(function (ConsultaLote $l) use ($abertas, $espera) {
            for ($n = 0, $id = $l->id; $abertas->has($espera[$id] ?? 0); $id = $espera[$id]) {
                $n++;
            }

            return $n;
        })->first();
    }
}
