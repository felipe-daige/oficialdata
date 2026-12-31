<?php

namespace App\Services\Api;

use App\Models\Account;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Relatorios\FiadorLocacao;
use App\Services\Relatorios\PedidoRelatorioImovel;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\Rpa\SaldoOnr;
use App\Support\Consultas\ExigeDeposito;
use App\Support\Documento;
use App\Support\Reports\MarcaPdf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Relatórios vendidos pela API (docs/plataforma/api/relatorios.md): R2 (compra e anunciar), R3 (bens) e
 * R4 (inquilino, com fiador opcional: o "Posso alugar?" da Ficha).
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

    /**
     * `desconto_sobre` e `piso`: o desconto do plano que o parceiro dá ao cliente DELE vale só sobre
     * essa parte do `nosso`, e nunca abaixo do piso de custo. É a mesma conta do plano da OficialData.
     *
     * @return array{nosso: float, emolumento: float, total: float, desconto_sobre: float, piso: float, liberado: bool, motivo: ?string}
     */
    public function orcar(Account $conta, string $tipo, array $dados): array
    {
        if ($tipo === 'imovel') {
            PedidoRelatorioImovel::exigirModoDisponivel((int) $conta->id, $dados);
        }
        $preco = $this->preco($conta, $tipo, $dados);
        $motivo = $this->bloqueio($conta, $tipo, $dados, $preco['emolumento']);

        return $preco + ['liberado' => $motivo === null, 'motivo' => $motivo];
    }

    /**
     * Abre (ou devolve o que a mesma referência já abriu). A marca entra na mesma transação: o job só
     * sai depois do commit, então o PDF nunca é montado sem ela.
     *
     * @throws RuntimeException mensagem pronta, ou `saldo_insuficiente`
     */
    public function pedir(Account $conta, string $tipo, array $dados, string $referencia, ?string $marca, ?float $emolumentoMax = null, ?array $marcaCliente = null): RelatorioPedido
    {
        if ($tipo === 'imovel') {
            PedidoRelatorioImovel::exigirModoDisponivel((int) $conta->id, $dados);
        }

        return Cache::lock('relatorios-api:'.$conta->id, 60)->block(20, function () use ($conta, $tipo, $dados, $referencia, $marca, $emolumentoMax, $marcaCliente) {
            $owner = $conta->owner;
            if (($existente = RelatorioPedidoService::daReferencia($owner, $referencia)) !== null) {
                return $existente;
            }
            $emolumento = $this->preco($conta, $tipo, $dados)['emolumento'];
            // O cliente do parceiro já pagou o cartório de antes, e a conta isenta não tem débito que limite.
            $motivo = $emolumentoMax !== null && $emolumento > round($emolumentoMax, 2)
                ? 'O valor do cartório subiu: era '.$emolumentoMax.', agora é '.$emolumento.'.' : $this->bloqueio($conta, $tipo, $dados, $emolumento);
            if ($motivo !== null) {
                throw new RuntimeException($motivo);
            }

            return DB::transaction(function () use ($conta, $owner, $tipo, $dados, $referencia, $marca, $marcaCliente, $emolumento) {
                $isenta = $this->isenta($conta);
                $teto = app(TetoCartorioParceiro::class);
                $reserva = $isenta ? $teto->reservar($conta, $emolumento) : [];
                $pedido = match ($tipo) {
                    'bens' => $this->bens->abrir($owner, $owner, $this->dadosBens($dados), $isenta, $referencia, segurar: $reserva !== []),
                    'inquilino' => $this->bens->abrir($owner, $owner, $this->dadosInquilino($dados), $isenta, $referencia, segurar: $reserva !== []),
                    default => $this->imovel->abrir($owner, $owner, $dados, $isenta, $referencia, segurar: $reserva !== []),
                };
                if ($reserva) {
                    $pedido->update(['composicao' => $reserva + $pedido->composicao]);
                }
                if ($isenta && $emolumento > 0) {
                    $teto->avisar($conta);
                }
                if ($marca === MarcaPdf::FICHA) {
                    $pedido->update(['composicao' => ['marca' => MarcaPdf::FICHA,
                        'ficha_pedido' => (int) preg_replace('/\D/', '', $referencia)] + array_filter(['marca_cliente' => $marcaCliente]) + (array) $pedido->composicao]);
                }

                return $pedido;
            });
        });
    }

    public function isenta(Account $conta): bool
    {
        return in_array((int) $conta->id, (array) config('api.relatorios.isentas', []), true);
    }

    /** @return array{nosso: float, emolumento: float, total: float, desconto_sobre: float, piso: float} */
    private function preco(Account $conta, string $tipo, array $dados): array
    {
        $owner = $conta->owner;
        if ($tipo === 'bens') {
            $bens = $this->dadosBens($dados);
            $p = $this->bens->precificar($owner, $bens['tipo_pessoa'], $bens['ufs'], null, 'bens');
            $emolumento = round((float) ($p['emolumentos'] ?? 0), 2);

            return ['nosso' => round((float) $p['total'] - $emolumento, 2), 'emolumento' => $emolumento, 'total' => (float) $p['total'],
                'desconto_sobre' => (float) $p['base_total'], 'piso' => round((float) $p['custo_estimado'] - $emolumento, 2)];
        }
        if ($tipo === 'inquilino') {
            $d = $this->dadosInquilino($dados);
            $fiador = $this->fiador($owner, $d);
            $p = $this->bens->precificar($owner, $d['tipo_pessoa'], $d['ufs'], null, 'inquilino',
                fiador: $fiador, emolumentoFiador: $fiador !== null ? app(FiadorLocacao::class)->emolumento($fiador) : 0.0,
                creditoCompleto: (bool) ($dados['credito_completo'] ?? false), isento: $this->isenta($conta));

            return ['nosso' => (float) $p['nosso'], 'emolumento' => (float) $p['emolumentos'], 'total' => (float) $p['total'],
                'desconto_sobre' => round((float) $p['nosso'] - (float) ($p['credito_completo'] ?? 0), 2), 'piso' => round((float) $p['custo_estimado'], 2)]
                + array_intersect_key($p, ['credito_completo' => true]);
        }
        $orcamento = $this->imovel->orcar($owner, $dados, contaParceira: (int) $conta->id, isento: $this->isenta($conta));
        $p = $orcamento['preco'];

        return ['nosso' => (float) $p['nosso'], 'emolumento' => (float) $p['emolumento'], 'total' => (float) $p['total'],
            'desconto_sobre' => round((float) $p['nosso'] - (float) ($p['adicional_'.$orcamento['modo']] ?? 0) - (float) ($p['credito_completo'] ?? 0), 2), 'piso' => round((float) $p['custo_estimado'], 2)]
            + array_intersect_key($p, ['credito_completo' => true]);
    }

    /** Por que não vende agora. Antes de o cliente do parceiro pagar: depois, o cartório não devolve. */
    private function bloqueio(Account $conta, string $tipo, array $dados, float $emolumento): ?string
    {
        if ($tipo === 'bens') {
            return config('relatorios.bens.liberado_para') !== 'todos' || config('relatorios.liberado_para') !== 'todos'
                || ! in_array('pesquisa_previa_bens', $this->catalogo->chavesDisponiveis(), true) || ! $this->onr->comporta($emolumento)
                ? CaixaOnr::MENSAGEM : null;
        }
        if ($tipo === 'inquilino') {
            if (config('relatorios.inquilino.liberado_para') !== 'todos' || config('relatorios.liberado_para') !== 'todos') {
                return 'O relatório do inquilino não está à venda agora.';
            }
            $d = $this->dadosInquilino($dados);
            if (! $this->isenta($conta) && ExigeDeposito::algumaBloqueada((array) config('relatorios.inquilino.composicao.credito.'.$d['tipo_pessoa'], []), (int) $conta->owner_user_id)) {
                return ExigeDeposito::MOTIVO;
            }
            $fiador = $this->fiador($conta->owner, $d);

            return $fiador !== null ? app(FiadorLocacao::class)->bloqueio($conta->owner, $fiador, $this->isenta($conta)) : null;
        }
        // O kit da escritura pede a certidão de inteiro teor: a duplicata e o caixa são os dela.
        $escritura = ($dados['modo'] ?? null) === 'escritura';
        $fonte = $this->fontes->get($escritura ? 'registradores_certidao' : 'registradores_matricula');
        $classe = $escritura ? RegistradoresCertidaoFonte::class : RegistradoresMatriculaFonte::class;
        if (config('relatorios.imovel.liberado_para') !== 'todos' || ! $fonte instanceof $classe) {
            return 'O relatório do imóvel não está à venda agora.';
        }

        return $fonte->motivoVendaBloqueada($this->imovel->alvoImovel((array) $dados['imovel']) + ['user_id' => (int) $conta->owner_user_id]);
    }

    /**
     * Corpo da API → entrada do `RelatorioPedidoService::abrir` (`tipo = inquilino`), com o fiador cru:
     * o `abrir` normaliza e recusa do mesmo jeito que a tela.
     *
     * @return array<string, mixed>
     */
    private function dadosInquilino(array $dados): array
    {
        $documento = Documento::normalizar((string) $dados['documento']);
        if (! in_array(strlen($documento), [11, 14], true) || ! Documento::valido($documento)) {
            throw new RuntimeException('Confira o CPF ou CNPJ do inquilino.');
        }
        $fiador = (array) ($dados['fiador'] ?? []);

        return ['tipo' => 'inquilino', 'documento' => $documento, 'tipo_pessoa' => strlen($documento) === 11 ? 'PF' : 'PJ',
            'nome' => $dados['nome'] ?? null, 'ufs' => [strtoupper((string) $dados['uf'])], 'aluguel' => (float) $dados['aluguel'],
            'finalidade' => (string) ($dados['finalidade'] ?? config('relatorios.inquilino.finalidade_padrao')),
            'fiador' => trim((string) ($fiador['documento'] ?? '')) !== '' ? $fiador : null] + array_intersect_key($dados, ['credito_completo' => true]);
    }

    /** O fiador normalizado (portão, CPF, o próprio inquilino), ou null sem fiador. */
    private function fiador(User $owner, array $inquilino): ?array
    {
        return $inquilino['fiador'] !== null ? app(FiadorLocacao::class)->normalizar($inquilino['fiador'], $inquilino['documento'], $owner) : null;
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
