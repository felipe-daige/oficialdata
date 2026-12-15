<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Dto\SigefDetalhesResultadoV1;
use App\Services\Rpa\RpaClient;

/** Uma tentativa na mesma fila SIGEF. Falha própria nunca chama a revenda. */
class RpaSigefDetalhesProvider implements ConsultaProvider
{
    public function __construct(private ?RpaClient $rpa = null) {}

    public function nome(): string
    {
        return 'rpa_sigef_detalhes';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $codigo = $params['codigo_parcela'] ?? null;
        if ($slug !== 'incra/sigef/detalhes-parcela' || ! SigefDetalhesResultadoV1::uuidValido($codigo)) {
            return $this->falha('PARAMETRO_INVALIDO');
        }
        if (! config('sigef.detalhes.habilitado', false)) {
            return $this->falha('SIGEF_DETALHES_DESABILITADO');
        }
        $r = ($this->rpa ??= app(RpaClient::class))->sigefDetalhesParcela(strtolower($codigo));
        $dto = SigefDetalhesResultadoV1::deRpa($r, $codigo);
        if ($dto === null) {
            return $this->falha((string) ($r['codigo'] ?? 'FICHA_INCOMPLETA'));
        }

        return new RespostaProvider('sucesso', 200, ['code' => 200, 'data' => [$dto->paraProvider()]],
            billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $codigo): RespostaProvider
    {
        $mensagem = 'Não foi possível concluir o detalhe da parcela no SIGEF. Nada foi cobrado.';

        $status = in_array($codigo, RpaSigefParcelasProvider::TRANSITORIAS, true) ? 'retry' : 'fatal';

        return new RespostaProvider($status, 0, ['_codigo' => $codigo, '_motivo' => $mensagem],
            $mensagem, billable: false, price: 0.0, origemRespondeu: false);
    }
}
