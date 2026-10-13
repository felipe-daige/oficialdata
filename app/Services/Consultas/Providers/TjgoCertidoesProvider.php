<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Tjgo\CertidaoTjgoConsulta;
use App\Services\Consultas\Tjgo\CertidaoTjgoTransporte;
use App\Support\Egresso\Egresso;

/** Certidões PF de primeiro/segundo grau e PJ de segundo, independente do Projudi de processos. */
class TjgoCertidoesProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'tjgo_certidoes';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        // Somente famílias documentais medidas; PJ primeiro grau continua manual.
        if (preg_match('#^tjgo-certidoes/(1|2)/(civel|criminal)/(pf|pj)/emitir$#', $slug, $m)
            && ($m[1] === '2' || $m[3] === 'pf')
            && config('consultas.providers.tjgo_certidoes.'.$m[2].'_'.$m[1].'g_'.$m[3].'_habilitado', false)) {
            $entrada = new CertidaoTjgoConsulta(strtoupper($m[3]), (int) $m[1], $m[2], $params);
            if ($entrada->faltantes() !== []) {
                return $this->falha('DADOS_INCOMPLETOS', 'O TJGO exige: '.implode(', ', $entrada->faltantes()).'.');
            }
            $sessao = 'tjgocert'.bin2hex(random_bytes(5));
            $saida = Egresso::para('tjgo_certidoes', $sessao);
            $proxy = $saida->url();
            $campos = $saida->campos();
            $solver = app(CapSolver::class);
            if ($saida->recusa() || $proxy === null || $campos === null || ! $solver->configurado()) {
                return $this->falha('EGRESSO_INDISPONIVEL', 'Saída residencial/solver indisponível.', 'retry');
            }
            $resultado = (new CertidaoTjgoTransporte($proxy))->emitirValidada($entrada,
                fn ($sk, $url) => $solver->resolverTurnstile($sk, $url, $campos));
            if ($resultado['motivo'] === 'PDF_VALIDADO') {
                return new RespostaProvider('sucesso', 200, ['data' => [$resultado['dados']]], billable: false, price: 0.0, origemRespondeu: true);
            }

            return $this->falha($resultado['motivo'], 'O TJGO não confirmou a certidão automática. Encaminhamento manual não determina veredito.',
                in_array($resultado['motivo'], ['REQUERIMENTO_MANUAL', 'DOCUMENTO_DIVERGENTE'], true) ? 'fatal' : 'retry');
        }

        return new RespostaProvider('fatal', 422, ['motivo' => 'NAO_HOMOLOGADA',
            'errors' => ['Modalidade automática TJGO não liberada neste ambiente. Nenhuma emissão ou cobrança realizada.']],
            billable: false, price: 0.0);
    }

    private function falha(string $motivo, string $mensagem, string $status = 'fatal'): RespostaProvider
    {
        return new RespostaProvider($status, $status === 'fatal' ? 422 : 503,
            ['motivo' => $motivo, 'errors' => [$mensagem]], $mensagem, billable: false, price: 0.0,
            origemRespondeu: in_array($motivo, ['REQUERIMENTO_MANUAL', 'DOCUMENTO_DIVERGENTE'], true) ? true : null);
    }
}
