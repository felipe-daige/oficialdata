<?php

namespace App\Services\Consultas\Tjgo;

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\SaldoService;
use App\Support\AccountContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrcamentoCertidao
{
    public const COTANDO = 'orcamento';

    public const AGUARDA = 'aguarda_aprovacao';

    public const CANCELADO = 'cancelado';

    public const PREVIOS = [self::COTANDO, self::AGUARDA];

    public function solicitar(User $dono, string $fonte, string $tipo, int $id, string $documento, array $contexto): CertidaoPedido
    {
        return DB::transaction(function () use ($dono, $fonte, $tipo, $id, $documento, $contexto) {
            User::whereKey($dono->id)->lockForUpdate()->firstOrFail();
            $existente = CertidaoPedido::where('user_id', $dono->id)->where('tipo', $fonte)
                ->where('alvo_tipo', $tipo)->where($tipo.'_id', $id)
                ->whereIn('estado', [...self::PREVIOS, ...CertidaoPedido::ABERTOS])->first();
            if ($existente) {
                return $existente;
            }

            return CertidaoPedido::create([
                'user_id' => $dono->id, $tipo.'_id' => $id, 'alvo_tipo' => $tipo,
                'alvo_documento' => $documento, 'tipo' => $fonte,
                'entrega' => CertidaoPedido::ENTREGA_EMAIL, 'estado' => self::COTANDO,
                'alvo_contexto' => ['pedido' => $contexto, 'preco' => ['total' => 0]],
                'correlacao' => ['solicitado_por' => $this->ator($dono), 'protocolo_interno' => 'TJGO-'.Str::ulid()],
                'solicitado_em' => now(),
            ]);
        });
    }

    public function cotar(CertidaoPedido $pedido, User $operador, array $dados): void
    {
        DB::transaction(function () use ($pedido, $operador, $dados) {
            $p = CertidaoPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $this->exigir(in_array($p->estado, self::PREVIOS, true), 'Este pedido já foi aprovado ou encerrado.');
            $custas = (int) round((float) $dados['custas'] * 100);
            $servico = (int) round((float) $dados['servico'] * 100);
            $this->exigir($custas > 0 && $servico >= 0, 'Informe as custas reais e o preço do serviço.');
            $c = (array) $p->correlacao;
            $c['orcamento'] = [
                'versao' => (string) Str::uuid(), 'custas_centavos' => $custas,
                'servico_centavos' => $servico, 'total_centavos' => $custas + $servico,
                'escopo' => $dados['escopo'], 'distribuidor' => $dados['distribuidor'],
                'referencia_custas' => $dados['referencia_custas'],
                'prazo_dias' => (int) $dados['prazo_dias'],
                'expira_em' => now()->addDays((int) $dados['validade_dias'])->toIso8601String(),
                'cotado_por' => $operador->id, 'cotado_em' => now()->toIso8601String(),
            ];
            $p->update(['estado' => self::AGUARDA, 'correlacao' => $c]);
        });
    }

    public function aprovar(CertidaoPedido $pedido, User $dono, string $versao): CertidaoPedido
    {
        return DB::transaction(function () use ($pedido, $dono, $versao) {
            $p = CertidaoPedido::whereKey($pedido->id)->where('user_id', $dono->id)->lockForUpdate()->firstOrFail();
            $c = (array) $p->correlacao;
            $o = $c['orcamento'] ?? [];
            $this->exigir(hash_equals((string) ($o['versao'] ?? ''), $versao), 'O orçamento mudou. Confira o valor atualizado antes de aprovar.');
            if (isset($c['aprovado_em']) && $p->consulta_lote_id) {
                return $p; // reenvio não debita outra vez
            }
            $this->exigir($p->estado === self::AGUARDA, 'Não há orçamento para aprovar.');
            $this->exigir(now()->lt(\Carbon\Carbon::parse($o['expira_em'])), 'O orçamento expirou. Peça uma nova cotação à equipe.');
            $alvo = $p->alvo_tipo === 'cliente' ? $p->cliente : $p->participante;
            $this->exigir($alvo && (int) $alvo->user_id === $dono->id
                && \App\Support\Documento::normalizar((string) $alvo->documento) === $p->alvo_documento,
                'O cadastro do alvo foi alterado. Solicite outro orçamento.');
            $total = $o['total_centavos'] / 100;
            $saldo = app(SaldoService::class);
            $this->exigir($saldo->hasEnough($dono, $total), $saldo->motivoIndisponibilidade($dono, $total) ?? 'Saldo insuficiente.');

            // 🔴 O total aprovado embute CUSTAS JUDICIAIS (`custas_centavos`): dinheiro nosso que sai
            // para o tribunal e não volta, a mesma natureza do emolumento de cartório. Crédito de
            // campanha não paga isso. Quem é fonte de repasse sai do registry, nunca de lista à mão,
            // então fonte nova já nasce coberta e uma fonte que deixe de ser de repasse se corrige
            // sozinha aqui.
            $parcelaSemCortesia = \App\Services\Analista\ParcelaSemCortesia::de([$p->tipo], [$p->tipo => $total]);
            $this->exigir(
                $parcelaSemCortesia <= 0 || $saldo->saldoProprioSuficiente($dono, $total, $parcelaSemCortesia),
                $saldo->motivoSaldoProprio()
            );
            $lote = ConsultaLote::create([
                'user_id' => $dono->id, 'cliente_id' => $p->cliente_id, 'plano_id' => null,
                'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1,
                'creditos_cobrados' => $total, 'tab_id' => (string) Str::uuid(),
                'fontes_selecionadas' => [$p->tipo], 'processado_em' => now(),
            ]);
            $this->exigir((bool) $saldo->debitar($dono, $total, 'consulta_lote', 'Certidão TJGO — orçamento #'.$p->id.' aprovado', $lote, parcelaSemCortesia: $parcelaSemCortesia), 'Não foi possível debitar o saldo.');
            if ($p->participante_id) {
                $lote->participantes()->attach($p->participante_id);
            }
            $bloco = ['status' => 'Em andamento', 'status_consulta' => 'EM_EMISSAO',
                'mensagem' => 'Orçamento aprovado. A equipe acompanhará a emissão no TJGO.'];
            ConsultaResultado::create([
                'consulta_lote_id' => $lote->id, 'cliente_id' => $p->cliente_id,
                'participante_id' => $p->participante_id, 'alvo_tipo' => $p->alvo_tipo,
                'alvo_documento' => $p->alvo_documento, 'status' => ConsultaResultado::STATUS_SUCESSO,
                'resultado_dados' => [$p->tipo => $bloco], 'consultado_em' => now(),
            ]);
            $ctx = (array) $p->alvo_contexto;
            $ctx['preco'] = ['total' => $total, 'emolumento' => $o['custas_centavos'] / 100, 'servico' => $o['servico_centavos'] / 100];
            $ctx['operador'] = ['Nome/Razão social' => $ctx['pedido']['nome'], 'Documento' => $p->alvo_documento,
                'Distribuidor' => $o['distribuidor'], 'Escopo aprovado' => $o['escopo'],
                'Custas aprovadas (R$)' => number_format($o['custas_centavos'] / 100, 2, ',', '.')]
                + $ctx['pedido'];
            $c['aprovado_em'] = now()->toIso8601String();
            $c['aprovado_por'] = $this->ator($dono);
            $p->update(['estado' => CertidaoPedido::SOLICITADA, 'consulta_lote_id' => $lote->id,
                'correlacao' => $c, 'alvo_contexto' => $ctx,
                'proxima_verificacao_em' => now()->addDays($o['prazo_dias'])]);

            return $p;
        });
    }

    public function cancelar(CertidaoPedido $pedido, User $dono): void
    {
        DB::transaction(function () use ($pedido, $dono) {
            $p = CertidaoPedido::whereKey($pedido->id)->where('user_id', $dono->id)->lockForUpdate()->firstOrFail();
            $this->exigir(in_array($p->estado, self::PREVIOS, true), 'Pedido já aprovado: fale com a equipe para conferir a emissão e o pagamento.');
            $p->update(['estado' => self::CANCELADO, 'concluido_em' => now()]);
        });
    }

    /** Registra um pagamento já realizado pelo operador. Não emite guia nem acessa banco. */
    public function registrarProtocolo(CertidaoPedido $pedido, array $dados, ?\Illuminate\Http\UploadedFile $comprovante): void
    {
        DB::transaction(function () use ($pedido, $dados, $comprovante) {
            $p = CertidaoPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $c = (array) $p->correlacao;
            $this->exigir(isset($c['aprovado_em']) && in_array($p->estado, CertidaoPedido::ABERTOS, true), 'O cliente precisa aprovar o orçamento antes da emissão.');
            $o = $c['orcamento'];
            $valor = (int) round((float) $dados['valor_pago'] * 100);
            $this->exigir($valor === $o['custas_centavos'], 'O pagamento deve corresponder às custas aprovadas. Confira a guia antes de prosseguir.');
            if (! isset($c['pagamento'])) {
                $this->exigir($comprovante !== null, 'Anexe o comprovante do pagamento já realizado.');
                $path = 'atendimento-tjgo/pagamentos/'.$p->id.'/'.Str::uuid().'.pdf';
                $this->exigir(\Illuminate\Support\Facades\Storage::disk('local')->put($path, file_get_contents($comprovante->getRealPath())), 'Não foi possível guardar o comprovante.');
                $c['pagamento'] = ['guia' => $dados['guia'], 'valor_centavos' => $valor,
                    'pago_em' => $dados['pago_em'], 'comprovante_path' => $path,
                    'registrado_em' => now()->toIso8601String(), 'registrado_por' => $this->ator($p->user)];
                app(\App\Services\Provedores\RegistroCustoProvedor::class)->registrarEmolumento(
                    'tjgo_custas', $p->tipo, $valor / 100, $p->consulta_lote_id,
                    \App\Models\Account::where('owner_user_id', $p->user_id)->value('id'),
                );
            } else {
                $this->exigir($c['pagamento']['guia'] === $dados['guia'], 'Já existe pagamento registrado para outra guia. Não pague novamente.');
            }
            $c = array_merge($c, ['protocolo' => $dados['protocolo'],
                'observacao' => $dados['observacao'] ?? '', 'protocolado_em' => now()->toIso8601String()]);
            $p->update(['correlacao' => $c]); // preserva a previsão aceita na aprovação
        });
    }

    private function ator(User $dono): int
    {
        return app()->bound(AccountContext::class) ? app(AccountContext::class)->actor()->id : $dono->id;
    }

    private function exigir(bool $condicao, string $mensagem): void
    {
        if (! $condicao) {
            throw ValidationException::withMessages(['pedido' => $mensagem]);
        }
    }
}
