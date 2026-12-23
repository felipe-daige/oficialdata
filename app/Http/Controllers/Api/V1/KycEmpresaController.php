<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoKycEmpresa;
use App\Services\Api\ResolvedorAlvoApi;
use App\Services\Api\VagaApiConta;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Matriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\Exceptions\SaldoInsuficiente;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Services\Consultas\FonteRegistry;
use App\Support\Api\RespostaApi;
use App\Support\Cnpj;
use App\Support\Consultas\ExigeDeposito;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Documento;
use App\Support\Kyc\ComposicaoKycEmpresa;
use App\Support\Kyc\PrecoKyc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * `POST /v1/consultas/kyc-empresa` (e `/v1/orcamento/kyc-empresa`): um CNPJ, as partes do KYC numa chamada.
 *
 * Não debita por conta própria: entrega o alvo ao {@see ExecutarLoteAvulsoService}, que cota pelo
 * `PrecoKyc` e rateia por fonte. Responde `202`; o resultado sai em `GET /v1/consultas/{protocolo}`.
 *
 * Spec: docs/plataforma/api/kyc-empresa.md.
 */
class KycEmpresaController extends Controller
{
    /** Finalidade gravada na trilha quando o lote consulta o bureau (fonte sensível). */
    private const FINALIDADE = 'KYC de cliente (prevenção à lavagem de dinheiro)';

    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly FonteRegistry $registry,
        private readonly AplicabilidadeMatriz $matriz,
        private readonly ExecutarLoteAvulsoService $executor,
        private readonly ResolvedorAlvoApi $resolvedor,
        private readonly VagaApiConta $vagas,
        private readonly PrecoKyc $preco,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var EspecificacaoKycEmpresa $spec */
        $spec = $this->catalogo->porSlug(EspecificacaoKycEmpresa::SLUG);
        /** @var Account $conta */
        $conta = Auth::guard('sanctum')->user();

        if ($spec === null || ! $this->catalogo->abertaPara($spec, $conta)) {
            return RespostaApi::erroTransporte(404, 'Consulta ainda não integrável.', [
                'O KYC de empresa ainda não tem endpoint de consulta aberto.',
            ], $request);
        }

        /** @var User|null $dono */
        $dono = $conta->owner;
        if ($dono === null) {
            return RespostaApi::resultado6xx(601, 'Conta sem titular.', [
                'Esta conta não tem titular resolvível. Fale com o suporte.',
            ], $request);
        }

        $pedido = $this->lerPedido($request);
        if ($pedido instanceof JsonResponse) {
            return $pedido;
        }
        ['documento' => $documento, 'partes' => $partes, 'cliente_id' => $clienteIdPedido] = $pedido;

        // Recusa na porta: sem isto a parte de cobranças sairia calada do lote.
        $bureau = in_array('cobrancas', $partes, true);
        if ($bureau && ExigeDeposito::bloqueada('quod_restritivo_acoes', (int) $dono->id)) {
            return RespostaApi::erroTransporte(402, ExigeDeposito::MOTIVO, [
                'A parte `cobrancas` só abre depois do primeiro depósito. Deposite ou peça sem ela em `blocos`.',
            ], $request);
        }

        $clienteId = $this->resolvedor->clienteDoAlvo($dono, $clienteIdPedido);
        if ($this->resolvedor->alvoExistente($dono, $documento) === null && $clienteId === null) {
            return RespostaApi::erroTransporte(422, 'Alvo sem cliente associado.', [
                'Esta conta ainda não tem empresa própria cadastrada, então informe `cliente_id`, é a quem o alvo consultado fica associado.',
            ], $request);
        }

        $referencia = $this->resolvedor->resolverAlvo($dono, $documento, 'PJ', null, $clienteId);
        $alvo = $this->resolvedor->comNomeDoCadastro(
            // Sem a spec: `blocos` é do pedido, não campo do alvo.
            $this->resolvedor->montarAlvo($request, $referencia, $documento, 'PJ', $dono),
            $referencia['nome'] ?? null,
        );
        // Não há `/documento` neste produto: ninguém veria o PDF arquivado.
        $alvo['documento_oficial'] = false;

        $matriz = $this->matrizNoAr($partes, $alvo);
        if (array_diff($matriz->fontesDe($alvo), ['cadastro']) === []) {
            return RespostaApi::resultado6xx(602, 'Nenhuma parte do KYC está disponível agora.', [
                'As origens pedidas estão fora do ar. Nada foi cobrado.',
            ], $request);
        }

        try {
            $execucao = $this->executor->executar($dono, $matriz, [
                // UUID cru: `tab_id` é varchar(36) (ver `ExecutarConsultaController`).
                'tab_id' => (string) Str::uuid(),
                'rotulo' => 'Consulta por API · KYC de empresa',
                'modo' => 'api',
                'api_slug' => $spec->slug(),
                'kyc' => ['partes' => $partes],
                'finalidade_sensivel' => $bureau ? self::FINALIDADE : null,
                'fila' => (string) config('api.kyc_empresa.fila', 'api'),
                'espera_vaga_api' => $this->vagas->posicaoParaNovo($dono),
            ]);
        } catch (SaldoInsuficiente $e) {
            return RespostaApi::erroTransporte(402, $e->motivo ?? 'Saldo insuficiente.', [
                'Faltou saldo para este KYC: são necessários R$ '.number_format($e->valorNecessario, 2, ',', '.')
                    .' e há R$ '.number_format($e->saldoDisponivel, 2, ',', '.').'.',
            ], $request);
        } catch (\Throwable) {
            return RespostaApi::resultado6xx(601, 'Falha ao iniciar o KYC.', [
                'Nada foi cobrado: o valor voltou para o seu saldo. Tente de novo.',
            ], $request);
        }

        $lote = $execucao['lote'];
        $intervalo = (int) $spec->limites()['intervalo_consulta_segundos'];

        return RespostaApi::json(202, RespostaApi::envelope(
            code: 202,
            codeMessage: 'KYC aceito e em execução.',
            data: [[
                'protocolo' => (string) $lote->id,
                'estado' => 'processando',
                'consultar_em' => '/'.config('api.versao', 'v1').'/consultas/'.$lote->id,
                'intervalo_consulta_segundos' => $intervalo,
                'alvo' => ['documento' => '***'.substr($documento, -4), 'tipo_pessoa' => 'PJ'],
                'partes' => $partes,
            ]],
            billable: true,
            price: (float) $execucao['custo_total'],
            request: $request,
        ), $request);
    }

    /**
     * `POST /v1/orcamento/kyc-empresa`: o mesmo preço e a mesma matriz do aceite, sem executar.
     */
    public function orcamento(Request $request): JsonResponse
    {
        $spec = $this->catalogo->porSlug(EspecificacaoKycEmpresa::SLUG);
        /** @var Account $conta */
        $conta = Auth::guard('sanctum')->user();

        if ($spec === null || ! $this->catalogo->abertaPara($spec, $conta)) {
            return RespostaApi::erroTransporte(404, 'Consulta ainda não integrável.', [
                'O KYC de empresa ainda não tem endpoint de consulta aberto.',
            ], $request);
        }

        $pedido = $this->lerPedido($request);
        if ($pedido instanceof JsonResponse) {
            return $pedido;
        }
        ['documento' => $documento, 'partes' => $partes] = $pedido;

        $alvo = ['tipo' => 'orcamento', 'id' => 0, 'documento' => $documento, 'tipo_pessoa' => 'PJ',
            'user_id' => (int) $conta->owner_user_id, 'canal' => MargemOnrResolver::CANAL_API];
        $fontes = $this->matrizNoAr($partes, $alvo)->fontesDe($alvo);
        $disponivel = array_diff($fontes, ['cadastro']) !== [];
        $porFonte = $this->preco->precosPorFonte($conta, $partes, $this->preco->cotar($conta, $partes));

        return RespostaApi::sucessoSemCobranca([[
            'alvo' => ['documento' => '***'.substr($documento, -4), 'tipo_pessoa' => 'PJ'],
            'partes' => $partes,
            'disponivel' => $disponivel,
            'preco' => [
                'total' => $disponivel ? round(array_sum(array_intersect_key($porFonte, array_flip($fontes))), 2) : null,
                'moeda' => 'BRL',
            ],
            'limites' => $spec->limites(),
        ]], $request);
    }

    /**
     * Documento e partes do pedido, iguais no orçamento e no aceite.
     *
     * @return array{documento: string, partes: list<string>, cliente_id: ?int}|JsonResponse
     */
    private function lerPedido(Request $request): array|JsonResponse
    {
        $validado = $request->validate([
            'cpf_cnpj' => ['required_without:cnpj', 'string', 'max:20'],
            'cnpj' => ['sometimes', 'string', 'max:20'],
            'blocos' => ['sometimes', 'array'],
            'cliente_id' => ['nullable', 'integer'],
        ]);

        $documento = Documento::normalizar((string) ($validado['cpf_cnpj'] ?? $validado['cnpj'])) ?? '';
        if (strlen($documento) === 11) {
            return RespostaApi::erroTransporte(422, 'Só CNPJ.', [
                'O KYC de empresa consulta só CNPJ. Nada foi cobrado.',
            ], $request);
        }
        if (! Cnpj::valido($documento)) {
            return RespostaApi::erroTransporte(422, 'Documento inválido.', [
                'O `cpf_cnpj` precisa ser um CNPJ válido (14 caracteres).',
            ], $request);
        }

        $partes = ComposicaoKycEmpresa::PARTES_PAGAS;
        if (array_key_exists('blocos', $validado)) {
            $pedidos = $validado['blocos'];
            $conhecidos = array_keys(ComposicaoKycEmpresa::BLOCOS);
            $partes = array_values(array_intersect($partes, array_filter($pedidos, 'is_string')));
            if ($partes === [] || array_filter($pedidos, fn ($b) => ! in_array($b, $conhecidos, true)) !== []) {
                return RespostaApi::erroTransporte(422, 'Blocos inválidos.', [
                    'Em `blocos` use `cadastro`, `dividas`, `cobrancas`, `trabalhista` e `processos`, com ao menos '
                        .'uma parte além do cadastro. Nada foi cobrado.',
                ], $request);
            }
        }

        $clienteId = isset($validado['cliente_id']) ? (int) $validado['cliente_id'] : null;

        return ['documento' => $documento, 'partes' => $partes, 'cliente_id' => $clienteId];
    }

    /**
     * Parte das fontes não tem card (PDPJ sem grau, bureau de cobranças): quem confere se estão no
     * ar é aqui.
     *
     * @param  list<string>  $partes
     * @param  array<string, mixed>  $alvo
     */
    private function matrizNoAr(array $partes, array $alvo): Matriz
    {
        $fontes = ComposicaoKycEmpresa::fontes($partes);
        $noAr = array_values(array_filter($fontes, fn (string $chave) => ($this->registry->get($chave)?->pronta() ?? false)
            && ! $this->registry->indisponivel($chave)
            && ! CatalogoFontesAvulsas::emManutencao($chave)));

        return $this->matriz->montar($fontes, [$alvo], Modo::EXECUCAO, $noAr);
    }
}
