<?php

namespace App\Services\Ficha\Motor;

use App\Models\FichaPedido;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Ficha\PedidoFichaService;
use App\Services\Relatorios\ComposicaoBens;
use App\Services\Relatorios\PedidoRelatorioImovel;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\Rpa\SaldoOnr;
use App\Support\Reports\MarcaPdf;
use RuntimeException;

/** A Ficha no mesmo processo e banco da OficialData. Sai depois da virada para a instalação própria. */
class MotorInterno implements MotorRelatorios
{
    public function __construct(
        private PedidoRelatorioImovel $imovel,
        private RelatorioPedidoService $bens,
        private FonteRegistry $fontes,
    ) {}

    public function orcar(User $dono, array $pedido): array
    {
        // Documento avulso só sai pela API de documentos (papel ficha).
        if (($pedido['tipo'] ?? null) === 'documento') {
            throw new RuntimeException('Este documento ainda não está à venda.');
        }
        // Posso alugar?, o kit da escritura e o vigia só saem pela API de relatórios (papel ficha).
        if (($pedido['tipo'] ?? null) === 'locacao' || in_array($pedido['modo'] ?? null, ['escritura', 'vigia'], true)) {
            throw new RuntimeException('Este relatório ainda não está à venda.');
        }
        if (($pedido['tipo'] ?? null) === 'bens') {
            $bens = FormatoBens::de($pedido);
            $preco = $this->bens->precificar($dono, $bens['tipo_pessoa'], $bens['ufs'], null, 'bens');
            $emolumento = round((float) ($preco['emolumentos'] ?? 0), 2);

            return ['nosso' => round((float) $preco['total'] - $emolumento, 2), 'emolumento' => $emolumento, 'total' => (float) $preco['total']];
        }
        $preco = $this->imovel->orcar($dono, $pedido)['preco'];

        return ['nosso' => (float) $preco['nosso'], 'emolumento' => (float) $preco['emolumento'], 'total' => (float) $preco['total']];
    }

    public function cotacao(User $dono, int $id): array
    {
        throw new RuntimeException('Este documento ainda não está à venda.');
    }

    public function vende(array $pedido, array $preco): bool
    {
        if (in_array($pedido['tipo'] ?? null, ['documento', 'locacao'], true) || in_array($pedido['modo'] ?? null, ['escritura', 'vigia'], true)) {
            return false;
        }
        // Sem o R2 liberado para todos, todo pedido pago bateria no 403 do `abrir`.
        if (config('relatorios.imovel.liberado_para') !== 'todos') {
            return false;
        }
        if (($pedido['tipo'] ?? null) === 'bens') {
            return config('relatorios.bens.liberado_para') === 'todos' && config('relatorios.liberado_para') === 'todos'
                && in_array('pesquisa_previa_bens', app(CatalogoFontesAvulsas::class)->chavesDisponiveis(), true)
                && app(SaldoOnr::class)->comporta($preco['emolumento']);
        }
        $fonte = $this->fontes->get('registradores_matricula');

        return $fonte instanceof RegistradoresMatriculaFonte && $fonte->motivoVendaBloqueada($this->imovel->alvoImovel($pedido['imovel'])) === null;
    }

    public function abrir(FichaPedido $pedido): void
    {
        $relatorio = ($pedido->dados['tipo'] ?? null) === 'bens'
            ? $this->bens->abrir($pedido->user, $pedido->autor ?? $pedido->user, FormatoBens::de($pedido->dados))
            : $this->imovel->abrir($pedido->user, $pedido->autor ?? $pedido->user, array_diff_key($pedido->dados, ['origem' => true]));
        if (! $relatorio->wasRecentlyCreated) {
            throw new RuntimeException(PedidoFichaService::JA_ABERTO);
        }
        // Desfaz tudo (débito e job, na mesma conexão) se o preço subiu depois da cotação.
        if (round((float) $relatorio->preco_cobrado, 2) > round($pedido->valor, 2)) {
            throw new RuntimeException('O preço subiu depois do Pix: pago '.$pedido->valor.', agora '.$relatorio->preco_cobrado.'.');
        }
        // O worker monta o PDF: a marca viaja no relatório, não no host.
        // A marca da imobiliária do plano (15/12/2026) vai junto, como pela API.
        $cliente = app(\App\Services\Ficha\MarcaImobiliaria::class)->paraApi($pedido->user);
        $relatorio->update(['composicao' => ['marca' => MarcaPdf::FICHA, 'ficha_pedido' => $pedido->id]
            + ($cliente !== null ? ['marca_cliente' => \App\Support\Reports\MarcaCliente::guardar($cliente)] : []) + (array) $relatorio->composicao]);
        $pedido->update(['status' => FichaPedido::EM_PRODUCAO, 'pago_em' => now(), 'relatorio_pedido_id' => $relatorio->id]);
    }

    public function enviar(FichaPedido $pedido): void {}

    public function situacao(FichaPedido $pedido): array
    {
        $r = $pedido->relatorio;

        return ['status' => $r?->status, 'motivo' => $r?->erro, 'em_conferencia' => data_get($r?->composicao, 'estorno_reconciliacao') !== null,
            'devolvido' => null, 'preco' => (float) $r?->preco_cobrado];
    }

    public function receber(FichaPedido $pedido): void {}

    public function opcoes(): array
    {
        return ['cidades_iptu' => CndImovelMunicipalFonte::opcoesPrefeitura(), 'precos_por_uf' => app(ComposicaoBens::class)->precosPorUf(new User),
            'escritura_ufs' => app(\App\Services\Relatorios\ComposicaoImovel::class)->mapaEscritura(),
            'vigia_ufs' => app(\App\Services\Relatorios\ComposicaoImovel::class)->mapaVigia(),
            'consultas_pessoa' => rescue(fn () => app(\App\Services\Api\DocumentosPessoaApi::class)->mapa(), [], report: false),
            'consultas_pessoa_tribunais' => rescue(fn () => app(\App\Services\Api\DocumentosPessoaApi::class)->tribunaisNacional(), [], report: false)];
    }
}
