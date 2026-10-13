<?php

namespace App\Services\Consultas;

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Services\SaldoService;
use App\Support\SolicitanteConta;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Falta um dado para esta fonte rodar — informe e continue", a partir do card do resultado.
 *
 * Nasceu com a CND Municipal de São Bernardo do Campo/SP (lote #815, 2026-09-30): a prefeitura só
 * emite com a inscrição municipal, que não vem no cadastro da Receita. Antes a tela mandava
 * "cadastrar a IM no perfil" e não havia como voltar à consulta sem começar outra.
 *
 * O dado entra no CADASTRO do alvo (a IM é do CNPJ e estável — ver `InscricaoMunicipalResolver`),
 * e a fonte roda de novo SÓ para este alvo, pelo mesmo caminho da reconsulta: cobra o preço de
 * venda da fonte no lote e liquida no `FecharRetryService`, que estorna se ela não entregar.
 *
 * O gate de aplicabilidade roda ANTES de cobrar, com o dado novo e o requerente da conta: se ainda
 * faltar algo (ex.: telefone do dono no perfil), responde 422 com o motivo e não cobra nada —
 * senão a fonte cairia em INDISPONÍVEL, fora de `_fontes_erro`, e o settlement leria "entregue".
 */
class CompletarEntradaFonteService
{
    public function __construct(
        private FonteRegistry $registry,
        private RetryConsultaService $retry,
        private SaldoService $saldo,
    ) {}

    /** @return array{creditos: float} */
    public function executar(ConsultaLote $lote, string $alvoTipo, int $alvoId, string $chave, string $campo, string $valor): array
    {
        abort_unless(
            ConsultaLote::normalizeStatus($lote->status) === ConsultaLote::STATUS_FINALIZADO,
            422,
            'A consulta ainda está em andamento.'
        );
        abort_unless(in_array($alvoTipo, ['participante', 'cliente'], true), 422, 'Alvo inválido.');
        abort_unless(
            $lote->ehAvulsoPorFontes() && in_array($chave, (array) $lote->fontes_selecionadas, true),
            422,
            'Esta fonte não faz parte da consulta.'
        );

        $fonte = $this->registry->get($chave);
        abort_unless($fonte !== null && method_exists($fonte, 'entradaPendente'), 422, 'Esta fonte não recebe dados adicionais.');

        $valor = trim($valor);
        abort_unless($valor !== '' && mb_strlen($valor) <= 30 && preg_match('/^[\pL\pN.\-\/ ]+$/u', $valor) === 1, 422, 'Valor inválido.');

        $coluna = $alvoTipo === 'cliente' ? 'cliente_id' : 'participante_id';
        abort_unless(
            ConsultaResultado::where('consulta_lote_id', $lote->id)->where($coluna, $alvoId)->exists(),
            404,
            'Alvo não encontrado nesta consulta.'
        );

        // O pedido tem de bater com o que a fonte pede para ESTE alvo — nunca um campo livre.
        $alvoAtual = $this->alvoDoJob($lote, $alvoTipo, $alvoId, $chave);
        $pedido = $fonte->entradaPendente($alvoAtual);
        abort_unless($pedido !== null && $pedido['campo'] === $campo, 422, 'Este dado não é pedido por esta fonte.');

        // Gate COMPLETO antes de cobrar: com o dado novo e o requerente da conta.
        $alvoCompleto = SolicitanteConta::injetar([$campo => $valor] + $alvoAtual, (int) $lote->user_id);
        abort_unless($fonte->aplicavelPara($alvoCompleto), 422, $fonte->motivoIndisponivel($alvoCompleto));

        // Saldo antes de gravar: recusa por saldo não deixa rastro no cadastro.
        $preco = $this->precoDaFonte($lote, $alvoTipo, $alvoId, $chave);
        abort_unless($this->saldo->hasEnough($lote->user, $preco), 402, 'Saldo insuficiente para continuar a consulta.');

        $this->gravarNoCadastro($alvoTipo, $alvoId, $campo, $valor);

        return $this->despachar($lote, $alvoTipo, $alvoId, $chave);
    }

    /** O alvo como o job o montaria (município/UF do cadastro + IM já resolvida do perfil). */
    private function alvoDoJob(ConsultaLote $lote, string $tipo, int $id, string $chave): array
    {
        $alvo = $this->retry->montarJob($lote, $tipo, $id, [$chave])->alvo;
        $modelo = $tipo === 'cliente' ? Cliente::find($id) : Participante::find($id);
        if ($modelo && ! empty($modelo->inscricao_municipal) && empty($alvo['inscricao_municipal'])) {
            $alvo['inscricao_municipal'] = (string) $modelo->inscricao_municipal;
        }

        return $alvo;
    }

    /** Preço de venda da fonte neste lote e alvo — o mesmo que `montarJob` leva no `precosVenda`. */
    private function precoDaFonte(ConsultaLote $lote, string $tipo, int $id, string $chave): float
    {
        return round((float) (($this->retry->montarJob($lote, $tipo, $id, [$chave])->precosVenda ?? [])[$chave] ?? 0.0), 2);
    }

    private function gravarNoCadastro(string $tipo, int $id, string $campo, string $valor): void
    {
        $modelo = $tipo === 'cliente' ? Cliente::findOrFail($id) : Participante::findOrFail($id);
        $modelo->forceFill([$campo => $valor])->save();
    }

    /**
     * Tira o bloco INDISPONÍVEL antigo da fonte. O job trata toda chave de topo do resultado como
     * "já consultada" (`PersistenciaCnpj::chavesPersistidas`, a idempotência contra re-cobrança) e
     * pularia a fonte — a IM entraria no cadastro, o lote cobraria, e nada rodaria.
     */
    private function liberarBlocoAnterior(int $loteId, string $tipo, int $id, string $chave): void
    {
        $linha = ConsultaResultado::where('consulta_lote_id', $loteId)
            ->where($tipo === 'cliente' ? 'cliente_id' : 'participante_id', $id)
            ->first();
        if ($linha === null) {
            return;
        }

        $dados = (array) $linha->resultado_dados;
        unset($dados[$chave]);
        $linha->resultado_dados = $dados;
        $linha->save();
    }

    /** @return array{creditos: float} */
    private function despachar(ConsultaLote $lote, string $tipo, int $id, string $chave): array
    {
        $lote->tab_id = (string) Str::uuid();
        $job = $this->retry->montarJob($lote, $tipo, $id, [$chave]);
        $preco = round((float) (($job->precosVenda ?? [])[$chave] ?? 0.0), 2);

        if ($preco > 0) {
            $this->saldo->deduct($lote->user, $preco, 'consulta_retry', "Continuação da consulta #{$lote->id} ({$chave})", $lote);
        }

        try {
            // Mesmo envelope da reconsulta à la carte: o FecharRetryService estorna a fonte se
            // ela não entregar.
            Cache::put("consulta_retry_charge:{$lote->id}:{$tipo}:{$id}", ['fontes' => [$chave => $preco]], 86400);

            $this->liberarBlocoAnterior($lote->id, $tipo, $id, $chave);

            $lote->status = ConsultaLote::STATUS_PROCESSANDO;
            $lote->save();

            $alvosFontes = [['alvo_tipo' => $tipo, 'alvo_id' => $id, 'fonte' => $chave]];
            $loteId = $lote->id;

            Bus::batch([$job])
                ->name("consulta-completar-{$loteId}")
                ->finally(fn () => app(FecharRetryService::class)->fechar($loteId, $alvosFontes))
                ->dispatch();
        } catch (\Throwable $e) {
            if ($preco > 0) {
                $this->saldo->add($lote->user, $preco, 'consulta_retry_refund',
                    "Estorno — falha ao continuar a consulta #{$lote->id}", $lote);
            }
            $lote->status = ConsultaLote::STATUS_CONCLUIDO;
            $lote->save();

            throw $e;
        }

        return ['creditos' => $preco];
    }
}
