<?php

namespace App\Services\Consultas\Cartorio;

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Relatorios\AlvoRelatorio;
use App\Services\Relatorios\LoteRelatorio;
use App\Services\SaldoService;
use App\Support\Consultas\ExigeDeposito;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use App\Support\Documento;
use App\Support\EscopoConsulta;
use App\Support\Uf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pesquisa Prévia NACIONAL (F4, 03/12/2026): o mesmo CPF ou CNPJ em vários estados num pedido só.
 *
 * - Preço: a taxa da prévia UMA vez por pedido (Felipe, 02/12/2026, "por família") + o emolumento de cada
 *   estado, que é dinheiro de cartório. Estado sem emolumento medido não é vendido (zero é desconhecido).
 * - Débito discriminado: uma linha da taxa e uma por estado, todas antes de qualquer pedido ao ONR.
 * - Execução: um lote a R$ 0 por estado (`ConsultaLote::ORIGEM_PREVIA_NACIONAL`), pelo motor da prévia
 *   que já vende estado a estado; quem cobra é este pedido.
 * - Devolução POR ESTADO, só com prova de que nada foi pago no ONR ({@see PreviaDoLote}); a taxa volta
 *   só se nenhum estado foi pesquisado. Estado que ficou sem lote volta em 30 min.
 *
 * Linha em `certidao_pedidos` com `tipo` próprio e estados `nac_*`, fora da varredura de certidões.
 * Contrato e decisões: docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md.
 */
class PesquisaNacional
{
    public const TIPO = 'pesquisa_previa_nacional';

    public const PROCESSANDO = 'nac_processando';

    public const CONCLUIDA = 'nac_concluida';

    private const FONTE = 'pesquisa_previa_bens';

    /** Declarada no aceite da tela; vai para a trilha LGPD do cadastro criado em PF. */
    private const FINALIDADE = 'Pesquisa prévia de imóveis em vários estados (pesquisa nacional)';

    /** Sem lote depois disto, nada foi ao ONR por aquele estado: devolve. */
    private const SEM_LOTE_MINUTOS = 30;

    public function __construct(
        private AlvoRelatorio $alvos,
        private LoteRelatorio $lotes,
    ) {}

    public static function habilitadaPara(?User $ator): bool
    {
        if ($ator === null || ! config('consultas.registradores.previa_nacional.habilitado', false)) {
            return false;
        }

        return ! config('consultas.registradores.previa_nacional.somente_admin', true) || (bool) $ator->is_admin;
    }

    /**
     * Preço por estado do plano de quem pede: `ufs` = emolumento de cada estado medido (com o que o plano
     * acrescenta sobre ele), `taxa` = a taxa da prévia uma vez, `versao` = impressão digital para a tela.
     * Com `canal = api` (05/12/2026), a taxa do canal API, a mesma da prévia por estado vendida por API.
     *
     * @return array{taxa: float, ufs: array<string, float>, versao: string}
     */
    public function precos(User $owner, ?string $canal = null): array
    {
        return self::precosDe((int) $owner->accountOwner()->id, $canal);
    }

    /**
     * {@see precos()} pelo id do dono; `0` = quem não tem plano (a tabela da documentação da API).
     *
     * @return array{taxa: float, ufs: array<string, float>, versao: string}
     */
    public static function precosDe(int $ownerId, ?string $canal = null): array
    {
        $alvo = ['user_id' => $ownerId] + ($canal === MargemOnrResolver::CANAL_API ? ['canal' => $canal] : []);
        $condicao = PrecoOnr::condicao(self::FONTE, $alvo);
        $semTaxa = ['taxa' => 0.0, 'operacional' => 0.0] + $condicao;
        unset($semTaxa['percentual_legado']);
        $ufs = [];
        foreach ((array) config('rpa.onr.cobertura_por_uf', []) as $uf => $dados) {
            $emolumento = (float) ($dados['valor'] ?? 0);
            if ($emolumento > 0) {
                $ufs[strtoupper((string) $uf)] = (float) PrecoOnr::detalhar(self::FONTE, $emolumento, condicao: $semTaxa)['total'];
            }
        }
        ksort($ufs);
        $taxa = (float) PrecoOnr::detalhar(self::FONTE, 0.0, condicao: $condicao)['total'];

        return ['taxa' => $taxa, 'ufs' => $ufs, 'versao' => sha1(json_encode([$taxa, $ufs]))];
    }

    /** @param  list<string>  $ufs */
    public static function total(array $precos, array $ufs): float
    {
        return round($precos['taxa'] + array_sum(array_map(fn ($uf) => (float) $precos['ufs'][$uf], $ufs)), 2);
    }

    /**
     * Debita e abre um lote por estado. A `chave` (uuid da tela) segura o duplo clique: o mesmo pedido volta,
     * sem outro débito. `canal = api` (a API pública): preço do canal e a marca `correlacao.canal`.
     *
     * @param  array{documento?: mixed, nome?: mixed, ufs?: mixed, versao?: mixed, chave?: mixed}  $dados
     */
    public function confirmar(User $ator, array $dados, ?string $canal = null): CertidaoPedido
    {
        $canal = $canal === MargemOnrResolver::CANAL_API ? $canal : null;
        $dono = $ator->accountOwner();
        $chave = (string) ($dados['chave'] ?? '');
        $this->exigir(Str::isUuid($chave), 'Recarregue a página e tente de novo.');
        if ($ja = $this->doMesmoClique($dono, $chave)) {
            return $ja;
        }
        $this->exigir(self::habilitadaPara($ator), 'A pesquisa nacional ainda não está disponível.');
        $this->exigir(! ExigeDeposito::bloqueada(self::FONTE, $dono->id), ExigeDeposito::MOTIVO);
        $documento = (string) Documento::normalizar((string) ($dados['documento'] ?? ''));
        $this->exigir($documento !== '' && Documento::valido($documento), 'Informe um CPF ou CNPJ válido.');
        $precos = $this->precos($dono, $canal);
        $ufs = array_values(array_unique(array_map(fn ($u) => Uf::normalizar((string) $u), (array) ($dados['ufs'] ?? []))));
        $this->exigir($ufs !== [], 'Escolha pelo menos um estado.');
        $this->exigir(array_diff($ufs, array_keys($precos['ufs'])) === [], 'Algum estado escolhido não tem valor de cartório conhecido e não pode ser pedido.');
        $this->exigir(hash_equals($precos['versao'], (string) ($dados['versao'] ?? '')), 'Os valores mudaram. Confira o total atualizado antes de confirmar.');
        sort($ufs);
        $total = self::total($precos, $ufs);
        $emolumentos = round(array_sum(array_map(fn ($uf) => (float) config('rpa.onr.cobertura_por_uf.'.$uf.'.valor', 0), $ufs)), 2);
        // Cada estado vira uma pesquisa prévia, que espera o crédito nosso (EsperaCaixaOnr, 11/12/2026).
        if (! EsperaCaixaOnr::cobre('pesquisa_previa_bens')) {
            $motivo = CaixaOnr::recusar($emolumentos, 'pesquisa nacional de bens');
            $this->exigir($motivo === null, (string) $motivo);
        }
        $nome = trim((string) ($dados['nome'] ?? ''));
        $nome = $nome !== '' ? Str::limit($nome, 150, '') : null;

        $p = DB::transaction(function () use ($dono, $ator, $chave, $documento, $nome, $ufs, $precos, $total, $emolumentos, $canal) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['previa-nacional:'.$dono->id]);
            if ($ja = $this->doMesmoClique($dono, $chave)) {
                return $ja;
            }
            $saldo = app(SaldoService::class);
            $this->exigir($saldo->hasEnough($dono, $total), $saldo->motivoIndisponibilidade($dono, $total) ?? 'Saldo insuficiente.');
            // Emolumento é dinheiro de terceiro: crédito de campanha não paga.
            $this->exigir($saldo->saldoProprioSuficiente($dono, $total, $emolumentos), $saldo->motivoSaldoProprio());
            $tipoPessoa = strlen($documento) === 11 ? 'PF' : 'PJ';
            // O cadastro da conta para o CPF/CNPJ (reaproveita o existente; sem ele, participante investigado).
            $cadastro = $this->alvos->resolver($dono, $documento, $tipoPessoa, $nome, self::FINALIDADE);
            $p = CertidaoPedido::create([
                'user_id' => $dono->id, 'alvo_tipo' => $cadastro['tipo'], 'alvo_documento' => $documento, 'tipo' => self::TIPO,
                'cliente_id' => $cadastro['tipo'] === 'cliente' ? $cadastro['id'] : null,
                'participante_id' => $cadastro['tipo'] === 'participante' ? $cadastro['id'] : null,
                'estado' => self::PROCESSANDO, 'tentativas' => 0, 'solicitado_em' => now(),
                'alvo_contexto' => ['documento' => $documento, 'tipo_pessoa' => $tipoPessoa, 'nome' => $nome, 'ufs' => $ufs,
                    'preco' => ['taxa' => $precos['taxa'], 'ufs' => array_intersect_key($precos['ufs'], array_flip($ufs)), 'total' => $total]],
                'correlacao' => array_filter(['chave' => $chave, 'lotes' => [], 'estornos' => [], 'confirmado_em' => now()->toIso8601String(),
                    'confirmado_por' => $ator->id, 'canal' => $canal], fn ($v) => $v !== null),
            ]);
            $this->debitar($saldo, $dono, $precos['taxa'], 'Pesquisa prévia nacional #'.$p->id.': taxa do pedido', $p, 0.0);
            // Volume do mês (07/12/2026): a taxa do pedido é um ato no contador do cartório.
            if ((float) $precos['taxa'] > 0) {
                $p->update(['correlacao' => [...(array) $p->correlacao, 'volume_registro_id' => app(\App\Services\Consultas\VolumeMensal::class)
                    ->registrar($dono, \App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO, self::TIPO, 'pedido:'.$p->id, null)]]);
            }
            foreach ($ufs as $uf) {
                $this->debitar($saldo, $dono, (float) $precos['ufs'][$uf], 'Pesquisa prévia nacional #'.$p->id.': '.Uf::nome($uf), $p,
                    (float) config('rpa.onr.cobertura_por_uf.'.$uf.'.valor', 0));
            }

            return $p;
        });
        $this->abrirFaltantes($p);

        return $p->fresh();
    }

    /** Abre o lote do estado que ainda não tem, um de cada vez, com a linha travada. Idempotente. */
    public function abrirFaltantes(CertidaoPedido $pedido): void
    {
        foreach ((array) ($pedido->alvo_contexto['ufs'] ?? []) as $uf) {
            try {
                DB::transaction(function () use ($pedido, $uf) {
                    $p = CertidaoPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
                    $c = (array) $p->correlacao;
                    // Passado o prazo sem lote, a conferência devolve o estado em vez de abri-lo tarde.
                    if ($p->estado !== self::PROCESSANDO || isset($c['lotes'][$uf]) || isset($c['estornos'][$uf])
                        || $p->solicitado_em === null || $p->solicitado_em->lte(now()->subMinutes(self::SEM_LOTE_MINUTOS))) {
                        return;
                    }
                    $lote = $this->lotes->abrirLote((int) $p->user_id, (string) $p->alvo_contexto['tipo_pessoa'], self::FINALIDADE,
                        $this->alvo($p, $uf), [self::FONTE], 'nacional-'.$p->id.'-'.$uf, ConsultaLote::ORIGEM_PREVIA_NACIONAL,
                        referenciaNoAlvo: true, nomeBatch: 'nacional-'.$p->id.'-'.$uf, log: ['nacional' => $p->id, 'uf' => $uf]);
                    $c['lotes'][$uf] = $lote->id;
                    $p->update(['correlacao' => $c]);
                });
            } catch (\Throwable $e) {
                // O estado fica sem lote e a conferência tenta de novo; sem lote em 30 min, devolve.
                Log::warning('previa-nacional: lote não abriu', ['pedido' => $pedido->id, 'uf' => $uf, 'erro' => $e->getMessage()]);
            }
        }
    }

    /**
     * Devolve o estado com prova de que nada foi pago, abre o que faltou e fecha quando todos terminaram.
     * Taxa volta só quando nenhum estado foi pesquisado.
     */
    public function conferir(CertidaoPedido $pedido): void
    {
        $this->abrirFaltantes($pedido);
        DB::transaction(function () use ($pedido) {
            $p = CertidaoPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            if ($p->estado !== self::PROCESSANDO) {
                return;
            }
            $c = (array) $p->correlacao;
            $ctx = (array) $p->alvo_contexto;
            $pendente = false;
            foreach ((array) $ctx['ufs'] as $uf) {
                if (isset($c['estornos'][$uf])) {
                    continue;
                }
                $lote = $c['lotes'][$uf] ?? null;
                $devolver = $lote === null
                    ? $p->solicitado_em !== null && $p->solicitado_em->lte(now()->subMinutes(self::SEM_LOTE_MINUTOS))
                    : PreviaDoLote::semPagamento((int) $lote, $uf);
                if ($devolver) {
                    $valor = (float) ($ctx['preco']['ufs'][$uf] ?? 0);
                    $this->devolver($p, $valor, 'Pesquisa prévia nacional #'.$p->id.': '.Uf::nome($uf).' não pesquisado, valor devolvido');
                    $c['estornos'][$uf] = $valor;

                    continue;
                }
                if ($lote === null || ! PreviaDoLote::respondida((int) $lote, $uf)) {
                    $pendente = true;
                }
            }
            if (count((array) $c['estornos']) === count((array) $ctx['ufs']) && ! isset($c['taxa_devolvida'])) {
                $this->devolver($p, (float) $ctx['preco']['taxa'], 'Pesquisa prévia nacional #'.$p->id.': nenhum estado pesquisado, taxa devolvida');
                $c['taxa_devolvida'] = (float) $ctx['preco']['taxa'];
                app(\App\Services\Consultas\FranquiaCota::class)->estornarRegistro($c['volume_registro_id'] ?? null);
            }
            $fim = $pendente ? [] : ['estado' => self::CONCLUIDA, 'concluido_em' => now()];
            $p->update(['correlacao' => $c] + $fim);
        });
    }

    /** Andamento de cada estado para a tela: rótulo e o lote com o resultado. */
    public static function andamento(CertidaoPedido $p): array
    {
        $c = (array) $p->correlacao;
        $linhas = [];
        foreach ((array) ($p->alvo_contexto['ufs'] ?? []) as $uf) {
            $lote = $c['lotes'][$uf] ?? null;
            $rotulo = match (true) {
                isset($c['estornos'][$uf]) => 'Não pesquisado, valor devolvido',
                $lote !== null && PreviaDoLote::respondida((int) $lote, $uf) => 'Pronta',
                default => 'Em andamento',
            };
            $linhas[] = ['uf' => $uf, 'nome' => Uf::nome($uf), 'rotulo' => $rotulo, 'lote' => $lote,
                'valor' => (float) ($p->alvo_contexto['preco']['ufs'][$uf] ?? 0)];
        }

        return $linhas;
    }

    private function alvo(CertidaoPedido $p, string $uf): array
    {
        $ctx = (array) $p->alvo_contexto;
        $pf = $ctx['tipo_pessoa'] === 'PF';

        return [
            'tipo' => (string) $p->alvo_tipo,
            'id' => (int) ($p->alvo_tipo === 'cliente' ? $p->cliente_id : $p->participante_id),
            'tipo_pessoa' => $ctx['tipo_pessoa'],
            'documento' => $ctx['documento'],
            'cpf' => $pf ? $ctx['documento'] : null,
            'cnpj' => $pf ? null : $ctx['documento'],
            'uf' => $uf,
            EscopoConsulta::CHAVE_ESCOLHIDOS => EscopoConsulta::escolhidos(['uf' => $uf]),
            'nome' => (string) ($ctx['nome'] ?? ''),
            'razao_social' => $pf ? null : ($ctx['nome'] ?? null),
        ];
    }

    private function debitar(SaldoService $saldo, User $dono, float $valor, string $descricao, CertidaoPedido $p, float $emolumento): void
    {
        if ($valor <= 0) {
            return;
        }
        $this->exigir((bool) $saldo->debitar($dono, $valor, 'consulta_lote', $descricao, $p, parcelaSemCortesia: $emolumento),
            'Não foi possível debitar o saldo.');
    }

    private function devolver(CertidaoPedido $p, float $valor, string $descricao): void
    {
        if ($valor > 0 && $p->user) {
            app(SaldoService::class)->add($p->user, $valor, 'consulta_refund', $descricao, $p);
        }
    }

    private function doMesmoClique(User $dono, string $chave): ?CertidaoPedido
    {
        return CertidaoPedido::where('user_id', $dono->id)->where('tipo', self::TIPO)
            ->where('correlacao->chave', $chave)->first();
    }

    private function exigir(bool $ok, string $mensagem): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['pedido' => $mensagem]);
        }
    }
}
