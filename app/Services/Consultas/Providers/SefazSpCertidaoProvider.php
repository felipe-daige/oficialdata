<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\SefazSp\CertidaoSpDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use Illuminate\Support\Facades\Log;

/**
 * SIDEB (Certidão Única SFP/PGE-SP) pelo robô próprio. Desde 08/12/2026 o robô reloga sozinho no
 * gov.br pelo e-CNPJ quando a sessão caiu, então o piloto de 3 CNPJs acabou: qualquer CNPJ numérico
 * válido. CPF/CPEN seguem fora (não medidos). Sem fallback pago.
 */
class SefazSpCertidaoProvider implements ConsultaProvider
{
    public function __construct(private ?RpaClient $rpa = null) {}

    /** CNPJ numérico com DV válido; o SIDEB só recebe a base de 8 dígitos. */
    public static function documentoAutorizado(string $documento): bool
    {
        return preg_match('/^\d{14}$/', $documento) === 1 && Documento::valido($documento);
    }

    public function nome(): string
    {
        return 'sefaz_sp_certidao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        if (($params['tipo'] ?? 'cnpj') !== 'cnpj' || ! self::documentoAutorizado($documento)) {
            return $this->falha('fatal', 'A certidão de SP pelo SIDEB atende só CNPJ válido.');
        }

        $r = ($this->rpa ??= app(RpaClient::class))->sefazSpCertidao($documento, $params['pedido_id'] ?? null);
        $respondeu = isset($r['origem_respondeu']) ? (bool) $r['origem_respondeu'] : null;
        $codigo = (string) ($r['codigo'] ?? '');

        if (($r['estado'] ?? '') === 'POSITIVA') {
            return $this->positiva($documento, $r);
        }
        if ($codigo === 'FORA_DO_HORARIO_ORIGEM') {
            return $this->falha('retry', 'O SIDEB atende em dias úteis, das 6h às 21h. A consulta será refeita no horário da origem.', false);
        }
        if ($codigo === 'RELOGIN_FALHOU') {
            // O aviso: sem login, toda CND de SP para até alguém olhar. O status da fonte degrada sozinho
            // pelas falhas; o log diz o motivo (freio, captcha recusado, Login Único fora).
            Log::warning('SefazSp: relogin automático do gov.br falhou', ['motivo' => $r['motivo'] ?? null, 'rodadas' => $r['rodadas'] ?? null]);

            return $this->falha('retry', 'Não conseguimos entrar no portal da Fazenda de SP agora. A consulta será refeita.', false);
        }
        $pdf = base64_decode((string) ($r['pdf_base64'] ?? ''), true);
        if (($r['estado'] ?? '') !== 'SUCESSO' || ! is_string($pdf) || ! str_starts_with($pdf, '%PDF-')
            || strlen($pdf) > 5 * 1024 * 1024 || ! is_string($r['sha256'] ?? null)
            || ! hash_equals($r['sha256'], hash('sha256', $pdf))) {
            return $this->falha('retry', 'SP não entregou PDF original conferível; não repetimos a emissão automaticamente.', $respondeu);
        }

        $dados = CertidaoSpDocumento::deTexto(TextoPdf::melhorEsforco($pdf, true), $documento, $r);
        if ($dados === null) {
            return $this->falha('retry', 'O PDF SP, o alvo, o escopo ou a data do link da origem não conferem. Nenhum veredito ou vencimento foi atribuído.', true);
        }

        return new RespostaProvider('sucesso', 200, $dados + [
            'tipo_consulta' => 'cnpj', 'certidao_pdf_base64' => base64_encode($pdf),
            'certidao_pdf_sha256' => hash('sha256', $pdf),
        ], billable: false, price: 0.0, origemRespondeu: true);
    }

    /**
     * Com débito vinculado o SIDEB não emite: devolve `resultado=Positiva` e não há PDF. O robô só
     * diz POSITIVA quando URL (resultado, CNPJ base, data) e texto da origem concordam.
     */
    private function positiva(string $documento, array $r): RespostaProvider
    {
        $base = substr($documento, 0, 8);
        $data = (string) ($r['data_consulta_origem'] ?? '');
        if (($r['documento_base_origem'] ?? null) !== $base || ($r['certidao_emitida'] ?? null) !== false
            || ! preg_match('/^\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}:\d{2}$/', $data)) {
            return $this->falha('retry', 'SP respondeu sem certidão, mas o retorno não confere com o alvo. Nenhum veredito foi atribuído.', true);
        }

        return new RespostaProvider('sucesso', 200, [
            'documento' => $documento, 'documento_base' => $base, 'tipo_consulta' => 'cnpj',
            'situacao' => 'POSITIVA', 'resultado_conferido_com_origem' => true,
            'data_consulta_origem' => $data,
            'escopo' => 'tributos_estaduais_e_divida_ativa', 'abrange_matriz_filiais' => true,
            'observacao_origem' => 'O SIDEB não emitiu a certidão negativa: há débitos tributários estaduais ou de dívida ativa vinculados ao CNPJ. A lista só abre para sócio, representante ou procurador.',
        ], billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $status, string $mensagem, ?bool $respondeu = null): RespostaProvider
    {
        return new RespostaProvider($status, 0, ['errors' => [$mensagem]], $mensagem,
            billable: false, price: 0.0, origemRespondeu: $respondeu);
    }
}
