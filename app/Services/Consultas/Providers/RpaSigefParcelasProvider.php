<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Dto\SigefParcelasResultadoV1;
use App\Services\Rpa\RpaClient;

/** Uma tentativa própria, sem chamada InfoSimples, inclusive na falha. */
class RpaSigefParcelasProvider implements ConsultaProvider
{
    public function __construct(private ?RpaClient $rpa = null) {}

    public function nome(): string
    {
        return 'rpa_sigef_parcelas';
    }

    /**
     * Falhas aleatórias do navegador: sessão gov.br vencida (o atendente reloga, mas o prazo do pedido
     * acaba antes) e captcha recusado ou sem solução. Medido em 15/12/2026: 16 de 39 consultas
     * terminaram bem. Viram `retry` para o auto-retry do job; a pendência fica fora
     * (`consultas.saude.sem_pendencia`).
     */
    public const TRANSITORIAS = ['SESSAO_EXPIRADA', 'CAPTCHA_NAO_RESOLVIDO', 'CLASSIFICADOR_SEM_SOLUCAO',
        'DESAFIO_NAO_SUPORTADO', 'DESAFIO_NAO_CARREGOU', 'DESAFIO_EXPIRADO', 'TIMEOUT'];

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = preg_replace('/\D/', '', (string) ($params['cpf'] ?? $params['cnpj'] ?? '')) ?? '';
        $pagina = filter_var($params['pagina'] ?? 1, FILTER_VALIDATE_INT);
        if ($slug !== 'incra/sigef/parcelas' || ! in_array(strlen($documento), [11, 14], true)
            || $pagina === false || $pagina < 1 || $pagina > 5) {
            return $this->falha('PARAMETRO_INVALIDO', 'Documento ou página SIGEF inválidos.', 'fatal');
        }
        if (! config('sigef.habilitado', false)) {
            return $this->falha('SIGEF_DESABILITADO', 'Consulta própria SIGEF indisponível.', 'fatal');
        }

        $r = ($this->rpa ??= app(RpaClient::class))->sigefParcelasConsultar($documento, $pagina);
        if (($r['codigo'] ?? null) === 'ATENDENTE_INDISPONIVEL') {
            return $this->falha('ATENDENTE_INDISPONIVEL',
                'A consulta própria SIGEF está indisponível: o atendente do navegador ainda não está disponível. Nada foi cobrado.',
                'fatal');
        }
        $dto = SigefParcelasResultadoV1::deRpa($r, $documento, $pagina);
        if ($dto === null) {
            $codigo = (string) ($r['codigo'] ?? 'FORMA_INESPERADA');

            return $this->falha($codigo, 'Não foi possível concluir a consulta no SIGEF. Nada foi cobrado.',
                in_array($codigo, self::TRANSITORIAS, true) ? 'retry' : 'fatal');
        }

        // "VAZIO" já exige ausência explícita + alvo/página conferidos + comprovante.
        return new RespostaProvider('sucesso', 200, [
            'code' => 200,
            'data' => [$dto->paraProvider()],
        ], billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $codigo, string $mensagem, string $status = 'retry'): RespostaProvider
    {
        return new RespostaProvider($status, 0, ['_codigo' => $codigo, '_motivo' => $mensagem],
            $mensagem, billable: false, price: 0.0, origemRespondeu: false);
    }
}
