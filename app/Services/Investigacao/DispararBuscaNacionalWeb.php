<?php

namespace App\Services\Investigacao;

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Api\BuscaNacional\FatiasBuscaNacional;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoBuscaProcessualNacional;
use App\Services\Api\ResolvedorAlvoApi;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use Illuminate\Http\Request;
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

        // Uma busca de cada vez por conta: matriz e filiais juntas ocupariam os dois robôs da fila e
        // estourariam a janela do lote. Todas nascem e são cobradas agora; cada uma começa quando a
        // anterior fecha (`ProcessarConsultaJob::aguardaBuscaAnterior`).
        $anterior = ConsultaLote::where('user_id', $dono->id)
            ->whereNotNull('resultado_resumo->busca_nacional')
            ->whereIn('status', [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO])
            ->latest('id')->first(['id', 'resultado_resumo']);

        $execucao = $this->executor->executar($dono, $matriz, [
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

        return $execucao['lote'];
    }
}
