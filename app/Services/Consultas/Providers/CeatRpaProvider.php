<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PjeCertidoes\CeatRpaDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use App\Support\Egresso\Egresso;
use Illuminate\Support\Facades\Log;

/**
 * CEAT "física" dos TRTs cujo sistema só abre num navegador de verdade (5, 11, 18) ou cujo PDF só o
 * `pdftotext` lê (7) — pelo nó `rpa-ceat` (`POST /ceat/emitir`). Medido em 2026-09-29, com negativa
 * (CNPJ da casa) e positiva (Banco do Brasil) reais em cada um; ver
 * docs/plataforma/camada-consultas/ceat-trt-direta.md.
 *
 * O robô emite, grava o PDF no volume compartilhado e devolve o texto. O veredito sai daqui, por
 * {@see CeatRpaDocumento}, no MESMO `data[0]` das outras estratégias da `ceat_trt_direta`.
 */
class CeatRpaProvider implements ConsultaProvider
{
    public function __construct(private ?RpaClient $rpa = null) {}

    public function nome(): string
    {
        return 'ceat_rpa';
    }

    /** @return list<int> */
    public static function trts(): array
    {
        return array_values(array_intersect(
            array_map('intval', (array) config('consultas.providers.ceat_rpa.trts', [])),
            [5, 7, 11, 18],
        ));
    }

    public const PONTO = 'trt%d_ceat_rpa';

    public static function ponto(int $trt): string
    {
        return sprintf(self::PONTO, $trt);
    }

    /** O nó está configurado E o egresso do TRT está de pé (5 e 11 exigem o residencial). */
    public static function pronta(int $trt): bool
    {
        return in_array($trt, self::trts(), true)
            && trim((string) config('rpa.ceat.base_url', '')) !== ''
            && trim((string) config('rpa.token', '')) !== ''
            && Egresso::pronto(self::ponto($trt));
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $trt = (int) ($params['trt'] ?? 0);
        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';

        if (! in_array($trt, self::trts(), true) || ! in_array(strlen($documento), [11, 14], true)) {
            return $this->resposta('fatal', 'Pedido de CEAT sem TRT atendido pelo robô ou sem CPF/CNPJ válido. Nada foi cobrado.', 0.0);
        }

        $nome = trim((string) ($params['nome_solicitante'] ?? ''));
        $cpf = preg_replace('/\D/', '', (string) ($params['cpf_solicitante'] ?? '')) ?? '';

        if ($trt === 18 && ($nome === '' || strlen($cpf) !== 11)) {
            return $this->resposta('fatal', 'A CEAT do TRT18 exige o nome completo e o CPF de quem pede — preencha no seu perfil. Nada foi cobrado.', 0.0);
        }

        $r = $this->rpa()->ceatEmitir($trt, $documento, $trt === 18 ? $nome : null, $trt === 18 ? $cpf : null);
        $custo = $this->custo($trt, (int) ($r['vouchers'] ?? 0), (int) ($r['tentativas'] ?? 1));

        if (($r['estado'] ?? '') !== 'SUCESSO') {
            $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');
            Log::warning('ceat-rpa: certidão não entregue', ['trt' => $trt, 'codigo' => $codigo, 'mensagem' => $r['mensagem'] ?? null]);

            return $this->resposta(
                in_array($codigo, ['CREDENCIAL_AUSENTE', 'RPA_NAO_CONFIGURADO'], true) ? 'fatal' : 'retry',
                "O TRT{$trt} não emitiu a certidão agora. Nada foi cobrado.",
                $custo,
            );
        }

        // A origem FALOU: recusou o documento. Não diz nada sobre existirem ações.
        if (($r['documento_recusado'] ?? false) === true) {
            return $this->resposta('fatal', "O TRT{$trt} recusou o documento informado. Nada foi cobrado.", $custo, origemRespondeu: true);
        }

        $doc = CeatRpaDocumento::de($trt, (string) ($r['texto'] ?? ''));
        $pdf = $this->lerArquivo((string) ($r['arquivo'] ?? ''));

        if (! $doc->ehCertidao()) {
            Log::info('ceat-rpa: texto sem certidão', ['trt' => $trt, 'amostra' => mb_substr((string) ($r['texto'] ?? ''), 0, 200)]);

            return $this->resposta('retry', "O TRT{$trt} devolveu um documento que não pôde ser lido.", $custo);
        }

        return $this->resposta('sucesso', null, $custo, [
            'veredito' => $doc->veredito(),
            'certidao_codigo' => $doc->codigo(),
            'certidao_numero' => $doc->numero(),
            'emissao_data' => $doc->emissao(),
            'data_validade' => $doc->validade(),
            'trt' => $trt,
            'acervo' => $doc->acervo(),
            'documento_certidao' => $doc->documento(),
            'documento_consultado' => $documento,
            'total_declarado' => $doc->totalDeclarado(),
            'processos_por_vara' => $doc->processosPorVara(),
            'processos_por_nome' => $doc->processosPorNome(),
            'comprovante_bytes_base64' => $pdf !== null ? base64_encode($pdf) : null,
        ], origemRespondeu: true);
    }

    /** Custo de captcha da chamada: vouchers da AWS + o captcha próprio de cada TRT, por volta. */
    private function custo(int $trt, int $vouchers, int $tentativas): float
    {
        $c = (array) config('consultas.providers.ceat_rpa', []);

        return round($vouchers * (float) ($c['custo_voucher_aws'] ?? 0.008) + match ($trt) {
            11 => max(1, $tentativas) * (float) ($c['custo_recaptcha'] ?? 0.015),
            18 => 2 * max(1, $tentativas) * (float) ($c['custo_captcha_imagem'] ?? 0.004),
            default => 0.0,
        }, 4);
    }

    /** O PDF que o robô gravou em `storage/app/rpa/ceat/…`: lido e apagado (a fonte o arquiva). */
    private function lerArquivo(string $relativo): ?string
    {
        if (! preg_match('#^rpa/ceat/[A-Za-z0-9._-]+\.pdf$#', $relativo)) {
            return null;
        }
        $caminho = storage_path('app/'.$relativo);
        $bytes = is_file($caminho) ? (string) file_get_contents($caminho) : '';
        @unlink($caminho);

        return str_starts_with($bytes, '%PDF') ? $bytes : null;
    }

    /** @param  array<string, mixed>  $dados */
    private function resposta(string $status, ?string $mensagem, float $price, array $dados = [], ?bool $origemRespondeu = null): RespostaProvider
    {
        return new RespostaProvider(
            $status,
            $status === 'sucesso' ? 200 : 0,
            $dados !== [] ? ['data' => [$dados]] : ['errors' => $mensagem !== null ? [$mensagem] : [], 'data' => []],
            $mensagem,
            billable: false,
            price: $price,
            origemRespondeu: $origemRespondeu,
        );
    }

    private function rpa(): RpaClient
    {
        return $this->rpa ??= app(RpaClient::class);
    }
}
