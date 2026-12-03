<?php

namespace App\Services\Api;

use App\Models\Account;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Relatorios\PedidoRelatorioImovel;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\Rpa\SaldoOnr;
use App\Support\Documento;
use App\Support\Reports\MarcaPdf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Relatórios vendidos pela API (docs/plataforma/api/relatorios.md): R2 (compra e anunciar) e R3 (bens).
 *
 * 🔴 Conta em `api.relatorios.isentas` não paga nada (decisão do Felipe, 03/12/2026, para a Ficha do
 * Imóvel), e o cartório sai do NOSSO caixa. Sem débito não há saldo que limite um token vazado: o
 * teto diário (`isentas_teto_dia`, dia de São Paulo) é esse limite.
 */
class RelatoriosApi
{
    public function __construct(
        private PedidoRelatorioImovel $imovel,
        private RelatorioPedidoService $bens,
        private FonteRegistry $fontes,
        private CatalogoFontesAvulsas $catalogo,
        private SaldoOnr $onr,
    ) {}

    /** @return array{nosso: float, emolumento: float, total: float, liberado: bool, motivo: ?string} */
    public function orcar(Account $conta, string $tipo, array $dados): array
    {
        $preco = $this->preco($conta->owner, $tipo, $dados);
        $motivo = $this->bloqueio($conta, $tipo, $dados, $preco['emolumento']);

        return $preco + ['liberado' => $motivo === null, 'motivo' => $motivo];
    }

    /**
     * Abre (ou devolve o que a mesma referência já abriu). A marca entra na mesma transação: o job só
     * sai depois do commit, então o PDF nunca é montado sem ela.
     *
     * @throws RuntimeException mensagem pronta, ou `saldo_insuficiente`
     */
    public function pedir(Account $conta, string $tipo, array $dados, string $referencia, ?string $marca): RelatorioPedido
    {
        return Cache::lock('relatorios-api:'.$conta->id, 60)->block(20, function () use ($conta, $tipo, $dados, $referencia, $marca) {
            $owner = $conta->owner;
            if (($existente = RelatorioPedidoService::daReferencia($owner, $referencia)) !== null) {
                return $existente;
            }
            $motivo = $this->bloqueio($conta, $tipo, $dados, $this->preco($owner, $tipo, $dados)['emolumento']);
            if ($motivo !== null) {
                throw new RuntimeException($motivo);
            }

            return DB::transaction(function () use ($conta, $owner, $tipo, $dados, $referencia, $marca) {
                $isenta = $this->isenta($conta);
                $pedido = $tipo === 'bens'
                    ? $this->bens->abrir($owner, $owner, $this->dadosBens($dados), $isenta, $referencia)
                    : $this->imovel->abrir($owner, $owner, $dados, $isenta, $referencia);
                if ($marca === MarcaPdf::FICHA) {
                    $pedido->update(['composicao' => ['marca' => MarcaPdf::FICHA,
                        'ficha_pedido' => (int) preg_replace('/\D/', '', $referencia)] + (array) $pedido->composicao]);
                }

                return $pedido;
            });
        });
    }

    public function isenta(Account $conta): bool
    {
        return in_array((int) $conta->id, (array) config('api.relatorios.isentas', []), true);
    }

    /** @return array{nosso: float, emolumento: float, total: float} */
    private function preco(User $owner, string $tipo, array $dados): array
    {
        if ($tipo === 'bens') {
            $bens = $this->dadosBens($dados);
            $p = $this->bens->precificar($owner, $bens['tipo_pessoa'], $bens['ufs'], null, 'bens');
            $emolumento = round((float) ($p['emolumentos'] ?? 0), 2);

            return ['nosso' => round((float) $p['total'] - $emolumento, 2), 'emolumento' => $emolumento, 'total' => (float) $p['total']];
        }
        $p = $this->imovel->orcar($owner, $dados)['preco'];

        return ['nosso' => (float) $p['nosso'], 'emolumento' => (float) $p['emolumento'], 'total' => (float) $p['total']];
    }

    /** Por que não vende agora. Antes de o cliente do parceiro pagar: depois, o cartório não devolve. */
    private function bloqueio(Account $conta, string $tipo, array $dados, float $emolumento): ?string
    {
        if ($this->isenta($conta) && round($this->cartorioHoje($conta) + $emolumento, 2) > (float) config('api.relatorios.isentas_teto_dia')) {
            return 'O limite diário de cartório desta conta foi atingido.';
        }
        if ($tipo === 'bens') {
            return config('relatorios.bens.liberado_para') !== 'todos' || config('relatorios.liberado_para') !== 'todos'
                || ! in_array('pesquisa_previa_bens', $this->catalogo->chavesDisponiveis(), true) || ! $this->onr->comporta($emolumento)
                ? CaixaOnr::MENSAGEM : null;
        }
        $fonte = $this->fontes->get('registradores_matricula');
        if (config('relatorios.imovel.liberado_para') !== 'todos' || ! $fonte instanceof RegistradoresMatriculaFonte) {
            return 'O relatório do imóvel não está à venda agora.';
        }

        return $fonte->motivoVendaBloqueada($this->imovel->alvoImovel((array) $dados['imovel']) + ['user_id' => (int) $conta->owner_user_id]);
    }

    private function cartorioHoje(Account $conta): float
    {
        return (float) RelatorioPedido::where('user_id', $conta->owner_user_id)->where('composicao->isento', true)
            ->where('created_at', '>=', now('America/Sao_Paulo')->startOfDay()->utc())->get(['id', 'composicao'])
            ->sum(fn (RelatorioPedido $p) => (float) (data_get($p->composicao, 'preco.emolumentos') ?? data_get($p->composicao, 'preco.emolumento') ?? 0));
    }

    /** @return array<string, mixed> o formato do `RelatorioPedidoService::abrir` */
    private function dadosBens(array $dados): array
    {
        $documento = Documento::normalizar((string) $dados['documento']);
        if (! Documento::valido($documento)) {
            throw new RuntimeException('Confira o CPF ou CNPJ da pessoa pesquisada.');
        }

        return ['tipo' => 'bens', 'documento' => $documento, 'tipo_pessoa' => strlen($documento) === 11 ? 'PF' : 'PJ',
            'nome' => (string) $dados['nome'], 'ufs' => array_values(array_unique((array) $dados['ufs'])), 'finalidade' => (string) $dados['finalidade']];
    }
}
