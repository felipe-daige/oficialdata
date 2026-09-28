<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Mte\CertidaoMteDocumento;
use App\Services\Consultas\Mte\MteCertidaoService;
use App\Support\Documento;
use Illuminate\Support\Facades\Log;

/**
 * Certidão de Débitos Trabalhistas do MTE pelo eProcesso da SIT — caminho direto da
 * `mte_certidao_debitos`, que a revenda cobrava a R$ 0,275 médio (20 chamadas até 2026-09-27). Na
 * origem a certidão é gratuita, e a tela logada emite para QUALQUER CPF/CNPJ (provado 2026-09-28).
 *
 * Não fala HTTP: delega ao {@see MteCertidaoService}, que entrega o pedido ao atendente no Chrome
 * logado do `rpa-1`. O veredito sai daqui, pelo texto do PDF ({@see CertidaoMteDocumento}).
 *
 * 🔴 **SEM FALLBACK** (decisão do dono, 2026-09-28): sessão caída ou atendente parado é `fatal`,
 * sem cobrar — não cai na revenda paga e não é `retry`, porque reenfileirar não traz de volta o
 * login humano. Doc: docs/plataforma/rpa/mte-certidao.md.
 */
class MteCertidoesProvider implements ConsultaProvider
{
    public function __construct(private ?MteCertidaoService $mte = null) {}

    public function nome(): string
    {
        return 'mte_sit';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = Documento::normalizar((string) ($params['documento'] ?? $params['cnpj'] ?? $params['cpf'] ?? '')) ?? '';

        if (! in_array(strlen($documento), [11, 14], true)) {
            return $this->falha('fatal', 'Pedido ao MTE sem CPF ou CNPJ válido.');
        }

        $r = ($this->mte ??= app(MteCertidaoService::class))->emitir($documento);
        $status = (string) ($r['status'] ?? 'erro');

        if ($status === 'sessao_expirada' || $status === 'indisponivel') {
            Log::warning('mte: emissão sem sessão', ['status' => $status]);

            return $this->falha(
                'fatal',
                'A emissão da certidão do MTE está fora do ar agora. Isso não diz nada sobre existirem débitos. Nada foi cobrado.',
            );
        }

        // A origem FALOU: recusou o documento. `fatal` sem cobrar e sem voto no breaker — documento
        // ruim de um cliente não tira a fonte da venda para todos.
        if ($status === 'documento_recusado') {
            $recado = trim((string) ($r['mensagem'] ?? ''));

            return $this->falha(
                'fatal',
                'O MTE não emitiu a certidão'.($recado !== '' ? ": \"{$recado}\"" : '').'. Nada foi cobrado.',
                origemRespondeu: true,
            );
        }

        if ($status !== 'sucesso') {
            return $this->falha('retry', (string) ($r['mensagem'] ?? 'O atendente do MTE não concluiu.'));
        }

        $doc = CertidaoMteDocumento::deTexto((string) ($r['texto'] ?? ''));

        return new RespostaProvider('sucesso', 200, ['data' => [[
            'veredito' => $doc->veredito(),
            'codigo' => $doc->codigo(),
            'emissao_data' => $doc->emissao(),
            'processos' => $doc->processos(),
            'documento_certidao' => $doc->documento(),
            'documento_consultado' => $documento,
            // Relativo a `storage/app`; o job adota via `MteCertidaoDebitosDiretaFonte::arquivoDoRpa()`.
            'arquivo_rpa' => $r['arquivo'] ?? null,
        ]]], null, billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $status, string $mensagem, ?bool $origemRespondeu = null): RespostaProvider
    {
        return new RespostaProvider(
            $status,
            0,
            ['errors' => [$mensagem], 'data' => []],
            $mensagem,
            billable: false,
            price: 0.0,
            origemRespondeu: $origemRespondeu,
        );
    }
}
