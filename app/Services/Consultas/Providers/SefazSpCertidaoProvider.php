<?php

namespace App\Services\Consultas\Providers;

use App\Jobs\AvisarFalhaSefazSpAdminJob;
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
 * válido e, no mesmo dia, CPF (primeira emissão por CPF medida às 09h37). Sem fallback pago.
 */
class SefazSpCertidaoProvider implements ConsultaProvider
{
    public function __construct(private ?RpaClient $rpa = null) {}

    /** CNPJ numérico (o SIDEB recebe a base de 8 dígitos) ou CPF, com DV válido. */
    public static function documentoAutorizado(string $documento): bool
    {
        return preg_match('/^(\d{11}|\d{14})$/', $documento) === 1 && Documento::valido($documento);
    }

    /** O que o SIDEB recebe e devolve no link: base de 8 dígitos do CNPJ ou o CPF inteiro. */
    public static function base(string $documento): string
    {
        return strlen($documento) === 11 ? $documento : substr($documento, 0, 8);
    }

    public function nome(): string
    {
        return 'sefaz_sp_certidao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        if (! self::documentoAutorizado($documento)) {
            return $this->falha('fatal', 'A certidão de SP pelo SIDEB precisa de CNPJ ou CPF válido.');
        }

        $r = ($this->rpa ??= app(RpaClient::class))->sefazSpCertidao($documento, $params['pedido_id'] ?? null);
        $respondeu = isset($r['origem_respondeu']) ? (bool) $r['origem_respondeu'] : null;
        $codigo = (string) ($r['codigo'] ?? '');

        if (($r['estado'] ?? '') === 'POSITIVA') {
            return $this->positiva($documento, $r);
        }
        if (($r['estado'] ?? '') === 'POSITIVA_COM_EFEITO_NEGATIVA') {
            return $this->positivaComEfeitoSemPdf($documento, $r);
        }
        if ($codigo === 'FORA_DO_HORARIO_ORIGEM') {
            return $this->falha('retry', 'O SIDEB atende em dias úteis, das 6h às 21h. A consulta será refeita no horário da origem.', false);
        }
        if ($codigo === 'RELOGIN_FALHOU') {
            // Sem login, toda CND de SP para até alguém olhar: log + WhatsApp do admin (1 por hora).
            Log::warning('SefazSp: relogin automático do gov.br falhou', ['motivo' => $r['motivo'] ?? null, 'rodadas' => $r['rodadas'] ?? null]);
            AvisarFalhaSefazSpAdminJob::avisar('RELOGIN_FALHOU', isset($r['motivo']) ? (string) $r['motivo'] : null);

            return $this->falha('retry', 'Não conseguimos entrar no portal da Fazenda de SP agora. A consulta será refeita.', false);
        }
        if ($codigo === 'RPA_INALCANCAVEL') {
            AvisarFalhaSefazSpAdminJob::avisar('INALCANCAVEL');
        }
        if (in_array($codigo, ['CONFERIR_ATO_ANTERIOR', 'RESULTADO_INDETERMINADO_SEM_REPETICAO'], true)) {
            AvisarFalhaSefazSpAdminJob::avisar('TRAVA', $codigo);
        }
        $pdf = base64_decode((string) ($r['pdf_base64'] ?? ''), true);
        if (($r['estado'] ?? '') !== 'SUCESSO'
            || ! in_array($r['resultado_origem'] ?? 'Negativa', ['Negativa', CertidaoSpDocumento::RESULTADO_CPEN], true)
            || ! is_string($pdf) || ! str_starts_with($pdf, '%PDF-')
            || strlen($pdf) > 5 * 1024 * 1024 || ! is_string($r['sha256'] ?? null)
            || ! hash_equals($r['sha256'], hash('sha256', $pdf))) {
            $this->avisarCpen($r, 'o PDF não veio ou não confere com o hash; pedido sem cobrança');

            return $this->falha('retry', 'SP não entregou PDF original conferível; não repetimos a emissão automaticamente.', $respondeu);
        }

        $dados = CertidaoSpDocumento::deTexto(TextoPdf::melhorEsforco($pdf, true), $documento, $r);
        if ($dados === null) {
            $this->avisarCpen($r, 'o texto do PDF não conferiu; pedido sem cobrança');

            return $this->falha('retry', 'O PDF SP, o alvo, o escopo ou a data do link da origem não conferem. Nenhum veredito ou vencimento foi atribuído.', true);
        }
        $this->avisarCpen($r, 'entregue com PDF');

        return new RespostaProvider('sucesso', 200, $dados + [
            'tipo_consulta' => strlen($documento) === 11 ? 'cpf' : 'cnpj', 'certidao_pdf_base64' => base64_encode($pdf),
            'certidao_pdf_sha256' => hash('sha256', $pdf),
        ], billable: false, price: 0.0, origemRespondeu: true);
    }

    private function avisarCpen(array $r, string $desfecho): void
    {
        if (($r['resultado_origem'] ?? null) === CertidaoSpDocumento::RESULTADO_CPEN) {
            AvisarFalhaSefazSpAdminJob::primeiraCpen($desfecho);
        }
    }

    private function positivaComEfeitoSemPdf(string $documento, array $r): RespostaProvider
    {
        $base = self::base($documento);
        $emissao = CertidaoSpDocumento::dataOrigem($r['data_emissao_origem'] ?? null);
        if (($r['documento_base_origem'] ?? null) !== $base || ($r['certidao_emitida'] ?? null) !== true
            || ($r['resultado_origem'] ?? null) !== CertidaoSpDocumento::RESULTADO_CPEN
            || ! empty($r['pdf_base64']) || $emissao === null) {
            $this->avisarCpen(['resultado_origem' => CertidaoSpDocumento::RESULTADO_CPEN], 'o retorno sem PDF não conferiu; pedido sem cobrança');

            return $this->falha('retry', 'O resultado da certidão de SP não confere com o alvo ou a data da origem.', true);
        }
        $this->avisarCpen($r, 'entregue sem PDF (a origem confirmou a emissão sem oferecer o arquivo)');

        return new RespostaProvider('sucesso', 200, [
            'documento' => $documento, 'documento_base' => $base, 'tipo_consulta' => strlen($documento) === 11 ? 'cpf' : 'cnpj',
            'situacao' => CertidaoSpDocumento::SITUACAO_CPEN, 'resultado_conferido_com_origem' => true,
            'data_emissao' => $emissao->toDateString(),
            'data_emissao_origem_original' => $r['data_emissao_origem'],
            'escopo' => 'tributos_estaduais_e_divida_ativa', 'abrange_matriz_filiais' => strlen($documento) === 14,
            'observacao_origem' => 'O SIDEB confirmou a emissão sem disponibilizar o PDF.',
        ], billable: false, price: 0.0, origemRespondeu: true);
    }

    /**
     * Com débito vinculado o SIDEB não emite: devolve `resultado=Positiva` e não há PDF. O robô só
     * diz POSITIVA quando URL (resultado, CNPJ base, data) e texto da origem concordam.
     */
    private function positiva(string $documento, array $r): RespostaProvider
    {
        $base = self::base($documento);
        $data = $r['data_consulta_origem'] ?? null;
        if (($r['documento_base_origem'] ?? null) !== $base || ($r['certidao_emitida'] ?? null) !== false
            || ($r['resultado_origem'] ?? null) !== 'Positiva' || ! empty($r['pdf_base64'])
            || CertidaoSpDocumento::dataOrigem($data) === null) {
            return $this->falha('retry', 'SP respondeu sem certidão, mas o retorno não confere com o alvo. Nenhum veredito foi atribuído.', true);
        }

        return new RespostaProvider('sucesso', 200, [
            'documento' => $documento, 'documento_base' => $base, 'tipo_consulta' => strlen($documento) === 11 ? 'cpf' : 'cnpj',
            'situacao' => 'POSITIVA', 'resultado_conferido_com_origem' => true,
            'data_consulta_origem' => $data,
            'escopo' => 'tributos_estaduais_e_divida_ativa', 'abrange_matriz_filiais' => strlen($documento) === 14,
            'observacao_origem' => 'O SIDEB não emitiu a certidão negativa: há débitos tributários estaduais ou de dívida ativa vinculados ao '
                .(strlen($documento) === 11 ? 'CPF' : 'CNPJ').'. A lista só abre para o titular, representante ou procurador.',
        ], billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $status, string $mensagem, ?bool $respondeu = null): RespostaProvider
    {
        return new RespostaProvider($status, 0, ['errors' => [$mensagem]], $mensagem,
            billable: false, price: 0.0, origemRespondeu: $respondeu);
    }
}
