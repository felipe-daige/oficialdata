<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteCertidaoDireta;
use App\Services\Consultas\Contracts\FonteEtapa2Processando;
use App\Services\Consultas\Providers\RpaRiDigitalVmProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Storage;

/** Conferência da matrícula na conta PJ. Pedido próprio permanece fechado até homologação. */
class RegistradoresMatriculaDiretaFonte extends RegistradoresMatriculaFonte implements FonteCertidaoDireta, FonteEtapa2Processando
{
    public function chave(): string
    {
        return 'registradores_matricula_direta';
    }

    public function provider(): string
    {
        return 'rpa_ridigital_vm';
    }

    public function pronta(): bool
    {
        return app(RpaClient::class)->configurado() && config('rpa.onr.base_url', '') !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function protocoloPronto(): bool
    {
        return $this->pronta() && (bool) config('consultas.registradores.direta.protocolo.matricula', false);
    }

    public function slug(): string
    {
        return 'ri/vm/pedir';
    }

    public function params(array $alvo): array
    {
        $contexto = $this->contextoPedido($alvo);

        return $contexto + ['finalidade' => (string) $this->finalidadeDe($alvo),
            'user_id' => $alvo['user_id'] ?? null, 'referencia_tipo' => $alvo['referencia_tipo'] ?? null,
            'referencia_id' => $alvo['referencia_id'] ?? null,
            'documento' => $alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''];
    }

    public function intervaloVerificacaoMinutos(int $tentativa): int
    {
        $cadencia = (array) config('consultas.registradores.direta.matricula.cadencia_minutos', [1, 2, 5, 10, 30]);

        return max(1, (int) ($cadencia[min(max(0, $tentativa - 1), count($cadencia) - 1)] ?? 30));
    }

    public function maxVerificacoes(): int
    {
        return max(1, (int) config('consultas.registradores.direta.matricula.max_verificacoes', 48));
    }

    public function slugObter(array $alvo): string
    {
        return 'ri/vm/conferir';
    }

    public function paramsObter(array $alvo, array $correlacao): array
    {
        return ['protocolo' => (string) ($correlacao['numero_pedido'] ?? '')];
    }

    public function etapa2AindaProcessando(array $raw): bool
    {
        return str_contains(implode(' ', (array) ($raw['errors'] ?? [])), RpaRiDigitalVmProvider::EM_ABERTO);
    }

    public function reconciliarPedido(array $alvo): array
    {
        $lista = app(RpaClient::class)->riVmListagem();
        if (! in_array($lista['estado'] ?? '', ['SUCESSO', 'VAZIO'], true)) {
            return ['respondeu' => false, 'correlacao' => []];
        }
        $r = app(\App\Services\Consultas\Cartorio\ReconciliacaoMatriculaOnr::class)
            ->resultadoNaLista($this->contextoPedido($alvo), (array) ($lista['pedidos'] ?? []));

        // A lista só RECUPERA. Depois de um clique ambíguo, ausência nela não prova que o ato não
        // aconteceu (lote 975, 2026-10-16: "nada foi protocolado" sobre o VM031346102 pago) — fica
        // inconclusivo, e o `AcompanharMatriculaOnrJob` segue procurando e entrega se aparecer.
        if ($r['protocolo'] === null) {
            return ['respondeu' => false, 'correlacao' => []];
        }

        return ['respondeu' => $r['respondeu'], 'correlacao' => ['numero_pedido' => $r['protocolo']]];
    }

    public function mapearObter(array $data): array
    {
        $protocolo = (string) ($data['numero_pedido'] ?? '');
        if (! ($data['prova']['achado'] ?? false) || ! app(RpaRiDigitalVmProvider::class)->arquivoIntegro($data, $protocolo)) {
            return ['pronta' => false, 'bloco' => []];
        }
        $bloco = $this->mapearSucesso(['numero_pedido' => $protocolo]);
        unset($bloco['comprovante']);
        $bloco['comprovante_bytes_base64'] = base64_encode(Storage::disk('local')->get($data['arquivo']));

        return ['pronta' => true, 'bloco' => $bloco];
    }
}
