<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Cartorio\CertidaoOnrPedidoService;
use App\Services\Consultas\Cartorio\ReconciliacaoCertidaoOnr;
use App\Services\Consultas\Contracts\FonteCertidaoDireta;
use App\Services\Consultas\Contracts\FonteReconciliavelPorLista;
use App\Services\Consultas\Providers\RpaRiDigitalCertidaoProvider;
use App\Services\Provedores\RegistroCustoProvedor;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Caminho próprio da certidão de inteiro teor do RI Digital: a CONFERÊNCIA (etapa 2, F1) e, atrás de
 * portão, o PEDIDO (etapa 1, F4).
 *
 * O `CaminhoDiretoResolver` usa `pronta()` para escolher quem CONFERE e `protocoloPronto()` +
 * `aplicavelPara()` para quem PROTOCOLA. Liberada, esta fonte confere todo pedido de certidão —
 * inclusive os protocolados pela revenda (mesma conta PJ) — e escolhe o anexo pela prova. O pedido
 * próprio exige ainda `consultas.registradores.direta.protocolo.certidao` e respeita o limite vigiado
 * (`...certidao.limite_pedidos`): cheio, a emissão fica na revenda antes de qualquer ato.
 * docs/provedores/onr/robos-matricula-certidao.md · docs/provedores/onr/pedido-proprio-certidao-plano.md
 *
 * Estende a vendida para herdar mapeamento, prazo do cartório, expediente, validador e a trava
 * `FonteExigeCodigoNoPdf` do motor. Nada testa `instanceof RegistradoresCertidaoFonte` (conferido
 * em 2026-10-08).
 */
class RegistradoresCertidaoDiretaFonte extends RegistradoresCertidaoFonte implements FonteCertidaoDireta, FonteReconciliavelPorLista
{
    /** Conferir é grátis no robô: denso no começo — no #85 o cartório emitiu 1,5 min depois do protocolo. */
    private const CADENCIA = [2, 5, 10, 15, 30];

    public function chave(): string
    {
        return 'registradores_certidao_direta';
    }

    public function provider(): string
    {
        return 'rpa_ridigital_certidao';
    }

    public function pronta(): bool
    {
        // Falha de transporte não autoriza voltar à conferência paga.
        return in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    /** Pedido próprio (F4): liberação da conferência E a chave do protocolo, desligada por padrão. */
    public function protocoloPronto(): bool
    {
        return $this->pronta() && (bool) config('consultas.registradores.direta.protocolo.certidao', false);
    }

    /**
     * Limite vigiado, PEGAJOSO por escopo: a compra que já tem intenção própria continua aqui mesmo com
     * o limite cheio — trocar de caminho no meio arriscaria dois atos pelo mesmo imóvel. Compra nova com
     * o limite cheio vai para a revenda ANTES de qualquer ato.
     */
    public function aplicavelPara(array $alvo): bool
    {
        if (! parent::aplicavelPara($alvo)) {
            return false;
        }
        if (CertidaoOnrPedidoService::intencaoDe($this->escopo($alvo)) !== null) {
            return true;
        }

        return CertidaoOnrPedidoService::pedidosProprios()
            < max(0, (int) config('consultas.registradores.direta.certidao.limite_pedidos', 1));
    }

    public function slug(): string
    {
        return RpaRiDigitalCertidaoProvider::SLUG_PEDIR;
    }

    public function params(array $alvo): array
    {
        return $this->contextoPedido($alvo) + [
            'finalidade' => self::finalidadeCertidao($alvo),
            'user_id' => $alvo['user_id'] ?? null,
            'referencia_tipo' => $alvo['referencia_tipo'] ?? null,
            'referencia_id' => $alvo['referencia_id'] ?? null,
            'documento' => $alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? '',
        ];
    }

    /**
     * Finalidade do portal (1-5, medida em 2026-10-13) a partir da do alvo, que segue a da visualização
     * (1-3). O "titular de direito real" é 3 lá e 4 aqui, e só vale quando veio explícito do alvo.
     */
    public static function finalidadeCertidao(array $alvo): string
    {
        $informada = (int) ($alvo['imovel_finalidade'] ?? 0);
        if (in_array($informada, [1, 2, 3], true)) {
            return [1 => '1', 2 => '2', 3 => '4'][$informada];
        }
        $padrao = (int) config('consultas.registradores.finalidade_padrao', 2);

        return in_array($padrao, [1, 2], true) ? (string) $padrao : '2';
    }

    public function reconciliarPedido(array $alvo): array
    {
        $pedido = CertidaoOnrPedidoService::intencaoDe($this->escopo($alvo));
        if ($pedido === null) {
            return ['respondeu' => false, 'correlacao' => []];
        }
        $protocolo = $pedido->correlacao['numero_pedido'] ?? null;
        if ($protocolo === null) {
            $candidatos = app(ReconciliacaoCertidaoOnr::class)->candidatos($pedido);
            // Zero candidatos logo depois do ato não prova ausência: o portal pode demorar a listar.
            if (! is_array($candidatos) || count($candidatos) !== 1) {
                return ['respondeu' => false, 'correlacao' => []];
            }
            $protocolo = $candidatos[0];
            app(CertidaoOnrPedidoService::class)->confirmar($pedido, $protocolo, null);
        }

        return ['respondeu' => true, 'correlacao' => ['numero_pedido' => $protocolo, '_pedido_certidao_id' => $pedido->id]];
    }

    public function blocoReconciliado(array $correlacao): array
    {
        $protocolo = trim((string) ($correlacao['numero_pedido'] ?? ''));

        return [$this->chave() => [
            'status_consulta' => 'EM_EMISSAO',
            'identificadores' => array_filter(['numero_pedido' => $protocolo], fn ($v) => $v !== ''),
            'mensagem' => 'O portal demorou a responder, mas o pedido foi protocolado no cartório'
                .($protocolo !== '' ? ' sob o protocolo '.$protocolo : '')
                .'. O emolumento já foi pago e a certidão é entregue assim que o cartório a emitir — não peça '
                .'de novo, seria um segundo pedido cobrado pelo mesmo imóvel.',
        ]];
    }

    public function motivoNadaProtocolado(): string
    {
        return 'O cartório não registrou o pedido e nenhum emolumento foi cobrado. O valor voltou ao seu saldo; '
            .'pode pedir de novo quando quiser.';
    }

    private function escopo(array $alvo): ?string
    {
        $base = parent::params($alvo);

        return CertidaoOnrPedidoService::escopoDe([
            'user_id' => $alvo['user_id'] ?? null, 'referencia_tipo' => $alvo['referencia_tipo'] ?? null,
            'referencia_id' => $alvo['referencia_id'] ?? null, 'uf' => $base['uf'] ?? '', 'municipio' => $base['municipio'] ?? '',
            'cartorio' => $base['cartorio'] ?? '', 'matricula' => $base['matricula'] ?? '', 'finalidade' => self::finalidadeCertidao($alvo),
        ], app(RegistroCustoProvedor::class)->loteAtual());
    }

    public function slugObter(array $alvo): string
    {
        return RpaRiDigitalCertidaoProvider::SLUG_CONFERIR;
    }

    public function paramsObter(array $alvo, array $correlacao): array
    {
        return ['protocolo' => (string) ($correlacao['numero_pedido'] ?? '')];
    }

    public function prazoInicialMinutos(): int
    {
        return self::CADENCIA[0];
    }

    public function intervaloVerificacaoMinutos(int $tentativa): int
    {
        if (isset(self::CADENCIA[$tentativa])) {
            return self::CADENCIA[$tentativa];
        }

        $denso = max(1, (int) config('consultas.registradores.certidao_prazo_inicial_minutos', 30));

        return $tentativa - count(self::CADENCIA) < $this->prazoEntregaMinutos() / $denso
            ? $denso
            : (int) config('consultas.registradores.certidao_intervalo_longo_minutos', 60);
    }

    /** A janela continua a da revenda; as conferências densas do começo são a mais. */
    public function maxVerificacoes(): int
    {
        return parent::maxVerificacoes() + count(self::CADENCIA);
    }

    public function mapearObter(array $data): array
    {
        $arquivo = (string) ($data['arquivo'] ?? '');
        $protocolo = strtoupper(trim((string) ($data['numero_pedido'] ?? '')));
        $caminhoValido = preg_match('/^[A-Z]{1,2}\d{6,}[A-Z]?$/D', $protocolo) === 1
            && preg_match('~^rpa/ridigital/certidao/'.preg_quote($protocolo, '~').'/[A-Za-z0-9]{6,20}\.pdf$~D', $arquivo) === 1;

        if (! $caminhoValido || ! Storage::disk('local')->exists($arquivo)) {
            Log::warning('Certidão própria: arquivo ausente ou fora do pedido', ['protocolo' => $protocolo]);

            return ['pronta' => false, 'bloco' => []];
        }

        $bytes = (string) Storage::disk('local')->get($arquivo);
        $sha256 = $data['sha256'] ?? null;
        if (! str_starts_with($bytes, '%PDF-')
            || ($sha256 !== null && (! is_string($sha256) || ! hash_equals(hash('sha256', $bytes), $sha256)))) {
            Log::warning('Certidão própria: integridade do PDF inválida', ['protocolo' => $protocolo]);

            return ['pronta' => false, 'bloco' => []];
        }

        $bloco = $this->mapearSucesso(['numero_pedido' => $data['numero_pedido'] ?? null]);
        unset($bloco['comprovante']);
        $bloco['comprovante_bytes_base64'] = base64_encode($bytes);

        return ['pronta' => true, 'bloco' => $bloco];
    }

    public function etapa2AindaProcessando(array $raw): bool
    {
        $erros = implode(' ', array_map('strval', (array) ($raw['errors'] ?? [])));

        return str_contains($erros, RpaRiDigitalCertidaoProvider::EM_ABERTO) || parent::etapa2AindaProcessando($raw);
    }
}
